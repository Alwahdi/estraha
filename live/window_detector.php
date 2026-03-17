<?php
declare(strict_types=1);

/**
 * window_detector.php
 * - Returns visible top-level window titles on Windows as JSON
 * - Uses PowerShell to query MainWindowTitle
 * - Filters empty titles and duplicates
 */

header('Content-Type: application/json; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', '0');

// ضمان إخراج JSON حتى في حالة fatal error
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && !headers_sent()) {
        echo json_encode([
            'ok' => false,
            'windows' => [],
            'msg' => 'PHP error',
            'raw' => $err['message'] ?? ''
        ], JSON_UNESCAPED_UNICODE);
    }
});

if (stripos(PHP_OS_FAMILY ?? PHP_OS, 'Windows') === false) {
    echo json_encode(['ok'=>false, 'windows'=>[], 'msg'=>'Windows only'], JSON_UNESCAPED_UNICODE);
    exit;
}

$ps = <<<'PS'
$wins = Get-Process | Where-Object { $_.MainWindowHandle -ne 0 -and $_.MainWindowTitle } |
  Select-Object -ExpandProperty MainWindowTitle | Sort-Object -Unique
$wins = $wins | Where-Object { -not [string]::IsNullOrWhiteSpace($_) }
[pscustomobject]@{ ok = $true; windows = $wins } | ConvertTo-Json -Compress
PS;

$tmp = tempnam(sys_get_temp_dir(), 'wins_');
$ps1 = $tmp ? ($tmp . '.ps1') : '';
if ($ps1 !== '') {
    @rename($tmp, $ps1);
    @file_put_contents($ps1, $ps);
}
$cmd = 'powershell -NoLogo -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($ps1) . ' 2>&1';
$out = [];
@exec($cmd, $out, $code);
if ($ps1 !== '' && file_exists($ps1)) {
    @unlink($ps1);
}
$raw = trim(implode("\n", $out));

if ($code !== 0 || $raw === '') {
    echo json_encode(['ok'=>false, 'windows'=>[], 'msg'=>'Failed to read windows', 'raw'=>$raw], JSON_UNESCAPED_UNICODE);
    exit;
}

// Try to extract JSON from output (PowerShell may emit extra lines)
$json = '';
foreach (array_reverse($out) as $line) {
    $line = trim($line);
    if ($line === '') continue;
    if ($line[0] === '{' || $line[0] === '[') {
        $json = $line;
        break;
    }
}
if ($json === '') {
    $json = $raw;
}

$data = json_decode($json, true);
if (!is_array($data)) {
    echo json_encode(['ok'=>false, 'windows'=>[], 'msg'=>'Invalid PowerShell output', 'raw'=>$raw], JSON_UNESCAPED_UNICODE);
    exit;
}
if (isset($data['windows']) && is_array($data['windows'])) {
    $windows = [];
    foreach ($data['windows'] as $t) {
        $title = trim((string)$t);
        if ($title === '') continue;
        $windows[] = $title;
    }
    echo json_encode(['ok'=>true, 'windows'=>$windows], JSON_UNESCAPED_UNICODE);
    exit;
}

$windows = [];
foreach ($data as $t) {
    $title = trim((string)$t);
    if ($title === '') continue;
    $windows[] = $title;
}

echo json_encode(['ok'=>true, 'windows'=>$windows], JSON_UNESCAPED_UNICODE);
