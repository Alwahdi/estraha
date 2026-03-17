<?php
// verify_modular_live.php

require_once 'app/Core/Request.php';
require_once 'app/Core/Response.php';
require_once 'app/Core/View.php';

// Mock Session
session_start();
$_SESSION['admin_logged_in'] = true;

// Autoloading (Provisional)
spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    $base_dir = __DIR__ . '/app/';
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) return;
    $relative_class = substr($class, $len);
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';
    if (file_exists($file)) require $file;
});

echo "1. Testing ProcessService...\n";
try {
    $processService = new \App\Services\Live\ProcessService();
    echo "   - Construction: OK\n";
    echo "   - Is Windows: " . ($processService->isWindows() ? 'Yes' : 'No') . "\n";
} catch (Throwable $e) {
    echo "   - ERROR: " . $e->getMessage() . "\n";
    exit(1);
}

echo "\n2. Testing WindowService...\n";
try {
    $windowService = new \App\Services\Live\WindowService($processService);
    $windows = $windowService->getWindows();
    echo "   - Get Windows: OK (" . count($windows) . " found)\n";
    // print_r(array_slice($windows, 0, 3));
} catch (Throwable $e) {
    echo "   - ERROR: " . $e->getMessage() . "\n";
    exit(1);
}

echo "\n3. Testing NginxService...\n";
try {
    $nginxService = new \App\Services\Live\NginxService($processService, 'c:/nginx/nginx.exe', 'c:/nginx', 'conf/nginx.conf');
    echo "   - Construction: OK\n";
    $pid = $nginxService->getNginxPid();
    echo "   - Nginx PID: $pid\n";
} catch (Throwable $e) {
    echo "   - ERROR: " . $e->getMessage() . "\n";
    exit(1);
}

echo "\n4. Testing FFmpegService...\n";
try {
    $ffmpegService = new \App\Services\Live\FFmpegService($processService, 'c:/ffmpeg/bin/ffmpeg.exe');
    echo "   - Construction: OK\n";
    $cmd = $ffmpegService->buildCommand(
        ['type' => 'device', 'video_name' => 'Test', 'audio_name' => 'Audio'],
        ['mode' => 'rtmp', 'target' => 'rtmp://localhost/live/test'],
        'test_id'
    );
    echo "   - Command Builder: OK\n";
    // echo "   - Command: " . $cmd[1] . "\n";
} catch (Throwable $e) {
    echo "   - ERROR: " . $e->getMessage() . "\n";
    exit(1);
}

echo "\n5. Testing LiveController...\n";
try {
    $controller = new \App\Controllers\Admin\LiveController();
    echo "   - Construction: OK\n";
} catch (Throwable $e) {
    echo "   - ERROR: " . $e->getMessage() . "\n";
    exit(1);
}

echo "\n✅ All Modular Services Verified Successfully.\n";
