<?php

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Helpers\PathHelper;
use App\Helpers\MediaHelper;

class StreamController
{
    public function stream(Request $request, Response $response)
    {
        // Disable output buffering
        while (ob_get_level() > 0) ob_end_clean();
        
        // Prevent session locking
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        
        $encryptedPath = $_GET['file'] ?? '';
        $isDownload = isset($_GET['download']) && $_GET['download'] == '1';
        $isThumb = isset($_GET['thumb']) && $_GET['thumb'] == '1';

        $db = \App\Core\Database::getInstance()->getConnection();

        // Check Download Permission and Get Speed Limit Settings
        $speedLimit = null;
        if ($isDownload) {
            $stmt = $db->query("SELECT key, value FROM settings WHERE key IN ('enable_download', 'download_speed_limit_enabled', 'download_speed_limit')");
            $settings = [];
            while ($row = $stmt->fetch()) {
                $settings[$row['key']] = $row['value'];
            }

            if (($settings['enable_download'] ?? '1') === '0') {
                http_response_code(403);
                die("Download is disabled by administrator.");
            }

            if (($settings['download_speed_limit_enabled'] ?? '0') === '1') {
                $speedLimit = (int)($settings['download_speed_limit'] ?? 0);
            }
        }
        
        if (empty($encryptedPath)) {
            http_response_code(404);
            die("File not specified");
        }

        // Robust Path Resolution
        $decrypted = PathHelper::decrypt($encryptedPath);
        $path = null;

        // 1. Check if decrypted is absolute path
        if ($decrypted && file_exists($decrypted)) {
            $path = $decrypted;
        } 
        // 2. Look up in DB as relative path
        else {
            $relativePath = $decrypted ?: base64_decode($encryptedPath, true);
            
            if ($relativePath) {
                $stmt = $db->prepare("SELECT mi.relative_path, p.real_path 
                                      FROM media_items mi 
                                      JOIN paths p ON mi.path_id = p.id 
                                      WHERE mi.relative_path = ? 
                                      LIMIT 1");
                $stmt->execute([$relativePath]);
                $row = $stmt->fetch();
                
                if ($row) {
                    $path = rtrim($row['real_path'], '/\\') . $row['relative_path'];
                }
            }
        }

        if (!$path || !file_exists($path)) {
            http_response_code(404);
            die("File not found");
        }

        // ==========================================
        // THUMBNAIL LOGIC (FFMPEG)
        // ==========================================
        if ($isThumb) {
            $mime = MediaHelper::getMimeType($path);
            
            // Allow caching for thumbnails (1 year)
            header('Cache-Control: public, max-age=31536000, immutable');
            header('Pragma: cache');
            header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 31536000) . ' GMT');

            // Setup cache path
            $cacheDir = __DIR__ . '/../../storage/cache/thumbs';
            if (!is_dir($cacheDir)) @mkdir($cacheDir, 0775, true);
            
            $cacheKey = md5($path . filemtime($path));
            $cacheFile = $cacheDir . '/' . $cacheKey . '.jpg';

            // Serve cached file if exists
            if (file_exists($cacheFile)) {
                header('Content-Type: image/jpeg');
                header('Content-Length: ' . filesize($cacheFile));
                readfile($cacheFile);
                exit;
            }

            // Generate thumbnail if image
            if (strpos($mime, 'image/') === 0) {
                // Resize image using ffmpeg
                $ffmpegPath = defined('FFMPEG_PATH') ? FFMPEG_PATH : 'ffmpeg';
                $cmd = escapeshellarg($ffmpegPath) . " -i " . escapeshellarg($path) . " -vf scale=320:-1 -q:v 5 -f image2 " . escapeshellarg($cacheFile) . " 2>&1";
                @exec($cmd);

                if (file_exists($cacheFile)) {
                    header('Content-Type: image/jpeg');
                    header('Content-Length: ' . filesize($cacheFile));
                    readfile($cacheFile);
                    exit;
                }
            }
        }

        // ==========================================
        // DOWNLOAD WITH SPEED LIMIT
        // ==========================================
        if ($isDownload && $speedLimit !== null && $speedLimit > 0) {
            \App\Services\SpeedLimitService::streamThrottled($path, $speedLimit);
            return;
        }

        // ==========================================
        // NORMAL STREAMING (NO LIMIT)
        // ==========================================
        $size = filesize($path);
        $mimeType = MediaHelper::getMimeType($path);
        $filename = basename($path);
        $lastModified = filemtime($path);

        $fp = @fopen($path, 'rb');
        if (!$fp) {
            http_response_code(500);
            die("Could not open file");
        }

        // Headers
        header('Content-Type: ' . $mimeType);
        
        if ($isThumb) {
            header('Cache-Control: public, max-age=31536000, immutable');
        } else {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Cache-Control: post-check=0, pre-check=0', false);
            header('Pragma: no-cache');
        }
        
        header('Accept-Ranges: bytes');
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');
        header('ETag: "' . md5($lastModified . $path) . '"');
        
        if ($isDownload) {
            header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
        }

        // Range Support
        $start = 0;
        $end = $size - 1;

        if (isset($_SERVER['HTTP_RANGE'])) {
            $range = explode('=', $_SERVER['HTTP_RANGE'], 2)[1];
            if (strpos($range, ',') !== false) {
                header('HTTP/1.1 416 Requested Range Not Satisfiable');
                header("Content-Range: bytes $start-$end/$size");
                exit;
            }
            
            if ($range[0] === '-') {
                $start = $size - (int)substr($range, 1);
            } else {
                $range = explode('-', $range);
                $start = (int)$range[0];
                $end = (isset($range[1]) && is_numeric($range[1])) ? (int)$range[1] : $end;
            }
            $end = ($end > $size - 1) ? $size - 1 : $end;
            
            if ($start > $end || $start > $size - 1) {
                header('HTTP/1.1 416 Requested Range Not Satisfiable');
                header("Content-Range: bytes $0-$end/$size");
                exit;
            }
            
            fseek($fp, $start);
            header('HTTP/1.1 206 Partial Content');
            header("Content-Range: bytes $start-$end/$size");
        }

        header("Content-Length: " . ($end - $start + 1));

        while (!feof($fp) && ($p = ftell($fp)) <= $end) {
            $buffer = min(1024 * 64, $end - $p + 1);
            set_time_limit(30); 
            echo fread($fp, $buffer);
            flush();
        }

        fclose($fp);
        exit;
    }
}
