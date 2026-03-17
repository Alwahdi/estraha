<?php
header('Content-Type: application/json');

$stateFile = __DIR__ . '/../stream_state.json';
$channels = [];

if (file_exists($stateFile)) {
    $currentStreams = json_decode(file_get_contents($stateFile), true);
    
    // Normalize mapping
    if (isset($currentStreams['pid'])) {
         $legacyId = $currentStreams['id'] ?? 'ch1';
         $currentStreams = [$legacyId => $currentStreams];
    }
    
    // Iterate and Verify
    $activeCount = 0;
    foreach ($currentStreams as $id => $info) {
        $pid = $info['pid'];
        $isRunning = false;
        
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $check = shell_exec("tasklist /FI \"PID eq $pid\" 2>&1");
            if (strpos($check, (string)$pid) !== false) {
                $isRunning = true;
            }
        } else {
             $isRunning = (posix_getpgid($pid) !== false);
        }
        
        $status = $isRunning ? 'live' : 'stopped';
        
        // If state says stopped, trust it (PID might be reused or null)
        if (isset($info['status']) && $info['status'] === 'stopped') {
            $status = 'stopped';
        } else if (!$isRunning && $pid) {
            // Process died unexpectedly
            $status = 'stopped';
        }

        $channels[$id] = [
            'id' => $id,
            'pid' => $pid,
            'status' => $status,
            'type' => $info['type'] ?? 'unknown',
            'window' => $info['window'] ?? '',
            'video_name' => $info['video_name'] ?? '',
            'start_time' => $info['start_time'] ?? 0
        ];
        // Always include so we can delete them
        $activeCount++;
    }
    
    // Cleanup if none active
    if ($activeCount === 0 && !empty($currentStreams)) {
        // All dead?
        // Maybe don't delete file here to allow get_channels to be read-only, 
        // rely on stop_stream or lazy cleanup in start
    }
}

echo json_encode(['ok' => true, 'channels' => $channels]);
?>

