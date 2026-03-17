<?php
header('Content-Type: application/json');

// Input
$channelId = $_GET['id'] ?? 'ch1';

$pidFile = __DIR__ . '/pid.txt';
// New log path
$logFile = __DIR__ . "/live/logs/ffmpeg/stream_{$channelId}.log";

$status = 'stopped';
$pid = null;

if (file_exists($pidFile)) {
    $pid = trim(file_get_contents($pidFile));
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        $check = shell_exec("tasklist /FI \"PID eq $pid\" 2T>&1"); // 2T is typo in previous? 2>&1
        if (strpos($check, $pid) !== false) {
            $status = 'running';
        } else {
            // Cleanup if stale? Maybe let start_stream handle it to avoid race.
        }
    }
}

// Read Last Lines of Log
$logs = '';
if (file_exists($logFile)) {
    // Read last 2KB to be safe
    $logs = tailCustom($logFile, 50);
} else {
    $logs = "Log file not found at: $logFile";
}

echo json_encode([
    'ok' => true,
    'status' => $status,
    'pid' => $pid,
    'logs' => $logs
]);

function tailCustom($filepath, $lines = 10) {
    if (!file_exists($filepath)) return "";
    // Simple naive tail
    $data = file($filepath);
    if (!$data) return "";
    return implode("", array_slice($data, -$lines));
}
?>
