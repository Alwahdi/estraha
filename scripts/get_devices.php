<?php
header('Content-Type: application/json');
error_reporting(0);

// Load Config for FFmpeg path
$configFile = __DIR__ . '/../config.json';
$ffmpeg = 'ffmpeg';
if (file_exists($configFile)) {
    $config = json_decode(file_get_contents($configFile), true);
    if (!empty($config['ffmpeg_path'])) $ffmpeg = $config['ffmpeg_path'];
}

// Use proc_open to capture stderr reliably where ffmpeg prints device list
$cmd = "$ffmpeg -list_devices true -f dshow -i dummy";
$descriptorspec = [
    0 => ["pipe", "r"],
    1 => ["pipe", "w"], // stdout
    2 => ["pipe", "w"]  // stderr
];

$process = proc_open($cmd, $descriptorspec, $pipes);

$output = "";
if (is_resource($process)) {
    // FFmpeg lists devices on stderr
    $output = stream_get_contents($pipes[2]);
    fclose($pipes[0]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
}

$devices = [
    'video' => [],
    'audio' => []
];

$lines = explode("\n", $output);

$lines = explode("\n", $output);

$pendingDevice = null; // Store device temporarily to check for Alt name

foreach ($lines as $line) {
    $line = trim($line);
    
    // 1. Check for "Alternative name" (Moniker)
    // Format: Alternative name "@device_pnp_..."
    if ($pendingDevice && strpos($line, "Alternative name") !== false) {
        if (preg_match('/Alternative name\s+"([^"]+)"/', $line, $altMatches)) {
            $pendingDevice['id'] = $altMatches[1]; // Set Moniker as ID
        }
        // Commit pending device
        $devices[$pendingDevice['type']][] = $pendingDevice;
        $pendingDevice = null;
        continue;
    }
    
    // 2. If we hit a new device line, commit previous if exists (and lacks alt name)
    // Regex to match: [dshow @ ...] "Device Name" (type)
    if (preg_match('/\[dshow @.*?\]\s+"([^"]+)"\s+\((video|audio)\)/', $line, $matches)) {
        // If we had a pending device that didn't get an alt name line, save it now
        if ($pendingDevice) {
            $devices[$pendingDevice['type']][] = $pendingDevice;
        }
        
        $name = $matches[1];
        $type = $matches[2];
        
        $pendingDevice = [
            'id' => $name, // Default to name, override if Alt found next
            'name' => $name,
            'type' => $type
        ];
    }
}
// Commit trailing device
if ($pendingDevice) {
    $devices[$pendingDevice['type']][] = $pendingDevice;
}

// Remove duplicates based on ID
foreach (['video', 'audio'] as $t) {
    $unique = [];
    $seenIds = [];
    foreach ($devices[$t] as $d) {
        if (!in_array($d['id'], $seenIds)) {
            $unique[] = $d;
            $seenIds[] = $d['id'];
        }
    }
    $devices[$t] = $unique;
}

echo json_encode(['ok' => true, 'devices' => $devices]);
?>

