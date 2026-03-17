<?php
// Try to reset cache first
if (function_exists('opcache_reset')) {
    opcache_reset();
}

header('Content-Type: application/json; charset=utf-8');

// Use absolute paths
require_once 'c:/xampp/htdocs/estraha/app/Services/Live/ProcessService.php';
require_once 'c:/xampp/htdocs/estraha/app/Services/Live/FFmpegService.php';

use App\Services\Live\ProcessService;
use App\Services\Live\FFmpegService;

$p = new ProcessService();
$ffmpegPath = 'c:/xampp/htdocs/estraha/ffmpeg/ffmpeg.exe';
if (!file_exists($ffmpegPath)) {
    $ffmpegPath = 'c:/xampp/htdocs/estraha/ffmpeg/bin/ffmpeg.exe';
}

$f = new FFmpegService($p, $ffmpegPath);

echo "Service Version: " . (method_exists($f, 'getVersion') ? $f->getVersion() : 'OLD_CODE') . "\n";

$devices = $f->listDevices();

echo json_encode(['devices' => $devices], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
