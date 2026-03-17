<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Request;
use App\Core\Response;
use App\Helpers\PathHelper;
use App\Helpers\MediaHelper;

class PlayerController
{
    public function index(Request $request, Response $response)
    {
        $encryptedPath = $_GET['file'] ?? '';
        
        // DEBUG LOGGING
        file_put_contents('debug_player.log', date('Y-m-d H:i:s') . " [Player] Input: " . $encryptedPath . "\n", FILE_APPEND);
        
        if (empty($encryptedPath)) {
            $response->redirect('/estraha/public/');
            return;
        }

        // Robust Path Resolution
        // 1. Try decrypting using PathHelper (handles base64 and rotations)
        $decrypted = PathHelper::decrypt($encryptedPath);
        $realPath = null;
        $pathId = null;

        // 2. Check if decrypted is already an absolute path that exists
        if ($decrypted && file_exists($decrypted)) {
            $realPath = $decrypted;
        } 
        // 3. If not, treat as relative path and look up in DB
        else {
             // Try standard base64 decode as fallback for some legacy/frontend generated links
            $relativePath = $decrypted ?: base64_decode($encryptedPath, true);
            
            if ($relativePath) {
                $db = \App\Core\Database::getInstance()->getConnection();
                $stmt = $db->prepare("SELECT mi.relative_path, mi.path_id, p.real_path, mi.views 
                                      FROM media_items mi 
                                      JOIN paths p ON mi.path_id = p.id 
                                      WHERE mi.relative_path = ? 
                                      LIMIT 1");
                $stmt->execute([$relativePath]);
                $row = $stmt->fetch();
                
                if ($row) {
                    $realPath = rtrim($row['real_path'], '/\\') . $row['relative_path'];
                    $pathId = $row['path_id'];
                    $views = $row['views'] ?? 0;
                }
            }
        }
        
        if (!$realPath || !file_exists($realPath)) {
            echo "File not found or access denied.";
            return;
        }

        // Try to fetch views and stats if realPath is resolved (even in step 2)
        $views = 0;
        try {
            $db = \App\Core\Database::getInstance()->getConnection();
            
            // Normalize paths for comparison (SQLite specific REPLACE to handle mixed slashes)
            $normRealPath = str_replace('\\', '/', $realPath);
            $normDecrypted = str_replace('\\', '/', $decrypted);
            
            // Try to match by absolute path or relative path, normalizing both DB side and Input side
            $stmt = $db->prepare("SELECT views FROM media_items mi 
                                 JOIN paths p ON mi.path_id = p.id 
                                 WHERE REPLACE(p.real_path || mi.relative_path, '\\', '/') = ? 
                                 OR REPLACE(mi.relative_path, '\\', '/') = ? 
                                 LIMIT 1");
            $stmt->execute([$normRealPath, $normDecrypted]);
            $statsRow = $stmt->fetch();
            if ($statsRow) {
                $views = $statsRow['views'];
            }
        } catch (\Exception $e) {
            // Log error silently or to debug log
            file_put_contents('debug_player_error.log', $e->getMessage(), FILE_APPEND);
        }

        $mimeType = MediaHelper::getMimeType($realPath);
        $filename = basename($realPath);
        $fileDir = dirname($realPath);
        $ext = strtolower(pathinfo($realPath, PATHINFO_EXTENSION));
        $fileName = pathinfo($realPath, PATHINFO_FILENAME);
        $fileSize = $this->formatFileSize(filesize($realPath));

        // Handle URL Redirection files (.url or url.txt)
        if ($ext === 'url' || ($ext === 'txt' && strtolower($filename) === 'url.txt')) {
            $urlContent = @file_get_contents($realPath);
            if ($urlContent) {
                $targetUrl = trim($urlContent);
                // Check for [InternetShortcut] format in .url files
                if (preg_match('/URL=(.+)/i', $urlContent, $matches)) {
                    $targetUrl = trim($matches[1]);
                }
                
                if (!empty($targetUrl)) {
                    // Basic validation to ensure it looks like a URL
                    if (filter_var($targetUrl, FILTER_VALIDATE_URL) || strpos($targetUrl, 'http') === 0) {
                        header("Location: " . $targetUrl);
                        exit;
                    }
                }
            }
        }

        // Streaming URL - append timestamp to prevent caching issues on refresh
        $streamUrl = "/estraha/public/stream?file=" . urlencode($encryptedPath) . "&t=" . time();
        
        // Download URL
        $downloadUrl = $streamUrl . "&download=1";

        // File Control: Check if file should be downloaded directly
        $downloadableExts = $settings['downloadable_extensions'] ?? 'apk,exe,pdf,doc,docx,zip,rar,iso,txt';
        $downloadableList = array_map('trim', explode(',', strtolower($downloadableExts)));
        
        if (in_array($ext, $downloadableList)) {
            header("Location: " . $downloadUrl);
            exit;
        }

        // Build playlist from sibling files in same directory
        $playlist = [];
        $currentIndex = 0;
        $allowedExts = ['mp4', 'mkv', 'avi', 'mov', 'wmv', 'flv', 'webm', 'm4v', 'mpg', 'mpeg', 'ts',
                        'mp3', 'm4a', 'wav', 'flac', 'ogg', 'wma', 'aac', 'opus',
                        'pdf', 'txt'];
        
        try {
            $files = scandir($fileDir);
            if ($files !== false) {
                $index = 0;
                foreach ($files as $f) {
                    if ($f === '.' || $f === '..') continue;
                    $fPath = $fileDir . DIRECTORY_SEPARATOR . $f;
                    if (!is_file($fPath)) continue;
                    
                    $fExt = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                    if (!in_array($fExt, $allowedExts)) continue;
                    
                    $isCurrent = (realpath($fPath) === realpath($realPath));
                    
                    // Build encrypted path for this file using absolute path for robustness
                    $fEncPath = PathHelper::encrypt($fPath);
                    
                    $playlist[] = [
                        'name' => pathinfo($f, PATHINFO_FILENAME),
                        'filename' => $f,
                        'ext' => $fExt,
                        'size' => $this->formatFileSize(filesize($fPath)),
                        'path' => $fEncPath,
                        'current' => $isCurrent,
                        'thumb' => MediaHelper::getThumbnail($fPath, false)
                    ];
                    
                    if ($isCurrent) {
                        $currentIndex = $index;
                    }
                    $index++;
                }
            }
        } catch (\Throwable $e) {
            $playlist = [[
                'name' => $fileName,
                'filename' => $filename,
                'ext' => $ext,
                'size' => $fileSize,
                'path' => $encryptedPath,
                'current' => true,
            ]];
            $currentIndex = 0;
        }

        // Previous and next
        $previous = ($currentIndex > 0) ? $playlist[$currentIndex - 1]['path'] : '';
        $next = ($currentIndex < count($playlist) - 1) ? $playlist[$currentIndex + 1]['path'] : '';

        // Identify unsupported formats for web playback
        $unsupportedFormats = ['avi', 'mkv', 'wmv', 'flv', '3gp', 'rm', 'rmvb', 'asf', 'divx', 'mov', 'ts', 'dat', 'vob', 'mpg', 'mpeg'];
        $isUnsupportedFormat = in_array($ext, $unsupportedFormats);

        // Determine media type category
        // Web-safe video extensions
        $webSafeVideo = ['mp4', 'webm', 'ogg']; 
        // Note: Some browsers support more, but these are standard. 
        // We defer to the unsupported list for anything tricky.
        
        $videoExts = ['mp4', 'mkv', 'avi', 'mov', 'wmv', 'flv', 'webm', 'm4v', 'mpg', 'mpeg', 'ts'];
        $audioExts = ['mp3', 'm4a', 'wav', 'flac', 'ogg', 'wma', 'aac', 'opus'];
        
        if ($isUnsupportedFormat) {
            $mediaType = 'other';
        } elseif (in_array($ext, $videoExts)) {
            $mediaType = 'video';
        } elseif (in_array($ext, $audioExts)) {
            $mediaType = 'audio';
        } else {
            $mediaType = 'other';
        }

        // Fetch settings and theme for layout
        $db = \App\Core\Database::getInstance()->getConnection();
        $settings = \App\Helpers\SettingsHelper::getAll();
        $siteName = $settings['site_name'] ?? 'مكتبة الوسائط';
        $activeThemeName = $settings['active_theme'] ?? 'default';
        
        $activeTheme = null;
        try {
            $stmt = $db->prepare("SELECT * FROM themes WHERE name = ? LIMIT 1");
            $stmt->execute([$activeThemeName]);
            $activeTheme = $stmt->fetch();
        } catch (\Exception $e) {}

        return View::render('player', [
            'folderName' => basename($fileDir),
            'file' => $filename,
            'fileName' => $fileName,
            'ext' => $ext,
            'path' => $realPath,
            'encryptedPath' => $encryptedPath,
            'mimeType' => $mimeType,
            'streamUrl' => $streamUrl,
            'downloadUrl' => $downloadUrl,
            'fileSize' => $fileSize,
            'mediaType' => $mediaType,
            'playlist' => $playlist,
            'currentIndex' => $currentIndex,
            'previous' => $previous,
            'next' => $next,
            'totalTracks' => count($playlist),
            'settings' => $settings,
            'views' => $views ?? 0,
            'siteName' => $siteName,
            'activeTheme' => $activeTheme,
            'isUnsupportedFormat' => $isUnsupportedFormat
        ], 'main');
    }
    
    private function formatFileSize($bytes)
    {
        if ($bytes <= 0) return '0 B';
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = floor(log($bytes, 1024));
        return round($bytes / pow(1024, $i), 2) . ' ' . $units[$i];
    }
}
