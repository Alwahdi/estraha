<?php

namespace App\Services;

use App\Helpers\CacheHelper;
use App\Helpers\MediaHelper;
use App\Core\Database;
use DirectoryIterator;
use Exception;

class MediaScanner
{
    public function scan($path, $limit = null)
    {
        $result = ['folders' => [], 'files' => []];
        
        if ($path === 'root' || empty($path)) {
            return $this->scanRoots();
        }

        if (!is_dir($path)) return $result;
        
        $mtime = @filemtime($path) ?: 0;
        // Bump cache key version to force re-scan for rewritten thumbnail logic (v4)
        $key = 'scan_v4:' . md5($path) . ':' . $mtime;
        $ttl = CacheHelper::ttlByMtime($mtime);

        return CacheHelper::remember($key, $ttl, function() use ($path, $limit) {
            $folders = [];
            $files = [];
            $imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];
            $folderThumb = MediaHelper::getThumbnail($path, true);

            try {
                $iterator = new DirectoryIterator($path);
                foreach ($iterator as $fileInfo) {
                    if ($fileInfo->isDot()) continue;
                    
                    $name = $fileInfo->getFilename();
                    $fullPath = str_replace('\\', '/', $fileInfo->getPathname());
                    $fileMtime = $fileInfo->getMTime();
                    
                    // Mock row for MediaHelper
                    $mockRow = [
                        'created_at' => date('Y-m-d H:i:s', $fileMtime),
                        'updated_at' => date('Y-m-d H:i:s', $fileMtime),
                        'mime_type' => $fileInfo->isDir() ? 'directory' : 'file'
                    ];
                    $isNew = MediaHelper::isNew($mockRow);
                    $isUpdated = $fileInfo->isDir() ? MediaHelper::isUpdated($mockRow) : false;

                    if ($fileInfo->isDir()) {
                        // Check for url.txt inside folder
                        $urlFile = $fullPath . '/url.txt';
                        $url = null;
                        if (file_exists($urlFile)) {
                            $url = trim(file_get_contents($urlFile));
                        }

                        $folders[] = [
                            'name'   => $name,
                            'path'   => $fullPath,
                            'time'   => $fileMtime,
                            'is_new' => $isNew,
                            'is_updated' => $isUpdated,
                            'thumb'  => MediaHelper::getThumbnail($fullPath, true),
                            'url'    => $url,
                            'info'   => MediaHelper::getInfo('folder')
                        ];
                    } elseif ($fileInfo->isFile()) {
                        $ext = strtolower($fileInfo->getExtension());
                        
                        // User Request: Skip image files (used as thumbnails but not shown in list)
                        if (in_array($ext, MediaHelper::IMAGE_EXTENSIONS)) continue;

                        // Handle url.txt as a standalone link
                        $url = null;
                        if ($name === 'url.txt') {
                            $url = trim(file_get_contents($fullPath));
                        }

                        $files[] = [
                            'name'   => $name,
                            'path'   => $fullPath,
                            'time'   => $fileMtime,
                            'size'   => $fileInfo->getSize(),
                            'is_new' => $isNew,
                            'ext'    => $ext,
                            'url'    => $url,
                            'thumb'  => $folderThumb, // Files inherit the folder thumbnail
                            'info'   => MediaHelper::getInfo($name)
                        ];
                    }
                }
            } catch (Exception $e) { }

            usort($folders, fn($a, $b) => $b['time'] <=> $a['time']);
            usort($files, fn($a, $b) => $b['time'] <=> $a['time']);

            if ($limit) {
                $files = array_slice($files, 0, $limit);
            }

            return ['folders' => $folders, 'files' => $files, 'folder_thumb' => $folderThumb];
        });
    }

    private function getThumbnail($dir, $isFolder = true)
    {
        return MediaHelper::getThumbnail($dir, $isFolder);
    }

    private function scanRoots()
    {
        $db = Database::getInstance()->getConnection();
        $allFolders = [];
        $allFiles = [];
        
        $check = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='paths'");
        if ($check && $check->fetch()) {
            $stmt = $db->query("SELECT id, real_path, display_name FROM paths WHERE real_path != '' AND real_path IS NOT NULL AND is_active = 1 ORDER BY sort_order ASC");
            while ($row = $stmt->fetch()) {
                $rootPath = $row['real_path'];
                if (!is_dir($rootPath)) continue;
                
                // مسح محتويات هذه المكتبة (المستوى الأول)
                // نستخدم تجنب الاستدعاء الذاتي عبر التأكد من أن المسار ليس 'root'
                $scanResult = $this->scanCore($rootPath);
                
                if (!empty($scanResult['folders'])) {
                    foreach ($scanResult['folders'] as $folder) {
                        $folder['path_name'] = $row['display_name'];
                        $allFolders[] = $folder;
                    }
                }
                
                if (!empty($scanResult['files'])) {
                    foreach ($scanResult['files'] as $file) {
                        $file['path_name'] = $row['display_name'];
                        $allFiles[] = $file;
                    }
                }
            }
        }
        
        // المجلدات أبجدياً، الملفات حسب الأحدث
        usort($allFolders, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        usort($allFiles, fn($a, $b) => ($b['time'] ?? 0) <=> ($a['time'] ?? 0));

        return [
            'folders' => $allFolders, 
            'files' => $allFiles, 
            'folder_thumb' => null
        ];
    }

    /**
     * نسخة داخلية من scan لتجنب التكرار في scanRoots
     */
    private function scanCore($path, $limit = null)
    {
        $result = ['folders' => [], 'files' => []];
        if (!is_dir($path)) return $result;
        
        $mtime = @filemtime($path) ?: 0;
        $key = 'scan_core_v4:' . md5($path) . ':' . $mtime;
        $ttl = CacheHelper::ttlByMtime($mtime);

        return CacheHelper::remember($key, $ttl, function() use ($path, $limit) {
            $folders = [];
            $files = [];
            $folderThumb = MediaHelper::getThumbnail($path, true);

            try {
                $iterator = new DirectoryIterator($path);
                foreach ($iterator as $fileInfo) {
                    if ($fileInfo->isDot()) continue;
                    
                    $name = $fileInfo->getFilename();
                    $fullPath = str_replace('\\', '/', $fileInfo->getPathname());
                    $fileMtime = $fileInfo->getMTime();
                    
                    // Use MediaHelper for consistency (passing mock DB row)
                    $mockRow = [
                        'created_at' => date('Y-m-d H:i:s', $fileMtime),
                        'updated_at' => date('Y-m-d H:i:s', $fileMtime),
                        'mime_type' => $fileInfo->isDir() ? 'directory' : 'file'
                    ];
                    $isNew = MediaHelper::isNew($mockRow);
                    $isUpdated = $fileInfo->isDir() ? MediaHelper::isUpdated($mockRow) : false;

                    if ($fileInfo->isDir()) {
                        $urlFile = $fullPath . '/url.txt';
                        $url = file_exists($urlFile) ? trim(file_get_contents($urlFile)) : null;

                        $folders[] = [
                            'name'   => $name,
                            'path'   => $fullPath,
                            'time'   => $fileMtime,
                            'is_new' => $isNew,
                            'is_updated' => $isUpdated,
                            'thumb'  => MediaHelper::getThumbnail($fullPath, true),
                            'url'    => $url,
                            'info'   => MediaHelper::getInfo('folder')
                        ];
                    } elseif ($fileInfo->isFile()) {
                        $ext = strtolower($fileInfo->getExtension());
                        if (in_array($ext, MediaHelper::IMAGE_EXTENSIONS)) continue;

                        $url = ($name === 'url.txt') ? trim(file_get_contents($fullPath)) : null;

                        $files[] = [
                            'name'   => $name,
                            'path'   => $fullPath,
                            'time'   => $fileMtime,
                            'size'   => $fileInfo->getSize(),
                            'is_new' => $isNew,
                            'ext'    => $ext,
                            'url'    => $url,
                            'thumb'  => $folderThumb,
                            'info'   => MediaHelper::getInfo($name)
                        ];
                    }
                }
            } catch (Exception $e) { }

            usort($folders, fn($a, $b) => $b['time'] <=> $a['time']);
            usort($files, fn($a, $b) => $b['time'] <=> $a['time']);

            if ($limit) $files = array_slice($files, 0, $limit);

            return ['folders' => $folders, 'files' => $files, 'folder_thumb' => $folderThumb];
        });
    }
}
