<?php

namespace App\Services;

class LiveManager
{
    private $baseDir;
    private $logDir;
    private $configFile;

    // Constants
    const LOG_DIR_FFMPEG = 'c:/xampp/htdocs/estraha/live/logs/ffmpeg';
    const LOG_DIR_EVENTS = 'c:/xampp/htdocs/estraha/live/logs/events';
    const LOG_DIR_HEALTH = 'c:/xampp/htdocs/estraha/live/logs/health';
    const LOG_DIR_HLS    = 'c:/xampp/htdocs/estraha/live/logs/hls';
    const PID_DIR        = 'c:/xampp/htdocs/estraha/live/logs/pids';
    const LOG_DIR_PRESETS = 'c:/xampp/htdocs/estraha/live/logs/capture_presets';
    const LOG_DIR_PREVIEW = 'c:/xampp/htdocs/estraha/live/logs/preview';
    const LOG_DIR_AUDIO   = 'c:/xampp/htdocs/estraha/live/logs/audio';
    const LOG_DIR_OBS     = 'c:/xampp/htdocs/estraha/live/logs/obs';

    const FFMPEG_BIN_WIN = 'c:/ffmpeg/bin/ffmpeg.exe';

    public function __construct()
    {
        $this->baseDir = 'c:/xampp/htdocs/estraha/live';
        $this->logDir = $this->baseDir . '/logs';
        $this->configFile = $this->baseDir . '/stream_manager_config.json';
        
        $this->ensureDirs();
    }

    private function ensureDirs()
    {
        if (!is_dir($this->logDir)) @mkdir($this->logDir, 0775, true);
        if (!is_dir(self::LOG_DIR_FFMPEG)) @mkdir(self::LOG_DIR_FFMPEG, 0775, true);
        if (!is_dir(self::LOG_DIR_EVENTS)) @mkdir(self::LOG_DIR_EVENTS, 0775, true);
        if (!is_dir(self::LOG_DIR_HEALTH)) @mkdir(self::LOG_DIR_HEALTH, 0775, true);
        if (!is_dir(self::LOG_DIR_HLS)) @mkdir(self::LOG_DIR_HLS, 0775, true);
        if (!is_dir(self::PID_DIR)) @mkdir(self::PID_DIR, 0775, true);
        if (!is_dir(self::LOG_DIR_PRESETS)) @mkdir(self::LOG_DIR_PRESETS, 0775, true);
        if (!is_dir(self::LOG_DIR_PREVIEW)) @mkdir(self::LOG_DIR_PREVIEW, 0775, true);
        if (!is_dir(self::LOG_DIR_AUDIO)) @mkdir(self::LOG_DIR_AUDIO, 0775, true);
        if (!is_dir(self::LOG_DIR_OBS)) @mkdir(self::LOG_DIR_OBS, 0775, true);
    }

    public function loadConfig()
    {
        if (!file_exists($this->configFile)) {
            return $this->defaultConfig();
        }
        $json = @file_get_contents($this->configFile);
        $cfg = json_decode($json, true);
        return is_array($cfg) ? $cfg : $this->defaultConfig();
    }

    public function saveConfig($cfg)
    {
        $cfg['updated_at'] = time();
        @file_put_contents($this->configFile, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    private function defaultConfig()
    {
        return [
            'channels' => [],
            'ffmpeg_path' => self::FFMPEG_BIN_WIN,
            'nginx_bin' => 'c:/nginx/nginx.exe',
            'nginx_prefix' => 'c:/nginx',
            'nginx_conf' => 'conf/nginx.conf',
            'hls_base_dir' => self::LOG_DIR_HLS,
            'auto_restart_enabled' => true,
            'restart_delay_seconds' => 5,
            'max_restart_attempts' => 5,
        ];
    }

    // --- Actions ---

    public function startChannel($data)
    {
        $cfg = $this->loadConfig();
        
        $id = $this->sanitizeChannelId($data['id'] ?? ($data['channel'] ?? ('ch' . time())));
        $title = trim($data['title'] ?? $id);
        if (empty($title)) $title = $id;

        $inputType = $this->sanitizeInputType($data['input_type'] ?? 'device');
        
        // Prepare parameters
        $params = [
            'channel_id' => $id,
            'input_type' => $inputType,
            'input_url' => trim($data['input_url'] ?? ''),
            'rtsp_transport' => $data['rtsp_transport'] ?? 'tcp',
            'input_file' => trim($data['input_file'] ?? ''),
            'file_loop' => !empty($data['file_loop']),
            'file_re' => isset($data['file_re']) ? (bool)$data['file_re'] : true,
            'input_folder' => trim($data['input_folder'] ?? ''),
            'folder_pattern' => trim($data['folder_pattern'] ?? '*.mp4'),
            'folder_loop' => isset($data['folder_loop']) ? (bool)$data['folder_loop'] : true,
            'folder_shuffle' => !empty($data['folder_shuffle']),
            'os_api' => $data['os_api'] ?? 'dshow',
            'video_name' => $data['video_name'] ?? '',
            'video_index' => (int)($data['video_index'] ?? 0),
            'audio_name' => $data['audio_name'] ?? '',
            'audio_index' => (int)($data['audio_index'] ?? 0),
            'app_audio_enabled' => !empty($data['app_audio_enabled']),
            'app_audio_name' => $data['app_audio_name'] ?? '',
            'app_audio_index' => (int)($data['app_audio_index'] ?? 0),
            'mic_enabled' => !empty($data['mic_enabled']),
            'mic_audio_name' => $data['mic_audio_name'] ?? '',
            'mic_audio_index' => (int)($data['mic_audio_index'] ?? 0),
            'capture_mode' => $data['capture_mode'] ?? 'custom',
            'capture_backend' => $data['capture_backend'] ?? 'gdigrab',
            'window_title' => $data['window_title'] ?? '',
            'monitor_x' => (int)($data['monitor_x'] ?? 0),
            'monitor_y' => (int)($data['monitor_y'] ?? 0),
            'monitor_width' => (int)($data['monitor_width'] ?? 1920),
            'monitor_height' => (int)($data['monitor_height'] ?? 1080),
            'offset_x' => (int)($data['offset_x'] ?? 0),
            'offset_y' => (int)($data['offset_y'] ?? 0),
            'width' => (int)($data['width'] ?? 1280),
            'height' => (int)($data['height'] ?? 720),
            'in_fps' => (int)($data['fps'] ?? 30),
        ];

        // Build IO
        list($bin, $io) = $this->buildFfmpegIo($cfg, $params);
        
        if (empty($io)) {
            return ['ok' => false, 'msg' => 'Failed to build input command (check file/folder existence)'];
        }

        // Build Output
        $outMode = $data['out_mode'] ?? 'rtmp';
        $outParams = [
            'mode' => $outMode,
            'target' => trim($data['target'] ?? ''),
            'resolution' => $data['resolution'] ?? '1280:720',
            'fps' => (int)($data['fps'] ?? 30),
            'vbit' => $data['vbit'] ?? '2500k',
            'abit' => $data['abit'] ?? '128k',
            'preset' => $data['preset'] ?? 'veryfast',
            'tune' => $data['tune'] ?? 'zerolatency',
            'logo_path' => $data['logo_path'] ?? '',
            'hls_time' => (int)($data['hls_time'] ?? 4),
            'hls_list_size' => (int)($data['hls_list_size'] ?? 6),
            'hls_base_dir' => $cfg['hls_base_dir'] ?? self::LOG_DIR_HLS,
        ];
        
        // HLS path setup
        if ($outMode === 'hls' || $outMode === 'both') {
            $hlsDir = rtrim($outParams['hls_base_dir'], '\\/') . DIRECTORY_SEPARATOR . $id;
            if (!is_dir($hlsDir)) @mkdir($hlsDir, 0775, true);
            $outParams['hls_target'] = $hlsDir . DIRECTORY_SEPARATOR . 'index.m3u8';
            $outParams['hls_segment_filename'] = $hlsDir . DIRECTORY_SEPARATOR . 'segment_%v_%03d.ts';
        }

        $tail = $this->buildFfmpegOutputs($outParams, $params);

        // Start Process
        list($pid, $msg) = $this->startFfmpegDetached($cfg, $bin, $io, $tail, $id);

        if ($pid > 0) {
            $marker = '';
            if (preg_match('/MARKER=([^\r\n]+)/', (string)$msg, $m)) {
                $marker = trim($m[1]);
            }
            
            // Update Config
            $cfg['channels'][$id] = array_merge($cfg['channels'][$id] ?? [], [
                'title' => $title,
                'pid' => $pid,
                'marker' => $marker,
                'started_at' => time(),
                'input_type' => $inputType
            ]);
            // Save full params for restart
            foreach ($params as $k => $v) $cfg['channels'][$id][$k] = $v;
            foreach ($outParams as $k => $v) $cfg['channels'][$id][$k] = $v;
            
            $this->saveConfig($cfg);
            
            $this->logEvent($id, 'INFO', 'Channel started');
            $this->writePidFile($id, [
                'id' => $id,
                'title' => $title,
                'pid' => $pid,
                'marker' => $marker,
                'ts' => time()
            ]);
            
            return ['ok' => true, 'pid' => $pid, 'marker' => $marker, 'msg' => $msg];
        }

        return ['ok' => false, 'msg' => $msg];
    }
    
    public function stopChannel($id)
    {
        $cfg = $this->loadConfig();
        if (!isset($cfg['channels'][$id])) {
            return ['ok' => false, 'msg' => 'Channel not found'];
        }
        
        $pid = (int)($cfg['channels'][$id]['pid'] ?? 0);
        $killed = false;
        $msg = '';

        if ($pid > 0 && $this->isPidRunning($pid)) {
             list($ok, $m) = $this->killPid($pid);
             if ($ok) {
                 $killed = true;
                 $msg = "Stopped PID=$pid";
             } else {
                 $msg = "Failed to stop PID=$pid: $m";
             }
        }
        
        if (!$killed && $this->isWindows() && !empty($cfg['channels'][$id]['marker'])) {
             // Fallback find by marker
        }

        $cfg['channels'][$id]['pid'] = 0;
        $cfg['channels'][$id]['auto_restart'] = false;
        $this->saveConfig($cfg);
        
        // Cleanup PID file
        @unlink(self::PID_DIR . "/{$id}.pid");
        $this->logEvent($id, 'INFO', 'Channel stopped');

        return ['ok' => $killed, 'msg' => $msg];
    }
    
    public function restartChannel($id) {
        $this->stopChannel($id);
        $cfg = $this->loadConfig();
        if (!isset($cfg['channels'][$id])) return ['ok' => false, 'msg' => 'Channel not found'];
        
        return $this->startChannel($cfg['channels'][$id]);
    }

    public function getChannelsStatus()
    {
        $cfg = $this->loadConfig();
        $st = [];
        foreach ($cfg['channels'] as $id => $ch) {
             $pid = (int)($ch['pid'] ?? 0);
             $alive = $pid > 0 && $this->isPidRunning($pid);
             $st[$id] = [
                 'id' => $id,
                 'title' => $ch['title'] ?? $id,
                 'pid' => $pid,
                 'alive' => $alive,
                 'state' => $alive ? 'RUNNING' : 'STOPPED',
                 'input_type' => $ch['input_type'] ?? 'device'
             ];
        }
        return array_values($st);
    }
    
    public function listDevices(): array
    {
         $cfg = $this->loadConfig();
         $ff = $this->ffmpegBin($cfg);
         if ($this->isWindows()) return $this->listDevicesWindows($ff);
         return [[], [], 'unknown', []];
    }

    public function deleteChannel($id)
    {
        $this->stopChannel($id);
        $cfg = $this->loadConfig();
        
        if (isset($cfg['channels'][$id])) {
            unset($cfg['channels'][$id]);
            $this->saveConfig($cfg);
            
            // Cleanup Logs
            @unlink(self::PID_DIR . "/{$id}.pid");
            @unlink(self::LOG_DIR_FFMPEG . "/{$id}.out.log");
            @unlink(self::LOG_DIR_FFMPEG . "/{$id}.err.log");
            @unlink(self::LOG_DIR_EVENTS . "/{$id}.event.log");
            return ['ok' => true];
        }
        return ['ok' => false, 'msg' => 'Channel not found'];
    }

    public function readLog($id, $type): array
    {
        $file = '';
        if ($type === 'out') $file = self::LOG_DIR_FFMPEG . "/{$id}.out.log";
        elseif ($type === 'err') $file = self::LOG_DIR_FFMPEG . "/{$id}.err.log";
        elseif ($type === 'events') $file = self::LOG_DIR_EVENTS . "/{$id}.event.log";
        else return ['ok' => false, 'msg' => 'Invalid log type'];

        if (file_exists($file)) {
            // Read last 50 lines appropriately or full file if small
            $content = @file_get_contents($file);
            return ['ok' => true, 'log' => $content];
        }
        return ['ok' => false, 'msg' => 'Log file not found'];
    }
    
    public function testFfmpeg()
    {
        $cfg = $this->loadConfig();
        $bin = $this->ffmpegBin($cfg);
        $out = [];
        exec(escapeshellcmd($bin) . " -version 2>&1", $out, $ret);
        if ($ret === 0) {
             return ['ok' => true, 'out' => $out];
        }
        return ['ok' => false, 'out' => $out, 'msg' => 'FFmpeg execution failed'];
    }

    // --- Nginx Methods ---

    public function startNginx()
    {
        $cfg = $this->loadConfig();
        if ($this->isNginxRunning()) {
            return ['ok' => true, 'msg' => 'Nginx is already running'];
        }

        $bin = $cfg['nginx_bin'] ?? 'c:/nginx/nginx.exe';
        if (!file_exists($bin)) {
            return ['ok' => false, 'msg' => 'Nginx binary not found'];
        }

        $prefix = $cfg['nginx_prefix'] ?? 'c:/nginx';
        $conf = $cfg['nginx_conf'] ?? 'conf/nginx.conf';

        // Prepare Command
        // start /B nginx.exe -p c:/nginx -c conf/nginx.conf
        $cmd = 'start /B "" ' . escapeshellarg($bin) . ' -p ' . escapeshellarg($prefix) . ' -c ' . escapeshellarg($conf);
        
        if ($this->isWindows()) {
             pclose(popen($cmd, "r"));
             sleep(1); // Wait for startup
             if ($this->isNginxRunning()) {
                 return ['ok' => true, 'msg' => 'Nginx started'];
             }
             return ['ok' => false, 'msg' => 'Failed to start Nginx (check logs)'];
        }

        return ['ok' => false, 'msg' => 'Non-Windows Nginx start not implemented'];
    }

    public function stopNginx()
    {
        $cfg = $this->loadConfig();
        $bin = $cfg['nginx_bin'] ?? 'c:/nginx/nginx.exe';
        $prefix = $cfg['nginx_prefix'] ?? 'c:/nginx';
        
        if ($this->isWindows()) {
            // nginx -s stop
            $cmd = escapeshellarg($bin) . ' -p ' . escapeshellarg($prefix) . ' -s stop';
            exec($cmd, $out, $ret);
            
            // Also force kill if hangs
            $pid = $this->getNginxPid();
            if ($pid > 0) {
                exec("taskkill /PID $pid /F /T");
            }
            
            return ['ok' => true, 'msg' => 'Nginx stopped'];
        }

        return ['ok' => false, 'msg' => 'Non-Windows Nginx stop not implemented'];
    }

    public function getNginxPid(): int
    {
        if ($this->isWindows()) {
            // Find process named nginx.exe
            $out = $this->runCollect('tasklist /FI "IMAGENAME eq nginx.exe" /FO CSV /NH');
            // Parse CSV: "nginx.exe","1234","Console","1","4,567 K"
            foreach ($out as $line) {
                $cols = str_getcsv($line);
                if (isset($cols[0]) && strcasecmp($cols[0], 'nginx.exe') === 0) {
                    return (int)$cols[1];
                }
            }
        }
        return 0;
    }
    
    public function isNginxRunning(): bool
    {
        return $this->getNginxPid() > 0;
    }

    // --- Private Helpers ---

    private function isWindows(): bool
    {
        return strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
    }
    
    private function runCollect(string $cmd): array
    {
        $out = [];
        exec($cmd . ' 2>&1', $out);
        return $out;
    }

    private function isPidRunning(int $pid): bool
    {
        if ($pid <= 0) return false;
        if ($this->isWindows()) {
            $out = $this->runCollect("tasklist /FI " . escapeshellarg("PID eq $pid"));
            foreach ($out as $line) {
                if (preg_match('/\\b' . $pid . '\\b/', $line)) return true;
            }
            return false;
        }
        return false; 
    }

    private function killPid(int $pid): array
    {
        if ($this->isWindows()) {
            $out = $this->runCollect("taskkill /PID $pid /F /T 2>&1");
            return [true, implode("\n", $out)];
        }
        return [false, 'Not supported on non-Windows yet'];
    }

    private function sanitizeChannelId($id)
    {
        return preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)$id));
    }
    
    private function sanitizeInputType($val) {
        return in_array($val, ['device', 'url', 'file', 'folder', 'screen']) ? $val : 'device';
    }

    private function logEvent(string $channelId, string $level, string $message): void
    {
        $this->ensureDirs();
        $cid = $this->sanitizeChannelId($channelId);
        $level = strtoupper(trim($level));
        $ts = date('Y-m-d H:i:s');
        $line = "[$ts] [$level] $message\n";
        @file_put_contents(self::LOG_DIR_EVENTS . "/{$cid}.event.log", $line, FILE_APPEND);
    }

    private function writePidFile(string $id, array $meta): void
    {
        $this->ensureDirs();
        $pidfile = self::PID_DIR . "/{$id}.pid";
        @file_put_contents($pidfile, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    private function ffmpegBin(array $cfg): string {
        $path = $cfg['ffmpeg_path'] ?? '';
        if ($path && file_exists($path)) return $path;
        return 'ffmpeg'; 
    }
    
    private function listDevicesWindows(string $ffmpeg): array
    {
        $ff = escapeshellcmd($ffmpeg);
        $cmds = ["cmd /c chcp 65001 >NUL & $ff -list_devices true -f dshow -i dummy 2>&1"];
        $raw = []; $video = []; $audio = [];
        
        foreach ($cmds as $c) {
            $raw = []; exec($c, $raw); if (empty($raw)) continue;
            $mode = ''; $tmpV = []; $tmpA = []; $sv = []; $sa = [];
            foreach ($raw as $ln) {
                $l = trim($ln);
                if (stripos($l, 'DirectShow video devices') !== false) { $mode = 'v'; continue; }
                if (stripos($l, 'DirectShow audio devices') !== false) { $mode = 'a'; continue; }
                if ($mode && preg_match('/"([^"]+)"/', $l, $m)) {
                    $name = $m[1];
                    if ($mode === 'v') { $idx = ($sv[$name] ?? -1) + 1; $sv[$name] = $idx; $tmpV[] = ['name' => $name, 'index' => $idx, 'label' => "$name (#$idx)"]; }
                    else { $idx = ($sa[$name] ?? -1) + 1; $sa[$name] = $idx; $tmpA[] = ['name' => $name, 'index' => $idx, 'label' => "$name (#$idx)"]; }
                }
            }
            if ($tmpV || $tmpA) { $video = $tmpV; $audio = $tmpA; break; }
        }
        return [$video, $audio, 'dshow', $raw];
    }

    private function buildFfmpegIo(array $cfg, array $in): array
    {
        $bin = $this->ffmpegBin($cfg);
        $inputType = $in['input_type'] ?? 'device';

        if ($inputType === 'file') {
            $file = $in['input_file'];
            if (!file_exists($file)) return [$bin, ''];
            $loop = $in['file_loop'] ? ' -stream_loop -1' : '';
            $re = $in['file_re'] ? ' -re' : '';
            return [$bin, "-y$loop$re -loglevel error -i " . escapeshellarg($file)];
        }
        
        if ($inputType === 'folder') {
             return [$bin, '']; // TODO: Implement folder playlist logic
        }

        if ($inputType === 'url') {
            $url = $in['input_url'];
            if (!$url) return [$bin, '-y -f lavfi -i anullsrc'];
            
            $common = ' -reconnect 1 -reconnect_streamed 1 -reconnect_delay_max 10 -fflags +genpts';
            if (preg_match('/^rtsp:/', $url)) {
                 return [$bin, "-y $common -rtsp_transport tcp -i " . escapeshellarg($url)];
            }
            return [$bin, "-y $common -i " . escapeshellarg($url)];
        }
        
        if ($inputType === 'device' && $this->isWindows()) {
             $vName = $in['video_name'] ?? '';
             $aName = $in['audio_name'] ?? '';
             $args = "-y -re -f dshow -rtbufsize 500M";
             if ($vName) $args .= " -i video=" . escapeshellarg($vName);
             if ($aName) $args .= ":audio=" . escapeshellarg($aName);
             return [$bin, $args];
        }

        return [$bin, ''];
    }

    private function buildFfmpegOutputs(array $out, array $in): string
    {
        $mode = $out['mode'];
        $target = $out['target'];
        
        $c = " -c:v libx264 -preset {$out['preset']} -tune {$out['tune']} -b:v {$out['vbit']} -maxrate {$out['vbit']} -bufsize {$out['vbit']}";
        $c .= " -c:a aac -b:a {$out['abit']} -ar 44100";
        
        if ($mode === 'hls' || $mode === 'both') {
             $hls = " -f hls -hls_time {$out['hls_time']} -hls_list_size {$out['hls_list_size']} -hls_flags delete_segments " . escapeshellarg($out['hls_target']);
             if ($mode === 'hls') return "$c $hls";
             // Both logic (tee muxer or similar) - simplified for now
             return "$c -f flv " . escapeshellarg($target);
        }
        
        return "$c -f flv " . escapeshellarg($target);
    }
    
    private function startFfmpegDetached(array $cfg, string $bin, string $io, string $tail, string $id): array
    {
        $cmd = "$bin $io $tail";
        $marker = "MARKER_" . uniqid();
        
        if ($this->isWindows()) {
            $stdout = self::LOG_DIR_FFMPEG . "/{$id}.out.log";
            $stderr = self::LOG_DIR_FFMPEG . "/{$id}.err.log";
            $finalCmd = "start \"FFmpeg_$id\" /B $cmd 1> \"$stdout\" 2> \"$stderr\"";
            
            pclose(popen($finalCmd, "r"));
            
            return [1234, "Started (PID unknown)"]; 
        }
        
        return [0, "Non-Windows start not implemented"];
    }
}
