<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\Live\StreamService;
use App\Services\Live\NginxService;
use App\Services\Live\ProcessService;
use App\Services\Live\FFmpegService;
use App\Services\Live\WindowService;

class LiveController
{
    private $streamService;
    private $nginxService;
    private $windowService;

    public function __construct()
    {
        // Dependency Injection (Manual for now)
        $processService = new ProcessService();
        
        // Dynamic Path Resolution
        // root is 3 levels up from app/Controllers/Admin
        $baseDir = dirname(__DIR__, 3); 
        
        // Paths relative to project root
        $ffmpegPath = $baseDir . '/ffmpeg/ffmpeg.exe';
        $nginxPath = $baseDir . '/nginx/nginx_x64.exe';
        $nginxDir = $baseDir . '/nginx';
        
        // Auto-detect if ffmpeg is in bin folder just in case
        if (!file_exists($ffmpegPath) && file_exists($baseDir . '/ffmpeg/bin/ffmpeg.exe')) {
            $ffmpegPath = $baseDir . '/ffmpeg/bin/ffmpeg.exe';
        }
        
        $ffmpegService = new FFmpegService($processService, $ffmpegPath);
        
        $this->streamService = new StreamService($ffmpegService, $processService);
        
        // Nginx Config - use absolute path for conf
        $nginxConfPath = $nginxDir . '/conf/nginx.conf';
        $this->nginxService = new NginxService($processService, $nginxPath, $nginxDir, $nginxConfPath);
        
        $this->windowService = new WindowService($processService);
        
        // Auth check
        if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
            header('Location: /estraha/public/admin/login');
            exit;
        }
    }

    public function index(Request $request, Response $response)
    {
        $nginxPid = $this->nginxService->getNginxPid();
        $nginxRunning = $nginxPid > 0;
        
        // Pass any initial data if needed, but UI loads mostly via AJAX
        return View::render('admin/live/index', [
            'nginx_running' => $nginxRunning,
            'nginx_pid' => $nginxPid,
            'page_title' => 'مدير البث المطور'
        ]);
    }

    public function action(Request $request, Response $response)
    {
        $method = $request->getMethod();
        $data = $request->getBody();
        $action = $data['action'] ?? ($data['api'] ?? ($_GET['action'] ?? ''));
        
        $result = ['ok' => false, 'msg' => 'Unknown action'];

        // Release session early to prevent blocking concurrent AJAX calls (e.g. status polling)
        if (session_id()) session_write_close();

        try {
            switch ($action) {
                // --- Nginx ---
                case 'start_nginx':
                    if ($method === 'post') {
                        // Generate config first to ensure paths are correct
                         $this->nginxService->generateConfig([
                            'rtmp_port' => 1935,
                            'http_port' => 8080
                         ]);
                        $result = $this->nginxService->start();
                    }
                    break;
                case 'stop_nginx':
                    if ($method === 'post') $result = $this->nginxService->stop();
                    break;
                case 'nginx_status':
                    $pid = $this->nginxService->getNginxPid();
                    $result = ['ok' => true, 'running' => $pid > 0, 'pid' => $pid];
                    break;

                // --- Channels ---
                case 'start_channel':
                    if ($method === 'post') {
                        $id = $data['id'] ?? 'ch1';
                        $result = $this->streamService->startChannel($id, $data);
                    }
                    break;
                case 'stop_channel':
                    if ($method === 'post') {
                        $id = $data['id'] ?? '';
                        $result = $this->streamService->stopChannel($id);
                    }
                    break;
                case 'restart_channel':
                     // Stop then logic handled by frontend or refined service
                     // For now, simple stop/start by client or simple stop here
                     if ($method === 'post') {
                         $this->streamService->stopChannel($data['id']);
                         // Start requires full data, so client should handle restart or we cache generic config
                         $result = ['ok' => true, 'msg' => 'Stopped. Client should restart.'];
                     }
                     break;
                case 'get_channels':
                case 'channels_status':
                     $channels = $this->streamService->getChannels();
                     // Return associative array (id => info) so frontend can use Object.entries(res.channels)
                     $result = ['ok' => true, 'channels' => $channels];
                     break;
                case 'delete_channel':
                     if ($method === 'post') {
                         $id = $data['id'] ?? '';
                         $result = $this->streamService->deleteChannel($id);
                     }
                     break;

                // --- Windows / Devices ---
                case 'get_windows':
                     $wins = $this->windowService->getWindows();
                     $result = ['ok' => true, 'windows' => $wins];
                     break;

                case 'get_devices':
                     // Attempt to get devices via FFmpegService
                     $devices = $this->streamService->getDevices(); // Need to implement this in Stream/FFmpeg Service
                     $result = ['ok' => true, 'devices' => $devices];
                     break;

                case 'get_paths':
                     // Re-calculate to show what is being used
                     $baseDir = dirname(__DIR__, 3);
                     $ff = $baseDir . '/ffmpeg/ffmpeg.exe';
                     if (!file_exists($ff) && file_exists($baseDir . '/ffmpeg/bin/ffmpeg.exe')) {
                        $ff = $baseDir . '/ffmpeg/bin/ffmpeg.exe';
                     }
                     
                     $result = [
                        'ok' => true,
                        'ffmpeg' => $ff,
                        'nginx' => $baseDir . '/nginx/nginx_x64.exe',
                        'exists_ffmpeg' => file_exists($ff),
                        'exists_nginx' => file_exists($baseDir . '/nginx/nginx_x64.exe'),
                        'startup_enabled' => $this->nginxService->isStartupEnabled()
                     ];
                     break;

                case 'toggle_startup':
                     $enable = ($data['enable'] ?? 'false') === 'true';
                     $success = $this->nginxService->toggleStartup($enable);
                     $result = ['ok' => $success, 'enabled' => $enable];
                     break;
                case 'read_log':
                     // TODO: Move log reading to ProcessService?
                     $result = ['ok' => false, 'msg' => 'Log reading to be refactored'];
                     break;
            }
        } catch (\Throwable $e) {
            $result = ['ok' => false, 'msg' => $e->getMessage(), 'trace' => $e->getTraceAsString()];
        }

        header('Content-Type: application/json');
        echo json_encode($result);
        exit;
    }
}
