<?php
/* stream_manager.php
 * Multi-OS FFmpeg + Nginx manager (Windows / Linux / macOS)
 * - Saves FFmpeg & Nginx paths
 * - Lists capture devices per OS (dshow/v4l2+alsa/avfoundation)
 * - Starts/stops Nginx
 * - Starts/stops multiple concurrent channels (per-device or from URL)
 * - Persists channels + PIDs
 */
// manager/index.php
declare(strict_types=1);
session_start();

require __DIR__ . '/services.php';
require_once __DIR__ . '/ffmpeg_command_builder.php';
check_session('status_manager_live', '', 'auth/login.php');
// لو check_session تعمل redirect؛ الأفضل إيقاف التنفيذ بعدها
if (headers_sent() === false && isset($_SESSION['status_manager_live']) === false) {
    exit;
}

mb_internal_encoding('UTF-8');

const CONFIG_FILE = __DIR__ . '/stream_manager_config.json';
const LOG_DIR     = __DIR__ . '/logs';
const LOG_DIR_FFMPEG = LOG_DIR . '/ffmpeg';
const LOG_DIR_EVENTS = LOG_DIR . '/events';
const LOG_DIR_HEALTH = LOG_DIR . '/health';
const LOG_DIR_HLS    = LOG_DIR . '/hls';
const PID_DIR        = LOG_DIR . '/pids';
const LOG_DIR_PRESETS = LOG_DIR . '/capture_presets';
const LOG_DIR_PREVIEW = LOG_DIR . '/preview';
const LOG_DIR_AUDIO   = LOG_DIR . '/audio';
const LOG_DIR_OBS     = LOG_DIR . '/obs';

// OBS-like streaming: fixed Voicemeeter AUX output (no manual audio selection)
// FFmpeg cannot isolate per-app audio on Windows by itself; routing is required.
// Use Windows App volume and device preferences to route the target app to:
// "Voicemeeter AUX Input (VB-Audio Voicemeeter AUX VAIO)" once.
// Then FFmpeg captures from "Voicemeeter AUX Output (VB-Audio Voicemeeter AUX VAIO)".
// Preview is a local ffplay view; Live stream outputs RTMP/HLS.
const OBS_AUDIO_DEVICE = 'Voicemeeter AUX Output (VB-Audio Voicemeeter AUX VAIO)';

// قائمة الدقات المتاحة
const RESOLUTIONS = [
    '1920:1080' => '1920x1080 (Full HD)',
    '1600:900' => '1600x900',
    '1366:768' => '1366x768',
    '1280:720' => '1280x720 (HD)',
    '1152:648' => '1152x648',
    '1024:576' => '1024x576',
    '960:540' => '960x540',
    '854:480' => '854x480',
    '768:432' => '768x432',
    '640:360' => '640x360',
    '480:270' => '480x270',
    '426:240' => '426x240',
    '384:216' => '384x216',
    '320:180' => '320x180',
    '256:144' => '256x144'
];

// ---------- Helpers ----------
function ensure_dirs(): void {
    if (!is_dir(LOG_DIR)) @mkdir(LOG_DIR, 0775, true);
    if (!is_dir(LOG_DIR_FFMPEG)) @mkdir(LOG_DIR_FFMPEG, 0775, true);
    if (!is_dir(LOG_DIR_EVENTS)) @mkdir(LOG_DIR_EVENTS, 0775, true);
    if (!is_dir(LOG_DIR_HEALTH)) @mkdir(LOG_DIR_HEALTH, 0775, true);
    if (!is_dir(LOG_DIR_HLS)) @mkdir(LOG_DIR_HLS, 0775, true);
    if (!is_dir(PID_DIR)) @mkdir(PID_DIR, 0775, true);
    if (!is_dir(LOG_DIR_PRESETS)) @mkdir(LOG_DIR_PRESETS, 0775, true);
    if (!is_dir(LOG_DIR_PREVIEW)) @mkdir(LOG_DIR_PREVIEW, 0775, true);
    if (!is_dir(LOG_DIR_AUDIO)) @mkdir(LOG_DIR_AUDIO, 0775, true);
    if (!is_dir(LOG_DIR_OBS)) @mkdir(LOG_DIR_OBS, 0775, true);
}

// دالة لحذف جميع ملفات playlist_ من مجلد logs
function delete_playlist_files(): void {
    if (!is_dir(LOG_DIR)) {
        return;
    }
    
    $files = glob(LOG_DIR . '/playlist_*.txt');
    if ($files !== false) {
        foreach ($files as $file) {
            @unlink($file);
        }
    }
}
function load_cfg(): array {
    $default_cfg = [
        'ffmpeg_path'   => '',       // Absolute path to ffmpeg binary; if empty -> "ffmpeg" from PATH
        'nginx_bin'     => '',       // Absolute path to nginx binary (nginx or nginx.exe)
        'nginx_prefix'  => '',       // Nginx prefix (-p) folder (its root)
        'nginx_conf'    => '',       // Nginx config relative to prefix or absolute (-c)
        'channels'      => [],       // id => channel info
        'auto_restart_enabled' => true,
        'restart_delay_seconds' => 5,
        'max_restart_attempts'  => 5,
        'health_stale_seconds'  => 15,
        'hls_base_dir'          => LOG_DIR_HLS,
        'hls_time'              => 4,
        'hls_list_size'         => 6,
        'abr_default_profiles'  => [
            ['name'=>'1080p','resolution'=>'1920:1080','vbit'=>'5000k','abit'=>'192k','fps'=>30],
            ['name'=>'720p','resolution'=>'1280:720','vbit'=>'3000k','abit'=>'128k','fps'=>30],
            ['name'=>'480p','resolution'=>'854:480','vbit'=>'1500k','abit'=>'128k','fps'=>30],
        ],
        'monitors' => [],
    ];

    if (!file_exists(CONFIG_FILE)) {
        save_cfg($default_cfg);
        return $default_cfg;
    }

    $fh = @fopen(CONFIG_FILE, 'rb');
    if (!$fh) return $default_cfg;
    
    @flock($fh, LOCK_SH);
    $json = @stream_get_contents($fh);
    @flock($fh, LOCK_UN);
    @fclose($fh);

    if (!$json || trim($json) === '') return $default_cfg;

    $cfg = json_decode($json, true);
    if (!is_array($cfg)) {
        // if JSON is invalid, backup it instead of clearing
        @file_put_contents(CONFIG_FILE . '.bak', $json);
        return $default_cfg;
    }

    // Merge with defaults to ensure all keys exist
    return array_merge($default_cfg, $cfg);
}

function save_cfg(array $cfg): void {
    $json = json_encode($cfg, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
    if ($json === false) return;

    $tmpFile = CONFIG_FILE . '.tmp';
    // Write to temp file with exclusive lock
    if (file_put_contents($tmpFile, $json, LOCK_EX) !== false) {
        // Atomic switch
        if (is_windows()) {
            // Windows sometimes fails at rename if file exists, unlink first
            if (file_exists(CONFIG_FILE)) @unlink(CONFIG_FILE);
        }
        @rename($tmpFile, CONFIG_FILE);
    }
}
function is_windows(): bool { return stripos(PHP_OS_FAMILY ?? PHP_OS, 'Windows') !== false; }
function is_macos(): bool   { return stripos(PHP_OS_FAMILY ?? PHP_OS, 'Darwin') !== false; }
function ffmpeg_bin(array $cfg): string { return $cfg['ffmpeg_path'] !== '' ? $cfg['ffmpeg_path'] : 'ffmpeg'; }
function nginx_bin(array $cfg): string  { return $cfg['nginx_bin'] !== '' ? $cfg['nginx_bin'] : 'nginx'; }
function esc($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function sanitize_channel_id(string $id): string {
    $id = trim($id);
    $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', $id);
    return $id !== '' ? $id : ('ch' . time());
}

function sanitize_int($val, int $min, int $max, int $default): int {
    $n = filter_var($val, FILTER_VALIDATE_INT, ['options'=>['min_range'=>$min, 'max_range'=>$max]]);
    return $n === false ? $default : (int)$n;
}

function sanitize_bool($val, bool $default = false): bool {
    if ($val === null) return $default;
    if (is_bool($val)) return $val;
    $v = strtolower((string)$val);
    return in_array($v, ['1','true','yes','on'], true);
}

function sanitize_bitrate(string $val, string $default = '2500k'): string {
    $val = trim($val);
    if ($val === '') return $default;
    if (!preg_match('/^\d+(k|m)$/i', $val)) return $default;
    return strtolower($val);
}

function sanitize_resolution(string $val, string $default = '1280:720'): string {
    $val = trim($val);
    if ($val === '') return $default;
    if (!preg_match('/^\d+:\d+$/', $val)) return $default;
    return $val;
}

function format_bytes(int $bytes): string {
    if ($bytes < 1024) return $bytes . ' B';
    $units = ['KB', 'MB', 'GB', 'TB', 'PB'];
    $size = (float)$bytes;
    foreach ($units as $unit) {
        $size /= 1024;
        if ($size < 1024) {
            return number_format($size, 2) . ' ' . $unit;
        }
    }
    return number_format($size, 2) . ' PB';
}

function sanitize_output_mode(string $val, string $default = 'rtmp'): string {
    $allowed = ['rtmp','hls','both'];
    $val = strtolower(trim($val));
    return in_array($val, $allowed, true) ? $val : $default;
}

function sanitize_input_type(string $val, string $default = 'device'): string {
    $allowed = ['device','url','file','folder','screen'];
    $val = strtolower(trim($val));
    return in_array($val, $allowed, true) ? $val : $default;
}

if (!function_exists('sanitize_capture_mode')) {
    function sanitize_capture_mode(string $val, string $default = 'custom'): string {
        $allowed = ['fullscreen','window','custom'];
        $raw = strtolower(trim($val));
        $key = preg_replace('/[^a-z]/', '', $raw);
        if (in_array($key, ['fullscreen', 'full'], true)) return 'fullscreen';
        if (in_array($key, ['window', 'win'], true)) return 'window';
        if (in_array($key, ['custom', 'customregion', 'region'], true)) return 'custom';
        return in_array($raw, $allowed, true) ? $raw : $default;
    }
}

if (!function_exists('sanitize_capture_backend')) {
    function sanitize_capture_backend(string $val, string $default = 'gdigrab'): string {
        $raw = strtolower(trim($val));
        if ($raw === 'ddagrab') return 'dxgi';
        if (in_array($raw, ['gdigrab','dxgi'], true)) return $raw;
        return $default;
    }
}

function capture_backend_input_format(string $backend): string {
    return ($backend === 'dxgi') ? 'ddagrab' : 'gdigrab';
}

function sanitize_window_title(string $val, int $maxLen = 200): string {
    $title = trim($val);
    if ($title === '') return '';
    $title = str_replace(["\r", "\n"], ' ', $title);
    $title = preg_replace('/[^\P{C}]+/u', '', $title);
    $title = str_replace('"', '', $title);
    if (strlen($title) > $maxLen) {
        $title = substr($title, 0, $maxLen);
    }
    return trim($title);
}

function sanitize_volume_percent($val, int $default = 100): int {
    $n = filter_var($val, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0, 'max_range'=>200]]);
    return $n === false ? $default : (int)$n;
}

function volume_percent_to_float(int $percent): float {
    $p = max(0, min(200, $percent));
    return round($p / 100, 3);
}

function log_capture_correction(string $channelId, string $label, $from, $to, string $reason = ''): void {
    if ($channelId === '') return;
    $fromStr = is_scalar($from) ? (string)$from : json_encode($from);
    $toStr = is_scalar($to) ? (string)$to : json_encode($to);
    $msg = "Capture {$label} corrected from {$fromStr} to {$toStr}";
    if ($reason !== '') $msg .= " ({$reason})";
    log_event($channelId, 'WARNING', $msg);
}

function sanitize_capture_number(string $channelId, string $label, $val, int $min, int $max, int $default): int {
    $clean = sanitize_int($val ?? $default, $min, $max, $default);
    if ($val !== null) {
        $isNumeric = is_numeric($val);
        $rawInt = $isNumeric ? (int)$val : null;
        if (!$isNumeric || $rawInt !== $clean) {
            log_capture_correction($channelId, $label, $val, $clean, "range {$min}-{$max}");
        }
    }
    return $clean;
}

function normalize_screen_capture(array $in, string $channelId = ''): array {
    $captureMode = sanitize_capture_mode((string)($in['capture_mode'] ?? 'custom'));
    $monitorX = sanitize_capture_number($channelId, 'monitor_x', $in['monitor_x'] ?? 0, -100000, 100000, 0);
    $monitorY = sanitize_capture_number($channelId, 'monitor_y', $in['monitor_y'] ?? 0, -100000, 100000, 0);
    $monitorW = sanitize_capture_number($channelId, 'monitor_width', $in['monitor_width'] ?? 1920, 1, 100000, 1920);
    $monitorH = sanitize_capture_number($channelId, 'monitor_height', $in['monitor_height'] ?? 1080, 1, 100000, 1080);

    $offsetX = sanitize_capture_number($channelId, 'offset_x', $in['offset_x'] ?? 0, 0, 100000, 0);
    $offsetY = sanitize_capture_number($channelId, 'offset_y', $in['offset_y'] ?? 0, 0, 100000, 0);
    $width = sanitize_capture_number($channelId, 'width', $in['width'] ?? 1280, 1, 100000, 1280);
    $height = sanitize_capture_number($channelId, 'height', $in['height'] ?? 720, 1, 100000, 720);
    $fps = sanitize_capture_number($channelId, 'fps', $in['in_fps'] ?? ($in['fps'] ?? 30), 1, 120, 30);

    if ($captureMode === 'fullscreen') {
        if ($offsetX !== 0) log_capture_correction($channelId, 'offset_x', $offsetX, 0, 'fullscreen');
        if ($offsetY !== 0) log_capture_correction($channelId, 'offset_y', $offsetY, 0, 'fullscreen');
        if ($width !== $monitorW) log_capture_correction($channelId, 'width', $width, $monitorW, 'fullscreen');
        if ($height !== $monitorH) log_capture_correction($channelId, 'height', $height, $monitorH, 'fullscreen');
        $offsetX = 0;
        $offsetY = 0;
        $width = $monitorW;
        $height = $monitorH;
    } else {
        if ($width > $monitorW) {
            log_capture_correction($channelId, 'width', $width, $monitorW, 'monitor limit');
            $width = $monitorW;
        }
        if ($height > $monitorH) {
            log_capture_correction($channelId, 'height', $height, $monitorH, 'monitor limit');
            $height = $monitorH;
        }
        $maxOffsetX = max(0, $monitorW - $width);
        if ($offsetX > $maxOffsetX) {
            log_capture_correction($channelId, 'offset_x', $offsetX, $maxOffsetX, 'monitor limit');
            $offsetX = $maxOffsetX;
        }
        $maxOffsetY = max(0, $monitorH - $height);
        if ($offsetY > $maxOffsetY) {
            log_capture_correction($channelId, 'offset_y', $offsetY, $maxOffsetY, 'monitor limit');
            $offsetY = $maxOffsetY;
        }
    }

    $absOffsetX = $monitorX + $offsetX;
    $absOffsetY = $monitorY + $offsetY;

    return [
        'capture_mode' => $captureMode,
        'monitor_x' => $monitorX,
        'monitor_y' => $monitorY,
        'monitor_width' => $monitorW,
        'monitor_height' => $monitorH,
        'offset_x' => $offsetX,
        'offset_y' => $offsetY,
        'width' => $width,
        'height' => $height,
        'abs_offset_x' => $absOffsetX,
        'abs_offset_y' => $absOffsetY,
        'fps' => $fps,
    ];
}

function audio_test_pid_file(string $channelId): string {
    $cid = sanitize_channel_id($channelId);
    return PID_DIR . "/audio_test_{$cid}.pid";
}

function preview_pid_file(string $channelId): string {
    $cid = sanitize_channel_id($channelId);
    return PID_DIR . "/preview_{$cid}.pid";
}

function win_find_pid_by_window_title(string $title): int {
    $tmp = tempnam(LOG_DIR, 'findw_');
    if ($tmp === false) return 0;
    $ps1 = $tmp . '.ps1';
    @rename($tmp, $ps1);
    $t = str_replace("'", "''", $title);
    $ps = implode("\r\n", [
        "\$t = '$t'",
        "\$p = Get-Process | Where-Object { \$_.MainWindowTitle -like \"*\$t*\" }",
        "if (\$p) { Write-Output \$p.Id }"
    ]) . "\r\n";
    @file_put_contents($ps1, $ps);
    $out = [];
    exec('powershell -NoLogo -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($ps1) . ' 2>&1', $out);
    @unlink($ps1);
    foreach ($out as $ln) {
        $ln = trim($ln);
        if (preg_match('/^\d+$/', $ln)) return (int)$ln;
    }
    return 0;
}

function win_get_active_window_title(): string {
    if (!is_windows()) return '';
    $tmp = tempnam(LOG_DIR, 'awt_');
    if ($tmp === false) return '';
    $ps1 = $tmp . '.ps1';
    @rename($tmp, $ps1);
    $ps = implode("\r\n", [
        'Add-Type @"
using System;
using System.Runtime.InteropServices;
using System.Text;
public class Win32 {
  [DllImport("user32.dll")] public static extern IntPtr GetForegroundWindow();
  [DllImport("user32.dll", SetLastError=true, CharSet=CharSet.Auto)] public static extern int GetWindowText(IntPtr hWnd, StringBuilder text, int count);
}
"@',
        '$h = [Win32]::GetForegroundWindow()',
        '$sb = New-Object System.Text.StringBuilder 512',
        '[Win32]::GetWindowText($h, $sb, $sb.Capacity) | Out-Null',
        '$sb.ToString()'
    ]) . "\r\n";
    @file_put_contents($ps1, $ps);
    $out = [];
    exec('powershell -NoLogo -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($ps1) . ' 2>&1', $out);
    @unlink($ps1);
    foreach ($out as $ln) {
        $ln = trim($ln);
        if ($ln !== '') return $ln;
    }
    return '';
}

function win_list_visible_window_titles(): array {
    if (!is_windows()) return [];
    
    // أسلوب احترافي: استخدام Win32 API EnumWindows عبر PowerShell
    // لتخطي قيود الجلسات قدر الإمكان
    $psCode = <<<'PS'
$code = @"
using System;
using System.Runtime.InteropServices;
using System.Collections.Generic;
using System.Text;
public class WindowHelper {
    [DllImport("user32.dll")]
    public static extern bool EnumWindows(EnumWindowsProc lpEnumFunc, IntPtr lParam);
    public delegate bool EnumWindowsProc(IntPtr hWnd, IntPtr lParam);
    [DllImport("user32.dll", CharSet = CharSet.Auto, SetLastError = true)]
    public static extern int GetWindowText(IntPtr hWnd, StringBuilder lpString, int nMaxCount);
    [DllImport("user32.dll")]
    public static extern bool IsWindowVisible(IntPtr hWnd);
    [DllImport("user32.dll")]
    public static extern uint GetWindowThreadProcessId(IntPtr hWnd, out uint lpdwProcessId);

    public static List<string> GetTitles() {
        List<string> titles = new List<string>();
        EnumWindows(delegate (IntPtr hWnd, IntPtr lParam) {
            if (IsWindowVisible(hWnd)) {
                StringBuilder sb = new StringBuilder(256);
                GetWindowText(hWnd, sb, sb.Capacity);
                string t = sb.ToString();
                if (!string.IsNullOrWhiteSpace(t) && t != "Program Manager" && t != "Start") {
                    titles.Add(t);
                }
            }
            return true;
        }, IntPtr.Zero);
        return titles;
    }
}
"@
Add-Type -TypeDefinition $code -ErrorAction SilentlyContinue
[WindowHelper]::GetTitles() | ConvertTo-Json -Compress
PS;

    $encoded = base64_encode(mb_convert_encoding($psCode, 'UTF-16LE', 'UTF-8'));
    $cmd = 'powershell -NoLogo -NoProfile -ExecutionPolicy Bypass -EncodedCommand ' . $encoded . ' 2>&1';
    
    $out = [];
    @exec($cmd, $out, $code);
    $json = trim(implode("\n", $out));
    
    // محاولة استخراج JSON من المخرجات (في حال وجود أخطاء في السكربت)
    if (preg_match('/\[.*\]/', $json, $matches)) {
        $json = $matches[0];
    }

    $windows = json_decode($json, true);
    if (is_array($windows)) {
        return array_values(array_unique($windows));
    }

    // Fallback: tasklist /v
    $taskOut = [];
    @exec('tasklist /v /fo csv', $taskOut);
    if (empty($taskOut)) return [];
    $header = str_getcsv($taskOut[0]);
    $titleIdx = array_search('Window Title', $header, true);
    if ($titleIdx === false) return [];
    
    $windows = [];
    foreach (array_slice($taskOut, 1) as $line) {
        $cols = str_getcsv($line);
        $title = isset($cols[$titleIdx]) ? trim($cols[$titleIdx]) : '';
        if ($title !== '' && $title !== 'N/A') $windows[] = $title;
    }
    return array_values(array_unique($windows));
}

function audio_device_exists(array $cfg, string $device): bool {
    if ($device === '') return false;
    [$v, $a] = list_devices($cfg);
    foreach ($a as $d) {
        if (($d['name'] ?? '') === $device) return true;
    }
    return false;
}

// ---------- OBS-like process helpers ----------
function obs_pid_file(string $type): string {
    $safe = preg_replace('/[^a-z_]/', '', strtolower($type));
    return PID_DIR . "/obs_{$safe}.pid";
}

function obs_log_paths(string $type): array {
    $safe = preg_replace('/[^a-z_]/', '', strtolower($type));
    return [
        'stdout' => LOG_DIR_OBS . "/{$safe}.out.log",
        'stderr' => LOG_DIR_OBS . "/{$safe}.err.log",
    ];
}

function obs_read_pid(string $type): array {
    $pf = obs_pid_file($type);
    if (!is_file($pf)) return ['pid'=>0];
    $data = json_decode(@file_get_contents($pf), true);
    return is_array($data) ? $data : ['pid'=>0];
}

function obs_is_running(string $type): bool {
    $meta = obs_read_pid($type);
    $pid = (int)($meta['pid'] ?? 0);
    return $pid > 0 && is_pid_running($pid);
}

function obs_start_process(string $cmd, string $type): array {
    ensure_dirs();
    $logs = obs_log_paths($type);
    $stdout = @fopen($logs['stdout'], 'ab');
    $stderr = @fopen($logs['stderr'], 'ab');
    if ($stdout === false || $stderr === false) {
        return [0, 'Failed to open log files'];
    }
    $spec = [
        0 => ['pipe', 'r'],
        1 => $stdout,
        2 => $stderr,
    ];
    $proc = @proc_open($cmd, $spec, $pipes, null, null, [
        'bypass_shell' => false,
        'suppress_errors' => false,
    ]);
    if (!is_resource($proc)) {
        @fclose($stdout);
        @fclose($stderr);
        return [0, 'Failed to start process'];
    }
    if (isset($pipes[0]) && is_resource($pipes[0])) @fclose($pipes[0]);
    $status = proc_get_status($proc);
    $pid = (int)($status['pid'] ?? 0);
    @file_put_contents(obs_pid_file($type), json_encode([
        'pid' => $pid,
        'cmd' => $cmd,
        'ts'  => time(),
    ], JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
    return [$pid, $pid > 0 ? 'OK' : 'PID not found'];
}

function obs_stop_process(string $type): array {
    $meta = obs_read_pid($type);
    $pid = (int)($meta['pid'] ?? 0);
    if ($pid > 0 && is_pid_running($pid)) {
        [$ok, $msg] = kill_pid($pid);
        if ($ok) {
            @unlink(obs_pid_file($type));
            return [true, "Stopped PID={$pid}"];
        }
        return [false, $msg];
    }
    @unlink(obs_pid_file($type));
    return [true, 'Not running'];
}

function is_audio_device_busy(array $cfg, string $deviceName, string $excludeChannel = ''): string {
    if ($deviceName === '') return '';
    foreach ($cfg['channels'] as $id => $ch) {
        if ($excludeChannel !== '' && $id === $excludeChannel) continue;
        $pid = (int)($ch['pid'] ?? 0);
        $alive = $pid > 0 ? is_pid_running($pid) : false;
        if ($alive && isset($ch['audio_name']) && $ch['audio_name'] === $deviceName) {
            return $id;
        }
    }
    return '';
}

function measure_audio_level(string $ffmpeg, string $deviceName): array {
    if ($deviceName === '') return ['ok'=>false,'level'=>0,'db'=>null];
    $cmd = escapeshellcmd($ffmpeg) .
        ' -hide_banner -nostats -f dshow -thread_queue_size 1024 -i ' .
        escapeshellarg('audio=' . $deviceName) .
        ' -t 0.5 -af astats=metadata=1:reset=1 -f null -';
    $out = run_collect($cmd);
    $db = null;
    foreach (array_reverse($out) as $line) {
        if (preg_match('/RMS level dB:\s*(-?\d+(\.\d+)?)/i', $line, $m)) {
            $db = (float)$m[1];
            break;
        }
    }
    if ($db === null) return ['ok'=>false,'level'=>0,'db'=>null];
    // Normalize -60 dB .. 0 dB into 0..1
    $level = max(0.0, min(1.0, ($db + 60.0) / 60.0));
    return ['ok'=>true,'level'=>$level,'db'=>$db];
}

function sanitize_device_name(string $val, array $allowed): string {
    $val = trim($val);
    if ($val === '') return '';
    foreach ($allowed as $d) {
        if (isset($d['name']) && $d['name'] === $val) return $val;
    }
    return '';
}

function log_event(string $channelId, string $level, string $message): void {
    ensure_dirs();
    $cid = sanitize_channel_id($channelId);
    $level = strtoupper(trim($level));
    $ts = date('Y-m-d H:i:s');
    $line = "[$ts] [$level] $message\n";
    @file_put_contents(LOG_DIR_EVENTS . "/{$cid}.event.log", $line, FILE_APPEND);
}

function log_health_failure(string $channelId, string $message): void {
    ensure_dirs();
    $cid = sanitize_channel_id($channelId);
    $ts = date('Y-m-d H:i:s');
    $line = "[$ts] [HEALTH] $message\n";
    @file_put_contents(LOG_DIR_HEALTH . "/{$cid}.health.log", $line, FILE_APPEND);
}

function pump_ffmpeg_logs(string $channelId, string $stdoutPath, string $stderrPath): void {
    ensure_dirs();
    $cid = sanitize_channel_id($channelId);
    $ffmpegLog = LOG_DIR_FFMPEG . "/{$cid}.ffmpeg.log";
    $offsetFile = LOG_DIR_FFMPEG . "/{$cid}.offset.json";
    $offsets = ['stdout'=>0, 'stderr'=>0];
    if (file_exists($offsetFile)) {
        $stored = json_decode(@file_get_contents($offsetFile), true);
        if (is_array($stored)) $offsets = array_merge($offsets, $stored);
    }

    $streams = [
        ['path'=>$stdoutPath, 'key'=>'stdout', 'level'=>'INFO'],
        ['path'=>$stderrPath, 'key'=>'stderr', 'level'=>'ERROR'],
    ];

    foreach ($streams as $s) {
        $path = $s['path'];
        if (!file_exists($path)) continue;
        $size = filesize($path);
        $pos = (int)($offsets[$s['key']] ?? 0);
        if ($size < $pos) $pos = 0; // log rotated/truncated
        $fh = @fopen($path, 'rb');
        if (!$fh) continue;
        @fseek($fh, $pos);
        $lines = 0;
        while (!feof($fh)) {
            $line = fgets($fh);
            if ($line === false) break;
            $lines++;
            if ($lines > 500) break; // avoid heavy reads
            $line = rtrim($line, "\r\n");
            if ($line === '') continue;
            $ts = date('Y-m-d H:i:s');
            $level = $s['level'];
            if ($s['key'] === 'stdout' && preg_match('/\b(error|fatal|failed)\b/i', $line)) {
                $level = 'ERROR';
            }
            @file_put_contents($ffmpegLog, "[$ts] [$level] {$line}\n", FILE_APPEND);
        }
        $offsets[$s['key']] = ftell($fh);
        @fclose($fh);
    }

    @file_put_contents($offsetFile, json_encode($offsets, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
}

function write_pid_file(string $id, array $meta): void {
    ensure_dirs();
    $pidfile = PID_DIR . "/{$id}.pid";
    @file_put_contents($pidfile, json_encode($meta, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
}

function read_pid_file(string $id): array {
    $pidfile = PID_DIR . "/{$id}.pid";
    if (!file_exists($pidfile)) return [];
    return json_decode(@file_get_contents($pidfile), true) ?: [];
}

function sanitize_preset_name(string $name): string {
    $name = trim($name);
    $name = preg_replace('/[^a-zA-Z0-9_\- ]/', '', $name);
    return $name;
}

function presets_file(string $channelId): string {
    $cid = sanitize_channel_id($channelId);
    return LOG_DIR_PRESETS . "/{$cid}.json";
}

function load_presets(string $channelId): array {
    $file = presets_file($channelId);
    if (!file_exists($file)) return [];
    $data = json_decode(@file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function save_presets(string $channelId, array $presets): void {
    $file = presets_file($channelId);
    @file_put_contents($file, json_encode($presets, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
}

function cleanup_previews(string $channelId, int $maxAgeSeconds = 600): void {
    $cid = sanitize_channel_id($channelId);
    foreach (glob(LOG_DIR_PREVIEW . "/{$cid}_*.*") ?: [] as $f) {
        if (!is_file($f)) continue;
        if ($maxAgeSeconds <= 0) {
            @unlink($f);
            continue;
        }
        $mtime = filemtime($f) ?: 0;
        if ((time() - $mtime) > $maxAgeSeconds) {
            @unlink($f);
        }
    }
}

// دالة للحصول على مجلد الرفع من الإعدادات
function get_upload_folder(): ?string {
    $uploadFolder = null;
    // محاولة قراءة من قاعدة البيانات
    $dbPath = __DIR__ . '/../config/db.php';
    if (file_exists($dbPath)) {
        require_once $dbPath;
        if (isset($conn) && $conn instanceof mysqli && $conn->connect_errno === 0) {
            $stmt = $conn->prepare("SELECT `value` FROM settings WHERE `key` = 'stream_upload_folder' LIMIT 1");
            if ($stmt) {
                $stmt->execute();
                $result = $stmt->get_result();
                if ($result && $result->num_rows > 0) {
                    $row = $result->fetch_assoc();
                    $uploadFolder = trim($row['value'] ?? '');
                    if ($uploadFolder === '') $uploadFolder = null;
                }
                $stmt->close();
            }
        }
    }
    return $uploadFolder;
}

function run_collect(string $cmd): array {
    $out = [];
    exec($cmd . ' 2>&1', $out);
    return $out;
}

function ps_quote(string $s): string {
    // Single-quote for PowerShell, doubling inner single-quotes
    return "''" . str_replace("'", "''", $s) . "''";
}
function ps_b64(string $s): string {
    // PowerShell -EncodedCommand يتوقع UTF-16LE Base64
    $u16 = mb_convert_encoding($s, 'UTF-16LE', 'UTF-8');
    return base64_encode($u16);
}



function is_pid_running(int $pid): bool {
    if ($pid <= 0) return false;
    if (is_windows()) {
        $out = run_collect("tasklist /FI " . escapeshellarg("PID eq $pid"));
        foreach ($out as $line) {
            if (preg_match('/\b'.$pid.'\b/', $line)) return true;
        }
        return false;
    } else {
        $result = [];
        exec("ps -p " . intval($pid), $result);
        return count($result) > 1; // header + row
    }
}

function kill_pid(int $pid): array {
    if ($pid <= 0) return [false, 'Invalid PID'];
    if (is_windows()) {
        // على Windows: استخدم /T لقتل شجرة العمليات (parent + children)
        $out = run_collect("taskkill /PID $pid /F /T 2>&1");
        $output = implode("\n", $out);
        // التحقق من النجاح
        $success = (stripos($output, 'SUCCESS') !== false || stripos($output, 'terminated') !== false);
        return [$success, $output];
    } else {
        // على Linux/macOS: قتل العملية وجميع العمليات الفرعية
        $out = [];
        exec("pkill -P $pid 2>&1", $out); // قتل العمليات الفرعية أولاً
        exec("kill -9 $pid 2>&1", $out2); // ثم قتل العملية الرئيسية
        $out = array_merge($out, $out2);
        $output = implode("\n", $out);
        return [true, $output];
    }
}

// ---------- Devices ----------
function list_devices_windows(string $ffmpeg): array {
    $ff = escapeshellcmd($ffmpeg);
    $cmds = [
        "cmd /c chcp 65001 >NUL & $ff  -list_devices true -f dshow -i dummy 2>&1",
        "$ff  -list_devices true -f dshow -i dummy 2>&1",
        "$ff -list_devices true -f dshow -i dummy 2>&1",
    ];
    $raw=[]; $video=[]; $audio=[];
    foreach ($cmds as $c) {
        $raw=[]; exec($c,$raw); if (empty($raw)) continue;
        $mode=''; $tmpV=[]; $tmpA=[]; $sv=[]; $sa=[];
        foreach ($raw as $ln){
            $l=trim($ln);
            if (stripos($l,'DirectShow video devices')!==false){$mode='v';continue;}
            if (stripos($l,'DirectShow audio devices')!==false){$mode='a';continue;}
            if ($mode && preg_match('/"([^"]+)"/',$l,$m)){
                $name=$m[1];
                if($mode==='v'){ $idx=($sv[$name]??-1)+1; $sv[$name]=$idx; $tmpV[]=['name'=>$name,'index'=>$idx,'label'=>"$name (#$idx)"]; }
                else{ $idx=($sa[$name]??-1)+1; $sa[$name]=$idx; $tmpA[]=['name'=>$name,'index'=>$idx,'label'=>"$name (#$idx)"]; }
            }
        }
        if ($tmpV||$tmpA){ $video=$tmpV; $audio=$tmpA; break; }
        $tmpV=[]; $tmpA=[]; $sv=[]; $sa=[];
        foreach($raw as $ln){
            $l=trim($ln);
            if (preg_match('/"([^"]+)"\s+\((video|audio|none)\)/i',$l,$m)){
                $name=$m[1]; $k=strtolower($m[2]);
                if($k==='video'){ $idx=($sv[$name]??-1)+1; $sv[$name]=$idx; $tmpV[]=['name'=>$name,'index'=>$idx,'label'=>"$name (#$idx)"]; }
                elseif($k==='audio'){ $idx=($sa[$name]??-1)+1; $sa[$name]=$idx; $tmpA[]=['name'=>$name,'index'=>$idx,'label'=>"$name (#$idx)"]; }
            }
        }
        if ($tmpV||$tmpA){ $video=$tmpV; $audio=$tmpA; break; }
    }
    return [$video,$audio,'dshow',$raw];
}
function list_devices_linux(string $ffmpeg): array {
    $video=[]; foreach (glob('/dev/video*') ?: [] as $dev) if (is_readable($dev)) $video[]=['name'=>$dev,'index'=>0,'label'=>$dev];
    $audio=[]; $rawA=[]; $rawP=[];
    exec('arecord -l 2>&1',$rawA,$rcA);
    if ($rcA===0 && !empty($rawA)){
        foreach($rawA as $line)
            if(preg_match('/card (\d+):\s*([^,]+).*device (\d+):\s*([^,]+)/i',$line,$m))
                $audio[]=['name'=>"hw:{$m[1]},{$m[3]}",'index'=>0,'label'=>"hw:{$m[1]},{$m[3]} ({$m[2]} - {$m[4]})"];
    } else {
        exec('pactl list short sources 2>&1', $rawP, $rcP);
        if ($rcP===0) foreach($rawP as $ln){ $c=preg_split('/\s+/',trim($ln)); if(count($c)>=2) $audio[]=['name'=>$c[1],'index'=>0,'label'=>$c[1]]; }
    }
    return [$video,$audio,'v4l2',array_merge($rawA??[],$rawP??[])];
}
function list_devices_macos(string $ffmpeg): array {
    $cmd=escapeshellcmd($ffmpeg).'  -f avfoundation -list_devices true -i "" 2>&1';
    $raw=[]; exec($cmd,$raw);
    $video=[]; $audio=[]; $mode='';
    foreach($raw as $ln){
        $l=trim($ln);
        if (stripos($l,'AVFoundation video devices')!==false){$mode='v';continue;}
        if (stripos($l,'AVFoundation audio devices')!==false){$mode='a';continue;}
        if (preg_match('/\[(\d+)\]\s+(.+)/',$l,$m)){
            $idx=(int)$m[1]; $name=trim($m[2]); $it=['name'=>$name,'index'=>$idx,'label'=>"[$idx] $name"];
            if ($mode==='v') $video[]=$it; elseif ($mode==='a') $audio[]=$it;
        }
    }
    return [$video,$audio,'avfoundation',$raw];
}
function list_devices(array $cfg): array {
    $ff=ffmpeg_bin($cfg);
    if (is_windows()) return list_devices_windows($ff);
    if (is_macos())   return list_devices_macos($ff);
    return list_devices_linux($ff);
}

// ---------- Build FFmpeg command ----------
function build_dshow_audio_input(string $deviceName, ?int $deviceIndex = null): string {
    if ($deviceName === '') return '';
    $args = ' -thread_queue_size 1024 -f dshow';
    if ($deviceIndex !== null) {
        $args .= ' -audio_device_number ' . (int)$deviceIndex;
    }
    $args .= ' -i ' . escapeshellarg('audio=' . $deviceName);
    return $args;
}

function build_ffmpeg_io(array $cfg, array $in): array {
    $bin = ffmpeg_bin($cfg);

    // -------- FILE INPUT --------
    $inputType = $in['input_type'] ?? 'device'; // device | url | file | folder
    if ($inputType === 'file') {
        // التحقق أولاً من وجود ملف paths.json للمسار الكامل (بدون معرف القناة)
        $jsonPath = null;
        $jsonInputType = null;
        $jsonFile = LOG_DIR . '/paths.json';
        if (file_exists($jsonFile) && is_readable($jsonFile)) {
            $jsonContent = @file_get_contents($jsonFile);
            if ($jsonContent !== false) {
                $jsonData = @json_decode($jsonContent, true);
                if (is_array($jsonData) && isset($jsonData['full_path'])) {
                    $jsonInputType = $jsonData['input_type'] ?? 'file';
                    // إذا كان النوع في JSON هو 'file'، استخدم المسار
                    if ($jsonInputType === 'file') {
                        $jsonPath = trim($jsonData['full_path']);
                    }
                }
            }
        }
        
        // استخدام المسار من JSON إذا كان موجوداً، وإلا استخدام المسار من المدخلات
        $filePath = $jsonPath ?? trim((string)($in['input_file'] ?? ''));
        if ($filePath === '') {
            // إرجاع خطأ بدلاً من anullsrc
            return [$bin, '']; // سيعود خطأ في build_ffmpeg_output
        }
        
        // التحقق من وجود الملف
        $realPath = realpath($filePath);
        
        // إذا كان المسار غير مطلق (اسم ملف فقط)، حاول البحث في مجلدات محتملة
        if ($realPath === false || !file_exists($realPath) || !is_readable($realPath)) {
            // إذا كان المسار يحتوي على مسار نسبي أو اسم ملف فقط
            if (!preg_match('/^([a-zA-Z]:|\\\\|\/)/', $filePath)) {
                // قائمة المجلدات المحتملة للبحث
                $searchDirs = [
                    getcwd(), // المجلد الحالي
                    dirname(__FILE__), // مجلد السكريبت
                    $_SERVER['DOCUMENT_ROOT'] ?? '', // جذر الويب
                ];
                
                // إضافة مجلدات من الإعدادات إذا كانت موجودة
                if (isset($in['search_dirs']) && is_array($in['search_dirs'])) {
                    $searchDirs = array_merge($searchDirs, $in['search_dirs']);
                }
                
                // على Windows: إضافة مجلدات شائعة
                if (is_windows()) {
                    $userProfile = $_SERVER['USERPROFILE'] ?? $_ENV['USERPROFILE'] ?? '';
                    if (!empty($userProfile)) {
                        $searchDirs[] = $userProfile . '\\Videos';
                        $searchDirs[] = $userProfile . '\\Documents';
                        $searchDirs[] = $userProfile . '\\Downloads';
                    }
                    // إضافة محركات الأقراص الشائعة
                    foreach (['C:', 'D:', 'E:', 'F:'] as $drive) {
                        if (is_dir($drive)) {
                            $searchDirs[] = $drive . '\\Videos';
                            $searchDirs[] = $drive . '\\Movies';
                            $searchDirs[] = $drive . '\\Media';
                        }
                    }
                } else {
                    // على Linux/macOS: إضافة مجلدات شائعة
                    $home = $_SERVER['HOME'] ?? $_ENV['HOME'] ?? '';
                    if (!empty($home)) {
                        $searchDirs[] = $home . '/Videos';
                        $searchDirs[] = $home . '/Movies';
                        $searchDirs[] = $home . '/Downloads';
                    }
                    $searchDirs[] = '/media';
                    $searchDirs[] = '/mnt';
                }
                
                // إزالة المجلدات المكررة والفارغة
                $searchDirs = array_unique(array_filter($searchDirs, function($dir) {
                    return !empty($dir) && is_dir($dir);
                }));
                
                // البحث عن الملف في المجلدات المحتملة
                foreach ($searchDirs as $dir) {
                    $testPath = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filePath;
                    $testRealPath = realpath($testPath);
                    
                    if ($testRealPath !== false && file_exists($testRealPath) && is_readable($testRealPath)) {
                        $realPath = $testRealPath;
                        break;
                    }
                }
            }
        }
        
        // التحقق النهائي من وجود الملف
        if ($realPath === false || !file_exists($realPath) || !is_readable($realPath)) {
            // إرجاع خطأ بدلاً من anullsrc
            return [$bin, '']; // سيعود خطأ في build_ffmpeg_output
        }
        
        $loop = !empty($in['file_loop']) ? ' -stream_loop -1' : '';
        // دائماً استخدم -re للبث من ملف (مطابق للأمر المحدد)
        $re = ' -re';
        
        // إعدادات محسنة للبث من ملف - مطابقة للأمر المحدد
        // إضافة -loglevel error لضمان كتابة الأخطاء في stderr
        // استخدام realpath للتأكد من المسار الصحيح
        // نستخدم المسار بدون quotes هنا، وسنضيف quotes في batch file
        // نستخدم MARKER خاص لتمييز المسار في batch file
        $args = "-y$loop$re -loglevel error -i " . $realPath;
        return [$bin, $args];
    }

    // -------- FOLDER INPUT --------
    if ($inputType === 'folder') {
        // التحقق أولاً من وجود ملف paths.json للمسار الكامل (بدون معرف القناة)
        $jsonPath = null;
        $jsonInputType = null;
        $jsonFile = LOG_DIR . '/paths.json';
        if (file_exists($jsonFile) && is_readable($jsonFile)) {
            $jsonContent = @file_get_contents($jsonFile);
            if ($jsonContent !== false) {
                $jsonData = @json_decode($jsonContent, true);
                if (is_array($jsonData) && isset($jsonData['full_path'])) {
                    $jsonInputType = $jsonData['input_type'] ?? 'file';
                    // إذا كان النوع في JSON هو 'folder'، استخدم المسار
                    if ($jsonInputType === 'folder') {
                        $jsonPath = trim($jsonData['full_path']);
                    }
                }
            }
        }
        
        // استخدام المسار من JSON إذا كان موجوداً، وإلا استخدام المسار من المدخلات
        $folderPath = $jsonPath ?? trim((string)($in['input_folder'] ?? ''));
        if ($folderPath === '') {
            // إرجاع خطأ بدلاً من anullsrc
            return [$bin, '']; // سيعود خطأ في build_ffmpeg_output
        }
        
        // التحقق من وجود المجلد
        $realFolderPath = realpath($folderPath);
        if ($realFolderPath === false || !is_dir($realFolderPath) || !is_readable($realFolderPath)) {
            // إرجاع خطأ بدلاً من anullsrc
            return [$bin, '']; // سيعود خطأ في build_ffmpeg_output
        }
        
        // إنشاء قائمة الملفات
        $pattern = trim((string)($in['folder_pattern'] ?? '*.mp4,*.mkv,*.avi,*.mov,*.flv'));
        $patterns = array_map('trim', explode(',', $pattern));
        $files = [];
        
        foreach ($patterns as $pat) {
            $globPattern = rtrim($realFolderPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $pat;
            $found = glob($globPattern, GLOB_BRACE);
            if ($found) {
                $files = array_merge($files, $found);
            }
        }
        
        if (empty($files)) {
            // إرجاع خطأ بدلاً من anullsrc
            return [$bin, '']; // سيعود خطأ في build_ffmpeg_output
        }
        
        // ترتيب الملفات
        if (!empty($in['folder_shuffle'])) {
            shuffle($files);
        } else {
            sort($files);
        }
        
        // إنشاء ملف قائمة (playlist) مؤقت في مجلد logs
        ensure_dirs();
        $playlistFile = LOG_DIR . '/playlist_' . uniqid() . '.txt';
        $playlistContent = '';
        foreach ($files as $file) {
            // استخدام مسار مطلق
            $absFile = realpath($file);
            // التأكد من أن الملف موجود وقابل للقراءة
            if ($absFile !== false && file_exists($absFile) && is_readable($absFile)) {
                // استخدام تنسيق صحيح لـ concat demuxer
                // استبدال backslashes بـ forward slashes على Windows
                $absFile = str_replace('\\', '/', $absFile);
                $playlistContent .= "file '" . str_replace("'", "'\\''", $absFile) . "'\n";
            }
        }
        @file_put_contents($playlistFile, $playlistContent);
        
        // التحقق من أن playlist تم إنشاؤه بشكل صحيح
        if (empty($playlistContent) || !file_exists($playlistFile)) {
            // إرجاع خطأ بدلاً من anullsrc
            return [$bin, '']; // سيعود خطأ في build_ffmpeg_output
        }
        
        $loop = !empty($in['folder_loop']) ? ' -stream_loop -1' : '';
        $re = ' -re'; // دائماً استخدم -re للمجلدات
        
        // استخدام concat demuxer مع إعدادات محسنة لضمان قراءة الفيديو والصوت
        // -fflags +genpts: إعادة توليد timestamps
        // -vsync 0: عدم تغيير frame rate
        // -avoid_negative_ts make_zero: تجنب timestamps سالبة
        // إضافة -loglevel error لضمان كتابة الأخطاء في stderr
        // استخدام realpath للحصول على مسار مطلق صحيح
        $playlistRealPath = realpath($playlistFile);
        if ($playlistRealPath === false) {
            // إذا فشل realpath، نستخدم المسار الأصلي
            $playlistRealPath = $playlistFile;
        }
        // على Windows، نستخدم backslashes للـ batch file
        // FFmpeg يقبل forward slashes أيضاً، لكن batch file يحتاج backslashes
        $playlistPath = str_replace('/', '\\', $playlistRealPath);
        // تطبيع المسار (إزالة backslashes مزدوجة)
        $playlistPath = str_replace('\\\\', '\\', $playlistPath);
        // لا نستخدم escapeshellarg هنا، سنضيف quotes في batch file
        $args = "-y$loop$re -loglevel error -fflags +genpts -vsync 0 -avoid_negative_ts make_zero -f concat -safe 0 -i " . $playlistPath;
        
        return [$bin, $args];
    }

    // -------- URL INPUT --------
    if ($inputType === 'url') {
        $url = trim((string)($in['input_url'] ?? ''));
        if ($url === '') {
            // fallback بسيط
            return [$bin, '-y  -loglevel error -f lavfi -i anullsrc=channel_layout=stereo:sample_rate=44100'];
        }

        $common = ' -reconnect 1 -reconnect_streamed 1 -reconnect_delay_max 10 -fflags +genpts -use_wallclock_as_timestamps 1';


        if (stripos($url, 'rtsp://') === 0) {
            $rtsp_transport = in_array(($in['rtsp_transport'] ?? ''), ['tcp','udp'], true) ? $in['rtsp_transport'] : 'tcp';
            $args = "-y $common -rtsp_transport $rtsp_transport -stimeout 5000000 -i " . escapeshellarg($url);
            return [$bin, $args];
        }

        if (preg_match('~\.m3u8(\?|$)~i', $url) || stripos($url,'http://')===0 || stripos($url,'https://')===0) {
            // تشغيل HLS/HTTP مع whitelist
            $whitelist = '-protocol_whitelist "file,http,https,tcp,tls,crypto,udp,rtp"';
            $args = "-y $common $whitelist -i " . escapeshellarg($url);
            return [$bin, $args];
        }

        // RTMP أو أي بروتوكول آخر
        $args = "-y $common -i " . escapeshellarg($url);
        return [$bin, $args];
    }

    // -------- SCREEN CAPTURE (Windows gdigrab / dxgi via ddagrab) --------
    if ($inputType === 'screen') {
        if (!is_windows()) {
            return [$bin, ''];
        }
        $channelId = (string)($in['channel_id'] ?? ($in['channel'] ?? ''));
        $screen = normalize_screen_capture($in, $channelId);
        $offsetX = $screen['abs_offset_x'];
        $offsetY = $screen['abs_offset_y'];
        $width   = $screen['width'];
        $height  = $screen['height'];
        $fps     = $screen['fps'];

        $captureMode = sanitize_capture_mode((string)($in['capture_mode'] ?? 'custom'));
        $windowTitle = sanitize_window_title((string)($in['window_title'] ?? ''));
        $backend = sanitize_capture_backend((string)($in['capture_backend'] ?? 'gdigrab'));
        $backendFmt = capture_backend_input_format($backend);

        if ($captureMode === 'window' && $windowTitle === '') {
            log_event($channelId, 'ERROR', 'Missing window title for window capture');
            return [$bin, ''];
        }
        if ($captureMode === 'window' && $backendFmt === 'ddagrab') {
            $backendFmt = 'gdigrab';
            log_event($channelId, 'WARNING', 'DXGI does not support window capture; fallback to gdigrab');
        }

        if ($backendFmt === 'ddagrab') {
            $videoArgs = "-y -f ddagrab -framerate {$fps}";
            if ($captureMode !== 'fullscreen') {
                $videoArgs .= " -offset_x {$offsetX} -offset_y {$offsetY} -video_size {$width}x{$height}";
            }
            $videoArgs .= " -i desktop";
        } else {
            if ($captureMode === 'window') {
                $videoArgs = "-y -f gdigrab -framerate {$fps} -i " . escapeshellarg('title=' . $windowTitle);
            } else {
                $videoArgs = "-y -f gdigrab -framerate {$fps} -offset_x {$offsetX} -offset_y {$offsetY} -video_size {$width}x{$height} -i desktop";
            }
        }

        // Audio must come from explicit devices (virtual cable / mic) to avoid system audio capture
        $audioArgs = '';
        $appEnabled = sanitize_bool($in['app_audio_enabled'] ?? false, false);
        $micEnabled = sanitize_bool($in['mic_enabled'] ?? false, false);
        $appName = (string)($in['app_audio_name'] ?? '');
        $micName = (string)($in['mic_audio_name'] ?? '');
        $appIndex = isset($in['app_audio_index']) ? (int)$in['app_audio_index'] : null;
        $micIndex = isset($in['mic_audio_index']) ? (int)$in['mic_audio_index'] : null;

        if ($appEnabled && $appName !== '') {
            $audioArgs .= build_dshow_audio_input($appName, $appIndex);
        }
        if ($micEnabled && $micName !== '') {
            $audioArgs .= build_dshow_audio_input($micName, $micIndex);
        }

        $args = $videoArgs . $audioArgs;
        return [$bin, $args];
    }

    // -------- DEVICE INPUT --------
    $api = $in['os_api'] ?? 'dshow';

    if ($api === 'dshow') {
        // ضبط إدخال dshow للثبات وتقليل أخطاء MJPEG
        $inFps = (int)($in['in_fps'] ?? 30);
        $inSz  = '';
        if (!empty($in['resolution']) && preg_match('/^\d+x\d+$/', $in['resolution'])) {
            $inSz = ' -video_size ' . $in['resolution'];
        }
        $forcePix = !empty($in['force_yuy2']) ? ' -pixel_format yuyv422' : '';

        // إعدادات محسنة للبث من جهاز
        $pre = '-re -framerate ' . $inFps
            . ' -thread_queue_size 1024 -f dshow'
            . ' -rtbufsize 2147.48M -v info'
            . $inSz . $forcePix;

        $vidPart = 'video="' . ($in['video_name'] ?? '') . '"';
        $audPart = (!empty($in['audio_name'])) ? ':audio="' . $in['audio_name'] . '"' : '';
        $idxV = isset($in['video_index']) ? ' -video_device_number ' . (int)$in['video_index'] : '';
        $idxA = (!empty($in['audio_name']) && isset($in['audio_index'])) ? ' -audio_device_number ' . (int)$in['audio_index'] : '';

        // dshow input لا يحتاج quotes خارجية، لأنه يحتوي على quotes داخلية بالفعل
        $dshowInput = $vidPart . $audPart;
        $args = "-y $pre$idxV$idxA -i $dshowInput";
        return [$bin, $args];
    }

    if ($api === 'avfoundation') {
        $vi = (int)($in['video_index'] ?? 0);
        $ai = (!empty($in['audio_name']) && isset($in['audio_index'])) ? (string)(int)$in['audio_index'] : 'none';
        $args = "-y -f avfoundation -i $vi:$ai";
        return [$bin, $args];
    }

    // Linux (v4l2/alsa)
    $vi = $in['video_name'] ?: '/dev/video0';
    $args = "-y -f v4l2 -i " . escapeshellarg($vi);
    if (!empty($in['audio_name'])) {
        $args .= " -f alsa -i " . escapeshellarg($in['audio_name']);
    }
    return [$bin, $args];
}


function build_video_filter_graph(string $resolution, string $logoPath = '', int $logoInputIndex = 1): array {
    if ($resolution === '') return ['vf' => '', 'graph' => '', 'type' => 'none', 'output_label' => '[vout]'];

    $resFormatted = str_replace(':', 'x', $resolution);
    $resCrop = $resolution;
    $vf = "scale={$resFormatted}:force_original_aspect_ratio=increase,crop={$resCrop}";

    if (!empty($logoPath) && file_exists($logoPath)) {
        $filter = "[0:v]{$vf}[sc];";
        $filter .= "[sc][{$logoInputIndex}:v]overlay=x=main_w-overlay_w-(main_w*0.01):y=main_h*0.01[vout]";
        return ['vf' => $vf, 'graph' => $filter, 'type' => 'complex', 'output_label' => '[vout]'];
    }

    $graph = "[0:v]{$vf}[vout]";
    return ['vf' => $vf, 'graph' => $graph, 'type' => 'simple', 'output_label' => '[vout]'];
}

function build_audio_filter_graph(array $audioSources): array {
    $filters = [];
    $labels = [];
    $count = 0;
    foreach ($audioSources as $src) {
        if (empty($src['enabled']) || !isset($src['index'])) continue;
        $idx = (int)$src['index'];
        $vol = isset($src['volume']) ? (float)$src['volume'] : 1.0;
        $vol = max(0.0, min(2.0, $vol));
        $label = "a{$count}";
        $filters[] = "[{$idx}:a]volume={$vol}[{$label}]";
        $labels[] = "[{$label}]";
        $count++;
    }
    if ($count === 0) {
        return ['filter' => '', 'map' => '', 'enabled' => 0];
    }
    if ($count === 1) {
        return ['filter' => implode(';', $filters), 'map' => $labels[0], 'enabled' => 1];
    }
    $filters[] = implode('', $labels) . "amix=inputs={$count}:normalize=0:dropout_transition=2[aout]";
    return ['filter' => implode(';', $filters), 'map' => '[aout]', 'enabled' => $count];
}



function build_ffmpeg_output(array $out, array $inputParams = []): string {
    $vb   = $out['vbit'] ?? '2500k';
    $ab   = $out['abit'] ?? '128k';
    $fps  = $out['fps']  ?? '30';
    $logoPath = $out['logo_path'] ?? '';
    $resolution = $out['resolution'] ?? '';
    $inputType = $inputParams['input_type'] ?? 'device';
    $preset = $out['preset'] ?? 'veryfast';
    $tune   = $out['tune'] ?? 'zerolatency';
    
    // بناء فلاتر الفيديو/الصوت (يدعم مزج الصوت)
    $logoInputIndex = (int)($inputParams['logo_input_index'] ?? 1);
    $videoFilter = build_video_filter_graph($resolution, $logoPath, $logoInputIndex);
    $audioSources = $inputParams['audio_sources'] ?? [];
    $audioFilter = build_audio_filter_graph(is_array($audioSources) ? $audioSources : []);

    // إذا كان هناك لوجو، نحتاج إدخال إضافي للوجو
    $logoInput = '';
    if (!empty($logoPath) && file_exists($logoPath)) {
        $logoInput = ' -i ' . escapeshellarg($logoPath);
    }

    // إعدادات الترميز المحسنة للبث - مطابقة للأمر المحدد
    // حساب bufsize: 2x من bitrate (5000k لـ 2500k)
    $vbNum = intval(str_replace(['k', 'K', 'm', 'M'], '', $vb));
    $vbUnit = preg_match('/([kmKM])/i', $vb, $m) ? strtolower($m[1]) : 'k';
    $bufsizeNum = intval($vbNum * 2); // 2x من bitrate (مطابق للأمر)
    $bufsize = $bufsizeNum . $vbUnit;
    
    // حساب GOP size بناءً على FPS (g = fps * 2 تقريباً، لكن نستخدم 50 كما في الأمر)
    $gopSize = 50;
    $keyintMin = 50;
    
    $filterArgs = '';
    $mapStreams = '';
    $useComplex = ($audioFilter['enabled'] ?? 0) > 0 || ($videoFilter['type'] ?? '') === 'complex';
    if ($useComplex) {
        $parts = [];
        if (!empty($videoFilter['graph'])) $parts[] = $videoFilter['graph'];
        if (!empty($audioFilter['filter'])) $parts[] = $audioFilter['filter'];
        if (!empty($parts)) {
            $filterArgs = ' -filter_complex "' . implode(';', $parts) . '"';
        }
        $mapVideo = !empty($videoFilter['graph']) ? ($videoFilter['output_label'] ?? '[vout]') : '0:v:0';
        $mapStreams = ' -map ' . $mapVideo;
        if (!empty($audioFilter['map'])) {
            $mapStreams .= ' -map ' . $audioFilter['map'];
        } elseif ($inputType !== 'screen') {
            $mapStreams .= ' -map 0:a?';
        }
    } else {
        if (!empty($videoFilter['vf'])) {
            $filterArgs = ' -vf ' . escapeshellarg($videoFilter['vf']);
        }
        if ($inputType === 'file' || $inputType === 'folder') {
            $mapStreams = ' -map 0';
        } elseif ($inputType === 'screen') {
            $audioPrimary = $inputParams['audio_primary_index'] ?? null;
            if ($audioPrimary !== null) {
                $mapStreams = ' -map 0:v:0 -map ' . (int)$audioPrimary . ':a?';
            } else {
                $mapStreams = ' -map 0:v:0';
            }
        } else {
            $mapStreams = ' -map 0:v? -map 0:a?';
        }
    }
    
    // إعدادات الترميز مطابقة للأمر المحدد:
    // -profile:v main -level 3.1 (بدلاً من baseline)
    // -g 50 -keyint_min 50 (GOP settings)
    // -ac 2 (stereo audio)
    $base = $mapStreams . " -c:v libx264 -preset {$preset} -tune {$tune}" .
            " -profile:v main -level 3.1 -pix_fmt yuv420p" .
            " -b:v {$vb} -maxrate {$vb} -bufsize {$bufsize}" .
            " -g {$gopSize} -keyint_min {$keyintMin}" .
            " -r {$fps}" .
            " -c:a aac -b:a {$ab} -ar 44100 -ac 2";

    if ($out['type'] === 'rtmp') {
        return $logoInput . $filterArgs . $base . " -f flv -flvflags no_duration_filesize " . escapeshellarg($out['target']);
    } elseif ($out['type'] === 'hls') {
        $t = $out['target'];
        $hlsTime = $out['hls_time'] ?? 4;
        $hlsList = $out['hls_list_size'] ?? 6;
        $hlsFlags = $out['hls_flags'] ?? 'delete_segments+independent_segments+program_date_time';
        $hlsSeg = $out['hls_segment_filename'] ?? '';
        $segArg = $hlsSeg !== '' ? ' -hls_segment_filename ' . escapeshellarg($hlsSeg) : '';
        return $logoInput . $filterArgs . $base .
            " -f hls -hls_time {$hlsTime} -hls_list_size {$hlsList} -hls_flags {$hlsFlags}{$segArg} " .
            escapeshellarg($t);
    } else {
        return $logoInput . $filterArgs . $base . ' ' . escapeshellarg($out['target']);
    }
}

function build_ffmpeg_hls_abr_output(array $out, array $inputParams = []): array {
    $profiles = $out['abr_profiles'] ?? [];
    if (!is_array($profiles) || count($profiles) < 1) {
        return ['tail'=>'', 'primary_label'=>'', 'audio_map'=>'0:a?'];
    }

    $preset = $out['preset'] ?? 'veryfast';
    $tune   = $out['tune'] ?? 'zerolatency';
    $logoPath = $out['logo_path'] ?? '';
    $logoInputIndex = (int)($inputParams['logo_input_index'] ?? 1);
    $audioSources = $inputParams['audio_sources'] ?? [];
    $audioFilter = build_audio_filter_graph(is_array($audioSources) ? $audioSources : []);
    $audioMap = !empty($audioFilter['map']) ? $audioFilter['map'] : '0:a?';

    // Build filter_complex for multi-variant scaling
    $filters = [];
    $splitLabels = [];
    $idx = 0;
    foreach ($profiles as $p) {
        $splitLabels[] = "v{$idx}in";
        $idx++;
    }
    $filters[] = "[0:v]split=" . count($splitLabels) . "[" . implode('][', $splitLabels) . "]";

    $variantLabels = [];
    foreach ($profiles as $i => $p) {
        $res = str_replace(':','x', (string)($p['resolution'] ?? '1280:720'));
        $label = "v{$i}out";
        if (!empty($logoPath) && file_exists($logoPath)) {
            $filters[] = "[v{$i}in]scale={$res}:force_original_aspect_ratio=increase,crop=" . ($p['resolution'] ?? '1280:720') . "[v{$i}scaled]";
            $filters[] = "[v{$i}scaled][{$logoInputIndex}:v]overlay=x=main_w-overlay_w-(main_w*0.01):y=main_h*0.01[{$label}]";
        } else {
            $filters[] = "[v{$i}in]scale={$res}:force_original_aspect_ratio=increase,crop=" . ($p['resolution'] ?? '1280:720') . "[{$label}]";
        }
        $variantLabels[] = $label;
    }

    if (!empty($audioFilter['filter'])) {
        $filters[] = $audioFilter['filter'];
    }
    $filterComplex = ' -filter_complex "' . implode(';', $filters) . '"';
    $logoInput = (!empty($logoPath) && file_exists($logoPath)) ? ' -i ' . escapeshellarg($logoPath) : '';

    $maps = '';
    $varStreamMap = [];
    $streamIdx = 0;
    foreach ($profiles as $i => $p) {
        $maps .= " -map [{$variantLabels[$i]}] -map {$audioMap}";
        $varStreamMap[] = "v:{$streamIdx},a:{$streamIdx}";
        $streamIdx++;
    }

    $enc = '';
    foreach ($profiles as $i => $p) {
        $vbit = sanitize_bitrate((string)($p['vbit'] ?? '2500k'), '2500k');
        $abit = sanitize_bitrate((string)($p['abit'] ?? '128k'), '128k');
        $fps  = sanitize_int($p['fps'] ?? 30, 1, 120, 30);
        $vbNum = intval(str_replace(['k', 'K', 'm', 'M'], '', $vbit));
        $vbUnit = preg_match('/([kmKM])/i', $vbit, $m) ? strtolower($m[1]) : 'k';
        $bufsizeNum = intval($vbNum * 2);
        $bufsize = $bufsizeNum . $vbUnit;
        $gopSize = 50;
        $keyintMin = 50;
        $enc .= " -c:v:{$i} libx264 -preset {$preset} -tune {$tune} -profile:v main -level 3.1 -pix_fmt yuv420p" .
                " -b:v:{$i} {$vbit} -maxrate:v:{$i} {$vbit} -bufsize:v:{$i} {$bufsize}" .
                " -g:v:{$i} {$gopSize} -keyint_min:v:{$i} {$keyintMin} -r:v:{$i} {$fps}" .
                " -c:a:{$i} aac -b:a:{$i} {$abit} -ar:a:{$i} 44100 -ac:a:{$i} 2";
    }

    $hlsTime = $out['hls_time'] ?? 4;
    $hlsList = $out['hls_list_size'] ?? 6;
    $hlsFlags = $out['hls_flags'] ?? 'delete_segments+independent_segments+program_date_time';
    $hlsSeg = $out['hls_segment_filename'] ?? '';
    $segArg = $hlsSeg !== '' ? ' -hls_segment_filename ' . escapeshellarg($hlsSeg) : '';
    $masterName = $out['hls_master_name'] ?? 'master.m3u8';
    $target = $out['target'];

    $tail = $logoInput . $filterComplex . $maps . $enc .
        " -f hls -hls_time {$hlsTime} -hls_list_size {$hlsList} -hls_flags {$hlsFlags}" .
        " -var_stream_map \"" . implode(' ', $varStreamMap) . "\" -master_pl_name " . escapeshellarg($masterName) .
        $segArg . ' ' . escapeshellarg($target);

    return [
        'tail' => $tail,
        'primary_label' => '[' . ($variantLabels[0] ?? 'v0out') . ']',
        'audio_map' => $audioMap,
    ];
}

function build_rtmp_from_label(array $out, string $videoLabel, string $audioMap): string {
    $vb   = $out['vbit'] ?? '2500k';
    $ab   = $out['abit'] ?? '128k';
    $fps  = $out['fps']  ?? '30';
    $preset = $out['preset'] ?? 'veryfast';
    $tune   = $out['tune'] ?? 'zerolatency';

    $vbNum = intval(str_replace(['k', 'K', 'm', 'M'], '', $vb));
    $vbUnit = preg_match('/([kmKM])/i', $vb, $m) ? strtolower($m[1]) : 'k';
    $bufsizeNum = intval($vbNum * 2);
    $bufsize = $bufsizeNum . $vbUnit;
    $gopSize = 50;
    $keyintMin = 50;

    $mapStreams = ' -map ' . $videoLabel . ' -map ' . $audioMap;
    $base = $mapStreams . " -c:v libx264 -preset {$preset} -tune {$tune}" .
            " -profile:v main -level 3.1 -pix_fmt yuv420p" .
            " -b:v {$vb} -maxrate {$vb} -bufsize {$bufsize}" .
            " -g {$gopSize} -keyint_min {$keyintMin} -r {$fps}" .
            " -c:a aac -b:a {$ab} -ar 44100 -ac 2";
    return $base . " -f flv -flvflags no_duration_filesize " . escapeshellarg($out['target']);
}

function build_ffmpeg_outputs(array $out, array $inputParams = []): string {
    $mode = $out['mode'] ?? ($out['type'] ?? 'rtmp');
    $mode = sanitize_output_mode((string)$mode, 'rtmp');
    $abrEnabled = !empty($out['abr_enabled']);

    if ($mode === 'rtmp') {
        return build_ffmpeg_output([
            'type' => 'rtmp',
            'target' => $out['target'],
            'resolution' => $out['resolution'] ?? '',
            'fps' => $out['fps'] ?? 30,
            'vbit' => $out['vbit'] ?? '2500k',
            'abit' => $out['abit'] ?? '128k',
            'logo_path' => $out['logo_path'] ?? '',
            'preset' => $out['preset'] ?? 'ultrafast',
            'tune' => $out['tune'] ?? 'zerolatency',
        ], $inputParams);
    }

    if ($mode === 'hls' && $abrEnabled) {
        $abr = build_ffmpeg_hls_abr_output($out, $inputParams);
        return $abr['tail'];
    }

    if ($mode === 'hls') {
        return build_ffmpeg_output([
            'type' => 'hls',
            'target' => $out['hls_target'] ?? $out['target'],
            'resolution' => $out['resolution'] ?? '',
            'fps' => $out['fps'] ?? 30,
            'vbit' => $out['vbit'] ?? '2500k',
            'abit' => $out['abit'] ?? '128k',
            'logo_path' => $out['logo_path'] ?? '',
            'preset' => $out['preset'] ?? 'ultrafast',
            'tune' => $out['tune'] ?? 'zerolatency',
            'hls_time' => $out['hls_time'] ?? 4,
            'hls_list_size' => $out['hls_list_size'] ?? 6,
            'hls_flags' => $out['hls_flags'] ?? 'delete_segments+independent_segments+program_date_time',
            'hls_segment_filename' => $out['hls_segment_filename'] ?? '',
        ], $inputParams);
    }

    if ($mode === 'both' && $abrEnabled) {
        $abr = build_ffmpeg_hls_abr_output($out, $inputParams);
        if ($abr['tail'] === '') return '';
        $rtmp = build_rtmp_from_label($out, $abr['primary_label'], $abr['audio_map']);
        return $abr['tail'] . ' ' . $rtmp;
    }

    if ($mode === 'both') {
        $hls = build_ffmpeg_output([
            'type' => 'hls',
            'target' => $out['hls_target'] ?? $out['target'],
            'resolution' => $out['resolution'] ?? '',
            'fps' => $out['fps'] ?? 30,
            'vbit' => $out['vbit'] ?? '2500k',
            'abit' => $out['abit'] ?? '128k',
            'logo_path' => $out['logo_path'] ?? '',
            'preset' => $out['preset'] ?? 'ultrafast',
            'tune' => $out['tune'] ?? 'zerolatency',
            'hls_time' => $out['hls_time'] ?? 4,
            'hls_list_size' => $out['hls_list_size'] ?? 6,
            'hls_flags' => $out['hls_flags'] ?? 'delete_segments+independent_segments+program_date_time',
            'hls_segment_filename' => $out['hls_segment_filename'] ?? '',
        ], $inputParams);
        $rtmp = build_ffmpeg_output([
            'type' => 'rtmp',
            'target' => $out['target'],
            'resolution' => $out['resolution'] ?? '',
            'fps' => $out['fps'] ?? 30,
            'vbit' => $out['vbit'] ?? '2500k',
            'abit' => $out['abit'] ?? '128k',
            'logo_path' => $out['logo_path'] ?? '',
            'preset' => $out['preset'] ?? 'ultrafast',
            'tune' => $out['tune'] ?? 'zerolatency',
        ], $inputParams);
        return $rtmp . ' ' . $hls;
    }

    return '';
}

function win_find_pid_by_marker(string $marker): int {
    // نكتب سكربت PS مؤقت للبحث في Win32_Process
    $tmp = tempnam(LOG_DIR, 'find_');
    if ($tmp === false) return 0;
    $ps1 = $tmp . '.ps1';
    @rename($tmp, $ps1);

    // نهرب الأحرف المفردة داخل البصمة
    $m = str_replace("'", "''", $marker);

    $ps = implode("\r\n", [
        "\$m = '$m'",
        "\$p = Get-CimInstance Win32_Process | Where-Object { \$_.Name -ieq 'ffmpeg.exe' -and \$_.CommandLine -like \"*\$m*\" }",
        "if (\$p) { Write-Output \$p.ProcessId }"
    ]) . "\r\n";

    @file_put_contents($ps1, $ps);

    $out = [];
    exec('powershell -NoLogo -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($ps1) . ' 2>&1', $out);
    @unlink($ps1);

    foreach ($out as $ln) {
        $ln = trim($ln);
        if (preg_match('/^\d+$/', $ln)) return (int)$ln;
    }
    return 0;
}



// ---------- Start detached FFmpeg, return PID ----------
function start_ffmpeg_detached(array $cfg, string $bin, string $args, string $tail, string $logBase): array {
    ensure_dirs();
    $stdout = LOG_DIR . '/' . $logBase . '.out.log';
    $stderr = LOG_DIR . '/' . $logBase . '.err.log';
    $ffmpegLog = LOG_DIR_FFMPEG . '/' . $logBase . '.ffmpeg.log';
    
    // إنشاء الملفات مسبقاً للتأكد من وجودها
    @touch($stdout);
    @touch($stderr);
    @touch($ffmpegLog);
    @chmod($stdout, 0666);
    @chmod($stderr, 0666);
    @chmod($ffmpegLog, 0666);

    if (is_windows()) {
        // بصمة فريدة
        $marker = 'SMID_' . $logBase . '_' . getmypid() . '_' . time();

        // مهم: اجعل -metadata ضمن "خيارات الإخراج" وليس قبل -i
        $meta = ' -metadata comment=' . $marker;

        // نبني الأمر: [مدخلات] + [خيارات إخراج] (+metadata) + [خروج]
        // $args يحتوي مدخلات مع -i، و $tail يحتوي خيارات الإخراج والهدف
        $fullCmd = $args . $meta . ' ' . $tail;
        
        // كتابة معلومات البدء في ملفات الـ log
        $startInfo = "=== FFmpeg Process Starting ===\n" .
                     "Time: " . date('Y-m-d H:i:s') . "\n" .
                     "Marker: $marker\n" .
                     "Command: " . $bin . ' ' . $fullCmd . "\n" .
                     str_repeat("=", 50) . "\n";
        @file_put_contents($stdout, $startInfo, FILE_APPEND);
        @file_put_contents($stderr, $startInfo, FILE_APPEND);
        @file_put_contents($ffmpegLog, "[ " . date('Y-m-d H:i:s') . " ] [INFO] FFmpeg starting\n", FILE_APPEND);
        log_event($logBase, 'INFO', 'FFmpeg starting');
        log_event($logBase, 'INFO', 'FFmpeg command: ' . $bin . ' ' . $fullCmd);
        
        // على Windows: إنشاء batch file مؤقت لضمان عمل stderr بشكل صحيح
        $batchFile = LOG_DIR . '/run_' . $logBase . '_' . time() . '.bat';
        $batchContent = '@echo off' . "\n";
        $batchContent .= 'chcp 65001 >nul' . "\n";
        
        // بناء الأمر بطريقة صحيحة لـ batch file
        // $fullCmd يحتوي على المسار بدون quotes (من build_ffmpeg_io)
        // نحتاج إضافة quotes حول المسار الذي يحتوي على مسافات
        
        $batchBin = str_replace('"', '""', $bin);
        
        // إضافة quotes حول المسار بعد -i مع escape صحيح للأحرف الخاصة
        // طريقة موثوقة: تقسيم الأمر على "-i " ثم استخراج المسار
        
        $batchCmd = $fullCmd;
        
        // البحث عن -i في الأمر وإضافة quotes حول المسار
        // نستخدم regex بسيط للعثور على -i متبوعاً بالمسار حتى خيار جديد
        $batchCmd = preg_replace_callback(
            '/(-i\s+)(.+?)(\s+-[a-z]|$)/i',
            function($matches) {
                $path = trim($matches[2]);
                
                // التحقق من أن هذا ليس dshow input (يحتوي على video=" أو audio=")
                // dshow input لا يحتاج quotes خارجية لأنه يحتوي على quotes داخلية
                if (preg_match('/^video=["\']/', $path)) {
                    // هذا dshow input، نتركه كما هو بدون quotes خارجية
                    return $matches[1] . $path . (isset($matches[3]) ? $matches[3] : '');
                }
                
                // التحقق من أن هذا URL (يبدأ بـ http:// أو https:// أو rtsp://)
                // URLs قد تأتي مع quotes أو بدونها من escapeshellarg
                // URLs يجب أن تبقى مع forward slashes
                $pathForCheck = trim($path, '"\'');
                $isUrl = preg_match('/^(https?|rtsp|rtmp|udp|tcp):\/\//i', $pathForCheck);
                
                if ($isUrl) {
                    // URL - نتركه كما هو (يجب أن يبقى مع forward slashes)
                    // URLs تأتي مع quotes من escapeshellarg، نتركها كما هي
                    return $matches[1] . $path . (isset($matches[3]) ? $matches[3] : '');
                }
                
                // تطبيع المسار: تحويل forward slashes إلى backslashes على Windows
                // فقط للمسارات المحلية (ليست URLs)
                if (is_windows()) {
                    $path = str_replace('/', '\\', $path);
                    // إزالة backslashes مزدوجة
                    $path = preg_replace('/\\\\+/', '\\', $path);
                }
                // escape quotes الموجودة في المسار (مضاعفة quotes للـ batch file)
                $protectedPath = str_replace('"', '""', $path);
                // إرجاع -i متبوعاً بالمسار المحمي بـ quotes
                return $matches[1] . '"' . $protectedPath . '"' . (isset($matches[3]) ? $matches[3] : '');
            },
            $fullCmd,
            1 // استبدال مرة واحدة فقط
        );
        
        // إذا فشل regex، نستخدم طريقة بديلة
        if ($batchCmd === $fullCmd) {
            // طريقة بديلة: تقسيم الأمر يدوياً
            $iPos = stripos($fullCmd, '-i ');
            if ($iPos !== false) {
                $pathStart = $iPos + 3;
                $remaining = substr($fullCmd, $pathStart);
                
                // البحث عن أول مسافة متبوعة بـ - وحرف (خيار جديد)
                if (preg_match('/^(.+?)(\s+-[a-z]|$)/i', $remaining, $pathMatch)) {
                    $path = trim($pathMatch[1]);
                    if (!empty($path)) {
                        // التحقق من أن هذا ليس dshow input (يحتوي على video=" أو audio=")
                        if (preg_match('/^video=["\']/', $path)) {
                            // هذا dshow input، نتركه كما هو بدون quotes خارجية
                            // لا نحتاج تعديل
                        } else {
                            // التحقق من أن هذا URL (يبدأ بـ http:// أو https:// أو rtsp://)
                            // URLs قد تأتي مع quotes أو بدونها من escapeshellarg
                            // URLs يجب أن تبقى مع forward slashes
                            $pathForCheck = trim($path, '"\'');
                            $isUrl = preg_match('/^(https?|rtsp|rtmp|udp|tcp):\/\//i', $pathForCheck);
                            
                            if ($isUrl) {
                                // URL - نتركه كما هو (قد يكون مع quotes من escapeshellarg)
                                // لا نحتاج تعديل
                            } else {
                                // تطبيع المسار: تحويل forward slashes إلى backslashes على Windows
                                // فقط للمسارات المحلية (ليست URLs)
                                if (is_windows()) {
                                    $path = str_replace('/', '\\', $path);
                                    // إزالة backslashes مزدوجة
                                    $path = preg_replace('/\\\\+/', '\\', $path);
                                }
                                $protectedPath = str_replace('"', '""', $path);
                                $batchCmd = substr_replace($fullCmd, '"' . $protectedPath . '"', $pathStart, strlen($pathMatch[1]));
                            }
                        }
                    }
                }
            }
        }
        
        // حماية $batchCmd لـ batch file
        // 1. حماية % - نضاعف كل % (لكن بعد إضافة quotes)
        $batchCmd = str_replace('%', '%%', $batchCmd);
        // إصلاح quotes المزدوجة ("" داخل quotes يجب أن يبقى "")
        // quotes المحمية تصبح """" يجب أن نصلحها إلى ""
        $batchCmd = preg_replace('/""("+)/', '""$1', $batchCmd); // إصلاح quotes المزدوجة
        
        // 2. حماية special characters (لكن بعد حماية المسار والـ %)
        // نحتاج حماية & | < > فقط خارج quotes
        // نستخدم طريقة بسيطة: حماية كل الحروف خارج quotes
        $parts = preg_split('/(".*?")/', $batchCmd, -1, PREG_SPLIT_DELIM_CAPTURE);
        $batchCmd = '';
        foreach ($parts as $part) {
            if (strpos($part, '"') === 0 && substr($part, -1) === '"') {
                // داخل quotes، لا نحتاج حماية
                $batchCmd .= $part;
            } else {
                // خارج quotes، نحتاج حماية
                $batchCmd .= str_replace(['&', '|', '<', '>'], ['^&', '^|', '^<', '^>'], $part);
            }
        }
        
        // استخدام call مع quotes حول الأمر كله لضمان التنفيذ الصحيح
        $batchContent .= 'call "' . $batchBin . '" ' . $batchCmd;
        $batchContent .= ' >> "' . str_replace('"', '""', $stdout) . '" 2>> "' . str_replace('"', '""', $stderr) . '"' . "\n";
        @file_put_contents($batchFile, $batchContent);
        
        // تنفيذ batch file في الخلفية
        $winCmd = 'start /B "" ' . escapeshellarg($batchFile);
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w']
        ];
        $proc = @proc_open($winCmd, $descriptors, $pipes, null, null, [
            'bypass_shell' => false,
            'suppress_errors' => false,
        ]);
        
        $pid = 0;
        if (is_resource($proc)) {
            if (isset($pipes[0]) && is_resource($pipes[0])) @fclose($pipes[0]);
            if (isset($pipes[1]) && is_resource($pipes[1])) @fclose($pipes[1]);
            if (isset($pipes[2]) && is_resource($pipes[2])) @fclose($pipes[2]);
            @proc_close($proc);
        }
        
        // البحث عن PID باستخدام marker
        usleep(500000); // 0.5s
        $pid = win_find_pid_by_marker($marker);
        
        // حذف batch file بعد بدء العملية
        @unlink($batchFile);
        
        // كتابة PID في ملف stderr
        if ($pid > 0) {
            @file_put_contents($stderr, "PID: $pid\nProcess started successfully\n", FILE_APPEND);
            log_event($logBase, 'INFO', "FFmpeg PID started: {$pid}");
        } else {
            @file_put_contents($stderr, "Warning: PID not found, process may have failed to start\n", FILE_APPEND);
            log_event($logBase, 'ERROR', "FFmpeg PID not found after start");
        }

        return [$pid, 'MARKER='.$marker];
    }

    // Linux/macOS
    // إضافة -loglevel verbose لضمان كتابة الأخطاء
    $cmd = "nohup " . escapeshellcmd($bin) . " $args $tail > " . escapeshellarg($stdout) . " 2> " . escapeshellarg($stderr) . " & echo $!";
    $out = [];
    exec($cmd, $out);
    $pid = isset($out[0]) ? (int)$out[0] : 0;
    
    // كتابة رسالة تأكيد في ملف stderr
    @file_put_contents($stderr, "=== FFmpeg Process Started ===\nPID: $pid\nCommand: $cmd\n" . str_repeat("=", 50) . "\n", FILE_APPEND);
    
    return [$pid, implode("\n", $out)];
}




// ---------- Nginx control ----------
function start_nginx(array $cfg): array {
    $bin = nginx_bin($cfg);
    if ($bin === '') return [false, 'لم يتم ضبط مسار nginx'];

    $prefix = $cfg['nginx_prefix'];
    $conf   = $cfg['nginx_conf'];

    $cmd = escapeshellcmd($bin);
    if ($prefix !== '') $cmd .= ' -p ' . escapeshellarg($prefix);
    if ($conf   !== '') $cmd .= ' -c ' . escapeshellarg($conf);

    // Nginx daemonizes نفسه عادة، شغّله في الخلفية مع timeout
    if (is_windows()) {
        // على Windows: شغّل في الخلفية بدون انتظار
        // استخدام start /B لتشغيل في الخلفية
        $winCmd = 'start /B "" ' . escapeshellarg($bin);
        if ($prefix !== '') $winCmd .= ' -p ' . escapeshellarg($prefix);
        if ($conf   !== '') $winCmd .= ' -c ' . escapeshellarg($conf);
        $winCmd .= ' >NUL 2>&1';
        
        // تنفيذ الأمر بدون انتظار
        $descriptorspec = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w']
        ];
        $process = @popen($winCmd, 'r');
        if (is_resource($process)) {
            @pclose($process);
        } else {
            // Fallback: استخدام exec مع start
            @exec($winCmd);
        }
        
        // انتظر قليلاً ثم تحقق من أن nginx يعمل
        usleep(800000); // 0.8 ثانية
        
        // تحقق من أن nginx يعمل
        $checkCmd = 'tasklist /FI "IMAGENAME eq nginx.exe" 2>NUL';
        $checkOut = [];
        @exec($checkCmd, $checkOut, $rc);
        $isRunning = false;
        foreach ($checkOut as $line) {
            if (stripos($line, 'nginx.exe') !== false && stripos($line, 'PID') === false) {
                $isRunning = true;
                break;
            }
        }
        
        return [$isRunning, $isRunning ? 'تم تشغيل Nginx بنجاح' : 'تم إرسال أمر التشغيل (قد يستغرق Nginx بضع ثوان للبدء)'];
    } else {
        // Linux/macOS: شغّل في الخلفية مع timeout
        $cmd = 'timeout 5 ' . $cmd . ' 2>&1 &';
        $out = [];
        @exec($cmd, $out);
        
        // انتظر قليلاً
        usleep(500000); // 0.5 ثانية
        
        // تحقق من أن nginx يعمل
        $checkCmd = 'pgrep -f nginx 2>/dev/null';
        $checkOut = [];
        @exec($checkCmd, $checkOut);
        $isRunning = count($checkOut) > 0;
        
        return [$isRunning, $isRunning ? 'تم تشغيل Nginx بنجاح' : 'تم إرسال أمر التشغيل (تحقق من حالة Nginx يدوياً)'];
    }
}

function stop_nginx(array $cfg): array {
    $bin = nginx_bin($cfg);
    if ($bin === '') return [false, 'لم يتم ضبط مسار nginx'];

    $cmd = escapeshellcmd($bin);
    if ($cfg['nginx_prefix'] !== '') $cmd .= ' -p ' . escapeshellarg($cfg['nginx_prefix']);
    if ($cfg['nginx_conf']   !== '') $cmd .= ' -c ' . escapeshellarg($cfg['nginx_conf']);
    $cmd .= ' -s stop';

    $out = run_collect($cmd);
    return [true, implode("\n", $out)];
}

// ---------- HTTP Actions (AJAX/API) ----------
ensure_dirs();
$cfg = load_cfg();

if (isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');

    if ($_GET['api'] === 'devices') {
        [$v,$a,$api] = list_devices($cfg);
        echo json_encode(['ok'=>true,'os_api'=>$api,'video'=>$v,'audio'=>$a], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($_GET['api'] === 'active_window_title') {
        if (!is_windows()) {
            echo json_encode(['ok'=>false,'msg'=>'Windows only'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $title = win_get_active_window_title();
        echo json_encode(['ok'=>true,'title'=>$title], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($_GET['api'] === 'window_list') {
        if (!is_windows()) {
            echo json_encode(['ok'=>false,'windows'=>[],'msg'=>'Windows only'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        $bridgeFile = LOG_DIR . '/windows.json';
        $isBridgeActive = file_exists($bridgeFile) && (time() - filemtime($bridgeFile) < 10);

        if ($isBridgeActive) {
            $data = json_decode(file_get_contents($bridgeFile), true);
            echo json_encode(['ok'=>true, 'windows'=>$data['windows'], 'source'=>'bridge', 'active'=>true], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // إذا لم يكن الجسر نشطاً، نحاول الطريقة المباشرة (قد تكون ناقصة بسبب عزل الجلسة)
        $windows = win_list_visible_window_titles();
        echo json_encode(['ok'=>true,'windows'=>$windows, 'source'=>'direct', 'active'=>false], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($_GET['api'] === 'setup_bridge' && $_SERVER['REQUEST_METHOD']==='POST') {
        ensure_dirs();
        $psPath = __DIR__ . '/bridge.ps1';
        $vbsPath = __DIR__ . '/bridge.vbs';
        
        // استخدام Forward Slashes لتجنب مشاكل الـ Escape في ويندوز
        $logJson = str_replace('\\', '/', LOG_DIR . '/windows.json');

        $psCode = <<<PS
\$path = "$logJson"
Write-Host "Starting Bridge to: \$path"
while(\$true) {
    try {
        \$wins = Get-Process | Where-Object { \$_.MainWindowTitle } | Select-Object -ExpandProperty MainWindowTitle | Sort-Object -Unique
        \$data = @{ ok = \$true; windows = \$wins; ts = [DateTimeOffset]::Now.ToUnixTimeSeconds() }
        \$json = \$data | ConvertTo-Json -Compress
        [System.IO.File]::WriteAllText(\$path, \$json, [System.Text.Encoding]::UTF8)
    } catch {
        Write-Warning "Failed to update windows: \$(\$_.Exception.Message)"
    }
    Start-Sleep -Seconds 2
}
PS;
        file_put_contents($psPath, $psCode);

        // Vbs لتشغيل الـ PowerShell مخفي
        $vbsCode = 'CreateObject("Wscript.Shell").Run "powershell.exe -NoLogo -NoProfile -ExecutionPolicy Bypass -File ""' . str_replace('/', '\\', $psPath) . '""", 0, False';
        file_put_contents($vbsPath, $vbsCode);

        // Bat للتشغيل السهل
        $batPath = __DIR__ . '/START_AUTO_DETECTOR.bat';
        $batCode = "@echo off\r\n" .
                   "echo Setting up Desktop Bridge...\r\n" .
                   "taskkill /F /IM powershell.exe /FI \"WINDOWTITLE eq bridge.ps1\" >nul 2>&1\r\n" .
                   "start \"\" \"$vbsPath\"\r\n" .
                   "echo.\r\n" .
                   "echo [SUCCESS] The detector is now running in the background.\r\n" .
                   "echo You can close this window.\r\n" .
                   "pause";
        file_put_contents($batPath, $batCode);

        echo json_encode(['ok'=>true, 'bat'=>$batPath, 'json'=>$logJson]);
        exit;
    }

    if ($_GET['api'] === 'obs_status') {
        $stream = obs_is_running('stream');
        $preview = obs_is_running('preview');
        echo json_encode([
            'ok' => true,
            'stream' => $stream,
            'preview' => $preview,
            'status' => $preview ? 'PREVIEWING' : ($stream ? 'RUNNING' : 'STOPPED')
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($_GET['api'] === 'obs_start' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);

        if (obs_is_running('stream') || obs_is_running('preview')) {
            echo json_encode(['ok'=>false,'msg'=>'Stream or preview already running'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $captureMode = sanitize_capture_mode((string)($data['capture_mode'] ?? 'window'));
        $windowTitle = sanitize_window_title((string)($data['window_title'] ?? ''));
        $offsetX = sanitize_int($data['offset_x'] ?? 0, 0, 100000, 0);
        $offsetY = sanitize_int($data['offset_y'] ?? 0, 0, 100000, 0);
        $width = sanitize_int($data['width'] ?? 1280, 1, 100000, 1280);
        $height = sanitize_int($data['height'] ?? 720, 1, 100000, 720);
        $resolution = sanitize_resolution((string)($data['resolution'] ?? '1280:720'), '1280:720');
        $fps = sanitize_int($data['fps'] ?? 30, 1, 120, 30);
        $vbit = sanitize_bitrate((string)($data['vbit'] ?? '2500k'), '2500k');
        $abit = sanitize_bitrate((string)($data['abit'] ?? '128k'), '128k');
        $outMode = sanitize_output_mode($data['out_mode'] ?? 'rtmp');
        $target = trim((string)($data['target'] ?? ''));
        $hls_time = sanitize_int($data['hls_time'] ?? 4, 1, 20, 4);
        $hls_list = sanitize_int($data['hls_list_size'] ?? 6, 2, 60, 6);

        if ($captureMode === 'window') {
            if ($windowTitle === '') {
                echo json_encode(['ok'=>false,'msg'=>'Missing window title'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $allowed = win_list_visible_window_titles();
            if (!empty($allowed) && !in_array($windowTitle, $allowed, true)) {
                echo json_encode(['ok'=>false,'msg'=>'Selected window is not visible'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        if ($outMode === 'rtmp' && !preg_match('/^rtmp:\/\//i', $target)) {
            echo json_encode(['ok'=>false,'msg'=>'RTMP target required'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($outMode === 'hls' && $target === '') {
            echo json_encode(['ok'=>false,'msg'=>'HLS target required'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (!audio_device_exists($cfg, OBS_AUDIO_DEVICE)) {
            echo json_encode(['ok'=>false,'msg'=>'Voicemeeter AUX Output device not found'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $builder = new FFmpegCommandBuilder(ffmpeg_bin($cfg));
        $cmd = $builder->buildStreamCommand([
            'capture_mode' => $captureMode === 'custom' ? 'region' : $captureMode,
            'window_title' => $windowTitle,
            'offset_x' => $offsetX,
            'offset_y' => $offsetY,
            'width' => $width,
            'height' => $height,
            'fps' => $fps,
            'resolution' => $resolution,
            'vbit' => $vbit,
            'abit' => $abit,
            'preset' => 'veryfast',
            'tune' => 'zerolatency',
            'output_mode' => $outMode,
            'target' => $target,
            'hls_time' => $hls_time,
            'hls_list_size' => $hls_list,
            'audio_device' => OBS_AUDIO_DEVICE,
        ]);

        [$pid, $msg] = obs_start_process($cmd, 'stream');
        echo json_encode(['ok'=>$pid > 0, 'pid'=>$pid, 'msg'=>$msg], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($_GET['api'] === 'obs_stop' && $_SERVER['REQUEST_METHOD']==='POST') {
        [$ok, $msg] = obs_stop_process('stream');
        echo json_encode(['ok'=>$ok, 'msg'=>$msg], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($_GET['api'] === 'obs_preview_start' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);

        if (obs_is_running('stream') || obs_is_running('preview')) {
            echo json_encode(['ok'=>false,'msg'=>'Stream or preview already running'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $captureMode = sanitize_capture_mode((string)($data['capture_mode'] ?? 'window'));
        $windowTitle = sanitize_window_title((string)($data['window_title'] ?? ''));
        $offsetX = sanitize_int($data['offset_x'] ?? 0, 0, 100000, 0);
        $offsetY = sanitize_int($data['offset_y'] ?? 0, 0, 100000, 0);
        $width = sanitize_int($data['width'] ?? 1280, 1, 100000, 1280);
        $height = sanitize_int($data['height'] ?? 720, 1, 100000, 720);
        $resolution = sanitize_resolution((string)($data['resolution'] ?? '1280:720'), '1280:720');
        $fps = sanitize_int($data['fps'] ?? 30, 1, 120, 30);

        if ($captureMode === 'window') {
            if ($windowTitle === '') {
                echo json_encode(['ok'=>false,'msg'=>'Missing window title'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $allowed = win_list_visible_window_titles();
            if (!empty($allowed) && !in_array($windowTitle, $allowed, true)) {
                echo json_encode(['ok'=>false,'msg'=>'Selected window is not visible'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        if (!audio_device_exists($cfg, OBS_AUDIO_DEVICE)) {
            echo json_encode(['ok'=>false,'msg'=>'Voicemeeter AUX Output device not found'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $builder = new FFmpegCommandBuilder(ffmpeg_bin($cfg));
        $cmd = $builder->buildPreviewCommand([
            'capture_mode' => $captureMode === 'custom' ? 'region' : $captureMode,
            'window_title' => $windowTitle,
            'offset_x' => $offsetX,
            'offset_y' => $offsetY,
            'width' => $width,
            'height' => $height,
            'fps' => $fps,
            'resolution' => $resolution,
            'audio_device' => OBS_AUDIO_DEVICE,
        ]);

        [$pid, $msg] = obs_start_process($cmd, 'preview');
        echo json_encode(['ok'=>$pid > 0, 'pid'=>$pid, 'msg'=>$msg], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($_GET['api'] === 'obs_preview_stop' && $_SERVER['REQUEST_METHOD']==='POST') {
        [$ok, $msg] = obs_stop_process('preview');
        echo json_encode(['ok'=>$ok, 'msg'=>$msg], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($_GET['api'] === 'save_paths' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);

        $cfg['ffmpeg_path']  = trim($data['ffmpeg_path'] ?? $cfg['ffmpeg_path']);
        $cfg['nginx_bin']    = trim($data['nginx_bin']   ?? $cfg['nginx_bin']);
        $cfg['nginx_prefix'] = trim($data['nginx_prefix']?? $cfg['nginx_prefix']);
        $cfg['nginx_conf']   = trim($data['nginx_conf']  ?? $cfg['nginx_conf']);
        $cfg['auto_restart_enabled'] = isset($data['auto_restart_enabled']) ? (bool)$data['auto_restart_enabled'] : true;
        $cfg['restart_delay_seconds'] = sanitize_int($data['restart_delay_seconds'] ?? $cfg['restart_delay_seconds'], 1, 60, (int)($cfg['restart_delay_seconds'] ?? 5));
        $cfg['max_restart_attempts'] = sanitize_int($data['max_restart_attempts'] ?? $cfg['max_restart_attempts'], 1, 20, (int)($cfg['max_restart_attempts'] ?? 5));
        $cfg['health_stale_seconds'] = sanitize_int($data['health_stale_seconds'] ?? $cfg['health_stale_seconds'], 5, 120, (int)($cfg['health_stale_seconds'] ?? 15));
        $cfg['hls_time'] = sanitize_int($data['hls_time'] ?? $cfg['hls_time'], 1, 20, (int)($cfg['hls_time'] ?? 4));
        $cfg['hls_list_size'] = sanitize_int($data['hls_list_size'] ?? $cfg['hls_list_size'], 2, 60, (int)($cfg['hls_list_size'] ?? 6));
        $cfg['hls_base_dir'] = trim($data['hls_base_dir'] ?? $cfg['hls_base_dir']);
        save_cfg($cfg);
        echo json_encode(['ok'=>true]); exit;
    }

    if ($_GET['api'] === 'save_monitors' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);
        $monitors = $data['monitors'] ?? [];
        if (is_string($monitors)) {
            $monitors = json_decode($monitors, true) ?: [];
        }
        $clean = [];
        if (is_array($monitors)) {
            foreach ($monitors as $m) {
                if (!is_array($m)) continue;
                $clean[] = [
                    'id' => preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($m['id'] ?? 'm1')),
                    'name' => trim((string)($m['name'] ?? 'Monitor')),
                    'x' => sanitize_int($m['x'] ?? 0, -100000, 100000, 0),
                    'y' => sanitize_int($m['y'] ?? 0, -100000, 100000, 0),
                    'width' => sanitize_int($m['width'] ?? 1920, 64, 100000, 1920),
                    'height' => sanitize_int($m['height'] ?? 1080, 64, 100000, 1080),
                ];
            }
        }
        $cfg['monitors'] = $clean;
        save_cfg($cfg);
        echo json_encode(['ok'=>true, 'monitors'=>$clean], JSON_UNESCAPED_UNICODE); exit;
    }

    if ($_GET['api'] === 'list_presets' && $_SERVER['REQUEST_METHOD']==='GET') {
        $id = $_GET['channel'] ?? '';
        if ($id === '') { echo json_encode(['ok'=>false,'msg'=>'Missing channel']); exit; }
        $presets = load_presets($id);
        echo json_encode(['ok'=>true,'presets'=>$presets], JSON_UNESCAPED_UNICODE); exit;
    }

    if ($_GET['api'] === 'save_preset' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);
        $id = sanitize_channel_id($data['channel'] ?? '');
        $name = sanitize_preset_name($data['name'] ?? '');
        if ($id === '' || $name === '') { echo json_encode(['ok'=>false,'msg'=>'Missing channel or name']); exit; }
        $overwrite = sanitize_bool($data['overwrite'] ?? false, false);
        $presets = load_presets($id);
        if (isset($presets[$name]) && !$overwrite) {
            echo json_encode(['ok'=>false,'msg'=>'Preset exists']); exit;
        }
        $norm = normalize_screen_capture($data, $id);
        $presets[$name] = [
            'capture_mode' => $norm['capture_mode'],
            'monitor' => $data['monitor'] ?? 'm1',
            'monitor_x' => $norm['monitor_x'],
            'monitor_y' => $norm['monitor_y'],
            'monitor_width' => $norm['monitor_width'],
            'monitor_height' => $norm['monitor_height'],
            'offset_x' => $norm['offset_x'],
            'offset_y' => $norm['offset_y'],
            'width' => $norm['width'],
            'height' => $norm['height'],
            'vbit' => sanitize_bitrate((string)($data['vbit'] ?? $data['bitrate'] ?? '2500k'), '2500k'),
            'fps' => $norm['fps'],
            'audio_name' => trim((string)($data['audio_name'] ?? $data['audio_device'] ?? '')),
        ];
        save_presets($id, $presets);
        echo json_encode(['ok'=>true,'presets'=>$presets], JSON_UNESCAPED_UNICODE); exit;
    }

    if ($_GET['api'] === 'delete_preset' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);
        $id = sanitize_channel_id($data['channel'] ?? '');
        $name = sanitize_preset_name($data['name'] ?? '');
        if ($id === '' || $name === '') { echo json_encode(['ok'=>false,'msg'=>'Missing channel or name']); exit; }
        $presets = load_presets($id);
        if (isset($presets[$name])) {
            unset($presets[$name]);
            save_presets($id, $presets);
        }
        echo json_encode(['ok'=>true,'presets'=>$presets], JSON_UNESCAPED_UNICODE); exit;
    }

    if ($_GET['api'] === 'save_region' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);
        $id = sanitize_channel_id($data['channel'] ?? $data['id'] ?? '');
        if ($id === '') { echo json_encode(['ok'=>false,'msg'=>'Missing channel']); exit; }
        $monitorId = $data['monitor'] ?? 'm1';
        $norm = normalize_screen_capture($data, $id);
        $captureMode = $norm['capture_mode'];
        $offsetX = $norm['offset_x'];
        $offsetY = $norm['offset_y'];
        $width = $norm['width'];
        $height = $norm['height'];

        $cfg['channels'][$id] = $cfg['channels'][$id] ?? ['title'=>$id];
        $cfg['channels'][$id]['capture_mode'] = $captureMode;
        $cfg['channels'][$id]['monitor'] = $monitorId;
        $cfg['channels'][$id]['monitor_x'] = $norm['monitor_x'];
        $cfg['channels'][$id]['monitor_y'] = $norm['monitor_y'];
        $cfg['channels'][$id]['monitor_width'] = $norm['monitor_width'];
        $cfg['channels'][$id]['monitor_height'] = $norm['monitor_height'];
        $cfg['channels'][$id]['offset_x'] = $offsetX;
        $cfg['channels'][$id]['offset_y'] = $offsetY;
        $cfg['channels'][$id]['width'] = $width;
        $cfg['channels'][$id]['height'] = $height;
        if (isset($data['vbit'])) $cfg['channels'][$id]['vbit'] = sanitize_bitrate((string)$data['vbit'], '2500k');
        if (isset($data['fps'])) $cfg['channels'][$id]['fps'] = sanitize_int($data['fps'], 1, 120, 30);
        $cfg['channels'][$id]['last_region_ts'] = time();
        save_cfg($cfg);
        log_event($id, 'INFO', 'Capture region saved');
        echo json_encode(['ok'=>true,'channel'=>$cfg['channels'][$id]], JSON_UNESCAPED_UNICODE); exit;
    }

    if ($_GET['api'] === 'preview_frame' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);
        $id = sanitize_channel_id($data['channel'] ?? $data['id'] ?? '');
        if ($id === '') { echo json_encode(['ok'=>false,'msg'=>'Missing channel']); exit; }
        $ch = $cfg['channels'][$id] ?? [];
        $merged = array_merge($ch, $data);
        $norm = normalize_screen_capture([
            'capture_mode' => $merged['capture_mode'] ?? 'custom',
            'monitor_x' => $merged['monitor_x'] ?? 0,
            'monitor_y' => $merged['monitor_y'] ?? 0,
            'monitor_width' => $merged['monitor_width'] ?? 1920,
            'monitor_height' => $merged['monitor_height'] ?? 1080,
            'offset_x' => $merged['offset_x'] ?? 0,
            'offset_y' => $merged['offset_y'] ?? 0,
            'width' => $merged['width'] ?? 1280,
            'height' => $merged['height'] ?? 720,
            'fps' => $merged['fps'] ?? 30,
        ], $id);
        $offsetX = $norm['abs_offset_x'];
        $offsetY = $norm['abs_offset_y'];
        $width = $norm['width'];
        $height = $norm['height'];
        $captureMode = $norm['capture_mode'];
        $windowTitle = sanitize_window_title((string)($merged['window_title'] ?? ''));
        $backend = sanitize_capture_backend((string)($merged['capture_backend'] ?? 'gdigrab'));
        $backendFmt = capture_backend_input_format($backend);

        if (!is_windows()) {
            echo json_encode(['ok'=>false,'msg'=>'Preview supported on Windows only'], JSON_UNESCAPED_UNICODE); exit;
        }
        $bin = ffmpeg_bin($cfg);
        cleanup_previews($id);
        $fileName = $id . '_' . date('Ymd_His') . '.jpg';
        $filePath = LOG_DIR_PREVIEW . '/' . $fileName;
        if ($captureMode === 'window' && $windowTitle === '') {
            echo json_encode(['ok'=>false,'msg'=>'Missing window title for preview'], JSON_UNESCAPED_UNICODE); exit;
        }
        if ($captureMode === 'window' && $backendFmt === 'ddagrab') {
            $backendFmt = 'gdigrab';
        }
        if ($backendFmt === 'ddagrab') {
            $cmd = escapeshellcmd($bin) .
                ' -y -f ddagrab -framerate 1 -offset_x ' . (int)$offsetX .
                ' -offset_y ' . (int)$offsetY .
                ' -video_size ' . (int)$width . 'x' . (int)$height .
                ' -i desktop -frames:v 1 -q:v 2 ' . escapeshellarg($filePath);
        } elseif ($captureMode === 'window') {
            $cmd = escapeshellcmd($bin) .
                ' -y -f gdigrab -framerate 1 -i ' . escapeshellarg('title=' . $windowTitle) .
                ' -frames:v 1 -q:v 2 ' . escapeshellarg($filePath);
        } else {
            $cmd = escapeshellcmd($bin) .
                ' -y -f gdigrab -framerate 1 -offset_x ' . (int)$offsetX .
                ' -offset_y ' . (int)$offsetY .
                ' -video_size ' . (int)$width . 'x' . (int)$height .
                ' -i desktop -frames:v 1 -q:v 2 ' . escapeshellarg($filePath);
        }
        log_event($id, 'INFO', 'Preview frame command: ' . $cmd);
        $out = run_collect($cmd);
        if (!file_exists($filePath)) {
            echo json_encode(['ok'=>false,'msg'=>'Preview failed','out'=>$out], JSON_UNESCAPED_UNICODE); exit;
        }
        $url = 'logs/preview/' . $fileName;
        echo json_encode(['ok'=>true,'url'=>$url,'path'=>$filePath], JSON_UNESCAPED_UNICODE); exit;
    }

    if ($_GET['api'] === 'audio_meter' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);
        $device = trim((string)($data['audio_device'] ?? ''));
        if ($device === '') { echo json_encode(['ok'=>false,'msg'=>'Missing audio_device']); exit; }
        $res = measure_audio_level(ffmpeg_bin($cfg), $device);
        echo json_encode($res, JSON_UNESCAPED_UNICODE); exit;
    }

    if ($_GET['api'] === 'update_audio_device' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);
        $id = sanitize_channel_id($data['channel'] ?? $data['id'] ?? '');
        $device = trim((string)($data['audio_device'] ?? ''));
        if ($id === '') { echo json_encode(['ok'=>false,'msg'=>'Missing channel']); exit; }
        $busyBy = is_audio_device_busy($cfg, $device, $id);
        if ($busyBy !== '') {
            log_event($id, 'ERROR', "Audio device conflict: {$device} used by {$busyBy}");
            echo json_encode(['ok'=>false,'msg'=>'جهاز الصوت مستخدم من قناة أخرى: '.$busyBy], JSON_UNESCAPED_UNICODE); exit;
        }
        $cfg['channels'][$id] = $cfg['channels'][$id] ?? ['title'=>$id];
        $inputType = $cfg['channels'][$id]['input_type'] ?? 'device';
        if ($inputType === 'screen') {
            $cfg['channels'][$id]['app_audio_name'] = $device;
            $cfg['channels'][$id]['app_audio_enabled'] = ($device !== '');
            $cfg['channels'][$id]['audio_name'] = $device;
        } else {
            $cfg['channels'][$id]['audio_name'] = $device;
        }
        save_cfg($cfg);
        log_event($id, 'INFO', "Audio device updated: {$device}");
        echo json_encode(['ok'=>true]); exit;
    }

    if ($_GET['api'] === 'audio_test_start' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);
        $id = sanitize_channel_id($data['channel'] ?? $data['id'] ?? '');
        $device = trim((string)($data['audio_device'] ?? ''));
        if ($id === '' || $device === '') { echo json_encode(['ok'=>false,'msg'=>'Missing channel or device']); exit; }
        if (!is_windows()) { echo json_encode(['ok'=>false,'msg'=>'Audio test supported on Windows only']); exit; }
        $title = 'SM_AUDIO_TEST_' . $id . '_' . time();
        $cmd = 'ffplay -hide_banner -loglevel warning -autoexit -t 8 -alwaysontop -window_title ' .
            escapeshellarg($title) . ' -f dshow -thread_queue_size 1024 -i ' . escapeshellarg('audio=' . $device);
        $batchFile = LOG_DIR_AUDIO . '/audio_test_' . $id . '_' . time() . '.bat';
        @file_put_contents($batchFile, "@echo off\r\n" . $cmd . "\r\n");
        exec('start /B "" ' . escapeshellarg($batchFile));
        usleep(400000);
        $pid = win_find_pid_by_window_title($title);
        if ($pid > 0) {
            @file_put_contents(audio_test_pid_file($id), json_encode([
                'pid' => $pid,
                'title' => $title,
                'device' => $device,
                'ts' => time()
            ], JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
        }
        log_event($id, 'INFO', "Audio test started: {$device}");
        echo json_encode(['ok'=>true,'pid'=>$pid], JSON_UNESCAPED_UNICODE); exit;
    }

    if ($_GET['api'] === 'audio_test_stop' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);
        $id = sanitize_channel_id($data['channel'] ?? $data['id'] ?? '');
        if ($id === '') { echo json_encode(['ok'=>false,'msg'=>'Missing channel']); exit; }
        $meta = json_decode(@file_get_contents(audio_test_pid_file($id)), true) ?: [];
        $pid = (int)($meta['pid'] ?? 0);
        if ($pid > 0) {
            kill_pid($pid);
            @unlink(audio_test_pid_file($id));
            log_event($id, 'INFO', 'Audio test stopped');
            echo json_encode(['ok'=>true]); exit;
        }
        echo json_encode(['ok'=>false,'msg'=>'No running test']); exit;
    }

    if ($_GET['api'] === 'preview_stream_start' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);
        $id = sanitize_channel_id($data['channel'] ?? $data['id'] ?? '');
        if ($id === '') { echo json_encode(['ok'=>false,'msg'=>'Missing channel']); exit; }
        if (!is_windows()) { echo json_encode(['ok'=>false,'msg'=>'Preview supported on Windows only']); exit; }
        $ch = $cfg['channels'][$id] ?? [];
        $target = trim((string)($data['target'] ?? ($ch['target'] ?? '')));
        if ($target !== '' && preg_match('/^rtmp:\/\//i', $target)) {
            $title = 'SM_PREVIEW_RTMP_' . $id . '_' . time();
            $cmd = 'ffplay -hide_banner -loglevel warning -fflags nobuffer -flags low_delay -framedrop -alwaysontop -window_title ' .
                escapeshellarg($title) . ' -i ' . escapeshellarg($target);
            $batchFile = LOG_DIR_PREVIEW . '/preview_rtmp_' . $id . '_' . time() . '.bat';
            @file_put_contents($batchFile, "@echo off\r\n" . $cmd . "\r\n");
            exec('start /B "" ' . escapeshellarg($batchFile));
            usleep(400000);
            $pid = win_find_pid_by_window_title($title);
            if ($pid > 0) {
                @file_put_contents(preview_pid_file($id), json_encode([
                    'pid' => $pid,
                    'title' => $title,
                    'ts' => time()
                ], JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
            }
            log_event($id, 'INFO', 'Preview stream (RTMP) started: ' . $target);
            echo json_encode(['ok'=>true,'pid'=>$pid], JSON_UNESCAPED_UNICODE); exit;
        }
        [$bin, $io] = build_ffmpeg_io($cfg, [
            'channel_id'     => $id,
            'input_type'     => $data['input_type'] ?? ($ch['input_type'] ?? 'screen'),
            'input_url'      => $data['input_url'] ?? ($ch['input_url'] ?? ''),
            'rtsp_transport' => $data['rtsp_transport'] ?? ($ch['rtsp_transport'] ?? 'tcp'),
            'input_file'     => $data['input_file'] ?? ($ch['input_file'] ?? ''),
            'file_loop'      => $data['file_loop'] ?? ($ch['file_loop'] ?? false),
            'file_re'        => $data['file_re'] ?? ($ch['file_re'] ?? true),
            'input_folder'   => $data['input_folder'] ?? ($ch['input_folder'] ?? ''),
            'folder_pattern' => $data['folder_pattern'] ?? ($ch['folder_pattern'] ?? '*.mp4,*.mkv,*.avi,*.mov,*.flv'),
            'folder_loop'    => $data['folder_loop'] ?? ($ch['folder_loop'] ?? true),
            'folder_shuffle' => $data['folder_shuffle'] ?? ($ch['folder_shuffle'] ?? false),
            'os_api'         => $data['os_api'] ?? ($ch['os_api'] ?? 'dshow'),
            'video_name'     => $data['video_name'] ?? ($ch['video_name'] ?? ''),
            'video_index'    => (int)($data['video_index'] ?? ($ch['video_index'] ?? 0)),
            'audio_name'     => $data['audio_name'] ?? ($ch['audio_name'] ?? ''),
            'audio_index'    => (int)($data['audio_index'] ?? ($ch['audio_index'] ?? 0)),
            'capture_mode'   => $data['capture_mode'] ?? ($ch['capture_mode'] ?? 'custom'),
            'monitor'        => $data['monitor'] ?? ($ch['monitor'] ?? 'monitor1'),
            'monitor_x'      => $data['monitor_x'] ?? ($ch['monitor_x'] ?? 0),
            'monitor_y'      => $data['monitor_y'] ?? ($ch['monitor_y'] ?? 0),
            'monitor_width'  => $data['monitor_width'] ?? ($ch['monitor_width'] ?? 1920),
            'monitor_height' => $data['monitor_height'] ?? ($ch['monitor_height'] ?? 1080),
            'offset_x'       => $data['offset_x'] ?? ($ch['offset_x'] ?? 0),
            'offset_y'       => $data['offset_y'] ?? ($ch['offset_y'] ?? 0),
            'width'          => $data['width'] ?? ($ch['width'] ?? 1280),
            'height'         => $data['height'] ?? ($ch['height'] ?? 720),
            'in_fps'         => (int)($data['fps'] ?? ($ch['fps'] ?? 30)),
        ]);
        $title = 'SM_PREVIEW_' . $id . '_' . time();
        $previewFps = (int)($data['preview_fps'] ?? 20);
        $cmd = $io .
            ' -c:v libx264 -preset ultrafast -tune zerolatency -r ' . $previewFps .
            ' -c:a aac -ar 44100 -ac 2 -b:a 128k -f mpegts - | ' .
            'ffplay -hide_banner -loglevel warning -fflags nobuffer -alwaysontop -window_title ' .
            escapeshellarg($title) . ' -i -';
        log_event($id, 'INFO', 'Preview stream command: ' . $cmd);
        $batchFile = LOG_DIR_PREVIEW . '/preview_' . $id . '_' . time() . '.bat';
        @file_put_contents($batchFile, "@echo off\r\n" . $cmd . "\r\n");
        exec('start /B "" ' . escapeshellarg($batchFile));
        usleep(400000);
        $pid = win_find_pid_by_window_title($title);
        if ($pid > 0) {
            @file_put_contents(preview_pid_file($id), json_encode([
                'pid' => $pid,
                'title' => $title,
                'ts' => time()
            ], JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
        }
        log_event($id, 'INFO', 'Preview stream started');
        echo json_encode(['ok'=>true,'pid'=>$pid], JSON_UNESCAPED_UNICODE); exit;
    }

    if ($_GET['api'] === 'preview_stream_stop' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);
        $id = sanitize_channel_id($data['channel'] ?? $data['id'] ?? '');
        if ($id === '') { echo json_encode(['ok'=>false,'msg'=>'Missing channel']); exit; }
        $meta = json_decode(@file_get_contents(preview_pid_file($id)), true) ?: [];
        $pid = (int)($meta['pid'] ?? 0);
        if ($pid > 0) {
            kill_pid($pid);
            @unlink(preview_pid_file($id));
            log_event($id, 'INFO', 'Preview stream stopped');
            echo json_encode(['ok'=>true]); exit;
        }
        echo json_encode(['ok'=>false,'msg'=>'No running preview']); exit;
    }

    
    // API لإعادة تشغيل جميع القنوات المتوقفة
    if ($_GET['api'] === 'auto_restart_all' && $_SERVER['REQUEST_METHOD']==='POST') {
        $restarted = 0;
        foreach ($cfg['channels'] as $id => $ch) {
            $pid = (int)($ch['pid'] ?? 0);
            if ($pid <= 0 && is_windows() && !empty($ch['marker'])) {
                $pid = win_find_pid_by_marker($ch['marker']);
            }
            $alive = $pid > 0 ? is_pid_running($pid) : false;
            
            if (!$alive && !empty($ch['target'])) {
                $app_audio_enabled = !empty($ch['app_audio_enabled']);
                $mic_enabled = !empty($ch['mic_enabled']);
                $app_audio_name = $ch['app_audio_name'] ?? '';
                $mic_audio_name = $ch['mic_audio_name'] ?? ($ch['audio_name'] ?? '');
                $app_audio_index = (int)($ch['app_audio_index'] ?? 0);
                $mic_audio_index = (int)($ch['mic_audio_index'] ?? ($ch['audio_index'] ?? 0));
                $app_audio_volume = sanitize_volume_percent($ch['app_audio_volume'] ?? 100, 100);
                $mic_audio_volume = sanitize_volume_percent($ch['mic_audio_volume'] ?? 100, 100);
                $capture_backend = sanitize_capture_backend((string)($ch['capture_backend'] ?? 'gdigrab'));
                $window_title = sanitize_window_title((string)($ch['window_title'] ?? ''));

                $audioSources = [];
                $audioPrimaryIndex = null;
                $logoInputIndex = 1;
                if (($ch['input_type'] ?? 'device') === 'screen') {
                    $audioInputCount = 0;
                    if ($app_audio_enabled && $app_audio_name !== '') {
                        $audioInputCount++;
                        $audioSources['app'] = [
                            'enabled' => true,
                            'index' => $audioInputCount,
                            'volume' => volume_percent_to_float($app_audio_volume),
                        ];
                        $audioPrimaryIndex = $audioInputCount;
                    }
                    if ($mic_enabled && $mic_audio_name !== '') {
                        $audioInputCount++;
                        $audioSources['mic'] = [
                            'enabled' => true,
                            'index' => $audioInputCount,
                            'volume' => volume_percent_to_float($mic_audio_volume),
                        ];
                        if ($audioPrimaryIndex === null) $audioPrimaryIndex = $audioInputCount;
                    }
                    $logoInputIndex = 1 + $audioInputCount;
                }

                [$bin, $io] = build_ffmpeg_io($cfg, [
                    'channel_id'     => $id, // إضافة معرف القناة للبحث عن ملف JSON
                    'input_type'     => $ch['input_type']     ?? 'device',
                    'input_url'      => $ch['input_url']      ?? '',
                    'rtsp_transport' => $ch['rtsp_transport'] ?? 'tcp',
                    'input_file'     => $ch['input_file']     ?? '',
                    'file_loop'      => $ch['file_loop']      ?? false,
                    'file_re'        => $ch['file_re']        ?? true,
                    'input_folder'   => $ch['input_folder']   ?? '',
                    'folder_pattern' => $ch['folder_pattern'] ?? '*.mp4,*.mkv,*.avi,*.mov,*.flv',
                    'folder_loop'    => $ch['folder_loop']    ?? true,
                    'folder_shuffle' => $ch['folder_shuffle'] ?? false,
                    'os_api'         => $ch['os_api']         ?? 'dshow',
                    'video_name'     => $ch['video_name']     ?? '',
                    'video_index'    => (int)($ch['video_index'] ?? 0),
                    'audio_name'     => $ch['audio_name']     ?? '',
                    'audio_index'    => (int)($ch['audio_index'] ?? 0),
                    'app_audio_enabled' => $app_audio_enabled,
                    'app_audio_name' => $app_audio_name,
                    'app_audio_index' => $app_audio_index,
                    'mic_enabled' => $mic_enabled,
                    'mic_audio_name' => $mic_audio_name,
                    'mic_audio_index' => $mic_audio_index,
                    'resolution'     => $ch['resolution']     ?? '',
                    'capture_mode'   => $ch['capture_mode']   ?? 'custom',
                    'capture_backend'=> $capture_backend,
                    'window_title'   => $window_title,
                    'monitor'        => $ch['monitor']        ?? 'monitor1',
                    'monitor_x'      => $ch['monitor_x']      ?? 0,
                    'monitor_y'      => $ch['monitor_y']      ?? 0,
                    'monitor_width'  => $ch['monitor_width']  ?? 1920,
                    'monitor_height' => $ch['monitor_height'] ?? 1080,
                    'offset_x'       => $ch['offset_x']       ?? 0,
                    'offset_y'       => $ch['offset_y']       ?? 0,
                    'width'          => $ch['width']          ?? 1280,
                    'height'         => $ch['height']         ?? 720,
                    'in_fps'         => (int)($ch['fps'] ?? 30),
                ]);

                $tail = build_ffmpeg_outputs([
                    'mode'       => $ch['out_mode']   ?? 'rtmp',
                    'type'       => $ch['out_type']   ?? 'rtmp',
                    'target'     => $ch['target']     ?? 'output.mp4',
                    'hls_target' => $ch['hls_target'] ?? '',
                    'resolution' => $ch['resolution'] ?? '',
                    'fps'        => $ch['fps']        ?? 30,
                    'vbit'       => $ch['vbit']       ?? '2500k',
                    'abit'       => $ch['abit']       ?? '128k',
                    'logo_path'  => $ch['logo_path']  ?? '',
                    'preset'     => $ch['preset']     ?? 'ultrafast',
                    'tune'       => $ch['tune']       ?? 'zerolatency',
                    'hls_time'   => $ch['hls_time']   ?? 4,
                    'hls_list_size' => $ch['hls_list_size'] ?? 6,
                    'hls_flags'  => $ch['hls_flags']  ?? 'delete_segments+independent_segments+program_date_time',
                    'hls_segment_filename' => $ch['hls_segment_filename'] ?? '',
                    'hls_master_name' => $ch['hls_master_name'] ?? 'master.m3u8',
                    'abr_enabled' => $ch['abr_enabled'] ?? false,
                    'abr_profiles' => $ch['abr_profiles'] ?? [],
                ], [
                    'input_type' => $ch['input_type'] ?? 'device',
                    'audio_sources' => $audioSources,
                    'audio_primary_index' => $audioPrimaryIndex,
                    'logo_input_index' => $logoInputIndex,
                ]);

                [$newPid, $msg] = start_ffmpeg_detached($cfg, $bin, $io, $tail, $id);
                $marker = '';
                if (preg_match('/MARKER=([^\r\n]+)/', (string)$msg, $m)) {
                    $marker = trim($m[1]);
                }
                
                if ($newPid > 0) {
                    $cfg['channels'][$id]['pid'] = $newPid;
                    if ($marker !== '') $cfg['channels'][$id]['marker'] = $marker;
                    $restarted++;
                    
                    write_pid_file($id, [
                        'id'     => $id,
                        'title'  => $ch['title'] ?? $id,
                        'pid'    => (int)$newPid,
                        'marker' => $marker,
                        'ts'     => time(),
                    ]);
                }
            }
        }
        save_cfg($cfg);
        echo json_encode(['ok'=>true, 'restarted'=>$restarted], JSON_UNESCAPED_UNICODE); exit;
    }

    if ($_GET['api'] === 'test_ffmpeg') {
        $bin = ffmpeg_bin($cfg);
        $out = run_collect(escapeshellcmd($bin) . ' -version');
        $ok = (isset($out[0]) && stripos($out[0], 'ffmpeg') !== false) || implode("\n", $out) !== '';
        echo json_encode(['ok'=>$ok,'out'=>$out], JSON_UNESCAPED_UNICODE); exit;
    }
    
    // API لحفظ نوع البث فقط (input_type) في paths.json
    if ($_GET['api'] === 'save_input_type' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        ensure_dirs();
        $inputType = trim($_POST['input_type'] ?? 'file'); // 'file' أو 'folder'
        
        if (empty($inputType) || !in_array($inputType, ['file', 'folder', 'device', 'url', 'screen'])) {
            echo json_encode(['ok' => false, 'msg' => 'نوع البث غير صحيح'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // استخدام ملف JSON واحد بدون معرف القناة
        $jsonFile = LOG_DIR . '/paths.json';
        
        // قراءة الملف الحالي إن وجد
        $jsonData = [];
        if (file_exists($jsonFile) && is_readable($jsonFile)) {
            $existingContent = @file_get_contents($jsonFile);
            if ($existingContent !== false) {
                $jsonData = @json_decode($existingContent, true) ?: [];
            }
        }
        
        // تحديث نوع البث فقط
        $jsonData['input_type'] = $inputType;
        if (isset($jsonData['full_path'])) {
            // الاحتفاظ بالمسار الموجود إذا كان موجوداً
        } else {
            // إذا لم يكن هناك مسار، نضع placeholder
            $jsonData['full_path'] = '';
        }
        $jsonData['saved_at'] = date('Y-m-d H:i:s');
        $jsonData['timestamp'] = time();
        
        $jsonContent = json_encode($jsonData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $result = @file_put_contents($jsonFile, $jsonContent);
        
        if ($result === false) {
            $error = error_get_last();
            $errorMsg = 'فشل حفظ ملف JSON';
            if ($error !== null) {
                $errorMsg .= ': ' . $error['message'];
            }
            echo json_encode(['ok' => false, 'msg' => $errorMsg], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        echo json_encode(['ok' => true, 'input_type' => $inputType], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // API لحفظ المسار الكامل في ملف JSON
    if ($_GET['api'] === 'save_path_json' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        ensure_dirs();
        $inputType = trim($_POST['input_type'] ?? 'file'); // 'file' أو 'folder'
        $fullPath = trim($_POST['full_path'] ?? '');
        
        if (empty($fullPath)) {
            echo json_encode(['ok' => false, 'msg' => 'المسار فارغ'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // تنظيف المسار وتطبيعه
        $fullPath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $fullPath);
        
        // محاولة الحصول على المسار الحقيقي
        $realPath = realpath($fullPath);
        
        // إذا لم يتم العثور على المسار، نستخدم المسار الأصلي (قد يكون سيتم إنشاؤه لاحقاً)
        $finalPath = ($realPath !== false) ? $realPath : $fullPath;
        
        // التحقق من نوع الإدخال (فقط إذا كان الملف/المجلد موجوداً)
        if ($realPath !== false) {
            if ($inputType === 'file' && !is_file($realPath)) {
                echo json_encode(['ok' => false, 'msg' => 'المسار المحدد ليس ملفاً: ' . $realPath], JSON_UNESCAPED_UNICODE);
                exit;
            }
            
            if ($inputType === 'folder' && !is_dir($realPath)) {
                echo json_encode(['ok' => false, 'msg' => 'المسار المحدد ليس مجلداً: ' . $realPath], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        
        // استخدام ملف JSON واحد بدون معرف القناة
        $jsonFile = LOG_DIR . '/paths.json';
        
        // قراءة الملف الحالي إن وجد للحفاظ على input_type إذا كان موجوداً
        $jsonData = [];
        if (file_exists($jsonFile) && is_readable($jsonFile)) {
            $existingContent = @file_get_contents($jsonFile);
            if ($existingContent !== false) {
                $jsonData = @json_decode($existingContent, true) ?: [];
            }
        }
        
        // حفظ نوع البث والمسار (بدون معرف القناة)
        // إذا كان input_type موجود في الملف، نستخدمه، وإلا نستخدم الممرر
        $jsonData['input_type'] = $jsonData['input_type'] ?? $inputType;
        $jsonData['full_path'] = $finalPath;
        $jsonData['saved_at'] = date('Y-m-d H:i:s');
        $jsonData['timestamp'] = time();
        
        $jsonContent = json_encode($jsonData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $result = @file_put_contents($jsonFile, $jsonContent);
        
        if ($result === false) {
            $error = error_get_last();
            $errorMsg = 'فشل حفظ ملف JSON';
            if ($error !== null) {
                $errorMsg .= ': ' . $error['message'];
            }
            $errorMsg .= ' - المسار: ' . $jsonFile;
            $errorMsg .= ' - مجلد logs موجود: ' . (is_dir(LOG_DIR) ? 'نعم' : 'لا');
            $errorMsg .= ' - قابل للكتابة: ' . (is_writable(LOG_DIR) ? 'نعم' : 'لا');
            echo json_encode(['ok' => false, 'msg' => $errorMsg], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        echo json_encode([
            'ok' => true, 
            'path' => $finalPath, 
            'json_file' => $jsonFile,
            'exists' => ($realPath !== false)
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // API لقراءة المسار من ملف JSON
    if ($_GET['api'] === 'get_path_json' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        // قراءة من ملف paths.json (بدون معرف القناة)
        $jsonFile = LOG_DIR . '/paths.json';
        if (!file_exists($jsonFile) || !is_readable($jsonFile)) {
            echo json_encode(['ok' => false, 'msg' => 'ملف paths.json غير موجود'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        $jsonContent = @file_get_contents($jsonFile);
        if ($jsonContent === false) {
            echo json_encode(['ok' => false, 'msg' => 'فشل قراءة ملف JSON'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        $jsonData = @json_decode($jsonContent, true);
        if ($jsonData === null || !is_array($jsonData)) {
            echo json_encode(['ok' => false, 'msg' => 'بيانات JSON غير صحيحة'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        if (!isset($jsonData['full_path'])) {
            echo json_encode(['ok' => false, 'msg' => 'بيانات المسار غير صحيحة'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // التحقق من أن المسار لا يزال موجوداً
        $realPath = realpath($jsonData['full_path']);
        if ($realPath === false || !file_exists($realPath)) {
            echo json_encode(['ok' => false, 'msg' => 'المسار المحفوظ غير موجود: ' . $jsonData['full_path']], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        echo json_encode([
            'ok' => true,
            'path' => $realPath,
            'input_type' => $jsonData['input_type'] ?? 'file',
            'saved_at' => $jsonData['saved_at'] ?? ''
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // API لاستخراج المسار الكامل من webkitRelativePath أو handle_name
    if ($_GET['api'] === 'get_full_path' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $webkitPath = trim($_POST['webkit_path'] ?? '');
        $fileName = trim($_POST['file_name'] ?? '');
        $handleName = trim($_POST['handle_name'] ?? '');
        
        if (empty($webkitPath) && empty($fileName) && empty($handleName)) {
            echo json_encode(['ok' => false, 'msg' => 'لم يتم إرسال المسار'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // استخدام handle_name إذا كان متاحاً
        if (!empty($handleName) && (strpos($handleName, '\\') !== false || strpos($handleName, '/') !== false)) {
            $realPath = realpath($handleName);
            if ($realPath !== false && file_exists($realPath) && is_readable($realPath)) {
                echo json_encode(['ok' => true, 'path' => $realPath], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        
        // إذا كان webkitRelativePath موجوداً، نحاول استخراج المسار الكامل
        if (!empty($webkitPath)) {
            // webkitRelativePath يعطي مسار نسبي مثل "videos/file.mp4"
            // نحتاج إلى تحويله إلى مسار مطلق
            $parts = explode('/', $webkitPath);
            $fileName = $parts[count($parts) - 1]; // اسم الملف
            $relativePath = implode(DIRECTORY_SEPARATOR, array_slice($parts, 0, -1)); // مسار المجلد النسبي
            
            // البحث في مجلدات محتملة
            $searchDirs = [
                getcwd(),
                dirname(__FILE__),
                $_SERVER['DOCUMENT_ROOT'] ?? '',
            ];
            
            // على Windows: إضافة مجلدات شائعة
            if (is_windows()) {
                $userProfile = $_SERVER['USERPROFILE'] ?? $_ENV['USERPROFILE'] ?? '';
                if (!empty($userProfile)) {
                    $searchDirs[] = $userProfile . '\\Videos';
                    $userProfile . '\\Documents';
                    $searchDirs[] = $userProfile . '\\Downloads';
                }
                foreach (['C:', 'D:', 'E:', 'F:'] as $drive) {
                    if (is_dir($drive)) {
                        $searchDirs[] = $drive . '\\Videos';
                        $searchDirs[] = $drive . '\\Movies';
                        // إضافة مجلدات شائعة أخرى
                        $searchDirs[] = $drive . '\\5ip-5D'; // المجلد المحدد من المستخدم
                        $searchDirs[] = $drive . '\\Media';
                        $searchDirs[] = $drive . '\\Films';
                    }
                }
            }
            
            // البحث عن الملف
            foreach ($searchDirs as $dir) {
                if (empty($dir) || !is_dir($dir)) continue;
                
                // محاولة 1: البحث مباشرة في المجلد
                $testPath = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $fileName;
                if (file_exists($testPath) && is_readable($testPath)) {
                    $realPath = realpath($testPath);
                    if ($realPath !== false) {
                        echo json_encode(['ok' => true, 'path' => $realPath], JSON_UNESCAPED_UNICODE);
                        exit;
                    }
                }
                
                // محاولة 2: البحث في المجلد النسبي (مثل "snow white")
                if (!empty($relativePath)) {
                    // البحث في المجلد النسبي داخل كل مجلد بحث
                    $testPath = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $relativePath . DIRECTORY_SEPARATOR . $fileName;
                    if (file_exists($testPath) && is_readable($testPath)) {
                        $realPath = realpath($testPath);
                        if ($realPath !== false) {
                            echo json_encode(['ok' => true, 'path' => $realPath], JSON_UNESCAPED_UNICODE);
                            exit;
                        }
                    }
                    
                    // محاولة 3: البحث بشكل متكرر في جميع المجلدات الفرعية
                    // البحث عن المجلد النسبي في جميع المجلدات الفرعية
                    try {
                        $iterator = new RecursiveIteratorIterator(
                            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
                            RecursiveIteratorIterator::SELF_FIRST
                        );
                        
                        foreach ($iterator as $item) {
                            if ($item->isDir()) {
                                $dirName = basename($item->getPathname());
                                // إذا كان اسم المجلد يطابق المجلد النسبي (مع أو بدون مسافات)
                                $normalizedDirName = strtolower(str_replace(' ', '', $dirName));
                                $normalizedRelativePath = strtolower(str_replace(' ', '', $relativePath));
                                
                                if (strcasecmp($dirName, $relativePath) === 0 || 
                                    $normalizedDirName === $normalizedRelativePath) {
                                    $testPath = $item->getPathname() . DIRECTORY_SEPARATOR . $fileName;
                                    if (file_exists($testPath) && is_readable($testPath)) {
                                        $realPath = realpath($testPath);
                                        if ($realPath !== false) {
                                            echo json_encode(['ok' => true, 'path' => $realPath], JSON_UNESCAPED_UNICODE);
                                            exit;
                                        }
                                    }
                                }
                            }
                        }
                    } catch (Exception $e) {
                        // تجاهل الأخطاء في البحث المتكرر
                    }
                }
            }
        }
        
        // إذا كان fileName فقط، نبحث في المجلدات الشائعة
        if (!empty($fileName) && empty($webkitPath) && empty($handleName)) {
            $searchDirs = [];
            if (is_windows()) {
                $userProfile = $_SERVER['USERPROFILE'] ?? $_ENV['USERPROFILE'] ?? '';
                if (!empty($userProfile)) {
                    $searchDirs[] = $userProfile . '\\Videos';
                    $searchDirs[] = $userProfile . '\\Documents';
                    $searchDirs[] = $userProfile . '\\Downloads';
                }
                foreach (['C:', 'D:', 'E:', 'F:'] as $drive) {
                    if (is_dir($drive)) {
                        $searchDirs[] = $drive . '\\Videos';
                        $searchDirs[] = $drive . '\\Movies';
                    }
                }
            }
            
            foreach ($searchDirs as $dir) {
                if (empty($dir) || !is_dir($dir)) continue;
                $testPath = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $fileName;
                if (file_exists($testPath) && is_readable($testPath)) {
                    $realPath = realpath($testPath);
                    if ($realPath !== false) {
                        echo json_encode(['ok' => true, 'path' => $realPath], JSON_UNESCAPED_UNICODE);
                        exit;
                    }
                }
            }
        }
        
        // إذا لم نجد المسار، نعيد خطأ
        echo json_encode(['ok' => false, 'msg' => 'لم يتم العثور على المسار الكامل'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // API لاستعراض الملفات والمجلدات
    if ($_GET['api'] === 'browse_files' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $path = $_GET['path'] ?? '';
        $type = $_GET['type'] ?? 'file'; // 'file' أو 'folder'
        
        // التحقق من الأمان: منع الوصول إلى مجلدات النظام
        $forbidden = ['C:\\Windows', 'C:\\System32', '/etc', '/sys', '/proc'];
        $isForbidden = false;
        foreach ($forbidden as $forbiddenPath) {
            if (stripos($path, $forbiddenPath) === 0) {
                $isForbidden = true;
                break;
            }
        }
        
        if ($isForbidden || empty($path)) {
            // إذا كان المسار فارغاً أو محظوراً، نعيد المجلدات الجذرية
            $roots = [];
            if (is_windows()) {
                foreach (range('A', 'Z') as $drive) {
                    $drivePath = $drive . ':';
                    if (is_dir($drivePath)) {
                        $roots[] = [
                            'name' => $drivePath,
                            'path' => $drivePath,
                            'type' => 'folder'
                        ];
                    }
                }
            } else {
                $roots[] = ['name' => '/', 'path' => '/', 'type' => 'folder'];
                $roots[] = ['name' => '~', 'path' => $_SERVER['HOME'] ?? '/home', 'type' => 'folder'];
            }
            echo json_encode(['ok' => true, 'items' => $roots, 'path' => '']);
            exit;
        }
        
        $realPath = realpath($path);
        if ($realPath === false || !is_dir($realPath)) {
            echo json_encode(['ok' => false, 'msg' => 'المسار غير صحيح'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        $items = [];
        $dir = @opendir($realPath);
        if ($dir) {
            while (($entry = readdir($dir)) !== false) {
                if ($entry === '.' || $entry === '..') continue;
                
                $fullPath = $realPath . DIRECTORY_SEPARATOR . $entry;
                $isDir = is_dir($fullPath);
                
                // إذا كان type='file'، نعرض الملفات فقط
                // إذا كان type='folder'، نعرض المجلدات فقط
                if (($type === 'file' && !$isDir) || ($type === 'folder' && $isDir)) {
                    // للملفات: التحقق من الامتداد
                    if ($type === 'file') {
                        $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                        $videoExts = ['mp4', 'mkv', 'avi', 'mov', 'flv', 'webm', 'm4v', 'wmv'];
                        if (!in_array($ext, $videoExts)) continue;
                    }
                    
                    $items[] = [
                        'name' => $entry,
                        'path' => $fullPath,
                        'type' => $isDir ? 'folder' : 'file',
                        'size' => $isDir ? null : filesize($fullPath)
                    ];
                }
            }
            closedir($dir);
        }
        
        // ترتيب: المجلدات أولاً، ثم الملفات
        usort($items, function($a, $b) {
            if ($a['type'] !== $b['type']) {
                return $a['type'] === 'folder' ? -1 : 1;
            }
            return strcasecmp($a['name'], $b['name']);
        });
        
        echo json_encode(['ok' => true, 'items' => $items, 'path' => $realPath], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // API للحصول على مجلد الرفع
    if ($_GET['api'] === 'get_upload_folder' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $uploadFolder = get_upload_folder();
        if ($uploadFolder === null || $uploadFolder === '') {
            echo json_encode(['ok' => false, 'msg' => 'مجلد الرفع غير محدد في لوحة التحكم'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        // التأكد من وجود المجلد وإنشاؤه إذا لم يكن موجوداً
        if (!is_dir($uploadFolder)) {
            if (!@mkdir($uploadFolder, 0775, true)) {
                echo json_encode(['ok' => false, 'msg' => 'فشل إنشاء مجلد الرفع: ' . $uploadFolder], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        if (!is_writable($uploadFolder)) {
            echo json_encode(['ok' => false, 'msg' => 'مجلد الرفع غير قابل للكتابة: ' . $uploadFolder], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(['ok' => true, 'folder' => $uploadFolder], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // API لرفع ملف واحد
    if ($_GET['api'] === 'upload_file' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $uploadFolder = get_upload_folder();
        if ($uploadFolder === null || $uploadFolder === '') {
            echo json_encode(['ok' => false, 'msg' => 'مجلد الرفع غير محدد في لوحة التحكم'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // التأكد من وجود المجلد
        if (!is_dir($uploadFolder)) {
            if (!@mkdir($uploadFolder, 0775, true)) {
                echo json_encode(['ok' => false, 'msg' => 'فشل إنشاء مجلد الرفع'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $errorMsg = 'فشل رفع الملف';
            if (isset($_FILES['file']['error'])) {
                switch ($_FILES['file']['error']) {
                    case UPLOAD_ERR_INI_SIZE:
                    case UPLOAD_ERR_FORM_SIZE:
                        $errorMsg = 'حجم الملف كبير جداً';
                        break;
                    case UPLOAD_ERR_PARTIAL:
                        $errorMsg = 'تم رفع جزء من الملف فقط';
                        break;
                    case UPLOAD_ERR_NO_FILE:
                        $errorMsg = 'لم يتم رفع أي ملف';
                        break;
                }
            }
            echo json_encode(['ok' => false, 'msg' => $errorMsg], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        $uploadedFile = $_FILES['file'];
        $fileName = basename($uploadedFile['name']);
        // تنظيف اسم الملف من الأحرف غير الصالحة
        $fileName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $fileName);
        
        // تطبيع المسار (استخدام backslash على Windows)
        $uploadFolder = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $uploadFolder), DIRECTORY_SEPARATOR);
        $targetPath = $uploadFolder . DIRECTORY_SEPARATOR . $fileName;
        
        // إذا كان الملف موجوداً، نضيف رقم تسلسلي
        $counter = 1;
        $originalFileName = pathinfo($fileName, PATHINFO_FILENAME);
        $extension = pathinfo($fileName, PATHINFO_EXTENSION);
        while (file_exists($targetPath)) {
            $fileName = $originalFileName . '_' . $counter . '.' . $extension;
            $targetPath = $uploadFolder . DIRECTORY_SEPARATOR . $fileName;
            $counter++;
        }
        
        // التحقق من وجود الملف المؤقت
        if (!file_exists($uploadedFile['tmp_name']) || !is_readable($uploadedFile['tmp_name'])) {
            echo json_encode(['ok' => false, 'msg' => 'الملف المؤقت غير موجود أو غير قابل للقراءة'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // التأكد من وجود المجلد الهدف وأنه قابل للكتابة
        if (!is_dir($uploadFolder)) {
            if (!@mkdir($uploadFolder, 0775, true)) {
                $error = @error_get_last();
                $errorMsg = 'فشل إنشاء مجلد الرفع: ' . $uploadFolder;
                if ($error && isset($error['message'])) {
                    $errorMsg .= ' - ' . $error['message'];
                }
                echo json_encode(['ok' => false, 'msg' => $errorMsg], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        
        // التحقق من أن المجلد قابل للكتابة
        if (!is_writable($uploadFolder)) {
            // محاولة تغيير الصلاحيات على Windows
            if (is_windows()) {
                @chmod($uploadFolder, 0775);
            }
            if (!is_writable($uploadFolder)) {
                echo json_encode(['ok' => false, 'msg' => 'المجلد غير قابل للكتابة. يرجى التحقق من صلاحيات المجلد: ' . $uploadFolder], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        
        // محاولة رفع الملف
        $moveResult = @move_uploaded_file($uploadedFile['tmp_name'], $targetPath);
        if (!$moveResult) {
            $error = @error_get_last();
            $errorMsg = 'فشل حفظ الملف المرفوع';
            
            // جمع معلومات تفصيلية عن الخطأ
            $errorDetails = [];
            
            if ($error && isset($error['message'])) {
                $errorDetails[] = 'خطأ PHP: ' . $error['message'];
            }
            
            // التحقق من حجم الملف
            $fileSize = filesize($uploadedFile['tmp_name']);
            if ($fileSize === false) {
                $errorDetails[] = 'لا يمكن قراءة حجم الملف المؤقت';
            } else {
                $errorDetails[] = 'حجم الملف: ' . number_format($fileSize / 1024, 2) . ' KB';
            }
            
            // التحقق من المساحة المتاحة
            if (function_exists('disk_free_space')) {
                $freeSpace = @disk_free_space($uploadFolder);
                if ($freeSpace !== false) {
                    $errorDetails[] = 'المساحة المتاحة: ' . number_format($freeSpace / 1024 / 1024, 2) . ' MB';
                    if ($fileSize !== false && $freeSpace < $fileSize) {
                        $errorDetails[] = 'المساحة غير كافية على القرص';
                    }
                }
            }
            
            // التحقق من الصلاحيات
            if (!is_writable($uploadFolder)) {
                $errorDetails[] = 'المجلد غير قابل للكتابة';
                // محاولة الحصول على صلاحيات المجلد
                if (is_windows()) {
                    $perms = @fileperms($uploadFolder);
                    if ($perms !== false) {
                        $errorDetails[] = 'صلاحيات المجلد: ' . substr(sprintf('%o', $perms), -4);
                    }
                }
            }
            
            // التحقق من أن المجلد موجود
            if (!is_dir($uploadFolder)) {
                $errorDetails[] = 'المجلد غير موجود: ' . $uploadFolder;
            }
            
            // التحقق من وجود الملف المؤقت
            if (!file_exists($uploadedFile['tmp_name'])) {
                $errorDetails[] = 'الملف المؤقت غير موجود: ' . $uploadedFile['tmp_name'];
            }
            
            // التحقق من اسم الملف
            if (strlen($fileName) > 255) {
                $errorDetails[] = 'اسم الملف طويل جداً (أكثر من 255 حرف)';
            }
            
            // التحقق من المسار الكامل
            if (strlen($targetPath) > 260 && is_windows()) {
                $errorDetails[] = 'المسار الكامل طويل جداً (أكثر من 260 حرف على Windows)';
            }
            
            $errorMsg .= ' - ' . implode(' | ', $errorDetails);
            $errorMsg .= ' - المسار: ' . $targetPath;
            
            // تسجيل الخطأ في ملف log
            $logFile = LOG_DIR . '/upload_errors.log';
            $logMsg = date('Y-m-d H:i:s') . " - فشل رفع الملف\n";
            $logMsg .= "  الملف: {$uploadedFile['name']}\n";
            $logMsg .= "  الحجم: " . ($fileSize !== false ? number_format($fileSize / 1024, 2) . ' KB' : 'غير معروف') . "\n";
            $logMsg .= "  المسار الهدف: {$targetPath}\n";
            $logMsg .= "  الخطأ: " . ($error && isset($error['message']) ? $error['message'] : 'غير معروف') . "\n";
            $logMsg .= "  التفاصيل: " . implode(' | ', $errorDetails) . "\n\n";
            @file_put_contents($logFile, $logMsg, FILE_APPEND);
            
            echo json_encode(['ok' => false, 'msg' => $errorMsg], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // التأكد من أن الملف تم رفعه بنجاح
        if (!file_exists($targetPath) || !is_readable($targetPath)) {
            echo json_encode(['ok' => false, 'msg' => 'تم رفع الملف لكنه غير موجود أو غير قابل للقراءة'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // حفظ المسار في ملف paths.json (المسار المحدد + اسم الملف)
        $pathsJsonFile = LOG_DIR . '/paths.json';
        $pathsData = [
            'input_type' => 'file',
            'full_path' => $targetPath,
            'file_name' => $fileName,
            'upload_folder' => $uploadFolder,
            'saved_at' => date('Y-m-d H:i:s'),
            'timestamp' => time()
        ];
        
        @file_put_contents($pathsJsonFile, json_encode($pathsData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        
        // إنشاء/تحديث ملف JSON للملفات المرفوعة (للتتبع)
        $jsonFile = LOG_DIR . '/uploaded_files.json';
        $uploadedFiles = [];
        if (file_exists($jsonFile) && is_readable($jsonFile)) {
            $jsonContent = @file_get_contents($jsonFile);
            if ($jsonContent !== false) {
                $uploadedFiles = @json_decode($jsonContent, true) ?: [];
            }
        }
        
        $uploadedFiles[] = [
            'file_name' => $fileName,
            'full_path' => $targetPath,
            'upload_folder' => $uploadFolder,
            'uploaded_at' => date('Y-m-d H:i:s'),
            'timestamp' => time()
        ];
        
        @file_put_contents($jsonFile, json_encode($uploadedFiles, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        
        // حساب حجم الملف
        $fileSize = @filesize($targetPath);
        if ($fileSize === false) {
            $fileSize = 0;
        }
        $fileSizeFormatted = $fileSize > 1048576 ? number_format($fileSize / 1048576, 2) . ' MB' : number_format($fileSize / 1024, 2) . ' KB';
        
        echo json_encode([
            'ok' => true,
            'file_name' => $fileName,
            'full_path' => $targetPath,
            'file_size' => $fileSize,
            'file_size_formatted' => $fileSizeFormatted,
            'upload_folder' => $uploadFolder,
            'message' => 'تم رفع الملف بنجاح: ' . $fileName . ' (' . $fileSizeFormatted . ')'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // API لرفع عدة ملفات (مجلد) - بحد أقصى 20 ملف
    if ($_GET['api'] === 'upload_folder' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $uploadFolder = get_upload_folder();
        if ($uploadFolder === null || $uploadFolder === '') {
            echo json_encode(['ok' => false, 'msg' => 'مجلد الرفع غير محدد في لوحة التحكم'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // تطبيع المسار (استخدام backslash على Windows)
        $uploadFolder = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $uploadFolder), DIRECTORY_SEPARATOR);
        
        // التأكد من وجود المجلد الهدف وأنه قابل للكتابة
        if (!is_dir($uploadFolder)) {
            if (!@mkdir($uploadFolder, 0775, true)) {
                $error = @error_get_last();
                $errorMsg = 'فشل إنشاء مجلد الرفع: ' . $uploadFolder;
                if ($error && isset($error['message'])) {
                    $errorMsg .= ' - ' . $error['message'];
                }
                echo json_encode(['ok' => false, 'msg' => $errorMsg], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        
        // التحقق من أن المجلد قابل للكتابة
        if (!is_writable($uploadFolder)) {
            // محاولة تغيير الصلاحيات على Windows
            if (is_windows()) {
                @chmod($uploadFolder, 0775);
            }
            if (!is_writable($uploadFolder)) {
                echo json_encode(['ok' => false, 'msg' => 'المجلد غير قابل للكتابة. يرجى التحقق من صلاحيات المجلد: ' . $uploadFolder], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        
        // عند استخدام formData.append('files_to_upload[]', file) متعدد المرات
        // PHP يستقبلها كـ $_FILES['files_to_upload'] مع بنية مصفوفة
        if (!isset($_FILES['files_to_upload'])) {
            echo json_encode(['ok' => false, 'msg' => 'لم يتم رفع أي ملفات'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        $files = $_FILES['files_to_upload'];
        $fileCount = 0;
        
        // التحقق من نوع البيانات
        if (is_array($files['name'])) {
            $fileCount = count($files['name']);
        } else {
            // ملف واحد فقط
            $fileCount = 1;
            // تحويل إلى مصفوفة للتوحيد
            $files = [
                'name' => [$files['name']],
                'type' => [$files['type']],
                'tmp_name' => [$files['tmp_name']],
                'error' => [$files['error']],
                'size' => [$files['size']]
            ];
        }
        
        // حد أقصى 20 ملف
        if ($fileCount > 20) {
            echo json_encode(['ok' => false, 'msg' => 'الحد الأقصى للملفات هو 20 ملف. تم اختيار ' . $fileCount . ' ملف'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        $uploadedFiles = [];
        $errors = [];
        
        for ($i = 0; $i < $fileCount; $i++) {
            if ($files['error'][$i] !== UPLOAD_ERR_OK) {
                $errorMsg = 'خطأ في رفع الملف: ' . $files['name'][$i];
                switch ($files['error'][$i]) {
                    case UPLOAD_ERR_INI_SIZE:
                    case UPLOAD_ERR_FORM_SIZE:
                        $errorMsg .= ' - حجم الملف كبير جداً';
                        break;
                    case UPLOAD_ERR_PARTIAL:
                        $errorMsg .= ' - تم رفع جزء من الملف فقط';
                        break;
                    case UPLOAD_ERR_NO_FILE:
                        $errorMsg .= ' - لم يتم رفع أي ملف';
                        break;
                    case UPLOAD_ERR_NO_TMP_DIR:
                        $errorMsg .= ' - مجلد الملفات المؤقتة مفقود';
                        break;
                    case UPLOAD_ERR_CANT_WRITE:
                        $errorMsg .= ' - فشل كتابة الملف على القرص';
                        break;
                    case UPLOAD_ERR_EXTENSION:
                        $errorMsg .= ' - تم إيقاف رفع الملف بواسطة إضافة PHP';
                        break;
                }
                $errors[] = $errorMsg;
                continue;
            }
            
            $fileName = basename($files['name'][$i]);
            // تنظيف اسم الملف من الأحرف غير الصالحة
            $fileName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $fileName);
            $targetPath = $uploadFolder . DIRECTORY_SEPARATOR . $fileName;
            
            // إذا كان الملف موجوداً، نضيف رقم تسلسلي
            $counter = 1;
            $originalFileName = pathinfo($fileName, PATHINFO_FILENAME);
            $extension = pathinfo($fileName, PATHINFO_EXTENSION);
            while (file_exists($targetPath)) {
                $fileName = $originalFileName . '_' . $counter . '.' . $extension;
                $targetPath = $uploadFolder . DIRECTORY_SEPARATOR . $fileName;
                $counter++;
            }
            
            // التحقق من وجود الملف المؤقت
            if (!file_exists($files['tmp_name'][$i]) || !is_readable($files['tmp_name'][$i])) {
                $errors[] = 'الملف المؤقت غير موجود أو غير قابل للقراءة: ' . $files['name'][$i];
                continue;
            }
            
            // التحقق من اسم الملف وطول المسار
            if (strlen($fileName) > 255) {
                $errors[] = 'اسم الملف طويل جداً (أكثر من 255 حرف): ' . $files['name'][$i];
                continue;
            }
            
            if (strlen($targetPath) > 260 && is_windows()) {
                $errors[] = 'المسار الكامل طويل جداً (أكثر من 260 حرف على Windows): ' . $files['name'][$i];
                continue;
            }
            
            // محاولة رفع الملف
            $moveResult = @move_uploaded_file($files['tmp_name'][$i], $targetPath);
            if ($moveResult) {
                // التأكد من أن الملف تم رفعه بنجاح
                if (file_exists($targetPath) && is_readable($targetPath)) {
                    $uploadedFiles[] = [
                        'file_name' => $fileName,
                        'full_path' => $targetPath,
                        'upload_folder' => $uploadFolder,
                        'uploaded_at' => date('Y-m-d H:i:s'),
                        'timestamp' => time()
                    ];
                } else {
                    $errors[] = 'تم رفع الملف لكنه غير موجود أو غير قابل للقراءة: ' . $files['name'][$i];
                }
            } else {
                $error = @error_get_last();
                $errorMsg = 'فشل حفظ الملف: ' . $files['name'][$i];
                
                // جمع معلومات تفصيلية عن الخطأ
                $errorDetails = [];
                
                if ($error && isset($error['message'])) {
                    $errorDetails[] = 'خطأ PHP: ' . $error['message'];
                }
                
                // التحقق من حجم الملف
                $fileSize = @filesize($files['tmp_name'][$i]);
                if ($fileSize === false) {
                    $errorDetails[] = 'لا يمكن قراءة حجم الملف المؤقت';
                } else {
                    $errorDetails[] = 'حجم الملف: ' . number_format($fileSize / 1024, 2) . ' KB';
                }
                
                // التحقق من المساحة المتاحة
                if (function_exists('disk_free_space')) {
                    $freeSpace = @disk_free_space($uploadFolder);
                    if ($freeSpace !== false) {
                        $errorDetails[] = 'المساحة المتاحة: ' . number_format($freeSpace / 1024 / 1024, 2) . ' MB';
                        if ($fileSize !== false && $freeSpace < $fileSize) {
                            $errorDetails[] = 'المساحة غير كافية على القرص';
                        }
                    }
                }
                
                if (!empty($errorDetails)) {
                    $errorMsg .= ' - ' . implode(' | ', $errorDetails);
                }
                
                $errors[] = $errorMsg;
                
                // تسجيل الخطأ في ملف log
                $logFile = LOG_DIR . '/upload_errors.log';
                $logMsg = date('Y-m-d H:i:s') . " - فشل رفع ملف في المجلد\n";
                $logMsg .= "  الملف: {$files['name'][$i]}\n";
                $logMsg .= "  الحجم: " . ($fileSize !== false ? number_format($fileSize / 1024, 2) . ' KB' : 'غير معروف') . "\n";
                $logMsg .= "  المسار الهدف: {$targetPath}\n";
                $logMsg .= "  الخطأ: " . ($error && isset($error['message']) ? $error['message'] : 'غير معروف') . "\n";
                $logMsg .= "  التفاصيل: " . implode(' | ', $errorDetails) . "\n\n";
                @file_put_contents($logFile, $logMsg, FILE_APPEND);
            }
        }
        
        // إنشاء/تحديث ملف JSON للملفات المرفوعة
        if (!empty($uploadedFiles)) {
            $jsonFile = LOG_DIR . '/uploaded_files.json';
            $existingFiles = [];
            if (file_exists($jsonFile) && is_readable($jsonFile)) {
                $jsonContent = @file_get_contents($jsonFile);
                if ($jsonContent !== false) {
                    $existingFiles = @json_decode($jsonContent, true) ?: [];
                }
            }
            
            $existingFiles = array_merge($existingFiles, $uploadedFiles);
            @file_put_contents($jsonFile, json_encode($existingFiles, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        
        echo json_encode([
            'ok' => count($errors) === 0,
            'uploaded_count' => count($uploadedFiles),
            'errors' => $errors,
            'uploaded_files' => $uploadedFiles,
            'message' => 'تم رفع ' . count($uploadedFiles) . ' ملف بنجاح' . (count($errors) > 0 ? ' مع ' . count($errors) . ' أخطاء' : '')
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // API لسرد الملفات المرفوعة
    if ($_GET['api'] === 'list_uploaded_files' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $jsonFile = LOG_DIR . '/uploaded_files.json';
        $uploadedFiles = [];
        if (file_exists($jsonFile) && is_readable($jsonFile)) {
            $jsonContent = @file_get_contents($jsonFile);
            if ($jsonContent !== false) {
                $uploadedFiles = @json_decode($jsonContent, true) ?: [];
                // التحقق من وجود الملفات وإزالة الملفات المحذوفة
                $validFiles = [];
                foreach ($uploadedFiles as $file) {
                    if (isset($file['full_path']) && file_exists($file['full_path'])) {
                        $validFiles[] = $file;
                    }
                }
                $uploadedFiles = $validFiles;
                // حفظ الملفات الصالحة فقط
                if (count($uploadedFiles) !== count($validFiles)) {
                    @file_put_contents($jsonFile, json_encode($uploadedFiles, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                }
            }
        }
        echo json_encode(['ok' => true, 'files' => $uploadedFiles], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($_GET['api'] === 'nginx_start' && $_SERVER['REQUEST_METHOD']==='POST') {
        [$ok,$msg] = start_nginx($cfg);
        echo json_encode(['ok'=>$ok,'msg'=>$msg], JSON_UNESCAPED_UNICODE); exit;
    }
    if ($_GET['api'] === 'nginx_stop' && $_SERVER['REQUEST_METHOD']==='POST') {
        [$ok,$msg] = stop_nginx($cfg);
        echo json_encode(['ok'=>$ok,'msg'=>$msg], JSON_UNESCAPED_UNICODE); exit;
    }

if ($_GET['api'] === 'channels_status') {
    $st = [];
    $changed = false;
    $autoRestart = ($cfg['auto_restart_enabled'] ?? true);
    $restartDelay = (int)($cfg['restart_delay_seconds'] ?? 5);
    $maxRestarts = (int)($cfg['max_restart_attempts'] ?? 5);
    $audioUsage = [];
    foreach ($cfg['channels'] as $cid => $cch) {
        $cpid = (int)($cch['pid'] ?? 0);
        $alive = $cpid > 0 ? is_pid_running($cpid) : false;
        $adevice = $cch['audio_name'] ?? '';
        if ($alive && $adevice !== '') {
            $audioUsage[$adevice] = $audioUsage[$adevice] ?? [];
            $audioUsage[$adevice][] = $cid;
        }
    }

    // 1) من JSON
    foreach ($cfg['channels'] as $id=>$ch) {
        $pid = (int)($ch['pid'] ?? 0);
        if ($pid <= 0 && is_windows() && !empty($ch['marker'])) {
            $found = win_find_pid_by_marker($ch['marker']);
            if ($found > 0) { $pid = $found; $cfg['channels'][$id]['pid'] = $found; $changed = true; }
        }
        $alive = $pid > 0 ? is_pid_running($pid) : false;
        $stdoutPath = $ch['stdout'] ?? (LOG_DIR . '/' . $id . '.out.log');
        $stderrPath = $ch['stderr'] ?? (LOG_DIR . '/' . $id . '.err.log');
        pump_ffmpeg_logs($id, $stdoutPath, $stderrPath);
        
        // إعادة التشغيل التلقائي إذا كانت القناة متوقفة وكانت مفعلة
        $chAutoRestart = ($ch['auto_restart'] ?? true);
        $lastRestartTs = (int)($ch['last_restart_ts'] ?? 0);
        $restartAttempts = (int)($ch['restart_attempts'] ?? 0);
        $perChannelDelay = (int)($ch['restart_delay'] ?? $restartDelay);
        $perChannelMax = (int)($ch['max_restart_attempts'] ?? $maxRestarts);
        $canRestart = (time() - $lastRestartTs) >= $perChannelDelay && $restartAttempts < $perChannelMax;

        if (!$alive && $autoRestart && $chAutoRestart && !empty($ch['target']) && $canRestart) {
            // إعادة تشغيل القناة تلقائياً
            $app_audio_enabled = !empty($ch['app_audio_enabled']);
            $mic_enabled = !empty($ch['mic_enabled']);
            $app_audio_name = $ch['app_audio_name'] ?? '';
            $mic_audio_name = $ch['mic_audio_name'] ?? ($ch['audio_name'] ?? '');
            $app_audio_index = (int)($ch['app_audio_index'] ?? 0);
            $mic_audio_index = (int)($ch['mic_audio_index'] ?? ($ch['audio_index'] ?? 0));
            $app_audio_volume = sanitize_volume_percent($ch['app_audio_volume'] ?? 100, 100);
            $mic_audio_volume = sanitize_volume_percent($ch['mic_audio_volume'] ?? 100, 100);
            $capture_backend = sanitize_capture_backend((string)($ch['capture_backend'] ?? 'gdigrab'));
            $window_title = sanitize_window_title((string)($ch['window_title'] ?? ''));

            $audioSources = [];
            $audioPrimaryIndex = null;
            $logoInputIndex = 1;
            if (($ch['input_type'] ?? 'device') === 'screen') {
                $audioInputCount = 0;
                if ($app_audio_enabled && $app_audio_name !== '') {
                    $audioInputCount++;
                    $audioSources['app'] = [
                        'enabled' => true,
                        'index' => $audioInputCount,
                        'volume' => volume_percent_to_float($app_audio_volume),
                    ];
                    $audioPrimaryIndex = $audioInputCount;
                }
                if ($mic_enabled && $mic_audio_name !== '') {
                    $audioInputCount++;
                    $audioSources['mic'] = [
                        'enabled' => true,
                        'index' => $audioInputCount,
                        'volume' => volume_percent_to_float($mic_audio_volume),
                    ];
                    if ($audioPrimaryIndex === null) $audioPrimaryIndex = $audioInputCount;
                }
                $logoInputIndex = 1 + $audioInputCount;
            }

            list($bin, $io) = build_ffmpeg_io($cfg, [
                'channel_id'     => $id, // إضافة معرف القناة للبحث عن ملف JSON
                'input_type'     => $ch['input_type']     ?? 'device',
                'input_url'      => $ch['input_url']      ?? '',
                'rtsp_transport' => $ch['rtsp_transport'] ?? 'tcp',
                'input_file'     => $ch['input_file']     ?? '',
                'file_loop'      => $ch['file_loop']      ?? false,
                'file_re'        => $ch['file_re']        ?? true,
                'input_folder'   => $ch['input_folder']   ?? '',
                'folder_pattern' => $ch['folder_pattern'] ?? '*.mp4,*.mkv,*.avi,*.mov,*.flv',
                'folder_loop'    => $ch['folder_loop']    ?? true,
                'folder_shuffle' => $ch['folder_shuffle'] ?? false,
                'os_api'         => $ch['os_api']         ?? 'dshow',
                'video_name'     => $ch['video_name']     ?? '',
                'video_index'    => (int)($ch['video_index'] ?? 0),
                'audio_name'     => $ch['audio_name']     ?? '',
                'audio_index'    => (int)($ch['audio_index'] ?? 0),
                'app_audio_enabled' => $app_audio_enabled,
                'app_audio_name' => $app_audio_name,
                'app_audio_index' => $app_audio_index,
                'mic_enabled' => $mic_enabled,
                'mic_audio_name' => $mic_audio_name,
                'mic_audio_index' => $mic_audio_index,
                'resolution'     => $ch['resolution']     ?? '',
                'capture_mode'   => $ch['capture_mode']   ?? 'custom',
                'capture_backend'=> $capture_backend,
                'window_title'   => $window_title,
                'monitor'        => $ch['monitor']        ?? 'monitor1',
                'monitor_x'      => $ch['monitor_x']      ?? 0,
                'monitor_y'      => $ch['monitor_y']      ?? 0,
                'monitor_width'  => $ch['monitor_width']  ?? 1920,
                'monitor_height' => $ch['monitor_height'] ?? 1080,
                'offset_x'       => $ch['offset_x']       ?? 0,
                'offset_y'       => $ch['offset_y']       ?? 0,
                'width'          => $ch['width']          ?? 1280,
                'height'         => $ch['height']         ?? 720,
                'in_fps'         => (int)($ch['fps'] ?? 30),
            ]);

            $tail = build_ffmpeg_outputs([
                'mode'       => $ch['out_mode']   ?? 'rtmp',
                'type'       => $ch['out_type']   ?? 'rtmp',
                'target'     => $ch['target']     ?? 'output.mp4',
                'hls_target' => $ch['hls_target'] ?? '',
                'resolution' => $ch['resolution'] ?? '',
                'fps'        => $ch['fps']        ?? 30,
                'vbit'       => $ch['vbit']       ?? '2500k',
                'abit'       => $ch['abit']       ?? '128k',
                'logo_path'  => $ch['logo_path']  ?? '',
                'preset'     => $ch['preset']     ?? 'ultrafast',
                'tune'       => $ch['tune']       ?? 'zerolatency',
                'hls_time'   => $ch['hls_time']   ?? 4,
                'hls_list_size' => $ch['hls_list_size'] ?? 6,
                'hls_flags'  => $ch['hls_flags']  ?? 'delete_segments+independent_segments+program_date_time',
                'hls_segment_filename' => $ch['hls_segment_filename'] ?? '',
                'hls_master_name' => $ch['hls_master_name'] ?? 'master.m3u8',
                'abr_enabled' => $ch['abr_enabled'] ?? false,
                'abr_profiles' => $ch['abr_profiles'] ?? [],
            ], [
                'input_type' => $ch['input_type'] ?? 'device',
                'audio_sources' => $audioSources,
                'audio_primary_index' => $audioPrimaryIndex,
                'logo_input_index' => $logoInputIndex,
            ]);

            list($newPid, $msg) = start_ffmpeg_detached($cfg, $bin, $io, $tail, $id);
            $marker = '';
            if (preg_match('/MARKER=([^\r\n]+)/', (string)$msg, $m)) {
                $marker = trim($m[1]);
            }
            
            if ($newPid > 0) {
                $cfg['channels'][$id]['pid'] = $newPid;
                if ($marker !== '') $cfg['channels'][$id]['marker'] = $marker;
                $pid = $newPid;
                $alive = true;
                $changed = true;
                $cfg['channels'][$id]['restart_attempts'] = $restartAttempts + 1;
                $cfg['channels'][$id]['last_restart_ts'] = time();
                $cfg['channels'][$id]['started_at'] = time();
                log_event($id, 'WARNING', 'Auto-restart triggered');
                $restartAttempts = $cfg['channels'][$id]['restart_attempts'];
                
                // تحديث ملف PID
                write_pid_file($id, [
                    'id'     => $id,
                    'title'  => $ch['title'] ?? $id,
                    'pid'    => (int)$newPid,
                    'marker' => $marker,
                    'ts'     => time(),
                ]);
            }
        }

        if ($alive && !empty($cfg['channels'][$id]['restart_limit_hit'])) {
            unset($cfg['channels'][$id]['restart_limit_hit']);
            $changed = true;
        }
        if (!$alive && $autoRestart && $chAutoRestart && $restartAttempts >= $perChannelMax && empty($ch['restart_limit_hit'])) {
            $cfg['channels'][$id]['restart_limit_hit'] = true;
            log_event($id, 'ERROR', 'Restart limit reached');
            $changed = true;
        }
        $state = $alive ? 'RUNNING' : (($autoRestart && $chAutoRestart && $restartAttempts >= $perChannelMax) ? 'ERROR' : 'STOPPED');
        $audioName = $ch['audio_name'] ?? '';
        $audioBusy = ($audioName !== '' && isset($audioUsage[$audioName]) && count($audioUsage[$audioName]) > 1);
        $st[$id] = [
            'id'=>$id,
            'title'=>$ch['title'] ?? $id,
            'pid'=>$pid,
            'alive'=>$alive,
            'state'=>$state,
            'audio_name'=>$audioName,
            'audio_busy'=>$audioBusy,
            'restart_attempts'=>$restartAttempts,
        ];
    }

    // 2) من ملفات *.pid (لو القناة غير موجودة في JSON)
    foreach (glob(PID_DIR.'/*.pid') ?: [] as $pf) {
        $meta = json_decode(@file_get_contents($pf), true) ?: [];
        $id   = $meta['id'] ?? '';
        if (!$id || isset($st[$id])) continue;
        $pid = (int)($meta['pid'] ?? 0);
        if ($pid <= 0 && is_windows() && !empty($meta['marker'])) {
            $pid = win_find_pid_by_marker($meta['marker']);
        }
        $alive = $pid > 0 ? is_pid_running($pid) : false;
        $st[$id] = [
            'id'    => $id,
            'title' => $meta['title'] ?? $id,
            'pid'   => $pid,
            'alive' => $alive,
            'state' => $alive ? 'RUNNING' : 'STOPPED'
        ];
    }

    if ($changed) save_cfg($cfg);
    echo json_encode(['ok'=>true,'channels'=>array_values($st)], JSON_UNESCAPED_UNICODE); exit;
}




    if ($_GET['api'] === 'start_channel' && $_SERVER['REQUEST_METHOD']==='POST') {
        $raw = [];
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $raw = json_decode(file_get_contents('php://input'), true) ?: [];
        }
        $data = array_merge($_POST, is_array($raw) ? $raw : []);

        $id    = sanitize_channel_id($data['id'] ?? ($data['channel'] ?? ('ch'.time())));
        // عنوان القناة يكون نفس معرف القناة تلقائياً
        $title = trim($data['title'] ?? $id);
        // إذا كان العنوان فارغاً، استخدم معرف القناة
        if (empty($title)) {
            $title = $id;
        }

        // NEW: input kind
        $input_type = sanitize_input_type($data['input_type'] ?? 'device'); // device | url | file | folder | screen
        $osapi = $data['os_api'] ?? 'dshow';

        $input_url = trim($data['input_url'] ?? '');
        $rtsp_transport = $data['rtsp_transport'] ?? 'tcp';
        
        // File input
        $input_file = trim($data['input_file'] ?? '');
        $file_loop = isset($data['file_loop']) ? (bool)$data['file_loop'] : false;
        $file_re = isset($data['file_re']) ? (bool)$data['file_re'] : true;
        
        // Folder input
        $input_folder = trim($data['input_folder'] ?? '');
        $folder_pattern = trim($data['folder_pattern'] ?? '*.mp4,*.mkv,*.avi,*.mov,*.flv');
        $folder_loop = isset($data['folder_loop']) ? (bool)$data['folder_loop'] : true;
        $folder_shuffle = isset($data['folder_shuffle']) ? (bool)$data['folder_shuffle'] : false;

        [$allowedVideos, $allowedAudios] = list_devices($cfg);
        $video_name  = sanitize_device_name((string)($data['video_name'] ?? ''), $allowedVideos);
        $video_index = (int)($data['video_index'] ?? 0);
        $audio_name  = sanitize_device_name((string)($data['audio_name'] ?? ($data['audio_device'] ?? '')), $allowedAudios);
        $audio_index = (int)($data['audio_index'] ?? 0);

        $app_audio_enabled = sanitize_bool($data['app_audio_enabled'] ?? false, false);
        $mic_enabled = sanitize_bool($data['mic_enabled'] ?? false, false);
        $app_audio_name = sanitize_device_name((string)($data['app_audio_name'] ?? ''), $allowedAudios);
        $app_audio_index = (int)($data['app_audio_index'] ?? 0);
        $mic_audio_name = sanitize_device_name((string)($data['mic_audio_name'] ?? $audio_name), $allowedAudios);
        $mic_audio_index = (int)($data['mic_audio_index'] ?? $audio_index);
        $app_audio_volume = sanitize_volume_percent($data['app_audio_volume'] ?? 100, 100);
        $mic_audio_volume = sanitize_volume_percent($data['mic_audio_volume'] ?? 100, 100);

        $offset_x = sanitize_int($data['offset_x'] ?? 0, 0, 100000, 0);
        $offset_y = sanitize_int($data['offset_y'] ?? 0, 0, 100000, 0);
        $width    = sanitize_int($data['width'] ?? 1280, 1, 100000, 1280);
        $height   = sanitize_int($data['height'] ?? 720, 1, 100000, 720);
        $capture_mode = sanitize_capture_mode($data['capture_mode'] ?? 'custom');
        $capture_backend = sanitize_capture_backend((string)($data['capture_backend'] ?? 'gdigrab'));
        $window_title = sanitize_window_title((string)($data['window_title'] ?? ''));
        $monitor_id = trim((string)($data['monitor'] ?? 'monitor1'));
        $monitor_x = sanitize_int($data['monitor_x'] ?? 0, -100000, 100000, 0);
        $monitor_y = sanitize_int($data['monitor_y'] ?? 0, -100000, 100000, 0);
        $monitor_width = sanitize_int($data['monitor_width'] ?? 1920, 64, 100000, 1920);
        $monitor_height = sanitize_int($data['monitor_height'] ?? 1080, 64, 100000, 1080);
        $monitor_meta = $data['monitor_meta'] ?? [];

        $out_mode = sanitize_output_mode($data['out_mode'] ?? ($data['out_type'] ?? 'rtmp'));
        $out_type = $out_mode;
        $target   = trim($data['target'] ?? '');

        if ($input_type === 'screen') {
            if ($capture_mode === 'window' && $window_title === '') {
                echo json_encode(['ok'=>false, 'msg'=>'يرجى إدخال عنوان نافذة صحيح لالتقاط نافذة واحدة'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($app_audio_enabled && $app_audio_name === '') {
                echo json_encode(['ok'=>false, 'msg'=>'يرجى اختيار جهاز صوت التطبيق (Virtual Cable/Voicemeeter)'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($mic_enabled && $mic_audio_name === '') {
                echo json_encode(['ok'=>false, 'msg'=>'يرجى اختيار جهاز الميكروفون أو تعطيله'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        // Audio device conflict check for running channels
        $audioDevicesToCheck = [];
        if ($input_type === 'screen') {
            if ($app_audio_enabled && $app_audio_name !== '') $audioDevicesToCheck[] = $app_audio_name;
            if ($mic_enabled && $mic_audio_name !== '') $audioDevicesToCheck[] = $mic_audio_name;
        } else {
            if ($audio_name !== '') $audioDevicesToCheck[] = $audio_name;
        }
        foreach (array_unique($audioDevicesToCheck) as $deviceName) {
            $busyBy = is_audio_device_busy($cfg, $deviceName);
            if ($busyBy !== '') {
                log_event($id, 'ERROR', "Audio device conflict: {$deviceName} used by {$busyBy}");
                echo json_encode(['ok'=>false, 'msg'=>'جهاز الصوت مستخدم من قناة أخرى: ' . $busyBy], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        
        // RTMP validation when needed
        if (in_array($out_mode, ['rtmp','both'], true)) {
            if (empty($target) || !preg_match('/^rtmp:\/\//', $target)) {
                echo json_encode(['ok'=>false, 'msg'=>'المسار يجب أن يكون رابط RTMP صحيح'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        $resolution = sanitize_resolution((string)($data['resolution'] ?? '1280:720'), '1280:720');
        $fps = sanitize_int($data['fps'] ?? 30, 1, 120, 30);
        $vbit= sanitize_bitrate((string)($data['vbit'] ?? $data['bitrate'] ?? '2500k'), '2500k');
        $abit= sanitize_bitrate((string)($data['abit'] ?? '128k'), '128k');
        $logo_path = trim($data['logo_path'] ?? '');
        $auto_restart = isset($data['auto_restart']) ? (bool)$data['auto_restart'] : true;
        $preset = trim($data['preset'] ?? 'veryfast');
        $tune = trim($data['tune'] ?? 'zerolatency');

        // HLS settings
        $hls_time = sanitize_int($data['hls_time'] ?? ($cfg['hls_time'] ?? 4), 1, 20, 4);
        $hls_list_size = sanitize_int($data['hls_list_size'] ?? ($cfg['hls_list_size'] ?? 6), 2, 60, 6);
        $hls_base_dir = trim($data['hls_dir'] ?? ($cfg['hls_base_dir'] ?? LOG_DIR_HLS));
        if ($hls_base_dir === '') $hls_base_dir = LOG_DIR_HLS;
        $hls_dir = rtrim($hls_base_dir, "\\/") . DIRECTORY_SEPARATOR . $id;
        if (!is_dir($hls_dir)) {
            @mkdir($hls_dir, 0775, true);
        }
        $hls_target = $hls_dir . DIRECTORY_SEPARATOR . 'index.m3u8';
        $hls_segment_filename = $hls_dir . DIRECTORY_SEPARATOR . 'segment_%v_%03d.ts';
        $hls_master_name = 'master.m3u8';
        $abr_enabled = sanitize_bool($data['abr_enabled'] ?? false, false);
        $abr_profiles = [];
        if (!empty($data['abr_profiles'])) {
            $rawProfiles = $data['abr_profiles'];
            if (is_string($rawProfiles)) {
                $rawProfiles = json_decode($rawProfiles, true) ?: [];
            }
            if (is_array($rawProfiles)) {
                foreach ($rawProfiles as $p) {
                    if (!is_array($p)) continue;
                    $abr_profiles[] = [
                        'name' => preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($p['name'] ?? '')),
                        'resolution' => sanitize_resolution((string)($p['resolution'] ?? '1280:720'), '1280:720'),
                        'vbit' => sanitize_bitrate((string)($p['vbit'] ?? '2500k'), '2500k'),
                        'abit' => sanitize_bitrate((string)($p['abit'] ?? '128k'), '128k'),
                        'fps'  => sanitize_int($p['fps'] ?? 30, 1, 120, 30),
                    ];
                }
            }
        }
        if ($abr_enabled && empty($abr_profiles)) {
            $abr_profiles = $cfg['abr_default_profiles'] ?? [];
        }
        if ($abr_enabled && $out_mode === 'rtmp') {
            echo json_encode(['ok'=>false, 'msg'=>'ABR يتطلب HLS أو RTMP+HLS'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($out_mode === 'hls') {
            $target = $hls_target;
        }

        // إعداد مجلدات البحث للملفات (من الإعدادات إذا كانت موجودة)
        $searchDirs = [];
        if (isset($cfg['file_search_dirs']) && is_array($cfg['file_search_dirs'])) {
            $searchDirs = array_filter($cfg['file_search_dirs'], function($dir) {
                return !empty($dir) && is_dir($dir);
            });
        }
        
        if ($input_type === 'screen') {
            $norm = normalize_screen_capture([
                'capture_mode' => $capture_mode,
                'monitor_x' => $monitor_x,
                'monitor_y' => $monitor_y,
                'monitor_width' => $monitor_width,
                'monitor_height' => $monitor_height,
                'offset_x' => $offset_x,
                'offset_y' => $offset_y,
                'width' => $width,
                'height' => $height,
                'fps' => $fps,
            ], $id);
            $capture_mode = $norm['capture_mode'];
            $monitor_x = $norm['monitor_x'];
            $monitor_y = $norm['monitor_y'];
            $monitor_width = $norm['monitor_width'];
            $monitor_height = $norm['monitor_height'];
            $offset_x = $norm['offset_x'];
            $offset_y = $norm['offset_y'];
            $width = $norm['width'];
            $height = $norm['height'];
            $fps = $norm['fps'];
        }

        $audioSources = [];
        $audioPrimaryIndex = null;
        $logoInputIndex = 1;
        $primaryAudioName = $audio_name;
        if ($input_type === 'screen') {
            $audioInputCount = 0;
            if ($app_audio_enabled && $app_audio_name !== '') {
                $audioInputCount++;
                $appIndex = $audioInputCount;
                $audioSources['app'] = [
                    'enabled' => true,
                    'index' => $appIndex,
                    'volume' => volume_percent_to_float($app_audio_volume),
                ];
                $audioPrimaryIndex = $appIndex;
            }
            if ($mic_enabled && $mic_audio_name !== '') {
                $audioInputCount++;
                $micIndex = $audioInputCount;
                $audioSources['mic'] = [
                    'enabled' => true,
                    'index' => $micIndex,
                    'volume' => volume_percent_to_float($mic_audio_volume),
                ];
                if ($audioPrimaryIndex === null) $audioPrimaryIndex = $micIndex;
            }
            $logoInputIndex = 1 + $audioInputCount;
            $primaryAudioName = ($app_audio_enabled && $app_audio_name !== '') ? $app_audio_name : (($mic_enabled && $mic_audio_name !== '') ? $mic_audio_name : '');
        } else {
            $app_audio_enabled = false;
            $mic_enabled = false;
            $app_audio_name = '';
            $app_audio_index = 0;
            $app_audio_volume = 100;
            $mic_audio_name = $audio_name;
            $mic_audio_index = $audio_index;
            $mic_audio_volume = 100;
        }
        $audio_name = $primaryAudioName;

        // Build IO
        [$bin, $io] = build_ffmpeg_io($cfg, [
            'channel_id'=>$id, // إضافة معرف القناة للبحث عن ملف JSON
            'input_type'=>$input_type,
            'input_url'=>$input_url,
            'rtsp_transport'=>$rtsp_transport,
            'input_file'=>$input_file,
            'file_loop'=>$file_loop,
            'file_re'=>$file_re,
            'input_folder'=>$input_folder,
            'folder_pattern'=>$folder_pattern,
            'folder_loop'=>$folder_loop,
            'folder_shuffle'=>$folder_shuffle,
            'os_api'=>$osapi,
            'video_name'=>$video_name,'video_index'=>$video_index,
            'audio_name'=>$audio_name,'audio_index'=>$audio_index,
            'app_audio_enabled'=>$app_audio_enabled,
            'app_audio_name'=>$app_audio_name,
            'app_audio_index'=>$app_audio_index,
            'mic_enabled'=>$mic_enabled,
            'mic_audio_name'=>$mic_audio_name,
            'mic_audio_index'=>$mic_audio_index,
            'capture_mode'=>$capture_mode,
            'capture_backend'=>$capture_backend,
            'window_title'=>$window_title,
            'monitor'=>$monitor_id,
            'monitor_x'=>$monitor_x,
            'monitor_y'=>$monitor_y,
            'monitor_width'=>$monitor_width,
            'monitor_height'=>$monitor_height,
            'offset_x'=>$offset_x,
            'offset_y'=>$offset_y,
            'width'=>$width,
            'height'=>$height,
            'in_fps'=>$fps,
            'search_dirs'=>$searchDirs // إضافة مجلدات البحث
        ]);

        // التحقق من أن الأمر صحيح (لا يكون فارغاً)
        if (empty($io) || trim($io) === '') {
            $errorMsg = 'خطأ: لم يتم العثور على الملف أو المجلد المحدد';
            if ($input_type === 'file') {
                $filePath = trim($input_file ?? '');
                $errorMsg = 'خطأ: الملف المحدد غير موجود أو غير قابل للقراءة' . "\n";
                $errorMsg .= 'المسار المدخل: ' . htmlspecialchars($filePath) . "\n";
                
                // إضافة معلومات إضافية للمساعدة
                if (!empty($filePath)) {
                    // التحقق من نوع المسار
                    if (!preg_match('/^([a-zA-Z]:|\\\\|\/)/', $filePath)) {
                        $errorMsg .= "\n" . 'ملاحظة: تم إدخال اسم ملف فقط (بدون مسار كامل).' . "\n";
                        $errorMsg .= 'الرجاء إدخال المسار الكامل للملف، مثال:' . "\n";
                        $errorMsg .= 'Windows: C:\\videos\\' . htmlspecialchars($filePath) . "\n";
                        $errorMsg .= 'Linux: /path/to/videos/' . htmlspecialchars($filePath);
                    } else {
                        $errorMsg .= "\n" . 'الرجاء التحقق من:' . "\n";
                        $errorMsg .= '1. أن المسار صحيح' . "\n";
                        $errorMsg .= '2. أن الملف موجود في هذا المسار' . "\n";
                        $errorMsg .= '3. أن لديك صلاحيات القراءة للملف';
                    }
                }
            } elseif ($input_type === 'folder') {
                $folderPath = trim($input_folder ?? '');
                $errorMsg = 'خطأ: المجلد المحدد غير موجود أو فارغ' . "\n";
                $errorMsg .= 'المسار المدخل: ' . htmlspecialchars($folderPath);
            } elseif ($input_type === 'screen') {
                $errorMsg = 'خطأ: التقاط الشاشة مدعوم على Windows فقط أو إعدادات المنطقة غير صحيحة';
            }
            echo json_encode(['ok'=>false, 'msg'=>$errorMsg], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Build Output
        $tail = build_ffmpeg_outputs([
            'mode'=>$out_mode,
            'type'=>$out_type,
            'target'=>$target,
            'hls_target'=>$hls_target,
            'resolution'=>$resolution,
            'fps'=>$fps,
            'vbit'=>$vbit,
            'abit'=>$abit,
            'logo_path'=>$logo_path,
            'preset'=>$preset,
            'tune'=>$tune,
            'hls_time'=>$hls_time,
            'hls_list_size'=>$hls_list_size,
            'hls_segment_filename'=>$hls_segment_filename,
            'hls_master_name'=>$hls_master_name,
            'abr_enabled'=>$abr_enabled,
            'abr_profiles'=>$abr_profiles,
        ], [
            'input_type' => $input_type,
            'audio_sources' => $audioSources,
            'audio_primary_index' => $audioPrimaryIndex,
            'logo_input_index' => $logoInputIndex,
        ]);

        // Start detached
[$pid, $msg] = start_ffmpeg_detached($cfg, $bin, $io, $tail, $id);

$marker = '';
if (preg_match('/MARKER=([^\r\n]+)/', (string)$msg, $m)) {
    $marker = trim($m[1]);
}

$cfg['channels'][$id] = [
    'title' => $title,
    'marker'=> $marker,
    // بقية الحقول...
	'input_type'      => $input_type,
    'input_url'       => $input_url,
    'rtsp_transport'  => $rtsp_transport,
    'input_file'      => $input_file,
    'file_loop'       => $file_loop,
    'file_re'         => $file_re,
    'input_folder'    => $input_folder,
    'folder_pattern'  => $folder_pattern,
    'folder_loop'     => $folder_loop,
    'folder_shuffle'  => $folder_shuffle,
    'os_api'          => $osapi,
    'video_name'      => $video_name,
    'video_index'     => $video_index,
    'audio_name'      => $audio_name,
    'audio_index'     => $audio_index,
    'app_audio_enabled' => $app_audio_enabled,
    'app_audio_name'  => $app_audio_name,
    'app_audio_index' => $app_audio_index,
    'app_audio_volume'=> $app_audio_volume,
    'mic_enabled'     => $mic_enabled,
    'mic_audio_name'  => $mic_audio_name,
    'mic_audio_index' => $mic_audio_index,
    'mic_audio_volume'=> $mic_audio_volume,
    'offset_x'        => $offset_x,
    'offset_y'        => $offset_y,
    'width'           => $width,
    'height'          => $height,
    'capture_mode'    => $capture_mode,
    'capture_backend' => $capture_backend,
    'window_title'    => $window_title,
    'monitor'         => $monitor_id,
    'monitor_x'       => $monitor_x,
    'monitor_y'       => $monitor_y,
    'monitor_width'   => $monitor_width,
    'monitor_height'  => $monitor_height,
    'out_mode'        => $out_mode,
    'out_type'        => $out_type,
    'target'          => $target,
    'hls_target'      => $hls_target,
    'hls_time'        => $hls_time,
    'hls_list_size'   => $hls_list_size,
    'hls_segment_filename' => $hls_segment_filename,
    'hls_master_name' => $hls_master_name,
    'abr_enabled'     => $abr_enabled,
    'abr_profiles'    => $abr_profiles,
    'preset'          => $preset,
    'tune'            => $tune,
    'resolution'      => $resolution,
    'fps'             => $fps,
    'vbit'            => $vbit,
    'abit'            => $abit,
    'logo_path'       => $logo_path,
    'auto_restart'    => $auto_restart,
    'restart_attempts'=> 0,
    'last_restart_ts' => 0,
    'started_at'      => time(),
    'pid'   => $pid,
    'stdout'=> LOG_DIR . '/' . $id . '.out.log',
    'stderr'=> LOG_DIR . '/' . $id . '.err.log',
];
save_cfg($cfg);
log_event($id, 'INFO', 'Channel started');
// اكتب ملف PID مستقل حتى لو JSON ما انحفظ
// خزّن PID و MARKER في ملف مستقل
write_pid_file($id, [
    'id'     => $id,
    'title'  => $title,
    'pid'    => (int)$pid,
    'marker' => $marker,
    'ts'     => time(),
]);


echo json_encode(['ok'=> $pid>0, 'pid'=>$pid, 'marker'=>$marker, 'msg'=>$msg, 'channel'=>$cfg['channels'][$id]], JSON_UNESCAPED_UNICODE);

        exit;
    }

   if ($_GET['api'] === 'stop_channel' && $_SERVER['REQUEST_METHOD']==='POST') {
    $raw = [];
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
        $raw = json_decode(file_get_contents('php://input'), true) ?: [];
    }
    $data = array_merge($_POST, is_array($raw) ? $raw : []);
    $id = $data['id'] ?? '';
    if (!isset($cfg['channels'][$id])) { 
        echo json_encode(['ok'=>false,'msg'=>'Channel not found']); 
        exit; 
    }

    $killed = false;
    $msg = '';
    
    // محاولة 1: قتل العملية بالـ PID المحفوظ
    $pid = (int)($cfg['channels'][$id]['pid'] ?? 0);
    if ($pid > 0 && is_pid_running($pid)) {
        [$success, $killMsg] = kill_pid($pid);
        if ($success) {
            $killed = true;
            $msg = "تم إيقاف العملية PID=$pid";
        } else {
            $msg = "فشل إيقاف PID=$pid: " . $killMsg;
        }
    }
    
    // محاولة 2: البحث عن PID عبر marker (Windows)
    if (!$killed && is_windows() && !empty($cfg['channels'][$id]['marker'])) {
        $foundPid = win_find_pid_by_marker($cfg['channels'][$id]['marker']);
        if ($foundPid > 0 && is_pid_running($foundPid)) {
            [$success, $killMsg] = kill_pid($foundPid);
            if ($success) {
                $killed = true;
                $msg = "تم إيقاف العملية PID=$foundPid (عبر marker)";
            }
        }
    }
    
    // محاولة 3: البحث عن جميع عمليات ffmpeg المرتبطة بالقناة (fallback)
    if (!$killed) {
        if (is_windows()) {
            // البحث عن عمليات ffmpeg.exe التي قد تكون مرتبطة
            $cmd = 'wmic process where "name=\'ffmpeg.exe\'" get ProcessId,CommandLine 2>NUL';
            $out = [];
            @exec($cmd, $out);
            foreach ($out as $line) {
                if (stripos($line, $id) !== false || (!empty($cfg['channels'][$id]['marker']) && stripos($line, $cfg['channels'][$id]['marker']) !== false)) {
                    if (preg_match('/\b(\d+)\b/', $line, $m)) {
                        $foundPid = (int)$m[1];
                        if ($foundPid > 0) {
                            [$success, $killMsg] = kill_pid($foundPid);
                            if ($success) {
                                $killed = true;
                                $msg = "تم إيقاف العملية PID=$foundPid (عبر البحث)";
                                break;
                            }
                        }
                    }
                }
            }
        } else {
            // Linux/macOS: البحث عن عمليات ffmpeg المرتبطة
            $cmd = "ps aux | grep '[f]fmpeg.*$id'";
            $out = [];
            @exec($cmd, $out);
            foreach ($out as $line) {
                if (preg_match('/^\S+\s+(\d+)/', $line, $m)) {
                    $foundPid = (int)$m[1];
                    if ($foundPid > 0) {
                        [$success, $killMsg] = kill_pid($foundPid);
                        if ($success) {
                            $killed = true;
                            $msg = "تم إيقاف العملية PID=$foundPid";
                            break;
                        }
                    }
                }
            }
        }
    }

    // تحديث حالة القناة
    $cfg['channels'][$id]['pid'] = 0;
    if (isset($cfg['channels'][$id]['marker'])) {
        unset($cfg['channels'][$id]['marker']);
    }
    // منع إعادة التشغيل التلقائي بعد الإيقاف اليدوي
    $cfg['channels'][$id]['auto_restart'] = false;
    $cfg['channels'][$id]['last_restart_ts'] = time();
    save_cfg($cfg);
    
    // حذف جميع ملفات playlist_ من مجلد logs
    delete_playlist_files();
    
    // حذف ملف PID
    $pidFile = PID_DIR . "/$id.pid";
    if (file_exists($pidFile)) {
        @unlink($pidFile);
    }
    log_event($id, 'INFO', 'Channel stopped');

    echo json_encode([
        'ok' => $killed || $pid <= 0, // نجح إذا قتلنا العملية أو لم تكن هناك عملية
        'msg' => $killed ? $msg : ($pid <= 0 ? 'القناة متوقفة بالفعل' : 'لم يتم العثور على العملية أو فشل الإيقاف')
    ], JSON_UNESCAPED_UNICODE); 
    exit;
}

if ($_GET['api'] === 'restart_channel' && $_SERVER['REQUEST_METHOD']==='POST') {
    $raw = [];
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
        $raw = json_decode(file_get_contents('php://input'), true) ?: [];
    }
    $data = array_merge($_POST, is_array($raw) ? $raw : []);
    $id = $data['id'] ?? '';
    if (!isset($cfg['channels'][$id])) { echo json_encode(['ok'=>false,'msg'=>'Channel not found']); exit; }
    $ch = $cfg['channels'][$id];

    $app_audio_enabled = !empty($ch['app_audio_enabled']);
    $mic_enabled = !empty($ch['mic_enabled']);
    $app_audio_name = $ch['app_audio_name'] ?? '';
    $mic_audio_name = $ch['mic_audio_name'] ?? ($ch['audio_name'] ?? '');
    $app_audio_index = (int)($ch['app_audio_index'] ?? 0);
    $mic_audio_index = (int)($ch['mic_audio_index'] ?? ($ch['audio_index'] ?? 0));
    $app_audio_volume = sanitize_volume_percent($ch['app_audio_volume'] ?? 100, 100);
    $mic_audio_volume = sanitize_volume_percent($ch['mic_audio_volume'] ?? 100, 100);
    $capture_backend = sanitize_capture_backend((string)($ch['capture_backend'] ?? 'gdigrab'));
    $window_title = sanitize_window_title((string)($ch['window_title'] ?? ''));

    $audioSources = [];
    $audioPrimaryIndex = null;
    $logoInputIndex = 1;
    if (($ch['input_type'] ?? 'device') === 'screen') {
        $audioInputCount = 0;
        if ($app_audio_enabled && $app_audio_name !== '') {
            $audioInputCount++;
            $audioSources['app'] = [
                'enabled' => true,
                'index' => $audioInputCount,
                'volume' => volume_percent_to_float($app_audio_volume),
            ];
            $audioPrimaryIndex = $audioInputCount;
        }
        if ($mic_enabled && $mic_audio_name !== '') {
            $audioInputCount++;
            $audioSources['mic'] = [
                'enabled' => true,
                'index' => $audioInputCount,
                'volume' => volume_percent_to_float($mic_audio_volume),
            ];
            if ($audioPrimaryIndex === null) $audioPrimaryIndex = $audioInputCount;
        }
        $logoInputIndex = 1 + $audioInputCount;
    }

    $pid = (int)($ch['pid'] ?? 0);
    if ($pid > 0 && is_pid_running($pid)) {
        kill_pid($pid);
    } elseif (is_windows() && !empty($ch['marker'])) {
        $foundPid = win_find_pid_by_marker($ch['marker']);
        if ($foundPid > 0 && is_pid_running($foundPid)) {
            kill_pid($foundPid);
        }
    }

    [$bin, $io] = build_ffmpeg_io($cfg, [
        'channel_id'     => $id,
        'input_type'     => $ch['input_type']     ?? 'device',
        'input_url'      => $ch['input_url']      ?? '',
        'rtsp_transport' => $ch['rtsp_transport'] ?? 'tcp',
        'input_file'     => $ch['input_file']     ?? '',
        'file_loop'      => $ch['file_loop']      ?? false,
        'file_re'        => $ch['file_re']        ?? true,
        'input_folder'   => $ch['input_folder']   ?? '',
        'folder_pattern' => $ch['folder_pattern'] ?? '*.mp4,*.mkv,*.avi,*.mov,*.flv',
        'folder_loop'    => $ch['folder_loop']    ?? true,
        'folder_shuffle' => $ch['folder_shuffle'] ?? false,
        'os_api'         => $ch['os_api']         ?? 'dshow',
        'video_name'     => $ch['video_name']     ?? '',
        'video_index'    => (int)($ch['video_index'] ?? 0),
        'audio_name'     => $ch['audio_name']     ?? '',
        'audio_index'    => (int)($ch['audio_index'] ?? 0),
        'app_audio_enabled' => $app_audio_enabled,
        'app_audio_name' => $app_audio_name,
        'app_audio_index' => $app_audio_index,
        'mic_enabled' => $mic_enabled,
        'mic_audio_name' => $mic_audio_name,
        'mic_audio_index' => $mic_audio_index,
        'resolution'     => $ch['resolution']     ?? '',
        'capture_mode'   => $ch['capture_mode']   ?? 'custom',
        'capture_backend'=> $capture_backend,
        'window_title'   => $window_title,
        'monitor'        => $ch['monitor']        ?? 'monitor1',
        'monitor_x'      => $ch['monitor_x']      ?? 0,
        'monitor_y'      => $ch['monitor_y']      ?? 0,
        'monitor_width'  => $ch['monitor_width']  ?? 1920,
        'monitor_height' => $ch['monitor_height'] ?? 1080,
        'offset_x'       => $ch['offset_x']       ?? 0,
        'offset_y'       => $ch['offset_y']       ?? 0,
        'width'          => $ch['width']          ?? 1280,
        'height'         => $ch['height']         ?? 720,
        'in_fps'         => (int)($ch['fps'] ?? 30),
    ]);

    $tail = build_ffmpeg_outputs([
        'mode'       => $ch['out_mode']   ?? 'rtmp',
        'type'       => $ch['out_type']   ?? 'rtmp',
        'target'     => $ch['target']     ?? 'output.mp4',
        'hls_target' => $ch['hls_target'] ?? '',
        'resolution' => $ch['resolution'] ?? '',
        'fps'        => $ch['fps']        ?? 30,
        'vbit'       => $ch['vbit']       ?? '2500k',
        'abit'       => $ch['abit']       ?? '128k',
        'logo_path'  => $ch['logo_path']  ?? '',
        'preset'     => $ch['preset']     ?? 'ultrafast',
        'tune'       => $ch['tune']       ?? 'zerolatency',
        'hls_time'   => $ch['hls_time']   ?? 4,
        'hls_list_size' => $ch['hls_list_size'] ?? 6,
        'hls_flags'  => $ch['hls_flags']  ?? 'delete_segments+independent_segments+program_date_time',
        'hls_segment_filename' => $ch['hls_segment_filename'] ?? '',
        'hls_master_name' => $ch['hls_master_name'] ?? 'master.m3u8',
        'abr_enabled' => $ch['abr_enabled'] ?? false,
        'abr_profiles' => $ch['abr_profiles'] ?? [],
    ], [
        'input_type' => $ch['input_type'] ?? 'device',
        'audio_sources' => $audioSources,
        'audio_primary_index' => $audioPrimaryIndex,
        'logo_input_index' => $logoInputIndex,
    ]);

    [$newPid, $msg] = start_ffmpeg_detached($cfg, $bin, $io, $tail, $id);
    $marker = '';
    if (preg_match('/MARKER=([^\r\n]+)/', (string)$msg, $m)) { $marker = trim($m[1]); }

    $cfg['channels'][$id]['pid'] = (int)$newPid;
    if ($marker !== '') $cfg['channels'][$id]['marker'] = $marker;
    $cfg['channels'][$id]['started_at'] = time();
    $cfg['channels'][$id]['restart_attempts'] = 0;
    $cfg['channels'][$id]['last_restart_ts'] = 0;
    save_cfg($cfg);
    write_pid_file($id, [
        'id'     => $id,
        'title'  => $cfg['channels'][$id]['title'] ?? $id,
        'pid'    => (int)$newPid,
        'marker' => $cfg['channels'][$id]['marker'] ?? '',
        'ts'     => time(),
    ]);
    log_event($id, 'WARNING', 'Manual restart triggered');

    echo json_encode(['ok'=> $newPid>0, 'pid'=>$newPid, 'marker'=>$marker]); exit;
}


if ($_GET['api'] === 'read_log') {
    $id   = $_GET['id'] ?? '';
    $type = $_GET['type'] ?? 'err'; // out|err|ffmpeg|events|health
    if ($id === '') { echo json_encode(['ok'=>false,'msg'=>'Missing id']); exit; }

    // نحدد المسار مباشرة بالاسم
    if ($type === 'ffmpeg') {
        $file = LOG_DIR_FFMPEG . '/' . $id . '.ffmpeg.log';
    } elseif ($type === 'events') {
        $file = LOG_DIR_EVENTS . '/' . $id . '.event.log';
    } elseif ($type === 'health') {
        $file = LOG_DIR_HEALTH . '/' . $id . '.health.log';
    } else {
        $file = $type === 'out'
            ? (LOG_DIR . '/' . $id . '.out.log')
            : (LOG_DIR . '/' . $id . '.err.log');
    }

    if (!is_file($file)) { echo json_encode(['ok'=>false,'msg'=>'Log not found']); exit; }
    $txt = @file_get_contents($file) ?: '';
    echo json_encode(['ok'=>true,'log'=>$txt], JSON_UNESCAPED_UNICODE); exit;
}

if ($_GET['api'] === 'delete_channel' && $_SERVER['REQUEST_METHOD']==='POST') {
    $id = $_POST['id'] ?? '';
    if (!isset($cfg['channels'][$id])) {
		    unset($cfg['channels'][$id]); 
	save_cfg($cfg);
    @unlink(PID_DIR . "/$id.pid");
@unlink(LOG_DIR . "/$id.out.log");
@unlink(LOG_DIR . "/$id.err.log");
    @unlink(LOG_DIR_FFMPEG . "/$id.ffmpeg.log");
    @unlink(LOG_DIR_FFMPEG . "/$id.offset.json");
    @unlink(LOG_DIR_EVENTS . "/$id.event.log");
    @unlink(LOG_DIR_HEALTH . "/$id.health.log");

    // حذف جميع ملفات playlist_ من مجلد logs
    delete_playlist_files();

    echo json_encode(['ok'=>true]); exit;
	} else {
		$pid = (int)($cfg['channels'][$id]['pid'] ?? 0);
    if ($pid <= 0 && is_windows() && !empty($cfg['channels'][$id]['marker'])) {
        $pid = win_find_pid_by_marker($cfg['channels'][$id]['marker']);
    }
    if ($pid > 0) { kill_pid($pid); }
    unset($cfg['channels'][$id]); 
	save_cfg($cfg);
@unlink(PID_DIR . "/$id.pid");
@unlink(LOG_DIR . "/$id.out.log");
@unlink(LOG_DIR . "/$id.err.log");
@unlink(LOG_DIR_FFMPEG . "/$id.ffmpeg.log");
@unlink(LOG_DIR_FFMPEG . "/$id.offset.json");
@unlink(LOG_DIR_EVENTS . "/$id.event.log");
@unlink(LOG_DIR_HEALTH . "/$id.health.log");
@unlink(LOG_DIR_PRESETS . "/$id.json");
cleanup_previews($id, 0);
@unlink(LOG_DIR_PRESETS . "/$id.json");
cleanup_previews($id, 0);
@unlink(LOG_DIR_PRESETS . "/$id.json");
if (is_dir(LOG_DIR_PREVIEW . "/$id")) {
    foreach (glob(LOG_DIR_PREVIEW . "/$id/*") ?: [] as $pf) @unlink($pf);
    @rmdir(LOG_DIR_PREVIEW . "/$id");
}
@unlink(LOG_DIR_PRESETS . "/$id.json");
if (is_dir(LOG_DIR_PREVIEW . "/$id")) {
    foreach (glob(LOG_DIR_PREVIEW . "/$id/*") ?: [] as $pf) @unlink($pf);
    @rmdir(LOG_DIR_PREVIEW . "/$id");
}

    // حذف جميع ملفات playlist_ من مجلد logs
    delete_playlist_files();

    echo json_encode(['ok'=>true]); exit;
		
		}
		echo json_encode(['ok'=>false,'msg'=>'Channel not found']); 
		exit; 
;
}

if ($_GET['api'] === 'start_saved' && $_SERVER['REQUEST_METHOD']==='POST') {
    $id = $_POST['id'] ?? '';
    if (!isset($cfg['channels'][$id])) { echo json_encode(['ok'=>false,'msg'=>'Channel not found']); exit; }
    $ch = $cfg['channels'][$id];

    $app_audio_enabled = !empty($ch['app_audio_enabled']);
    $mic_enabled = !empty($ch['mic_enabled']);
    $app_audio_name = $ch['app_audio_name'] ?? '';
    $mic_audio_name = $ch['mic_audio_name'] ?? ($ch['audio_name'] ?? '');
    $app_audio_index = (int)($ch['app_audio_index'] ?? 0);
    $mic_audio_index = (int)($ch['mic_audio_index'] ?? ($ch['audio_index'] ?? 0));
    $app_audio_volume = sanitize_volume_percent($ch['app_audio_volume'] ?? 100, 100);
    $mic_audio_volume = sanitize_volume_percent($ch['mic_audio_volume'] ?? 100, 100);
    $capture_backend = sanitize_capture_backend((string)($ch['capture_backend'] ?? 'gdigrab'));
    $window_title = sanitize_window_title((string)($ch['window_title'] ?? ''));

    $audioSources = [];
    $audioPrimaryIndex = null;
    $logoInputIndex = 1;
    if (($ch['input_type'] ?? 'device') === 'screen') {
        $audioInputCount = 0;
        if ($app_audio_enabled && $app_audio_name !== '') {
            $audioInputCount++;
            $audioSources['app'] = [
                'enabled' => true,
                'index' => $audioInputCount,
                'volume' => volume_percent_to_float($app_audio_volume),
            ];
            $audioPrimaryIndex = $audioInputCount;
        }
        if ($mic_enabled && $mic_audio_name !== '') {
            $audioInputCount++;
            $audioSources['mic'] = [
                'enabled' => true,
                'index' => $audioInputCount,
                'volume' => volume_percent_to_float($mic_audio_volume),
            ];
            if ($audioPrimaryIndex === null) $audioPrimaryIndex = $audioInputCount;
        }
        $logoInputIndex = 1 + $audioInputCount;
    }

    // ابنِ سطر الإدخال من القيم المحفوظة
    [$bin, $io] = build_ffmpeg_io($cfg, [
        'channel_id'     => $id, // إضافة معرف القناة للبحث عن ملف JSON
        'input_type'     => $ch['input_type']     ?? 'device',
        'input_url'      => $ch['input_url']      ?? '',
        'rtsp_transport' => $ch['rtsp_transport'] ?? 'tcp',
        'input_file'     => $ch['input_file']     ?? '',
        'file_loop'      => $ch['file_loop']      ?? false,
        'file_re'        => $ch['file_re']        ?? true,
        'input_folder'   => $ch['input_folder']   ?? '',
        'folder_pattern' => $ch['folder_pattern'] ?? '*.mp4,*.mkv,*.avi,*.mov,*.flv',
        'folder_loop'    => $ch['folder_loop']    ?? true,
        'folder_shuffle' => $ch['folder_shuffle'] ?? false,
        'os_api'         => $ch['os_api']         ?? 'dshow',
        'video_name'     => $ch['video_name']     ?? '',
        'video_index'    => (int)($ch['video_index'] ?? 0),
        'audio_name'     => $ch['audio_name']     ?? '',
        'audio_index'    => (int)($ch['audio_index'] ?? 0),
        'app_audio_enabled' => $app_audio_enabled,
        'app_audio_name' => $app_audio_name,
        'app_audio_index' => $app_audio_index,
        'mic_enabled' => $mic_enabled,
        'mic_audio_name' => $mic_audio_name,
        'mic_audio_index' => $mic_audio_index,
        // تمرير الدقة يفيد dshow لو رغبت
        'resolution'     => $ch['resolution']     ?? '',
        'capture_mode'   => $ch['capture_mode']   ?? 'custom',
        'capture_backend'=> $capture_backend,
        'window_title'   => $window_title,
        'monitor'        => $ch['monitor']        ?? 'monitor1',
        'monitor_x'      => $ch['monitor_x']      ?? 0,
        'monitor_y'      => $ch['monitor_y']      ?? 0,
        'monitor_width'  => $ch['monitor_width']  ?? 1920,
        'monitor_height' => $ch['monitor_height'] ?? 1080,
        'offset_x'       => $ch['offset_x']       ?? 0,
        'offset_y'       => $ch['offset_y']       ?? 0,
        'width'          => $ch['width']          ?? 1280,
        'height'         => $ch['height']         ?? 720,
        'in_fps'         => (int)($ch['fps'] ?? 30),
    ]);

    // وابنِ الإخراج من القيم المحفوظة
    $tail = build_ffmpeg_outputs([
        'mode'       => $ch['out_mode']   ?? 'rtmp',
        'type'       => $ch['out_type']   ?? 'rtmp',
        'target'     => $ch['target']     ?? 'output.mp4',
        'hls_target' => $ch['hls_target'] ?? '',
        'resolution' => $ch['resolution'] ?? '',
        'fps'        => $ch['fps']        ?? 30,
        'vbit'       => $ch['vbit']       ?? '2500k',
        'abit'       => $ch['abit']       ?? '128k',
        'logo_path'  => $ch['logo_path']  ?? '',
        'preset'     => $ch['preset']     ?? 'ultrafast',
        'tune'       => $ch['tune']       ?? 'zerolatency',
        'hls_time'   => $ch['hls_time']   ?? 4,
        'hls_list_size' => $ch['hls_list_size'] ?? 6,
        'hls_flags'  => $ch['hls_flags']  ?? 'delete_segments+independent_segments+program_date_time',
        'hls_segment_filename' => $ch['hls_segment_filename'] ?? '',
        'hls_master_name' => $ch['hls_master_name'] ?? 'master.m3u8',
        'abr_enabled' => $ch['abr_enabled'] ?? false,
        'abr_profiles' => $ch['abr_profiles'] ?? [],
    ], [
        'input_type' => $ch['input_type'] ?? 'device',
        'audio_sources' => $audioSources,
        'audio_primary_index' => $audioPrimaryIndex,
        'logo_input_index' => $logoInputIndex,
    ]);

    // شغّل ffmpeg (مخفيّ على ويندوز) وخزّن PID و MARKER
    [$pid,$msg] = start_ffmpeg_detached($cfg, $bin, $io, $tail, $id);
    $marker = '';
    if (preg_match('/MARKER=([^\r\n]+)/', (string)$msg, $m)) { $marker = trim($m[1]); }

    $cfg['channels'][$id]['pid'] = (int)$pid;
    if ($marker !== '') $cfg['channels'][$id]['marker'] = $marker;
    $cfg['channels'][$id]['started_at'] = time();
    $cfg['channels'][$id]['restart_attempts'] = 0;
    $cfg['channels'][$id]['last_restart_ts'] = 0;
    save_cfg($cfg);

    // حدّث ملف PID
    write_pid_file($id, [
        'id'     => $id,
        'title'  => $cfg['channels'][$id]['title'] ?? $id,
        'pid'    => (int)$pid,
        'marker' => $cfg['channels'][$id]['marker'] ?? '',
        'ts'     => time(),
    ]);
    log_event($id, 'INFO', 'Channel started (saved config)');

    echo json_encode(['ok'=> $pid>0, 'pid'=>$pid, 'marker'=>$marker]); exit;
}
    if ($_GET['api'] === 'logout' && $_SERVER['REQUEST_METHOD']==='POST') {
        // امسح بيانات الجلسة الحالية
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time()-42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        echo json_encode(['ok'=>true]); 
        exit;
    }


    echo json_encode(['ok'=>false,'msg'=>'Unknown API']); exit;
}

// ---------- HTML UI ----------
$rawView = strtolower((string)($_GET['view'] ?? 'settings'));
$rawView = preg_replace('/[^a-z_]/', '', $rawView);
$allowedViews = ['stats', 'paths', 'settings', 'create', 'channels', 'logs', 'obs'];
$view = in_array($rawView, $allowedViews, true) ? $rawView : 'settings';
$renderView = ($view === 'create') ? 'settings' : $view;
$pageTitles = [
    'stats' => 'إحصائيات البث',
    'paths' => 'مسارات البرامج',
    'settings' => 'إعدادات البث',
    'create' => 'إنشاء قناة جديدة',
    'channels' => 'القنوات العاملة',
    'logs' => 'السجلات',
    'obs' => 'OBS Window Streaming',
];
$pageTitle = $pageTitles[$view] ?? 'إدارة البث المباشر';

// تحميل بيانات الأجهزة مرة واحدة (تستخدم في صفحة الإعدادات/الإنشاء)
[$videoList, $audioList, $os_api] = list_devices($cfg);

// تحضير إحصائيات البث عند الحاجة فقط
$stats = [];
if ($renderView === 'stats') {
    $channels = $cfg['channels'] ?? [];
    $totalChannels = count($channels);
    $runningChannels = 0;
    $hlsChannels = 0;
    $rtmpChannels = 0;
    $lastStartTs = 0;
    foreach ($channels as $ch) {
        if (!empty($ch['pid'])) $runningChannels++;
        $mode = strtolower((string)($ch['out_mode'] ?? 'rtmp'));
        if ($mode === 'hls' || $mode === 'both') $hlsChannels++;
        if ($mode === 'rtmp' || $mode === 'both') $rtmpChannels++;
        $lastStartTs = max($lastStartTs, (int)($ch['started_at'] ?? 0));
    }
    $logFileCount = 0;
    $logBytes = 0;
    $logLastTs = 0;
    if (is_dir(LOG_DIR)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(LOG_DIR, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $logFileCount++;
                $logBytes += $file->getSize();
                $logLastTs = max($logLastTs, $file->getMTime());
            }
        }
    }
    $stats = [
        'total' => $totalChannels,
        'running' => $runningChannels,
        'stopped' => max(0, $totalChannels - $runningChannels),
        'hls' => $hlsChannels,
        'rtmp' => $rtmpChannels,
        'auto_restart' => !empty($cfg['auto_restart_enabled']),
        'last_start' => $lastStartTs ? date('Y-m-d H:i:s', $lastStartTs) : '—',
        'log_files' => $logFileCount,
        'log_size' => format_bytes($logBytes),
        'log_last' => $logLastTs ? date('Y-m-d H:i:s', $logLastTs) : '—',
    ];
}

// تحديد الصفحة النشطة للـ sidebar
$active = $view;
$brandTitle = 'إدارة البث المباشر';

// تحميل Sidebar
require __DIR__ . '/sidebar.php';

// تحميل Assets Loader
require __DIR__ . '/assets_loader.php';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>🎛️ مدير البث - <?= esc($pageTitle) ?></title>

<!-- CSS Files -->
<link rel="stylesheet" href="css/stream_manager.css?v=<?= filemtime(__DIR__ . '/css/stream_manager.css') ?>">

<style>
/* تحسينات إضافية للثيم */
body {
  margin: 0;
  padding: 0;
  overflow-x: hidden;
  overflow-y: auto;
}

/* التأكد من أن المحتوى لا يتداخل مع Sidebar */
.main-content-wrapper {
  margin-right: var(--sidebar-width, 280px);
  transition: margin-right 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  min-height: 100vh;
}

.app-sidebar.collapsed ~ .main-content-wrapper {
  margin-right: var(--sidebar-collapsed-width, 80px);
}

@media (max-width: 1024px) {
  .main-content-wrapper {
    margin-right: 0;
  }
}

/* تحسين الأزرار */
.btn-primary {
  background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
  color: white;
  box-shadow: 0 4px 15px rgba(99, 102, 241, 0.4);
  border: none;
}

.btn-primary:hover {
  transform: translateY(-2px);
  box-shadow: 0 8px 25px rgba(99, 102, 241, 0.6);
}

/* تحسين حقول الإدخال */
.input:focus,
.select:focus {
  outline: none;
  border-color: var(--primary);
  box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
}

/* تحسين Toast */
.toast-wrap {
  z-index: 10000;
}

/* تحسين الجداول */
table.tbl tbody tr {
  transition: background-color 0.2s ease;
}

table.tbl tbody tr:hover {
  background: var(--bg-hover);
}

/* Capture overlay + modal */
.capture-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.55);
  z-index: 99999;
  cursor: crosshair;
  display: none;
  pointer-events: none;
}
.capture-overlay.active {
  display: block;
  pointer-events: auto;
}
.capture-selection {
  position: absolute;
  border: 2px dashed #22d3ee;
  background: rgba(34, 211, 238, 0.15);
  box-shadow: 0 0 0 1px rgba(34, 211, 238, 0.6);
}
.capture-hint {
  position: fixed;
  top: 16px;
  left: 50%;
  transform: translateX(-50%);
  background: rgba(15, 23, 42, 0.9);
  color: #e2e8f0;
  padding: 8px 14px;
  border-radius: 10px;
  font-size: 14px;
  z-index: 100000;
}
.capture-modal {
  position: fixed;
  inset: 0;
  display: none;
  align-items: center;
  justify-content: center;
  z-index: 100001;
  background: rgba(0, 0, 0, 0.6);
  pointer-events: none;
}
.capture-modal.active {
  display: flex;
  pointer-events: auto;
}
.capture-modal .modal-card {
  background: #0f172a;
  border: 1px solid rgba(148, 163, 184, 0.2);
  border-radius: 14px;
  padding: 18px;
  width: min(560px, 92vw);
  color: #e2e8f0;
}
.capture-modal .modal-card img {
  max-width: 100%;
  border-radius: 8px;
  border: 1px solid rgba(148, 163, 184, 0.3);
}

.audio-meter {
  width: 110px;
  height: 8px;
  background: rgba(148, 163, 184, 0.2);
  border-radius: 999px;
  overflow: hidden;
}
.audio-meter-fill {
  height: 100%;
  width: 0%;
  background: linear-gradient(90deg, #10b981, #f59e0b, #ef4444);
  transition: width 0.2s ease;
}
.audio-status {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
}
</style>
</head>

<body class="font-arabic">
<!-- Toast container -->
<div id="toastBox" class="toast-wrap"></div>

<!-- Capture overlay -->
<div id="captureOverlay" class="capture-overlay hidden" tabindex="-1" aria-hidden="true">
  <div class="capture-overlay-hint">اسحب لتحديد منطقة — ESC للإلغاء</div>
  <div id="captureSelection" class="capture-selection"></div>
</div>

<!-- Capture confirmation modal -->
<div id="captureConfirmModal" class="capture-modal hidden" aria-hidden="true">
  <div class="capture-modal-card">
    <h3 class="h-title">تأكيد منطقة الالتقاط</h3>
    <div class="capture-modal-body">
      <div id="captureConfirmText" class="subtle"></div>
    </div>
    <div class="capture-modal-actions">
      <button class="btn btn-primary" onclick="RegionOverlay.confirmSelection()">تأكيد</button>
      <button class="btn btn-outline" onclick="RegionOverlay.redoSelection()">إعادة تحديد</button>
      <button class="btn btn-outline" onclick="RegionOverlay.cancelSelection()">إلغاء</button>
    </div>
  </div>
</div>

<!-- Preview modal -->
<div id="previewModal" class="capture-modal hidden" aria-hidden="true">
  <div class="capture-modal-card">
    <h3 class="h-title">Preview Frame</h3>
    <div class="capture-modal-body">
      <img id="previewImage" class="preview-image" alt="Preview frame" />
    </div>
    <div class="capture-modal-actions">
      <button class="btn btn-outline" onclick="PreviewFrame.close()">إغلاق</button>
    </div>
  </div>
</div>

<div class="main-content-wrapper">
<main class="container-page">
  <!-- Header -->
<header class="mb-6 flex items-start justify-between gap-4">
  <div>
    <h1 class="text-2xl md:text-3xl font-bold flex items-center gap-3">
      <span>🎛️ مدير البث</span>
      <span class="text-base md:text-lg text-slate-400">FFmpeg + Nginx</span>
    </h1>
    <p class="subtle mt-1">
      النظام: <b><?= esc(is_windows()?'Windows (dshow)':(is_macos()?'macOS (avfoundation)':'Linux (v4l2/alsa)')) ?></b>
      <span class="badge" id="devStatus">الأجهزة محمّلة</span>
    </p>
    <p class="subtle mt-1">الصفحة الحالية: <b><?= esc($pageTitle) ?></b></p>
  </div>

</header>

  <?php if ($renderView === 'stats'): ?>
  <section class="card mb-5">
    <h3 class="h-title">📊 إحصائيات البث</h3>
    <div class="overflow-auto">
      <table class="tbl">
        <tbody>
          <tr><td>إجمالي القنوات</td><td><?= esc($stats['total'] ?? 0) ?></td></tr>
          <tr><td>القنوات العاملة</td><td><?= esc($stats['running'] ?? 0) ?></td></tr>
          <tr><td>القنوات المتوقفة</td><td><?= esc($stats['stopped'] ?? 0) ?></td></tr>
          <tr><td>قنوات RTMP</td><td><?= esc($stats['rtmp'] ?? 0) ?></td></tr>
          <tr><td>قنوات HLS</td><td><?= esc($stats['hls'] ?? 0) ?></td></tr>
          <tr><td>إعادة التشغيل التلقائي</td><td><?= !empty($stats['auto_restart']) ? 'مفعلة' : 'متوقفة' ?></td></tr>
          <tr><td>آخر تشغيل لقناة</td><td><?= esc($stats['last_start'] ?? '—') ?></td></tr>
          <tr><td>عدد ملفات السجلات</td><td><?= esc($stats['log_files'] ?? 0) ?></td></tr>
          <tr><td>حجم السجلات</td><td><?= esc($stats['log_size'] ?? '0 B') ?></td></tr>
          <tr><td>آخر تحديث للسجلات</td><td><?= esc($stats['log_last'] ?? '—') ?></td></tr>
        </tbody>
      </table>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($renderView === 'paths'): ?>
  <!-- Paths -->
  <section class="card mb-5">
    <h3 class="h-title">⚙️ مسارات البرامج</h3>
    <div class="grid-gap grid-cols-1 md:grid-cols-2">
      <div>
        <label class="block text-sm mb-1">مسار FFmpeg:</label>
        <input id="ffmpeg_path" class="input" value="<?= esc($cfg['ffmpeg_path']) ?>" placeholder="C:\ffmpeg\bin\ffmpeg.exe أو /usr/bin/ffmpeg" />
        <div class="flex items-center gap-2 mt-3">
          <button class="btn btn-primary" onclick="savePaths()">حفظ المسارات</button>
          <button class="btn btn-outline" onclick="testFF()">اختبار FFmpeg</button>
        </div>
        <pre id="ffTest" class="logbox mt-3 subtle"></pre>
      </div>
      <div>
        <label class="block text-sm mb-1">مسار Nginx:</label>
        <input id="nginx_bin" class="input" value="<?= esc($cfg['nginx_bin']) ?>" placeholder="C:\nginx\nginx.exe أو /usr/sbin/nginx" />
        <label class="block text-sm mt-3 mb-1">المجلد الأساسي (prefix -p):</label>
        <input id="nginx_prefix" class="input" value="<?= esc($cfg['nginx_prefix']) ?>" placeholder="C:\nginx أو /etc/nginx/" />
        <label class="block text-sm mt-3 mb-1">ملف الإعداد (conf -c):</label>
        <input id="nginx_conf" class="input" value="<?= esc($cfg['nginx_conf']) ?>" placeholder="conf\nginx.conf أو /etc/nginx/nginx.conf" />
        <label class="flex items-center gap-2 mt-3 mb-3">
          <input type="checkbox" id="auto_restart_enabled" <?= ($cfg['auto_restart_enabled'] ?? true) ? 'checked' : '' ?> class="w-4 h-4" />
          <span class="text-sm">تفعيل إعادة التشغيل التلقائي للقنوات</span>
        </label>
        <div class="grid-gap grid-cols-1 md:grid-cols-2">
          <div>
            <label class="block text-sm mb-1">مهلة إعادة التشغيل (ث):</label>
            <input id="restart_delay_seconds" type="number" min="1" value="<?= esc((string)($cfg['restart_delay_seconds'] ?? 5)) ?>" class="input" />
          </div>
          <div>
            <label class="block text-sm mb-1">الحد الأقصى للمحاولات:</label>
            <input id="max_restart_attempts" type="number" min="1" value="<?= esc((string)($cfg['max_restart_attempts'] ?? 5)) ?>" class="input" />
          </div>
          <div>
            <label class="block text-sm mb-1">Health stale (ث):</label>
            <input id="health_stale_seconds" type="number" min="5" value="<?= esc((string)($cfg['health_stale_seconds'] ?? 15)) ?>" class="input" />
          </div>
          <div>
            <label class="block text-sm mb-1">HLS Base Dir:</label>
            <input id="hls_base_dir" class="input" value="<?= esc($cfg['hls_base_dir'] ?? LOG_DIR_HLS) ?>" />
          </div>
          <div>
            <label class="block text-sm mb-1">Default HLS time:</label>
            <input id="hls_time_default" type="number" min="1" value="<?= esc((string)($cfg['hls_time'] ?? 4)) ?>" class="input" />
          </div>
          <div>
            <label class="block text-sm mb-1">Default HLS list size:</label>
            <input id="hls_list_size_default" type="number" min="2" value="<?= esc((string)($cfg['hls_list_size'] ?? 6)) ?>" class="input" />
          </div>
        </div>
        <div class="flex items-center gap-2 mt-3">
          <button class="btn btn-primary" onclick="nginxStart()" id="nginxStartBtn">
            <i class="fas fa-play"></i> تشغيل Nginx
          </button>
          <button class="btn btn-outline" onclick="nginxStop()" id="nginxStopBtn">
            <i class="fas fa-stop"></i> إيقاف Nginx
          </button>
          <span id="ngMsg" class="subtle"></span>
        </div>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($renderView === 'settings'): ?>
  <!-- New Channel -->
  <section class="card mb-5">
    <h3 class="h-title">🎥 إعدادات البث — إنشاء/تشغيل قناة جديدة</h3>

    <!-- Source type -->
    <div class="grid-gap grid-cols-1 lg:grid-cols-3">
      <div>
        <label class="block text-sm mb-1">مصدر الإدخال:</label>
        <select id="input_type" class="select" onchange="toggleInputMode()">
          <option value="device">أجهزة (كاميرا/مايك)</option>
          <option value="screen">التقاط الشاشة (gdigrab/dxgi)</option>
          <option value="url">رابط شبكة (URL)</option>
          <option value="file">ملف فيديو</option>
          <option value="folder">مجلد (عدة ملفات)</option>
        </select>
      </div>
      <div id="urlBox" class="hidden">
        <label class="block text-sm mb-1">رابط الإدخال (URL):</label>
        <input id="input_url" class="input" placeholder="rtsp://user:pass@ip/... أو https://...m3u8 أو rtmp://..." />
      </div>
      <div id="rtspBox" class="hidden">
        <label class="block text-sm mb-1">نقل RTSP:</label>
        <select id="rtsp_transport" class="select">
          <option value="tcp">TCP (أكثر ثباتًا)</option>
          <option value="udp">UDP</option>
        </select>
      </div>
      <div id="fileBox" class="hidden">
        <label class="block text-sm mb-1">مسار الملف:</label>
        <div class="flex items-center gap-2">
          <input id="input_file" type="text" class="input flex-1" placeholder="C:\videos\video.mp4 أو /path/to/video.mp4" />
          <button type="button" class="btn btn-outline" onclick="selectFileWithPath()">
            <i class="fas fa-folder-open"></i> اختر ملف
          </button>
        </div>
        <input type="file" id="fileInput" class="hidden" accept="video/*" onchange="handleFileSelect(this)" />
        <label class="flex items-center gap-2 mt-2">
          <input type="checkbox" id="file_loop" class="w-4 h-4" />
          <span class="text-sm">تكرار الملف (Loop)</span>
        </label>
        <label class="flex items-center gap-2 mt-2">
          <input type="checkbox" id="file_re" checked class="w-4 h-4" />
          <span class="text-sm">إعادة قراءة الملف (-re)</span>
        </label>
      </div>
      <div id="folderBox" class="hidden">
        <label class="block text-sm mb-1">مسار المجلد:</label>
        <div class="flex items-center gap-2">
          <input id="input_folder" type="text" class="input flex-1" placeholder="C:\videos\ أو /path/to/videos/" />
          <button type="button" class="btn btn-outline" onclick="selectFolderWithPath()">
            <i class="fas fa-folder"></i> اختر مجلد
          </button>
        </div>
        <input type="file" id="folderInput" class="hidden" webkitdirectory directory multiple onchange="handleFolderSelect(this)" />
        <label class="block text-sm mt-3 mb-1">نوع الملفات:</label>
        <input id="folder_pattern" class="input" value="*.mp4,*.mkv,*.avi,*.mov,*.flv" placeholder="*.mp4,*.mkv,*.avi" />
        <label class="flex items-center gap-2 mt-2">
          <input type="checkbox" id="folder_loop" checked class="w-4 h-4" />
          <span class="text-sm">تكرار المجلد (Loop)</span>
        </label>
        <label class="flex items-center gap-2 mt-2">
          <input type="checkbox" id="folder_shuffle" class="w-4 h-4" />
          <span class="text-sm">تشغيل عشوائي (Shuffle)</span>
        </label>
      </div>
    </div>

    <!-- IDs -->
    <div class="grid-gap grid-cols-1 lg:grid-cols-3 mt-4">
      <div>
        <label class="block text-sm mb-1">معرّف القناة:</label>
        <select id="ch_id" class="select" onchange="updateChannelInfo()">
          <option value="">— اختر القناة —</option>
          <?php for ($i = 1; $i <= 10; $i++): ?>
            <option value="ch<?= $i ?>">ch<?= $i ?></option>
          <?php endfor; ?>
        </select>
        <label class="block text-sm mt-3 mb-1">عنوان القناة:</label>
        <input id="ch_title" class="input" placeholder="سيتم ملؤه تلقائياً" readonly />
      </div>
    </div>

    <!-- Device box -->
    <div id="deviceBox" class="mt-4">
      <div class="grid-gap grid-cols-1 lg:grid-cols-3">
        <div id="videoDeviceBox">
          <label class="block text-sm mb-1">الكاميرا (Video):</label>
          <select id="video_name" class="select">
            <option value="">— اختر —</option>
            <?php foreach ($videoList as $d): ?>
              <option value="<?= esc($d['name']) ?>"><?= esc($d['label']) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($os_api==='dshow' || $os_api==='avfoundation'): ?>
            <label class="block text-sm mt-3 mb-1">فهرس الفيديو:</label>
            <input id="video_index" type="number" min="0" value="0" class="input" />
          <?php else: ?>
            <input id="video_index" type="hidden" value="0" />
          <?php endif; ?>
        </div>
        <div>
          <label class="block text-sm mb-1">المايك (اختياري):</label>
          <select id="audio_name" class="select">
            <option value="">— بدون صوت —</option>
            <?php foreach ($audioList as $d): ?>
              <option value="<?= esc($d['name']) ?>"><?= esc($d['label']) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($os_api==='dshow' || $os_api==='avfoundation'): ?>
            <label class="block text-sm mt-3 mb-1">فهرس الصوت:</label>
            <input id="audio_index" type="number" min="0" value="0" class="input" />
          <?php else: ?>
            <input id="audio_index" type="hidden" value="0" />
          <?php endif; ?>
        </div>
        <div class="subtle flex items-center mt-6">
          <span>💡 اختر “رابط” لأخذ البث من RTSP/HLS/RTMP/HTTP.</span>
        </div>
      </div>
    </div>

    <!-- Screen region box -->
    <div id="screenRegionBox" class="hidden mt-4">
      <div class="grid-gap grid-cols-1 lg:grid-cols-4">
        <div>
          <label class="block text-sm mb-1">Capture Mode:</label>
          <select id="capture_mode" class="select" onchange="CaptureModes.onModeChange()">
            <option value="fullscreen">Full Screen</option>
            <option value="window">Window</option>
            <option value="custom" selected>Custom Region</option>
          </select>
        </div>
        <div>
          <label class="block text-sm mb-1">الشاشة:</label>
          <select id="monitor_select" class="select" onchange="MonitorManager.onMonitorChange()">
            <option value="monitor1">Monitor 1</option>
          </select>
          <div class="flex items-center gap-2 mt-2">
            <button type="button" class="btn btn-outline" id="detectMonitorBtn">اكتشاف الشاشة</button>
            <button type="button" class="btn btn-outline" id="addMonitorBtn">إضافة شاشة</button>
            <button type="button" class="btn btn-outline" id="saveMonitorsBtn">حفظ الشاشات</button>
          </div>
        </div>
        <div>
          <label class="block text-sm mb-1">Window Preset:</label>
          <select id="window_preset" class="select" onchange="CaptureModes.applyWindowPreset()">
            <option value="1280x720">1280x720 (Centered)</option>
            <option value="1920x1080">1920x1080 (Centered)</option>
            <option value="pip">Picture-in-Picture</option>
          </select>
        </div>
        <div class="flex items-end gap-2">
          <button type="button" class="btn btn-primary" id="selectCaptureBtnEn" onclick="safeOpenRegionOverlay()">Select Capture Area</button>
          <button type="button" class="btn btn-outline" id="selectCaptureBtn" onclick="safeOpenRegionOverlay()">تحديد منطقة الالتقاط</button>
          <button type="button" class="btn btn-outline" id="previewFrameBtn" onclick="safePreviewFrame()">معاينة إطار</button>
        </div>
      </div>
      <div class="grid-gap grid-cols-1 lg:grid-cols-3 mt-3">
        <div>
          <label class="block text-sm mb-1">Capture Backend:</label>
          <select id="capture_backend" class="select">
            <option value="gdigrab" selected>Windows GDI (gdigrab)</option>
            <option value="dxgi">DXGI (ddagrab)</option>
          </select>
        </div>
        <div id="windowTitleBox" class="hidden">
          <label class="block text-sm mb-1">Window Title:</label>
          <div class="flex items-center gap-2">
            <select id="window_title" class="select flex-1">
              <option value="">— اختر نافذة —</option>
            </select>
            <button type="button" class="btn btn-outline" onclick="loadWindowTitles()">تحديث</button>
            <button type="button" class="btn btn-outline" onclick="detectActiveWindowTitle()">Auto-detect</button>
          </div>
        </div>
        <div class="subtle flex items-center mt-6">
          <span>💡 نافذة الالتقاط تعتمد على عنوان النافذة الحالي.</span>
        </div>
      </div>
      <div class="grid-gap grid-cols-1 lg:grid-cols-4 mt-3">
        <div>
          <label class="block text-sm mb-1">offset_x:</label>
          <input id="offset_x" type="number" min="0" value="0" class="input" />
        </div>
        <div>
          <label class="block text-sm mb-1">offset_y:</label>
          <input id="offset_y" type="number" min="0" value="0" class="input" />
        </div>
        <div>
          <label class="block text-sm mb-1">width:</label>
          <input id="width" type="number" min="64" value="1280" class="input" />
        </div>
        <div>
          <label class="block text-sm mb-1">height:</label>
          <input id="height" type="number" min="64" value="720" class="input" />
        </div>
      </div>
      <div class="grid-gap grid-cols-1 lg:grid-cols-3 mt-3">
        <div>
          <label class="block text-sm mb-1">الإعدادات المحفوظة:</label>
          <div id="presetList" class="preset-list"></div>
        </div>
        <div>
          <label class="block text-sm mb-1">اسم الإعداد:</label>
          <input id="preset_name" class="input" placeholder="My OBS Layout" />
          <div class="flex items-center gap-2 mt-2">
            <button type="button" class="btn btn-primary" onclick="Presets.saveCurrent()">حفظ الإعداد</button>
            <button type="button" class="btn btn-outline" onclick="Presets.load()">تحديث</button>
          </div>
        </div>
        <div class="subtle flex items-center mt-6">
          <span>💡 يمكنك حفظ إعدادات المنطقة لكل قناة واستخدامها لاحقًا.</span>
        </div>
      </div>
    </div>

    <!-- Screen audio sources -->
    <div id="screenAudioBox" class="hidden mt-4">
      <h4 class="h-title">🎙️ مصادر الصوت (عزل تطبيق + مايك)</h4>
      <div class="grid-gap grid-cols-1 lg:grid-cols-2">
        <div>
          <label class="block text-sm mb-1">صوت التطبيق (Virtual Cable/Voicemeeter):</label>
          <label class="flex items-center gap-2 mb-2">
            <input type="checkbox" id="app_audio_enabled" class="w-4 h-4" />
            <span class="text-sm">تفعيل صوت التطبيق</span>
          </label>
          <select id="app_audio_name" class="select">
            <option value="">— اختر جهاز Virtual Cable —</option>
            <?php foreach ($audioList as $d): ?>
              <option value="<?= esc($d['name']) ?>"><?= esc($d['label']) ?></option>
            <?php endforeach; ?>
          </select>
          <label class="block text-sm mt-3 mb-1">فهرس الجهاز (اختياري):</label>
          <input id="app_audio_index" type="number" min="0" value="0" class="input" />
          <label class="block text-sm mt-3 mb-1">مستوى الصوت (%):</label>
          <input id="app_audio_volume" type="number" min="0" max="200" value="100" class="input" />
        </div>
        <div>
          <label class="block text-sm mb-1">الميكروفون (اختياري):</label>
          <label class="flex items-center gap-2 mb-2">
            <input type="checkbox" id="mic_enabled" class="w-4 h-4" />
            <span class="text-sm">تفعيل الميكروفون</span>
          </label>
          <div class="subtle mb-2">اختر جهاز الميكروفون من قائمة "المايك" بالأعلى.</div>
          <label class="block text-sm mt-3 mb-1">مستوى الصوت (%):</label>
          <input id="mic_audio_volume" type="number" min="0" max="200" value="100" class="input" />
        </div>
      </div>
      <div class="subtle mt-2">
        يتم الالتقاط من أجهزة محددة فقط لمنع تكرار الصوت أو التقاط صوت النظام بالكامل.
      </div>
      <div class="subtle mt-1">
        قم بتوجيه صوت التطبيق إلى Virtual Cable من إعدادات الصوت في Windows (App volume and device preferences).
      </div>
    </div>

    <!-- Output -->
    <div class="grid-gap grid-cols-1 lg:grid-cols-3 mt-4">
      <div>
        <label class="block text-sm mb-1">الدقة:</label>
        <select id="resolution" class="select">
          <?php foreach (RESOLUTIONS as $res => $label): ?>
            <option value="<?= esc($res) ?>" <?= $res === '1280:720' ? 'selected' : '' ?>><?= esc($label) ?></option>
          <?php endforeach; ?>
        </select>
        <label class="block text-sm mt-3 mb-1">FPS:</label>
        <input id="fps" type="number" min="1" value="30" class="input" />
        <label class="block text-sm mt-3 mb-1">Preset:</label>
        <select id="preset" class="select">
          <option value="ultrafast">ultrafast</option>
          <option value="superfast">superfast</option>
          <option value="veryfast" selected>veryfast</option>
          <option value="faster">faster</option>
          <option value="fast">fast</option>
        </select>
        <label class="block text-sm mt-3 mb-1">Tune:</label>
        <select id="tune" class="select">
          <option value="zerolatency" selected>zerolatency</option>
          <option value="film">film</option>
          <option value="fastdecode">fastdecode</option>
        </select>
        <label class="block text-sm mt-3 mb-1">مسار صورة اللوجو (اختياري):</label>
        <input id="logo_path" class="input" placeholder="C:\path\to\logo.png" />
        <label class="flex items-center gap-2 mt-3 mb-1">
          <input type="checkbox" id="auto_restart" checked class="w-4 h-4" />
          <span class="text-sm">إعادة التشغيل التلقائي لهذه القناة</span>
        </label>
      </div>
      <div>
        <label class="block text-sm mb-1">Video Bitrate:</label>
        <input id="vbit" class="input" value="2500k" />
        <label class="block text-sm mt-3 mb-1">Audio Bitrate:</label>
        <input id="abit" class="input" value="128k" />
        <div id="hlsTimingBox" class="hidden">
          <label class="block text-sm mt-3 mb-1">HLS segment (sec):</label>
          <input id="hls_time" type="number" min="1" value="<?= esc((string)($cfg['hls_time'] ?? 4)) ?>" class="input" />
          <label class="block text-sm mt-3 mb-1">HLS list size:</label>
          <input id="hls_list_size" type="number" min="2" value="<?= esc((string)($cfg['hls_list_size'] ?? 6)) ?>" class="input" />
        </div>
      </div>
      <div>
        <label class="block text-sm mb-1">نوع الخرج:</label>
        <select id="out_mode" class="select" onchange="toggleOutputMode()">
          <option value="rtmp" selected>RTMP</option>
          <option value="hls">HLS</option>
          <option value="both">RTMP + HLS</option>
        </select>
        <label class="block text-sm mt-3 mb-1">المسار/الرابط (target):</label>
        <input id="target" class="input" placeholder="rtmp://localhost/stream_manager/channel_name" />
        <div id="hlsOutputBox" class="hidden">
          <label class="block text-sm mt-3 mb-1">HLS Directory:</label>
          <input id="hls_dir" class="input" value="<?= esc($cfg['hls_base_dir'] ?? LOG_DIR_HLS) ?>" />
          <label class="flex items-center gap-2 mt-3 mb-1">
            <input type="checkbox" id="abr_enabled" class="w-4 h-4" />
            <span class="text-sm">تفعيل Adaptive Bitrate (HLS)</span>
          </label>
          <label class="block text-sm mt-3 mb-1">ABR Profiles (JSON):</label>
          <textarea id="abr_profiles" class="input" rows="6"><?= esc(json_encode($cfg['abr_default_profiles'] ?? [], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)) ?></textarea>
        </div>
      </div>
    </div>

    <div class="flex flex-wrap items-center gap-2 mt-4">
      <button class="btn btn-primary" onclick="startChannel()">🚀 بدء القناة</button>
      <button class="btn btn-outline" onclick="refreshDevices()">🔄 تحديث الأجهزة</button>
      <span class="badge" id="osApi"><?= esc($os_api) ?></span>
    </div>
    <div id="startMsg" class="subtle mt-2"></div>
  </section>
  <?php endif; ?>

  <?php if ($renderView === 'obs'): ?>
  <!-- OBS-like window streaming (fixed Voicemeeter audio) -->
  <section class="card mb-5">
    <h3 class="h-title">🪟 OBS Window Streaming</h3>
    <div class="subtle mb-3">
      الصوت يتم التقاطه تلقائياً من Voicemeeter AUX Output ولا يوجد اختيار يدوي للصوت.
    </div>

    <div class="grid-gap grid-cols-1 lg:grid-cols-3">
      <div>
        <label class="block text-sm mb-1">Capture Mode:</label>
        <select id="obs_capture_mode" class="select">
          <option value="window" selected>Window</option>
          <option value="fullscreen">Full Screen</option>
          <option value="custom">Custom Region</option>
        </select>
      </div>
      <div id="obs_window_box">
        <label class="block text-sm mb-1">Select Window:</label>
        <div class="flex items-center gap-2">
          <select id="obs_window_title" class="select flex-1">
            <option value="">— اختر نافذة —</option>
          </select>
          <button type="button" class="btn btn-outline" onclick="obsLoadWindows()">تحديث</button>
        </div>
      </div>
      <div class="subtle flex items-center mt-6">
        <span>💡 اختر النافذة المطلوبة ثم ابدأ البث أو المعاينة.</span>
      </div>
    </div>

    <div id="obs_region_box" class="grid-gap grid-cols-1 lg:grid-cols-4 mt-3 hidden">
      <div>
        <label class="block text-sm mb-1">offset_x:</label>
        <input id="obs_offset_x" type="number" min="0" value="0" class="input" />
      </div>
      <div>
        <label class="block text-sm mb-1">offset_y:</label>
        <input id="obs_offset_y" type="number" min="0" value="0" class="input" />
      </div>
      <div>
        <label class="block text-sm mb-1">width:</label>
        <input id="obs_width" type="number" min="64" value="1280" class="input" />
      </div>
      <div>
        <label class="block text-sm mb-1">height:</label>
        <input id="obs_height" type="number" min="64" value="720" class="input" />
      </div>
    </div>

    <div class="grid-gap grid-cols-1 lg:grid-cols-3 mt-4">
      <div>
        <label class="block text-sm mb-1">Resolution:</label>
        <select id="obs_resolution" class="select">
          <?php foreach (RESOLUTIONS as $res => $label): ?>
            <option value="<?= esc($res) ?>" <?= $res === '1280:720' ? 'selected' : '' ?>><?= esc($label) ?></option>
          <?php endforeach; ?>
        </select>
        <label class="block text-sm mt-3 mb-1">FPS:</label>
        <input id="obs_fps" type="number" min="1" value="30" class="input" />
      </div>
      <div>
        <label class="block text-sm mb-1">Video Bitrate:</label>
        <input id="obs_vbit" class="input" value="2500k" />
        <label class="block text-sm mt-3 mb-1">Audio Bitrate:</label>
        <input id="obs_abit" class="input" value="128k" />
      </div>
      <div>
        <label class="block text-sm mb-1">Output Mode:</label>
        <select id="obs_out_mode" class="select" onchange="obsToggleHls()">
          <option value="rtmp" selected>RTMP</option>
          <option value="hls">HLS</option>
        </select>
        <label class="block text-sm mt-3 mb-1">Target:</label>
        <input id="obs_target" class="input" placeholder="rtmp://localhost/live/stream" />
        <div id="obs_hls_box" class="hidden">
          <label class="block text-sm mt-3 mb-1">HLS Time (sec):</label>
          <input id="obs_hls_time" type="number" min="1" value="4" class="input" />
          <label class="block text-sm mt-3 mb-1">HLS List Size:</label>
          <input id="obs_hls_list" type="number" min="2" value="6" class="input" />
        </div>
      </div>
    </div>

    <div class="flex flex-wrap items-center gap-2 mt-4">
      <button class="btn btn-outline" onclick="obsPreviewStart()">Preview</button>
      <button class="btn btn-primary" onclick="obsStart()">Start Stream</button>
      <button class="btn btn-danger" onclick="obsStop()">Stop Stream</button>
      <button class="btn btn-outline" onclick="obsPreviewStop()">Stop Preview</button>
      <span id="obs_status" class="badge">STOPPED</span>
      <span id="bridge_status" class="badge bg-slate-600">Checking Bridge...</span>
      <button class="btn btn-sm btn-outline border-dashed" onclick="setupBridge()">🛠️ Auto-Setup Detector</button>
    </div>
    <div class="subtle mt-2">
      تذكير: يجب توجيه التطبيق إلى Voicemeeter AUX مرة واحدة عبر إعدادات الصوت في Windows.
    </div>
  </section>
  <?php endif; ?>

  <?php if ($renderView === 'channels'): ?>
  <!-- Running Channels -->
  <section class="card mb-5">
    <h3 class="h-title">📡 القنوات العاملة</h3>
    <div class="overflow-auto">
      <table class="tbl">
        <thead>
          <tr class="text-slate-300">
            <th>المعرّف</th><th>العنوان</th><th>PID</th><th>الصوت</th><th>الحالة</th><th>تحكم</th>
          </tr>
        </thead>
        <tbody id="tbody"></tbody>
      </table>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($renderView === 'logs'): ?>
  <!-- Logs -->
  <section class="card">
    <h3 class="h-title">🧾 سجلات قناة</h3>
    <div class="flex flex-col md:flex-row items-start gap-2">
      <input id="log_id" class="input md:w-64" placeholder="مثال: ch1" />
      <div class="flex items-center gap-2">
        <button class="btn btn-outline" onclick="readLog('out')">عرض stdout</button>
        <button class="btn btn-outline" onclick="readLog('err')">عرض stderr</button>
        <button class="btn btn-outline" onclick="readLog('ffmpeg')">FFmpeg (timestamped)</button>
        <button class="btn btn-outline" onclick="readLog('events')">Events</button>
        <button class="btn btn-outline" onclick="readLog('health')">Health</button>
      </div>
    </div>
    <pre id="logBox" class="logbox mt-3"></pre>
  </section>
  <?php endif; ?>

  <p class="subtle mt-6">
    ⚠️ يفضّل حصر الوصول لهذه الصفحة على الأدمن فقط. تأكّد أن مستخدم خادم الويب يمتلك صلاحيات FFmpeg/Nginx والأجهزة.
  </p>
</main>
</div>

<!-- Capture Overlay -->
<div id="captureOverlay" class="capture-overlay" aria-hidden="true">
  <div class="capture-hint">اسحب لتحديد المنطقة — اضغط ESC للإلغاء</div>
  <div id="captureSelection" class="capture-selection" style="display:none;"></div>
</div>

<!-- Confirm Modal -->
<div id="regionConfirmModal" class="capture-modal" aria-hidden="true">
  <div class="modal-card">
    <h3 class="h-title">تأكيد منطقة الالتقاط</h3>
    <div id="regionValues" class="subtle mt-2"></div>
    <div class="flex items-center gap-2 mt-4">
      <button class="btn btn-primary" id="confirmRegionBtn">تأكيد</button>
      <button class="btn btn-outline" id="redoRegionBtn">إعادة تحديد</button>
      <button class="btn btn-outline" id="cancelRegionBtn">إلغاء</button>
    </div>
  </div>
</div>

<!-- Preview Modal -->
<div id="previewModal" class="capture-modal" aria-hidden="true">
  <div class="modal-card">
    <h3 class="h-title">Preview Frame</h3>
    <div class="subtle mt-2">تأكد من الإطار قبل بدء البث.</div>
    <div class="mt-3">
      <img id="previewImage" src="" alt="Preview frame" />
    </div>
    <div class="flex items-center gap-2 mt-4">
      <button class="btn btn-outline" id="closePreviewBtn">إغلاق</button>
    </div>
  </div>
</div>

<script>
// ===== Fetch helpers =====
// التأكد من وجود الدوال الأساسية
if (typeof post === 'undefined') {
  async function post(api, data = {}) {
    try {
      const res = await fetch('?api=' + api, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams(data)
      });
      if (!res.ok) {
        throw new Error('Network response was not ok: ' + res.status);
      }
      return await res.json();
    } catch (error) {
      console.error('POST Error:', error);
      return { ok: false, msg: 'خطأ في الاتصال: ' + error.message };
    }
  }
  window.post = post;
}

if (typeof postJson === 'undefined') {
  async function postJson(api, data = {}, timeout = 30000) {
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), timeout);
    try {
      const res = await fetch('?api=' + api, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data),
        signal: controller.signal
      });
      clearTimeout(timeoutId);
      if (!res.ok) throw new Error('Network response was not ok: ' + res.status);
      return await res.json();
    } catch (error) {
      if (error.name === 'AbortError') {
        return { ok: false, msg: 'انتهت مهلة الاتصال' };
      }
      console.error('postJson Error:', error);
      return { ok: false, msg: 'خطأ في الاتصال: ' + error.message };
    }
  }
  window.postJson = postJson;
}

if (typeof get === 'undefined') {
  async function get(api) {
    try {
      const res = await fetch('?api=' + api, { cache: 'no-store' });
      if (!res.ok) {
        throw new Error('Network response was not ok: ' + res.status);
      }
      return await res.json();
    } catch (error) {
      console.error('GET Error:', error);
      return { ok: false, msg: 'خطأ في الاتصال: ' + error.message };
    }
  }
  window.get = get;
}

if (typeof showToast === 'undefined') {
  function showToast(msg, type = 'info', timeout = 3000) {
    try {
      const box = document.getElementById('toastBox');
      if (!box) {
        console.error('Toast box not found');
        alert(msg); // Fallback
        return;
      }
      const el = document.createElement('div');
      el.className = `toast ${type === 'success' ? 'success' : type === 'error' ? 'error' : type === 'warning' ? 'warning' : 'info'}`;
      el.textContent = msg;
      box.appendChild(el);
      requestAnimationFrame(() => el.classList.add('show'));
      setTimeout(() => {
        el.classList.remove('show');
        el.classList.add('hide');
        el.addEventListener('transitionend', () => el.remove(), { once: true });
      }, timeout);
    } catch (e) {
      console.error('Error showing toast:', e);
      alert(msg); // Fallback
    }
  }
  window.showToast = showToast;
}

// دالة لإظهار/إخفاء مؤشر التحميل
if (typeof showLoading === 'undefined') {
  let loadingElement = null;
  
  function showLoading(message = '⏳ يرجى الانتظار... جاري رفع الملف') {
    // إزالة loading السابق إن وجد
    if (loadingElement) {
      loadingElement.remove();
    }
    
    // إنشاء عنصر loading
    loadingElement = document.createElement('div');
    loadingElement.id = 'uploadLoading';
    loadingElement.style.cssText = `
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.7);
      display: flex;
      flex-direction: column;
      justify-content: center;
      align-items: center;
      z-index: 99999;
      color: white;
      font-size: 18px;
    `;
    
    loadingElement.innerHTML = `
      <div style="text-align: center;">
        <div style="
          border: 4px solid #f3f3f3;
          border-top: 4px solid #3498db;
          border-radius: 50%;
          width: 50px;
          height: 50px;
          animation: spin 1s linear infinite;
          margin: 0 auto 20px;
        "></div>
        <div style="margin-top: 10px;">${message}</div>
      </div>
      <style>
        @keyframes spin {
          0% { transform: rotate(0deg); }
          100% { transform: rotate(360deg); }
        }
      </style>
    `;
    
    document.body.appendChild(loadingElement);
  }
  
  function hideLoading() {
    if (loadingElement) {
      loadingElement.style.transition = 'opacity 0.3s ease-out';
      loadingElement.style.opacity = '0';
      setTimeout(() => {
        if (loadingElement && loadingElement.parentNode) {
          loadingElement.parentNode.removeChild(loadingElement);
        }
        loadingElement = null;
      }, 300);
    }
  }
  
  window.showLoading = showLoading;
  window.hideLoading = hideLoading;
}

const SERVER_MONITORS = <?= json_encode($cfg['monitors'] ?? [], JSON_UNESCAPED_UNICODE) ?>;
const AUDIO_DEVICES = <?= json_encode($audioList ?? [], JSON_UNESCAPED_UNICODE) ?>;

// ===== Actions =====
// الدوال الأساسية موجودة في stream_manager.js
// هذه الدوال إضافية أو بديلة إذا لم يتم تحميل الملف الخارجي
if (typeof savePaths === 'undefined') {
  async function savePaths(){
    const autoRestartEnabled = document.getElementById('auto_restart_enabled');
    const payload = {
      ffmpeg_path:  document.getElementById('ffmpeg_path').value.trim(),
      nginx_bin:    document.getElementById('nginx_bin').value.trim(),
      nginx_prefix: document.getElementById('nginx_prefix').value.trim(),
      nginx_conf:   document.getElementById('nginx_conf').value.trim(),
      auto_restart_enabled: autoRestartEnabled ? autoRestartEnabled.checked : true,
      restart_delay_seconds: document.getElementById('restart_delay_seconds')?.value || 5,
      max_restart_attempts: document.getElementById('max_restart_attempts')?.value || 5,
      health_stale_seconds: document.getElementById('health_stale_seconds')?.value || 15,
      hls_base_dir: document.getElementById('hls_base_dir')?.value || '',
      hls_time: document.getElementById('hls_time_default')?.value || 4,
      hls_list_size: document.getElementById('hls_list_size_default')?.value || 6
    };
    const r = await postJson('save_paths', payload);
    if (typeof showToast !== 'undefined') {
      showToast(r.ok ? 'تم حفظ المسارات ✅' : 'فشل حفظ المسارات ❌', r.ok?'success':'error');
    }
  }
  window.savePaths = savePaths;
}

if (typeof testFF === 'undefined') {
  async function testFF(){
    const r = await get('test_ffmpeg');
    const el = document.getElementById('ffTest');
    if (el) {
      el.textContent = (r.ok ? 'FFmpeg OK ✅' : 'تعذّر التحقق ❌') + (r.out ? ('\n' + r.out.join('\n')) : '');
    }
    if (typeof showToast !== 'undefined') {
      showToast(r.ok ? 'FFmpeg يعمل بشكل سليم' : 'تعذّر التحقق من FFmpeg', r.ok?'success':'error');
    }
  }
  window.testFF = testFF;
}

// refreshDevices موجودة في stream_manager.js

async function startSaved(id){
  const r = await postJson('start_saved', {id});
  showToast(r.ok ? `تم تشغيل ${id} (PID=${r.pid})` : ('فشل التشغيل: '+(r.msg||'')), r.ok?'success':'error');
  loadStatus();
}

async function loadStatus(){
  const r = await get('channels_status');
  const tb = document.getElementById('tbody');
  if (!tb) return;
  tb.innerHTML = '';
  if (!r.ok) return;
  r.channels.forEach(ch => {
    const tr = document.createElement('tr');
    const state = (ch.state || (ch.alive ? 'RUNNING' : 'STOPPED'));
    const status = state === 'RUNNING'
      ? `<span class="inline-flex items-center gap-2 text-emerald-300 text-sm"><span class="dot bg-emerald-500"></span>RUNNING</span>`
      : state === 'ERROR'
        ? `<span class="inline-flex items-center gap-2 text-amber-300 text-sm"><span class="dot bg-amber-500"></span>ERROR</span>`
        : `<span class="inline-flex items-center gap-2 text-rose-300 text-sm"><span class="dot bg-rose-500"></span>STOPPED</span>`;
    const audioStatus = ch.audio_name
      ? (ch.audio_busy ? `<span class="audio-status text-rose-400">Busy</span>` : `<span class="audio-status text-emerald-400">Ready</span>`)
      : `<span class="audio-status text-rose-400">No Audio</span>`;
    const audioSelect = buildAudioSelect(ch);
    const controls = ch.alive
      ? `<button class="btn btn-sm btn-danger" onclick="stopChannel('${ch.id}')">إيقاف</button>
         <button class="btn btn-sm btn-outline" onclick="restartChannel('${ch.id}')">إعادة</button>`
      : `<button class="btn btn-sm btn-primary" onclick="startSaved('${ch.id}')">تشغيل</button>
         <button class="btn btn-sm btn-outline" onclick="restartChannel('${ch.id}')">إعادة</button>`;
    tr.innerHTML =
      `<td>${ch.id}</td>`+
      `<td>${ch.title||''}</td>`+
      `<td>${ch.pid||0}</td>`+
      `<td>
         ${audioSelect}
         <div class="flex items-center gap-2 mt-1">
           <div class="audio-meter"><div class="audio-meter-fill" id="meter_${ch.id}"></div></div>
           ${audioStatus}
         </div>
         <div class="flex items-center gap-2 mt-2">
         <button class="btn btn-sm btn-outline" onclick="AudioManager.testAudio('${ch.id}')">اختبار الصوت</button>
         <button class="btn btn-sm btn-outline" onclick="AudioManager.stopTest('${ch.id}')">إيقاف</button>
         </div>
       </td>`+
      `<td>${status}</td>`+
      `<td class="flex items-center gap-2">
         ${controls}
         <button class="btn btn-sm btn-outline" onclick="PreviewStreamManager.start('${ch.id}')">معاينة البث</button>
         <button class="btn btn-sm btn-outline" onclick="PreviewStreamManager.stop('${ch.id}')">إيقاف المعاينة</button>
         <button class="btn btn-sm btn-outline" onclick="deleteChannel('${ch.id}')">حذف</button>
       </td>`;
    tb.appendChild(tr);
  });
  AudioManager.updateMeters(r.channels || []);
}
if (document.getElementById('tbody')) {
  setInterval(loadStatus, 3000);
  loadStatus();
}

function toggleInputMode(){
  try {
    const inputTypeEl = document.getElementById('input_type');
    if (!inputTypeEl) return;
    
    const t = inputTypeEl.value;
    const isUrl = (t === 'url');
    const isFile = (t === 'file');
    const isFolder = (t === 'folder');
    const isDevice = (t === 'device');
    const isScreen = (t === 'screen');
    
    const deviceBox = document.getElementById('deviceBox');
    const urlBox = document.getElementById('urlBox');
    const rtspBox = document.getElementById('rtspBox');
    const fileBox = document.getElementById('fileBox');
    const folderBox = document.getElementById('folderBox');
    const screenRegionBox = document.getElementById('screenRegionBox');
    const screenAudioBox = document.getElementById('screenAudioBox');
    const videoDeviceBox = document.getElementById('videoDeviceBox');
    
    // إظهار/إخفاء الصناديق حسب النوع
    if (deviceBox) deviceBox.classList.toggle('hidden', !(isDevice || isScreen));
    if (urlBox) urlBox.classList.toggle('hidden', !isUrl);
    if (fileBox) fileBox.classList.toggle('hidden', !isFile);
    if (folderBox) folderBox.classList.toggle('hidden', !isFolder);
    if (screenRegionBox) screenRegionBox.classList.toggle('hidden', !isScreen);
    if (screenAudioBox) screenAudioBox.classList.toggle('hidden', !isScreen);
    if (videoDeviceBox) videoDeviceBox.classList.toggle('hidden', isScreen);
    
    // RTSP box يظهر فقط مع URL
    const inputUrlEl = document.getElementById('input_url');
    if (rtspBox && inputUrlEl) {
      const url = (inputUrlEl.value || '').trim().toLowerCase();
      rtspBox.classList.toggle('hidden', !(isUrl && url.startsWith('rtsp://')));
    }
    if (typeof updateCaptureModeUi === 'function') {
      updateCaptureModeUi();
    }
  } catch (error) {
    console.error('toggleInputMode Error:', error);
  }
}
window.toggleInputMode = toggleInputMode;

function updateCaptureModeUi() {
  const mode = document.getElementById('capture_mode')?.value || 'custom';
  const windowBox = document.getElementById('windowTitleBox');
  if (windowBox) windowBox.classList.toggle('hidden', mode !== 'window');
  if (mode === 'window') {
    if (typeof loadWindowTitles === 'function') {
      loadWindowTitles();
    }
  }
}
window.updateCaptureModeUi = updateCaptureModeUi;

async function loadWindowTitles() {
  try {
    const data = await get('window_list');
    const el = document.getElementById('window_title');
    if (!el) return;
    const current = el.value || '';
    el.innerHTML = '<option value="">— اختر نافذة —</option>';
    if (data.ok && Array.isArray(data.windows)) {
      data.windows.forEach((t) => {
        const opt = document.createElement('option');
        opt.value = t;
        opt.textContent = t;
        if (t === current) opt.selected = true;
        el.appendChild(opt);
      });
    } else if (typeof showToast !== 'undefined') {
      showToast(data.msg || 'تعذر تحميل قائمة النوافذ', 'error');
    }
  } catch (error) {
    console.error('loadWindowTitles Error:', error);
    if (typeof showToast !== 'undefined') {
      showToast('فشل تحميل قائمة النوافذ', 'error');
    }
  }
}
window.loadWindowTitles = loadWindowTitles;

async function detectActiveWindowTitle() {
  try {
    const r = await get('active_window_title');
    if (r.ok) {
      const el = document.getElementById('window_title');
      if (el) {
        const title = (r.title || '').trim();
        let found = false;
        Array.from(el.options || []).forEach(opt => {
          if (opt.value === title) found = true;
        });
        if (title && !found) {
          const opt = document.createElement('option');
          opt.value = title;
          opt.textContent = title;
          el.appendChild(opt);
        }
        el.value = title;
      }
      if (typeof showToast !== 'undefined') {
        showToast(r.title ? 'تم اكتشاف عنوان النافذة' : 'لم يتم العثور على عنوان نافذة', r.title ? 'success' : 'warning');
      }
    } else if (typeof showToast !== 'undefined') {
      showToast(r.msg || 'فشل اكتشاف النافذة النشطة', 'error');
    }
  } catch (error) {
    console.error('detectActiveWindowTitle Error:', error);
    if (typeof showToast !== 'undefined') {
      showToast('فشل اكتشاف النافذة النشطة', 'error');
    }
  }
}
window.detectActiveWindowTitle = detectActiveWindowTitle;

function toggleOutputMode() {
  try {
    const modeEl = document.getElementById('out_mode');
    const mode = modeEl ? modeEl.value : 'rtmp';
    const showHls = (mode === 'hls' || mode === 'both');
    const hlsTimingBox = document.getElementById('hlsTimingBox');
    const hlsOutputBox = document.getElementById('hlsOutputBox');
    if (hlsTimingBox) hlsTimingBox.classList.toggle('hidden', !showHls);
    if (hlsOutputBox) hlsOutputBox.classList.toggle('hidden', !showHls);
  } catch (error) {
    console.error('toggleOutputMode Error:', error);
  }
}
window.toggleOutputMode = toggleOutputMode;
toggleOutputMode();

function safeOpenRegionOverlay() {
  if (window.RegionOverlay && typeof RegionOverlay.open === 'function') {
    RegionOverlay.open();
  } else {
    if (typeof showToast !== 'undefined') {
      showToast('تحميل أداة تحديد المنطقة لم يكتمل', 'error');
    } else {
      alert('تحميل أداة تحديد المنطقة لم يكتمل');
    }
  }
}

function safePreviewFrame() {
  if (window.PreviewFrame && typeof PreviewFrame.capture === 'function') {
    PreviewFrame.capture();
  } else {
    if (typeof showToast !== 'undefined') {
      showToast('تحميل أداة المعاينة لم يكتمل', 'error');
    } else {
      alert('تحميل أداة المعاينة لم يكتمل');
    }
  }
}

function buildAudioSelect(ch) {
  let html = `<select class="select" data-channel="${ch.id}" onchange="AudioManager.onDeviceChange('${ch.id}', this)">`;
  html += `<option value="">— بدون صوت —</option>`;
  (AUDIO_DEVICES || []).forEach((d) => {
    const name = d.name || '';
    const selected = (name === ch.audio_name) ? 'selected' : '';
    html += `<option value="${name}" ${selected}>${d.label || name}</option>`;
  });
  html += `</select>`;
  return html;
}

const AudioManager = (() => {
  async function onDeviceChange(channelId, selectEl) {
    const device = selectEl ? selectEl.value : '';
    const r = await postJson('update_audio_device', { channel: channelId, audio_device: device });
    showToast(r.ok ? 'تم تحديث جهاز الصوت' : ('فشل التحديث: ' + (r.msg || '')), r.ok ? 'success' : 'error');
  }

  async function updateMeters(channels) {
    for (const ch of channels) {
      if (!ch.audio_name) continue;
      const r = await postJson('audio_meter', { audio_device: ch.audio_name });
      const el = document.getElementById(`meter_${ch.id}`);
      if (el && r.ok) {
        el.style.width = Math.round((r.level || 0) * 100) + '%';
      } else if (el) {
        el.style.width = '0%';
      }
    }
  }

  async function testAudio(channelId) {
    const audioSelect = document.querySelector(`select[data-channel="${channelId}"]`);
    const device = audioSelect ? audioSelect.value : '';
    if (!device) {
      showToast('اختر جهاز الصوت أولاً', 'error');
      return;
    }
    const r = await postJson('audio_test_start', { channel: channelId, audio_device: device });
    showToast(r.ok ? 'جاري اختبار الصوت' : ('فشل الاختبار: ' + (r.msg || '')), r.ok ? 'success' : 'error');
  }

  async function stopTest(channelId) {
    const r = await postJson('audio_test_stop', { channel: channelId });
    showToast(r.ok ? 'تم إيقاف الاختبار' : (r.msg || 'لا يوجد اختبار نشط'), r.ok ? 'success' : 'warning');
  }

  return { onDeviceChange, updateMeters, testAudio, stopTest };
})();

const PreviewStreamManager = (() => {
  async function start(channelId) {
    const r = await postJson('preview_stream_start', { channel: channelId });
    showToast(r.ok ? 'تم بدء المعاينة (ffplay)' : ('فشل المعاينة: ' + (r.msg || '')), r.ok ? 'success' : 'error');
  }

  async function stop(channelId) {
    const r = await postJson('preview_stream_stop', { channel: channelId });
    showToast(r.ok ? 'تم إيقاف المعاينة' : (r.msg || 'لا يوجد معاينة نشطة'), r.ok ? 'success' : 'warning');
  }

  return { start, stop };
})();

// Wire buttons
document.getElementById('closePreviewBtn')?.addEventListener('click', () => PreviewFrame.close());
document.getElementById('selectCaptureBtn')?.addEventListener('click', () => {
  if (typeof safeOpenRegionOverlay === 'function') {
    safeOpenRegionOverlay();
  } else if (window.RegionOverlay && typeof RegionOverlay.open === 'function') {
    RegionOverlay.open();
  }
});
document.getElementById('previewFrameBtn')?.addEventListener('click', () => PreviewFrame.capture());
document.getElementById('capture_mode')?.addEventListener('change', () => {
  if (window.CaptureModes && typeof CaptureModes.onModeChange === 'function') {
    CaptureModes.onModeChange();
  }
  if (typeof updateCaptureModeUi === 'function') {
    updateCaptureModeUi();
  }
});
document.getElementById('window_preset')?.addEventListener('change', () => window.CaptureModes && CaptureModes.applyWindowPreset());
document.getElementById('monitor_select')?.addEventListener('change', () => window.MonitorManager && MonitorManager.onMonitorChange());
document.getElementById('detectMonitorBtn')?.addEventListener('click', () => window.MonitorManager && MonitorManager.detectPrimary());
document.getElementById('addMonitorBtn')?.addEventListener('click', () => window.MonitorManager && MonitorManager.addManual());
document.getElementById('saveMonitorsBtn')?.addEventListener('click', () => window.MonitorManager && MonitorManager.saveToServer());
document.getElementById('ch_id')?.addEventListener('change', () => window.Presets && Presets.load());

if (window.MonitorManager) {
  MonitorManager.init();
}
if (window.Presets) {
  Presets.load();
}

// معالجة اختيار الملف
// دالة لاختيار ملف باستخدام File System Access API
async function selectFileWithPath() {
  try {
    // محاولة استخدام File System Access API (متوفر في Chrome/Edge)
    if ('showOpenFilePicker' in window) {
      const [fileHandle] = await window.showOpenFilePicker({
        types: [{
          description: 'ملفات الفيديو',
          accept: {
            'video/*': ['.mp4', '.mkv', '.avi', '.mov', '.flv', '.webm']
          }
        }],
        multiple: false
      });
      
      const file = await fileHandle.getFile();
      const fileInput = document.getElementById('input_file');
      if (fileInput) {
        // التحقق من وجود مجلد الرفع
        let uploadFolder = null;
        try {
          const uploadFolderResponse = await fetch("?api=get_upload_folder");
          const uploadFolderResult = await uploadFolderResponse.json();
          if (uploadFolderResult.ok && uploadFolderResult.folder) {
            uploadFolder = uploadFolderResult.folder;
          }
        } catch (e) {
          console.log("مجلد الرفع غير متوفر");
        }
        
        // التحقق من وجود مجلد الرفع - مطلوب لإتمام العملية
        if (!uploadFolder) {
          const errorMsg = "لم يتم تحديد مجلد الرفع. يرجى تحديده من لوحة التحكم (dashboard.php)";
          if (typeof showToast !== "undefined") {
            showToast("❌ " + errorMsg, "error");
          } else {
            alert("❌ " + errorMsg);
          }
          return;
        }
        
        // رفع الملف إلى مجلد الرفع المحدد
        try {
          // إظهار مؤشر التحميل
          if (typeof showLoading !== 'undefined') {
            showLoading('⏳ يرجى الانتظار... جاري رفع الملف');
          }
          
          const formData = new FormData();
          formData.append("file", file);
          
          const uploadResponse = await fetch("?api=upload_file", {
            method: "POST",
            body: formData
          });
          
          const uploadResult = await uploadResponse.json();
          
          // إخفاء مؤشر التحميل
          if (typeof hideLoading !== 'undefined') {
            hideLoading();
          }
          if (uploadResult.ok && uploadResult.full_path) {
            const fullPath = uploadResult.full_path;
            const fileName = uploadResult.file_name || file.name;
            const fileSize = uploadResult.file_size_formatted || '';
            
            // حفظ المسار في ملف JSON (المسار المحدد + اسم الملف)
            await savePathToJson(fullPath, "file");
            
            // ملء file_input بالمسار من JSON
            fileInput.value = fullPath;
            
            // إظهار رسالة النجاح الدقيقة
            const successMsg = uploadResult.message || ("✅ تم رفع الملف بنجاح: " + fileName + (fileSize ? " (" + fileSize + ")" : ""));
            if (typeof showToast !== "undefined") {
              showToast(successMsg, "success");
            } else {
              alert(successMsg);
            }
          } else {
            // إظهار رسالة الخطأ الدقيقة
            const errorMsg = uploadResult.msg || ("حدث خطأ أثناء رفع الملف: " + file.name);
            if (typeof showToast !== "undefined") {
              showToast("❌ " + errorMsg, "error");
            } else {
              alert("❌ " + errorMsg);
            }
          }
        } catch (e) {
          // إخفاء مؤشر التحميل في حالة الخطأ
          if (typeof hideLoading !== 'undefined') {
            hideLoading();
          }
          
          // إظهار رسالة الخطأ
          const errorMsg = "حدث خطأ أثناء رفع الملف: " + e.message;
          console.error("خطأ في رفع الملف:", e);
          if (typeof showToast !== "undefined") {
            showToast("❌ " + errorMsg, "error");
          } else {
            alert("❌ " + errorMsg);
          }
        }
      }
      return;
    }
  } catch (err) {
    // المستخدم ألغى الاختيار أو حدث خطأ
    if (err.name !== 'AbortError') {
      console.error('خطأ في File System Access API:', err);
    }
  }
  
  // Fallback: استخدام input type="file" العادي
  document.getElementById('fileInput').click();
}

async function handleFileSelect(input) {
  if (input.files && input.files[0]) {
    const file = input.files[0];
    const fileInput = document.getElementById('input_file');
    if (fileInput) {
      // التحقق من وجود مجلد الرفع
      let uploadFolder = null;
      try {
        const uploadFolderResponse = await fetch('?api=get_upload_folder');
        const uploadFolderResult = await uploadFolderResponse.json();
        if (uploadFolderResult.ok && uploadFolderResult.folder) {
          uploadFolder = uploadFolderResult.folder;
        }
      } catch (e) {
        console.log('مجلد الرفع غير متوفر، سيتم استخدام المسار المباشر');
      }
      
      // إذا كان مجلد الرفع متوفراً، نرفع الملف إليه
      if (uploadFolder) {
        try {
          // إظهار مؤشر التحميل
          if (typeof showLoading !== 'undefined') {
            showLoading('⏳ يرجى الانتظار... جاري رفع الملف');
          }
          
          const formData = new FormData();
          formData.append('file', file);
          
          const uploadResponse = await fetch('?api=upload_file', {
            method: 'POST',
            body: formData
          });
          
          const uploadResult = await uploadResponse.json();
          
          // إخفاء مؤشر التحميل
          if (typeof hideLoading !== 'undefined') {
            hideLoading();
          }
          if (uploadResult.ok && uploadResult.full_path) {
            const fullPath = uploadResult.full_path;
            const fileName = uploadResult.file_name || file.name;
            const fileSize = uploadResult.file_size_formatted || '';
            
            // حفظ المسار في ملف JSON (المسار المحدد + اسم الملف)
            await savePathToJson(fullPath, 'file');
            
            // ملء file_input بالمسار من JSON
            fileInput.value = fullPath;
            
            // إظهار رسالة النجاح الدقيقة
            const successMsg = uploadResult.message || ('✅ تم رفع الملف بنجاح: ' + fileName + (fileSize ? ' (' + fileSize + ')' : ''));
            if (typeof showToast !== 'undefined') {
              showToast(successMsg, 'success');
            } else {
              alert(successMsg);
            }
            return;
          } else {
            // إظهار رسالة الخطأ الدقيقة
            const errorMsg = uploadResult.msg || ('حدث خطأ أثناء رفع الملف: ' + file.name);
            if (typeof showToast !== 'undefined') {
              showToast('❌ ' + errorMsg, 'error');
            } else {
              alert('❌ ' + errorMsg);
            }
            return; // إيقاف العملية عند فشل الرفع
          }
        } catch (e) {
          // إخفاء مؤشر التحميل في حالة الخطأ
          if (typeof hideLoading !== 'undefined') {
            hideLoading();
          }
          
          // إظهار رسالة الخطأ
          const errorMsg = 'حدث خطأ أثناء رفع الملف: ' + e.message;
          console.error('خطأ في رفع الملف:', e);
          if (typeof showToast !== 'undefined') {
            showToast('❌ ' + errorMsg, 'error');
          } else {
            alert('❌ ' + errorMsg);
          }
          return; // إيقاف العملية عند فشل الرفع
        }
      }
      
      // إذا لم يكن مجلد الرفع متوفراً، إيقاف العملية
      const errorMsg = "لم يتم تحديد مجلد الرفع. يرجى تحديده من لوحة التحكم (dashboard.php)";
      if (typeof showToast !== "undefined") {
        showToast("❌ " + errorMsg, "error");
      } else {
        alert("❌ " + errorMsg);
      }
      return;
    }
  }
}
window.handleFileSelect = handleFileSelect;

// دالة لحفظ المسار في ملف JSON
async function savePathToJson(fullPath, inputType) {
  try {
    if (!fullPath || (!fullPath.includes('\\') && !fullPath.includes('/'))) {
      console.warn('المسار غير صحيح:', fullPath);
      if (typeof showToast !== 'undefined') {
        showToast('⚠️ المسار غير صحيح: ' + fullPath, 'warning');
      }
      return false;
    }
    
    // إذا لم يكن inputType محدداً، نحاول قراءته من paths.json أو من select
    if (!inputType || inputType === '') {
      try {
        const response = await fetch('?api=get_path_json');
        const result = await response.json();
        if (result.ok && result.input_type) {
          inputType = result.input_type;
        } else {
          // إذا لم يكن موجود في paths.json، نقرأه من select
          const inputTypeSelect = document.getElementById('input_type');
          inputType = inputTypeSelect ? inputTypeSelect.value : 'file';
        }
      } catch (e) {
        // في حالة الخطأ، نقرأه من select
        const inputTypeSelect = document.getElementById('input_type');
        inputType = inputTypeSelect ? inputTypeSelect.value : 'file';
      }
    }
    
    console.log('محاولة حفظ المسار في JSON:', { inputType, fullPath });
    
    const params = new URLSearchParams({
      input_type: inputType,
      full_path: fullPath
    });
    
    console.log('إرسال البيانات:', params.toString());
    
    const response = await fetch('?api=save_path_json', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: params
    });
    
    console.log('حالة الاستجابة:', response.status, response.statusText);
    
    if (!response.ok) {
      throw new Error('HTTP error! status: ' + response.status);
    }
    
    const result = await response.json();
    console.log('نتيجة حفظ JSON:', result);
    
    if (result.ok) {
      console.log('✅ تم حفظ المسار في ملف JSON:', result.json_file);
      return true;
    } else {
      console.error('❌ فشل حفظ المسار في JSON:', result.msg);
      return false;
    }
  } catch (error) {
    console.error('❌ خطأ في حفظ المسار في JSON:', error);
    return false;
  }
}
window.savePathToJson = savePathToJson;

// دالة لعرض رسالة تأكيد تقرأ المسار من paths.json
async function showPathConfirmMessage(fallbackPath = '') {
  try {
    const response = await fetch('?api=get_path_json');
    const result = await response.json();
    const savedPath = result.ok && result.path ? result.path : fallbackPath;
    if (savedPath) {
      alert('✅ تم حفظ المسار في ملف paths.json بنجاح!\n\nالمسار: ' + savedPath);
      return true;
    }
    return false;
  } catch (error) {
    if (fallbackPath) {
      alert('✅ تم حفظ المسار في ملف paths.json بنجاح!\n\nالمسار: ' + fallbackPath);
      return true;
    }
    return false;
  }
}
window.showPathConfirmMessage = showPathConfirmMessage;
window.selectFileWithPath = selectFileWithPath;

// دالة لاختيار مجلد باستخدام File System Access API
async function selectFolderWithPath() {
  // استخدام input type="file" مباشرة لرفع المجلد
  document.getElementById('folderInput').click();
}

// معالجة اختيار المجلد
async function handleFolderSelect(input) {
  if (input.files && input.files.length > 0) {
    const folderInput = document.getElementById('input_folder');
    if (folderInput) {
      // التحقق من عدد الملفات (الحد الأقصى 20)
      if (input.files.length > 20) {
        const msg = `⚠️ الحد الأقصى للملفات هو 20 ملف. تم اختيار ${input.files.length} ملف. سيتم رفع أول 20 ملف فقط.`;
        if (typeof showToast !== 'undefined') {
          showToast(msg, 'warning');
        } else {
          alert(msg);
        }
        // تقليل عدد الملفات إلى 20
        const filesArray = Array.from(input.files).slice(0, 20);
        const dt = new DataTransfer();
        filesArray.forEach(file => dt.items.add(file));
        input.files = dt.files;
      }
      
      // التحقق من وجود مجلد الرفع
      let uploadFolder = null;
      try {
        const uploadFolderResponse = await fetch('?api=get_upload_folder');
        const uploadFolderResult = await uploadFolderResponse.json();
        if (uploadFolderResult.ok && uploadFolderResult.folder) {
          uploadFolder = uploadFolderResult.folder;
        }
      } catch (e) {
        console.log('مجلد الرفع غير متوفر، سيتم استخدام المسار المباشر');
      }
      
      // إذا كان مجلد الرفع متوفراً، نرفع الملفات إليه
      if (uploadFolder) {
        try {
          // إظهار مؤشر التحميل
          if (typeof showLoading !== 'undefined') {
            showLoading(`⏳ يرجى الانتظار... جاري رفع ${input.files.length} ملف`);
          }
          
          const formData = new FormData();
          for (let i = 0; i < input.files.length; i++) {
            formData.append('files_to_upload[]', input.files[i]);
          }
          
          const uploadResponse = await fetch('?api=upload_folder', {
            method: 'POST',
            body: formData
          });
          
          const uploadResult = await uploadResponse.json();
          
          // إخفاء مؤشر التحميل
          if (typeof hideLoading !== 'undefined') {
            hideLoading();
          }
          if (uploadResult.ok && uploadResult.uploaded_count > 0) {
            // استخدام مجلد الرفع كمسار للمجلد
            folderInput.value = uploadFolder;
            
            // حفظ المسار في ملف JSON
            await savePathToJson(uploadFolder, 'folder');
            
            // إظهار رسالة النجاح
            const msg = `✅ تم رفع ${uploadResult.uploaded_count} ملف بنجاح`;
            if (typeof showToast !== 'undefined') {
              showToast(msg, 'success');
            } else {
              alert(msg);
            }
            return;
          } else {
            // إظهار رسالة الخطأ
            const errorMsg = uploadResult.msg || 'حدث خطأ أثناء رفع الملفات';
            console.error('فشل رفع الملفات:', errorMsg);
            if (typeof showToast !== 'undefined') {
              showToast('❌ ' + errorMsg, 'error');
            } else {
              alert('❌ ' + errorMsg);
            }
            return; // إيقاف العملية عند فشل الرفع
          }
        } catch (e) {
          // إخفاء مؤشر التحميل في حالة الخطأ
          if (typeof hideLoading !== 'undefined') {
            hideLoading();
          }
          
          // إظهار رسالة الخطأ
          const errorMsg = 'حدث خطأ أثناء رفع الملفات: ' + e.message;
          console.error('خطأ في رفع الملفات:', e);
          if (typeof showToast !== 'undefined') {
            showToast('❌ ' + errorMsg, 'error');
          } else {
            alert('❌ ' + errorMsg);
          }
          return; // إيقاف العملية عند فشل الرفع
        }
      }
      
      // إذا لم يكن مجلد الرفع متوفراً، إيقاف العملية
      const errorMsg = 'لم يتم تحديد مجلد الرفع. يرجى تحديده من لوحة التحكم (dashboard.php)';
      if (typeof showToast !== 'undefined') {
        showToast('❌ ' + errorMsg, 'error');
      } else {
        alert('❌ ' + errorMsg);
      }
    }
  }
}
window.handleFolderSelect = handleFolderSelect;
window.selectFolderWithPath = selectFolderWithPath;

// دالة تحديث معلومات القناة تلقائياً
async function updateChannelInfo() {
  const channelId = document.getElementById('ch_id').value;
  const channelTitle = document.getElementById('ch_title');
  const target = document.getElementById('target');
  
  if (channelId && channelId.startsWith('ch')) {
    // تحديث عنوان القناة
    if (channelTitle) {
      channelTitle.value = channelId;
    }
    
    // تحديث المسار بناءً على معرف القناة
    if (target) {
      const outMode = document.getElementById('out_mode')?.value || 'rtmp';
      if (outMode !== 'hls') {
        const channelNum = channelId.replace('ch', '');
        target.value = `rtmp://127.0.0.1:1935/live${channelNum}/${channelId}`;
      }
    }

    if (window.Presets) {
      Presets.load();
    }
    
    // محاولة قراءة المسار من ملف JSON
    try {
      const response = await fetch(`?api=get_path_json&channel_id=${encodeURIComponent(channelId)}`);
      const result = await response.json();
      if (result.ok && result.path) {
        const inputType = document.getElementById('input_type')?.value;
        if (inputType === 'file') {
          const fileInput = document.getElementById('input_file');
          if (fileInput) {
            fileInput.value = result.path;
          }
        } else if (inputType === 'folder') {
          const folderInput = document.getElementById('input_folder');
          if (folderInput) {
            folderInput.value = result.path;
          }
        }
      }
    } catch (error) {
      // تجاهل الخطأ - الملف قد لا يكون موجوداً
      console.log('لم يتم العثور على ملف JSON للمسار:', error);
    }
  } else {
    // إعادة تعيين القيم إذا لم يتم اختيار قناة
    if (channelTitle) {
      channelTitle.value = '';
    }
    if (target) {
      target.value = '';
    }
  }
}
window.updateChannelInfo = updateChannelInfo;

// دالة لقراءة المسار من paths.json تلقائياً
async function loadPathFromJson() {
  try {
    const response = await fetch('?api=get_path_json');
    const result = await response.json();
    
    if (result.ok && result.path) {
      const inputType = result.input_type || 'file';
      const path = result.path;
      
      // تحديث نوع الإدخال
      const inputTypeSelect = document.getElementById('input_type');
      if (inputTypeSelect) {
        inputTypeSelect.value = inputType;
        toggleInputMode();
      }
      
      // ملء الحقل المناسب حسب نوع الإدخال
      if (inputType === 'file') {
        const fileInput = document.getElementById('input_file');
        if (fileInput) {
          fileInput.value = path;
        }
      } else if (inputType === 'folder') {
        const folderInput = document.getElementById('input_folder');
        if (folderInput) {
          folderInput.value = path;
        }
      }
      
      console.log('تم تحميل المسار من paths.json:', { inputType, path });
    } else {
      console.log('لا يوجد مسار محفوظ في paths.json');
    }
  } catch (error) {
    console.log('خطأ في قراءة paths.json:', error);
  }
}
window.loadPathFromJson = loadPathFromJson;

// دالة لحفظ نوع البث (input_type) في paths.json
async function saveInputTypeToJson(inputType) {
  try {
    if (!inputType || !['file', 'folder', 'device', 'url', 'screen'].includes(inputType)) {
      console.warn('نوع البث غير صحيح:', inputType);
      return false;
    }
    
    console.log('محاولة حفظ نوع البث في JSON:', { inputType });
    
    const params = new URLSearchParams({
      input_type: inputType
    });
    
    const response = await fetch('?api=save_input_type', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: params
    });
    
    if (!response.ok) {
      throw new Error('HTTP error! status: ' + response.status);
    }
    
    const result = await response.json();
    
    if (result.ok) {
      console.log('✅ تم حفظ نوع البث في ملف JSON:', inputType);
      return true;
    } else {
      console.error('❌ فشل حفظ نوع البث في JSON:', result.msg);
      return false;
    }
  } catch (error) {
    console.error('❌ خطأ في حفظ نوع البث في JSON:', error);
    return false;
  }
}
window.saveInputTypeToJson = saveInputTypeToJson;

// إضافة event listener لـ input_url
document.addEventListener('DOMContentLoaded', function() {
  const inputUrlEl = document.getElementById('input_url');
  if (inputUrlEl) {
    inputUrlEl.addEventListener('input', function() {
      const url = (this.value || '').trim().toLowerCase();
      const rtspBox = document.getElementById('rtspBox');
      if (rtspBox) {
        rtspBox.classList.toggle('hidden', !url.startsWith('rtsp://'));
      }
    });
  }
  
  // تحديث معلومات القناة عند التحميل إذا كان هناك قيمة محددة
  const channelId = document.getElementById('ch_id');
  if (channelId && channelId.value) {
    updateChannelInfo();
  }
  
  // استدعاء toggleInputMode عند التحميل
  toggleInputMode();
  
  // إضافة event listener عند تغيير input_type لحفظ النوع في paths.json
  const inputTypeSelect = document.getElementById('input_type');
  if (inputTypeSelect) {
    inputTypeSelect.addEventListener('change', async function() {
      const inputType = this.value;
      // حفظ نوع البث في paths.json
      await saveInputTypeToJson(inputType);
      // قراءة المسار من paths.json بعد تغيير النوع
      await loadPathFromJson();
    });
  }
  
  // قراءة المسار من paths.json تلقائياً عند تحميل الصفحة
  loadPathFromJson();
  
  // إعادة تشغيل تلقائية عند تحميل الصفحة (عند بدء السيرفر)
  async function autoRestartOnStart() {
    try {
      const r = await post('auto_restart_all', {});
      if (r.ok && r.restarted > 0) {
        console.log(`تم إعادة تشغيل ${r.restarted} قناة تلقائياً`);
      }
    } catch (error) {
      console.error('خطأ في إعادة التشغيل التلقائي:', error);
    }
  }
  // استدعاء فوري عند تحميل الصفحة
  autoRestartOnStart();
  
  // إضافة event listeners لحفظ المسار عند تحديث الحقول يدوياً
  const fileInput = document.getElementById('input_file');
  const folderInput = document.getElementById('input_folder');
  
  if (fileInput) {
    let fileInputTimeout;
    fileInput.addEventListener('blur', function() {
      clearTimeout(fileInputTimeout);
      fileInputTimeout = setTimeout(async () => {
        const path = this.value.trim();
        if (path && (path.includes('\\') || path.includes('/'))) {
          const channelId = document.getElementById('ch_id')?.value || '';
          if (channelId) {
            await savePathToJson(path, 'file');
          }
        }
      }, 500);
    });
  }
  
  if (folderInput) {
    let folderInputTimeout;
    folderInput.addEventListener('blur', function() {
      clearTimeout(folderInputTimeout);
      folderInputTimeout = setTimeout(async () => {
        const path = this.value.trim();
        if (path && (path.includes('\\') || path.includes('/'))) {
          const channelId = document.getElementById('ch_id')?.value || '';
          if (channelId) {
            await savePathToJson(path, 'folder');
          }
        }
      }, 500);
    });
  }
  
  // التأكد من تحميل loadStatus
  if (typeof loadStatus !== 'undefined') {
    loadStatus();
    // فحص وإعادة تشغيل كل 10 ثوان
    setInterval(loadStatus, 10000);
  } else {
    // إذا لم تكن الدالة موجودة، ننشئها
    async function loadStatus(){
      try {
        const r = await get('channels_status');
        const tb = document.getElementById('tbody');
        if (!tb) return;
        tb.innerHTML = '';
        if (!r.ok || !r.channels) return;
        r.channels.forEach(ch => {
          const tr = document.createElement('tr');
          const state = (ch.state || (ch.alive ? 'RUNNING' : 'STOPPED'));
          const status = state === 'RUNNING'
            ? `<span class="inline-flex items-center gap-2 text-emerald-300 text-sm"><span class="dot bg-emerald-500"></span>RUNNING</span>`
            : state === 'ERROR'
              ? `<span class="inline-flex items-center gap-2 text-amber-300 text-sm"><span class="dot bg-amber-500"></span>ERROR</span>`
              : `<span class="inline-flex items-center gap-2 text-rose-300 text-sm"><span class="dot bg-rose-500"></span>STOPPED</span>`;
          const audioStatus = ch.audio_name
            ? (ch.audio_busy ? `<span class="audio-status text-rose-400">Busy</span>` : `<span class="audio-status text-emerald-400">Ready</span>`)
            : `<span class="audio-status text-rose-400">No Audio</span>`;
          const audioSelect = buildAudioSelect(ch);
          const controls = ch.alive
            ? `<button class="btn btn-sm btn-danger" onclick="stopChannel('${ch.id}')">إيقاف</button>
               <button class="btn btn-sm btn-outline" onclick="restartChannel('${ch.id}')">إعادة</button>`
            : `<button class="btn btn-sm btn-primary" onclick="startSaved('${ch.id}')">تشغيل</button>
               <button class="btn btn-sm btn-outline" onclick="restartChannel('${ch.id}')">إعادة</button>`;
          tr.innerHTML =
            `<td>${ch.id}</td>`+
            `<td>${ch.title||''}</td>`+
            `<td>${ch.pid||0}</td>`+
            `<td>
               ${audioSelect}
               <div class="flex items-center gap-2 mt-1">
                 <div class="audio-meter"><div class="audio-meter-fill" id="meter_${ch.id}"></div></div>
                 ${audioStatus}
               </div>
               <div class="flex items-center gap-2 mt-2">
               <button class="btn btn-sm btn-outline" onclick="AudioManager.testAudio('${ch.id}')">اختبار الصوت</button>
               <button class="btn btn-sm btn-outline" onclick="AudioManager.stopTest('${ch.id}')">إيقاف</button>
               </div>
             </td>`+
            `<td>${status}</td>`+
            `<td class="flex items-center gap-2">
               ${controls}
               <button class="btn btn-sm btn-outline" onclick="PreviewStreamManager.start('${ch.id}')">معاينة البث</button>
               <button class="btn btn-sm btn-outline" onclick="PreviewStreamManager.stop('${ch.id}')">إيقاف المعاينة</button>
               <button class="btn btn-sm btn-outline" onclick="deleteChannel('${ch.id}')">حذف</button>
             </td>`;
          tb.appendChild(tr);
        });
        AudioManager.updateMeters(r.channels || []);
      } catch (error) {
        console.error('loadStatus Error:', error);
      }
    }
    window.loadStatus = loadStatus;
    loadStatus();
    setInterval(loadStatus, 3000);
  }
});

async function startChannel(){
  try {
    const id    = document.getElementById('ch_id').value.trim() || ('ch'+Date.now());
    const title = document.getElementById('ch_title').value.trim();

    const input_type = document.getElementById('input_type').value;
    const input_url  = (document.getElementById('input_url')?.value || '').trim();
    const rtsp_transport = (document.getElementById('rtsp_transport')?.value || 'tcp');
    
    // File input
    const input_file = (document.getElementById('input_file')?.value || '').trim();
    const file_loop = document.getElementById('file_loop')?.checked || false;
    const file_re = document.getElementById('file_re')?.checked !== false; // default true
    
    // Folder input
    const input_folder = (document.getElementById('input_folder')?.value || '').trim();
    const folder_pattern = (document.getElementById('folder_pattern')?.value || '*.mp4,*.mkv,*.avi,*.mov,*.flv').trim();
    const folder_loop = document.getElementById('folder_loop')?.checked !== false; // default true
    const folder_shuffle = document.getElementById('folder_shuffle')?.checked || false;

    const video_name  = document.getElementById('video_name').value;
    const video_index = document.getElementById('video_index').value || 0;
    const audio_name  = document.getElementById('audio_name').value;
    const audio_index = document.getElementById('audio_index').value || 0;
    const offset_x = document.getElementById('offset_x')?.value || 0;
    const offset_y = document.getElementById('offset_y')?.value || 0;
    const width = document.getElementById('width')?.value || 1280;
    const height = document.getElementById('height')?.value || 720;
    const capture_mode = document.getElementById('capture_mode')?.value || 'custom';
    const capture_backend = document.getElementById('capture_backend')?.value || 'gdigrab';
    const window_title = (document.getElementById('window_title')?.value || '').trim();
    const app_audio_enabled = document.getElementById('app_audio_enabled')?.checked || false;
    const app_audio_name = document.getElementById('app_audio_name')?.value || '';
    const app_audio_index = document.getElementById('app_audio_index')?.value || 0;
    const app_audio_volume = document.getElementById('app_audio_volume')?.value || 100;
    const mic_enabled = document.getElementById('mic_enabled')?.checked || false;
    const mic_audio_volume = document.getElementById('mic_audio_volume')?.value || 100;
    const monitor = (window.MonitorManager && MonitorManager.getSelected)
      ? MonitorManager.getSelected()
      : { id: 'monitor1', x: 0, y: 0, width: window.screen?.width || 0, height: window.screen?.height || 0 };

    const resolution = document.getElementById('resolution').value.trim();
    const fps  = document.getElementById('fps').value || 30;
    const preset = document.getElementById('preset')?.value || 'ultrafast';
    const tune = document.getElementById('tune')?.value || 'zerolatency';
    const vbit = document.getElementById('vbit').value.trim();
    const abit = document.getElementById('abit').value.trim();
    const logo_path = (document.getElementById('logo_path')?.value || '').trim();
    const auto_restart = document.getElementById('auto_restart')?.checked ?? true;
    const out_mode = document.getElementById('out_mode')?.value || 'rtmp';
    const target   = document.getElementById('target').value.trim();
    const hls_time = document.getElementById('hls_time')?.value || 4;
    const hls_list_size = document.getElementById('hls_list_size')?.value || 6;
    const hls_dir = (document.getElementById('hls_dir')?.value || '').trim();
    const abr_enabled = document.getElementById('abr_enabled')?.checked || false;
    const abr_profiles = (document.getElementById('abr_profiles')?.value || '').trim();
    
    // التحقق من أن معرف القناة والمسار صحيحان
    if (!id || !id.startsWith('ch')) {
      showToast('يرجى اختيار معرف قناة صحيح (ch1-ch10)', 'error');
      return;
    }
    if ((out_mode === 'rtmp' || out_mode === 'both') && (!target || !target.startsWith('rtmp://'))) {
      showToast('يرجى التأكد من أن مسار RTMP صحيح', 'error');
      return;
    }
    if (input_type === 'screen') {
      if (capture_mode === 'window' && !window_title) {
        showToast('يرجى إدخال عنوان نافذة صحيح', 'error');
        return;
      }
      if (app_audio_enabled && !app_audio_name) {
        showToast('يرجى اختيار جهاز صوت التطبيق (Virtual Cable)', 'error');
        return;
      }
      if (mic_enabled && !audio_name) {
        showToast('يرجى اختيار جهاز الميكروفون أو تعطيله', 'error');
        return;
      }
    }

    const osApiEl = document.getElementById('osApi');
    const os_api = osApiEl ? osApiEl.textContent : 'dshow';

    const r = await postJson('start_channel', {
      id, title,
      input_type, input_url, rtsp_transport,
      input_file, file_loop, file_re,
      input_folder, folder_pattern, folder_loop, folder_shuffle,
      os_api,
      video_name, video_index, audio_name, audio_index,
      app_audio_enabled, app_audio_name, app_audio_index, app_audio_volume,
      mic_enabled, mic_audio_name: audio_name, mic_audio_index: audio_index, mic_audio_volume,
      offset_x, offset_y, width, height,
      resolution, fps, preset, tune, vbit, abit, logo_path, auto_restart,
      capture_mode, capture_backend, window_title,
      monitor: monitor.id || 'monitor1',
      monitor_x: monitor.x || 0,
      monitor_y: monitor.y || 0,
      monitor_width: monitor.width || 0,
      monitor_height: monitor.height || 0,
      out_mode, target,
      hls_time, hls_list_size, hls_dir, abr_enabled, abr_profiles
    });
    const el = document.getElementById('startMsg');
    if (el) {
      el.textContent = r.ok ? ('✅ تم تشغيل القناة PID='+r.pid) : ('❌ فشل التشغيل: '+(r.msg||''));
      el.style.color = r.ok ? '#10b981' : '#ef4444';
    }
    if (typeof showToast !== 'undefined') {
      showToast(r.ok ? `🚀 تم تشغيل ${id} (PID=${r.pid})` : ('فشل تشغيل القناة: '+(r.msg||'')), r.ok?'success':'error');
    }
    if (typeof loadStatus !== 'undefined') {
      loadStatus();
    }
  } catch (error) {
    console.error('startChannel Error:', error);
    if (typeof showToast !== 'undefined') {
      showToast('خطأ في تشغيل القناة: ' + error.message, 'error');
    }
  }
}
window.startChannel = startChannel;

async function stopChannel(id){
  try {
    if (!confirm('إيقاف القناة '+id+' ؟')) return;
    
    // إظهار رسالة التحميل
    if (typeof showToast !== 'undefined') {
      showToast('جاري إيقاف القناة...', 'info');
    }
    
    const r = await postJson('stop_channel', {id}, 10000); // timeout 10 ثوان
    
    if (typeof showToast !== 'undefined') {
      if (r.ok) {
        showToast(`⏹️ تم إيقاف ${id}${r.msg ? ': ' + r.msg : ''}`, 'success');
      } else {
        showToast('تعذّر الإيقاف: ' + (r.msg || 'خطأ غير معروف'), 'error');
      }
    }
    
    // تحديث حالة القنوات فوراً
    if (typeof loadStatus !== 'undefined') {
      setTimeout(() => loadStatus(), 500); // تحديث بعد نصف ثانية
    }
  } catch (error) {
    console.error('stopChannel Error:', error);
    if (typeof showToast !== 'undefined') {
      showToast('خطأ في إيقاف القناة: ' + error.message, 'error');
    }
    // تحديث الحالة حتى لو حدث خطأ
    if (typeof loadStatus !== 'undefined') {
      setTimeout(() => loadStatus(), 1000);
    }
  }
}
window.stopChannel = stopChannel;

async function restartChannel(id){
  try {
    if (!confirm('إعادة تشغيل القناة '+id+' ؟')) return;
    if (typeof showToast !== 'undefined') {
      showToast('جاري إعادة التشغيل...', 'info');
    }
    const r = await postJson('restart_channel', {id}, 15000);
    if (typeof showToast !== 'undefined') {
      showToast(r.ok ? `🔁 تم إعادة تشغيل ${id}` : ('فشل إعادة التشغيل: '+(r.msg||'')), r.ok?'success':'error');
    }
    if (typeof loadStatus !== 'undefined') {
      setTimeout(() => loadStatus(), 500);
    }
  } catch (error) {
    console.error('restartChannel Error:', error);
    if (typeof showToast !== 'undefined') {
      showToast('خطأ في إعادة تشغيل القناة: ' + error.message, 'error');
    }
  }
}
window.restartChannel = restartChannel;

async function deleteChannel(id){
  try {
    if (!confirm('حذف القناة '+id+' ؟ سيتم إيقافها إن وُجدت ثم حذفها من القائمة.')) return;
    const r = await post('delete_channel', {id});
    if (typeof showToast !== 'undefined') {
      showToast(r.ok ? `🗑️ تم حذف ${id}` : ('تعذّر الحذف: '+(r.msg||'')), r.ok?'success':'error');
    }
    if (typeof loadStatus !== 'undefined') {
      loadStatus();
    }
  } catch (error) {
    console.error('deleteChannel Error:', error);
    if (typeof showToast !== 'undefined') {
      showToast('خطأ في حذف القناة: ' + error.message, 'error');
    }
  }
}
window.deleteChannel = deleteChannel;

async function readLog(type){
  try {
    const idEl = document.getElementById('log_id');
    if (!idEl) return;
    const id = idEl.value.trim();
    if (!id) {
      if (typeof showToast !== 'undefined') {
        showToast('أدخل معرّف القناة أولًا', 'warning');
      }
      return;
    }
    const r = await get('read_log&id='+encodeURIComponent(id)+'&type='+encodeURIComponent(type));
    const logBox = document.getElementById('logBox');
    if (logBox) {
      logBox.textContent = r.ok ? r.log : (r.msg||'خطأ');
    }
    if (!r.ok && typeof showToast !== 'undefined') {
      showToast(r.msg||'تعذّر قراءة السجل', 'error');
    }
  } catch (error) {
    console.error('readLog Error:', error);
    if (typeof showToast !== 'undefined') {
      showToast('خطأ في قراءة السجل: ' + error.message, 'error');
    }
  }
}
window.readLog = readLog;
async function doLogout(){
  try{
    if (!confirm('هل أنت متأكد من تسجيل الخروج؟')) return;
    const r = await post('logout', {});
    if (r.ok){
      if (typeof showToast !== 'undefined') {
        showToast('تم تسجيل الخروج بنجاح 👋', 'success');
      }
      setTimeout(()=>{ window.location.href = 'auth/login.php'; }, 800);
    } else {
      if (typeof showToast !== 'undefined') {
        showToast('تعذّر تسجيل الخروج: ' + (r.msg || ''), 'error');
      }
    }
  }catch(e){
    console.error('doLogout Error:', e);
    if (typeof showToast !== 'undefined') {
      showToast('تعذّر الاتصال بالخادم أثناء تسجيل الخروج', 'error');
    }
  }
}
window.doLogout = doLogout;

// ---------- OBS-like UI helpers ----------
function obsToggleHls() {
  const mode = document.getElementById('obs_out_mode')?.value || 'rtmp';
  const box = document.getElementById('obs_hls_box');
  if (box) box.classList.toggle('hidden', mode !== 'hls');
}

function obsUpdateModeUi() {
  const mode = document.getElementById('obs_capture_mode')?.value || 'window';
  const windowBox = document.getElementById('obs_window_box');
  const regionBox = document.getElementById('obs_region_box');
  if (windowBox) windowBox.classList.toggle('hidden', mode !== 'window');
  if (regionBox) regionBox.classList.toggle('hidden', mode !== 'custom');
}

async function obsLoadWindows() {
  try {
    const data = await get('window_list');
    const select = document.getElementById('obs_window_title');
    if (!select) return;
    select.innerHTML = '<option value="">— اختر نافذة —</option>';
    if (data.ok && Array.isArray(data.windows)) {
      data.windows.forEach(t => {
        const opt = document.createElement('option');
        opt.value = t;
        opt.textContent = t;
        select.appendChild(opt);
      });
    }
  } catch (e) {
    console.error('obsLoadWindows Error:', e);
  }
}

function obsPayload() {
  const capture_mode = document.getElementById('obs_capture_mode')?.value || 'window';
  const window_title = (document.getElementById('obs_window_title')?.value || '').trim();
  const offset_x = document.getElementById('obs_offset_x')?.value || 0;
  const offset_y = document.getElementById('obs_offset_y')?.value || 0;
  const width = document.getElementById('obs_width')?.value || 1280;
  const height = document.getElementById('obs_height')?.value || 720;
  const resolution = document.getElementById('obs_resolution')?.value || '1280:720';
  const fps = document.getElementById('obs_fps')?.value || 30;
  const vbit = document.getElementById('obs_vbit')?.value || '2500k';
  const abit = document.getElementById('obs_abit')?.value || '128k';
  const out_mode = document.getElementById('obs_out_mode')?.value || 'rtmp';
  const target = (document.getElementById('obs_target')?.value || '').trim();
  const hls_time = document.getElementById('obs_hls_time')?.value || 4;
  const hls_list_size = document.getElementById('obs_hls_list')?.value || 6;
  return {
    capture_mode,
    window_title,
    offset_x,
    offset_y,
    width,
    height,
    resolution,
    fps,
    vbit,
    abit,
    out_mode,
    target,
    hls_time,
    hls_list_size,
  };
}

async function obsStart() {
  const payload = obsPayload();
  if (payload.capture_mode === 'window' && !payload.window_title) {
    showToast('يرجى اختيار نافذة أولاً', 'error');
    return;
  }
  if (payload.out_mode === 'rtmp' && !payload.target.startsWith('rtmp://')) {
    showToast('مسار RTMP غير صحيح', 'error');
    return;
  }
  if (payload.out_mode === 'hls' && !payload.target) {
    showToast('حدد مسار HLS', 'error');
    return;
  }
  const r = await postJson('obs_start', payload);
  showToast(r.ok ? 'تم بدء البث' : ('فشل: ' + (r.msg || '')), r.ok ? 'success' : 'error');
  obsRefreshStatus();
}

async function obsStop() {
  const r = await postJson('obs_stop', {});
  showToast(r.ok ? 'تم إيقاف البث' : (r.msg || 'فشل الإيقاف'), r.ok ? 'success' : 'warning');
  obsRefreshStatus();
}

async function obsPreviewStart() {
  const payload = obsPayload();
  if (payload.capture_mode === 'window' && !payload.window_title) {
    showToast('يرجى اختيار نافذة أولاً', 'error');
    return;
  }
  const r = await postJson('obs_preview_start', payload);
  showToast(r.ok ? 'تم بدء المعاينة' : ('فشل: ' + (r.msg || '')), r.ok ? 'success' : 'error');
  obsRefreshStatus();
}

async function obsPreviewStop() {
  const r = await postJson('obs_preview_stop', {});
  showToast(r.ok ? 'تم إيقاف المعاينة' : (r.msg || 'فشل الإيقاف'), r.ok ? 'success' : 'warning');
  obsRefreshStatus();
}

async function obsRefreshStatus() {
  try {
    const r = await get('obs_status');
    const el = document.getElementById('obs_status');
    if (el && r.ok) {
      el.textContent = r.status || 'STOPPED';
    }
    
    // فحص حالة الجسر التلقائي
    const listData = await get('window_list');
    const bEl = document.getElementById('bridge_status');
    if (bEl) {
      if (listData.active) {
        bEl.textContent = 'Bridge: ONLINE';
        bEl.className = 'badge bg-emerald-600';
      } else {
        bEl.textContent = 'Bridge: OFFLINE';
        bEl.className = 'badge bg-rose-600';
      }
    }
  } catch (e) {
    console.error('obsRefreshStatus Error:', e);
  }
}

async function setupBridge() {
  if (!confirm('سيتم إنشاء ملف تشغيل تلقائي لاكتشاف النوافذ في الخلفية. هل تريد المتابعة؟')) return;
  const r = await postJson('setup_bridge', {});
  if (r.ok) {
    alert('✅ تم إنشاء الملفات! \nالرجاء تشغيل ملف START_AUTO_DETECTOR.bat الموجود في مجلد live مرة واحدة فقط.');
  }
}

<?php if ($renderView === 'obs'): ?>
document.addEventListener('DOMContentLoaded', () => {
  obsLoadWindows();
  obsToggleHls();
  obsUpdateModeUi();
  document.getElementById('obs_capture_mode')?.addEventListener('change', obsUpdateModeUi);
  obsRefreshStatus();
  setInterval(obsRefreshStatus, 3000);
});
<?php endif; ?>

// Init
toggleInputMode();

// ============================================
// إصلاح مشكلة عدم القدرة على النقر على حقول الإدخال
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    // التأكد من أن جميع حقول الإدخال قابلة للنقر
    const allInputs = document.querySelectorAll('input, textarea');
    const inputs = Array.from(allInputs).filter(function(input) {
        const type = input.type || 'text';
        return type === 'text' || type === 'number' || type === 'url' || type === 'search' || type === 'email' || type === 'password' || input.tagName === 'TEXTAREA';
    });
    
    inputs.forEach(function(input) {
        // إزالة أي event listeners قد تمنع التفاعل
        input.style.pointerEvents = 'auto';
        input.style.userSelect = 'text';
        input.style.webkitUserSelect = 'text';
        input.style.cursor = 'text';
        
        // التأكد من أن الحقل قابل للتركيز
        input.addEventListener('mousedown', function(e) {
            e.stopPropagation();
            this.focus();
        }, true);
        
        input.addEventListener('click', function(e) {
            e.stopPropagation();
            this.focus();
        }, true);
        
        // منع أي تداخل من العناصر الأب
        input.addEventListener('focus', function(e) {
            e.stopPropagation();
            this.style.pointerEvents = 'auto';
            this.style.zIndex = '1000';
        }, true);
    });
    
    // التأكد من أن الحقول قابلة للنقر حتى بعد التحديثات الديناميكية
    const observer = new MutationObserver(function(mutations) {
        mutations.forEach(function(mutation) {
            if (mutation.addedNodes.length) {
                mutation.addedNodes.forEach(function(node) {
                    if (node.nodeType === 1) { // Element node
                        const newInputs = node.querySelectorAll ? node.querySelectorAll('input[type="text"], input[type="number"], input[type="url"], textarea') : [];
                        newInputs.forEach(function(input) {
                            input.style.pointerEvents = 'auto';
                            input.style.userSelect = 'text';
                            input.style.cursor = 'text';
                        });
                    }
                });
            }
        });
    });
    
    observer.observe(document.body, {
        childList: true,
        subtree: true
    });
    
    console.log('تم تفعيل حقول الإدخال - يمكنك الآن النقر والتعديل عليها');
});
</script>
</body>
</html>
