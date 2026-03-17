<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Load Config
$configFile = __DIR__ . '/../config.json';
if (!file_exists($configFile)) {
    echo json_encode(['ok' => false, 'msg' => 'Config file missing']);
    exit;
}
$config = json_decode(file_get_contents($configFile), true);

// Inputs
$inputType = $_POST['input_type'] ?? 'window';
$channelId = $_POST['id'] ?? 'ch1';
$windowTitle = $_POST['window'] ?? ''; 
$videoDevice = $_POST['video_name'] ?? ''; 
$audioDevice = $_POST['audio_name'] ?? ''; 
$inputFile = $_POST['input_file'] ?? ''; 
$inputLink = $_POST['input_url'] ?? ''; 

// 0. Setup Logging
$logDir = __DIR__ . '/../live/logs/ffmpeg';
if (!is_dir($logDir)) {
    mkdir($logDir, 0777, true);
}
$logFile = $logDir . "/stream_{$channelId}.log";
file_put_contents($logFile, "Initializing start_stream for $channelId...\n");

// State File
$stateFile = __DIR__ . '/../stream_state.json';
$currentStreams = [];
if (file_exists($stateFile)) {
    $currentStreams = json_decode(file_get_contents($stateFile), true);
    // Legacy support: if it's a single object (has 'pid'), wrap it
    if (isset($currentStreams['pid'])) {
        $id = $currentStreams['id'] ?? 'ch1';
        $currentStreams = [$id => $currentStreams];
    }
}

// 1. Check if THIS channel is already running
if (isset($currentStreams[$channelId])) {
    $oldPid = $currentStreams[$channelId]['pid'];
    // Kill it
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        exec("taskkill /F /T /PID $oldPid 2>&1");
    } else {
        exec("kill -9 $oldPid 2>&1");
    }
    unset($currentStreams[$channelId]);
    usleep(200000);
}

// 2. Prepare Source Args
$ffmpeg = $config['ffmpeg_path'];
$fps = $config['fps'];
$res = $config['resolution'];
$bitrate = $config['bitrate'];
$sourceArgs = [];
$processName = "Generic";

if ($inputType === 'window') {
    if (empty($windowTitle)) {
        echo json_encode(['ok' => false, 'msg' => 'Window title required']);
        exit;
    }
    
    // Get PID
    $psScript = __DIR__ . '/get_process_audio.ps1';
    $cleanTitle = escapeshellarg($windowTitle);
    $cmd = "powershell -NoProfile -ExecutionPolicy Bypass -File \"$psScript\" -Title $cleanTitle";
    $psOutput = shell_exec($cmd);
    $procInfo = json_decode($psOutput, true);

    if (!$procInfo || !isset($procInfo['found']) || !$procInfo['found']) {
        echo json_encode(['ok' => false, 'msg' => 'Window not found']);
        exit;
    }
    
    $targetPid = $procInfo['pid'];
    $processName = $procInfo['process'];

    // Auto-Select Audio (Cable Output preference as per user request)
    $audioSourceArgs = [];
    
    // 1. Check for CABLE Output via dshow
    $listCmd = "$ffmpeg -list_devices true -f dshow -i dummy 2>&1";
    $deviceOutput = shell_exec($listCmd);
    file_put_contents($logFile, "Audio Discovery:\n$deviceOutput\n", FILE_APPEND);
    
    // Auto-Select Audio (Cable Output preference as per user request)
    $listCmd = "$ffmpeg -list_devices true -f dshow -i dummy 2>&1";
    $deviceOutput = shell_exec($listCmd);
    file_put_contents($logFile, "Audio Discovery:\n$deviceOutput\n", FILE_APPEND);
    
    $lines = explode("\n", $deviceOutput);
    $cableDeviceGuid = null;
    $foundTarget = false;
    
    foreach ($lines as $line) {
        // Check for Audio Device types
        if (strpos($line, '(audio)') !== false) {
            // Check for our preferred devices
            if (stripos($line, 'CABLE Output') !== false || stripos($line, 'VB-Audio Virtual Cable') !== false) {
                $foundTarget = true;
            } else {
                $foundTarget = false;
            }
        }
        
        // If we found our target line, look for the next Alternative name
        if ($foundTarget && stripos($line, 'Alternative name') !== false) {
            if (preg_match('/Alternative name\s+"([^"]+)"/', $line, $matches)) {
                $cableDeviceGuid = $matches[1];
                break; // Found our GUID
            }
        }
    }

    $sourceArgs = [
        "-f", "gdigrab",
        "-framerate", $fps,
        "-draw_mouse", "1",
        "-i", "title=\"" . $windowTitle . "\"",
    ];

    if ($cableDeviceGuid) {
        file_put_contents($logFile, "Selected Audio Device GUID: $cableDeviceGuid\n", FILE_APPEND);
        // Use CABLE Output GUID
        $sourceArgs[] = "-f";
        $sourceArgs[] = "dshow";
        $sourceArgs[] = "-i";
        $sourceArgs[] = escapeshellarg("audio=$cableDeviceGuid");
    } else {
        file_put_contents($logFile, "Selected Audio Device: System Loopback (Default - Device not found)\n", FILE_APPEND);
        // Fallback to System Audio (WASAPI loopback)
        $sourceArgs[] = "-f";
        $sourceArgs[] = "wasapi";
        $sourceArgs[] = "-loopback";
        $sourceArgs[] = "1";
        $sourceArgs[] = "-i";
        $sourceArgs[] = "default";
    }

} elseif ($inputType === 'device') {
    if (empty($videoDevice)) {
        echo json_encode(['ok' => false, 'msg' => 'Video device required']);
        exit;
    }
    $sourceArgs[] = "-f";
    $sourceArgs[] = "dshow";
    $sourceArgs[] = "-framerate";
    $sourceArgs[] = $fps;
    
    if (!empty($audioDevice)) {
        $sourceArgs[] = "-i";
        $sourceArgs[] = "video=\"$videoDevice\":audio=\"$audioDevice\"";
    } else {
        $sourceArgs[] = "-i";
        $sourceArgs[] = "video=\"$videoDevice\"";
    }
    $processName = "Device Capture";

} elseif ($inputType === 'file') {
    if (empty($inputFile) || !file_exists($inputFile)) {
        echo json_encode(['ok' => false, 'msg' => 'File not found']);
        exit;
    }
    $sourceArgs = ["-re", "-i", "\"$inputFile\""];
    $processName = "File Stream";

} elseif ($inputType === 'link') {
    if (empty($inputLink)) {
        echo json_encode(['ok' => false, 'msg' => 'Link URL required']);
        exit;
    }
    $sourceArgs = ["-re", "-i", "\"$inputLink\""];
    $processName = "Link Relay";
}

// 3. Output Configuration
$mode = $config['mode'];
$hlsPath = $config['hls_output_path'];

if ($mode === 'rtmp') {
    $outputUri = $config['rtmp_url'] . "/" . $channelId;
    $fmtArgs = ["-f", "flv", $outputUri];
} else {
    $baseDir = __DIR__ . '/../hotdocs/hls/' . $channelId;
    if (!is_dir($baseDir)) mkdir($baseDir, 0777, true);
    $outputUri = $baseDir . '/index.m3u8';
    
    $fmtArgs = [
        "-f", "hls",
        "-hls_time", "2",
        "-hls_list_size", "5",
        "-hls_flags", "delete_segments",
        $outputUri
    ];
}

// 4. Construct Command
$preInputArgs = [
    "-hide_banner",
    "-y",
    "-thread_queue_size", "1024", 
    "-rtbufsize", "256M"           
];

$encodingArgs = [
    "-c:v", "libx264",
    "-preset", "ultrafast",
    "-tune", "zerolatency",
    "-s", $res,
    "-b:v", $bitrate,
    "-c:a", "aac",
    "-b:a", "128k",
    "-pix_fmt", "yuv420p"
];

$cmdArgs = array_merge($preInputArgs, $sourceArgs, $encodingArgs, $fmtArgs);

// 5. Execute
// Log file already defined at top



$descriptorspec = [
    0 => ["pipe", "r"],
    1 => ["file", $logFile, "a"],
    2 => ["file", $logFile, "a"]
];

$cmdString = "$ffmpeg " . implode(" ", $cmdArgs);
// Log start
file_put_contents($logFile, "\n--- Starting Stream [$channelId] at " . date('Y-m-d H:i:s') . " ---\nCommand: $cmdString\n", FILE_APPEND);

$options = [];
if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
    $options['bypass_shell'] = true;
}

$process = proc_open($cmdString, $descriptorspec, $pipes, null, null, $options);

if (is_resource($process)) {
    $status = proc_get_status($process);
    $pid = $status['pid'];
    
    // Validation delay
    usleep(300000); 
    $status = proc_get_status($process);
    
    if (!$status['running']) {
        $exitCode = $status['exitcode'];
        $logContent = file_exists($logFile) ? file_get_contents($logFile) : "";
        echo json_encode([
            'ok' => false, 
            'msg' => "FFmpeg exited (Code: $exitCode). Check logs.",
            'log_path' => $logFile,
            'last_log' => substr($logContent, -1000)
        ]);
        proc_close($process);
    } else {
        // Save to State Array
        $currentStreams[$channelId] = [
            'pid' => $pid,
            'id' => $channelId,
            'window' => $windowTitle,
            'type' => $inputType,
            'video_name' => $videoDevice, // Save this for UI
            'display_name' => $_POST['display_name'] ?? '',
            'image' => $_POST['image'] ?? '',
            'start_time' => time()
        ];
        file_put_contents($stateFile, json_encode($currentStreams, JSON_PRETTY_PRINT));
        
        echo json_encode([
            'ok' => true,
            'pid' => $pid,
            'process' => $processName,
            'path' => $outputUri,
            'log' => $logFile
        ]);
    }
} else {
    echo json_encode(['ok' => false, 'msg' => 'Failed to launch FFmpeg process']);
}
?>

