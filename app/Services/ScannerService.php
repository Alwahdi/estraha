<?php

namespace App\Services;

use App\Core\Database;

class ScannerService
{
    private $db;
    private $scanned = 0;
    private $added = 0;
    
    // Scan throttling (minimum seconds between scans for a path)
    const SCAN_INTERVAL = 300; // 5 minutes

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
        $this->ensureSchema();
    }

    /**
     * Migration helper: Ensure last_scanned_at exists
     */
    private function ensureSchema()
    {
        try {
            $this->db->query("SELECT last_scanned_at FROM paths LIMIT 1");
        } catch (\PDOException $e) {
            // Column might be missing (PDOException: SQLSTATE[HY000]: General error: 1 no such column: last_scanned_at)
            try {
                $this->db->exec("ALTER TABLE paths ADD COLUMN last_scanned_at TEXT DEFAULT NULL");
            } catch (\Exception $ex) {
                // Ignore errors (might be already there)
            }
        }
    }

    /**
     * Trigger a scan in the background
     */
    public function backgroundScan()
    {
        // 1. Get paths that haven't been scanned recently
        $stmt = $this->db->query("SELECT id, real_path, last_scanned_at FROM paths WHERE is_active = 1");
        $paths = $stmt->fetchAll();
        
        $now = time();
        $scannedAny = false;

        foreach ($paths as $path) {
            $lastScanned = $path['last_scanned_at'] ? strtotime($path['last_scanned_at']) : 0;
            
            if (($now - $lastScanned) > self::SCAN_INTERVAL) {
                $this->scanPath($path['id'], $path['real_path'], $lastScanned);
                
                // Update last_scanned_at
                $updateStmt = $this->db->prepare("UPDATE paths SET last_scanned_at = datetime('now','localtime') WHERE id = ?");
                $updateStmt->execute([$path['id']]);
                
                $scannedAny = true;
                // Only scan one path per background trigger to minimize impact
                break;
            }
        }

        return [
            'success' => true,
            'scanned_any' => $scannedAny,
            'scanned_count' => $this->scanned,
            'added_count' => $this->added
        ];
    }

    public function scanPath($pathId, $realPath, $lastScannedAt = 0, $full = false)
    {
        $realPath = rtrim($realPath, '/\\');
        if (!is_dir($realPath)) return;

        $videoExts = ['mp4','mkv','avi','mov','wmv','flv','webm','m4v','mpg','mpeg','ts'];
        $audioExts = ['mp3','m4a','wav','flac','ogg','wma','aac','opus'];
        $allExts = array_merge($videoExts, $audioExts, ['pdf','apk','exe','url','txt','doc','docx','zip','rar','7z','srt','sub','ass','jpg','jpeg','png','gif','webp','iso','msi']);

        $checkStmt = $this->db->prepare("SELECT id FROM media_items WHERE path_id = ? AND relative_path = ? LIMIT 1");
        $insertStmt = $this->db->prepare("INSERT INTO media_items (path_id, filename, relative_path, file_ext, file_size, mime_type, is_new) VALUES (?, ?, ?, ?, ?, ?, ?)");

        $this->scanRecursive($realPath, $realPath, $pathId, $allExts, $videoExts, $audioExts, $checkStmt, $insertStmt, $lastScannedAt, $full);
    }

    private function scanRecursive($basePath, $currentPath, $pathId, $allExts, $videoExts, $audioExts, $checkStmt, $insertStmt, $lastScannedAt = 0, $full = false)
    {
        try {
            $iterator = new \DirectoryIterator($currentPath);
        } catch (\Throwable $e) {
            return;
        }

        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isDot()) continue;
            $this->scanned++;

            $name = $fileInfo->getFilename();
            $relativePath = str_replace($basePath, '', $fileInfo->getPathname());
            $relativePath = str_replace('\\', '/', $relativePath);

            if ($fileInfo->isDir()) {
                // ... (start of existing dir block) ...
                $dirMtime = $fileInfo->getMTime();
                
                $checkStmt->execute([$pathId, $relativePath]);
                if (!$checkStmt->fetch()) {
                    $insertStmt->execute([$pathId, $name, $relativePath, 'folder', 0, 'directory', 1]);
                    $this->added++;
                }

                // Call recursive...
                // Only skip recursion if not full scan and mtime indicates no changes
                if (!$full && $lastScannedAt > 0 && $dirMtime <= $lastScannedAt) {
                    continue; 
                }

                $this->scanRecursive($basePath, $fileInfo->getPathname(), $pathId, $allExts, $videoExts, $audioExts, $checkStmt, $insertStmt, $lastScannedAt, $full);
            } else {
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (!in_array($ext, $allExts)) continue;

                $checkStmt->execute([$pathId, $relativePath]);
                if (!$checkStmt->fetch()) {
                    $mime = '';
                    if (in_array($ext, $videoExts)) $mime = 'video/' . $ext;
                    elseif (in_array($ext, $audioExts)) $mime = 'audio/' . $ext;
                    
                    // Insert with is_new = 1
                    $insertStmt->execute([$pathId, $name, $relativePath, $ext, $fileInfo->getSize(), $mime, 1]);
                    $this->added++;

                    // Mark parent folder as updated
                    $this->markFolderUpdated($pathId, dirname($relativePath));
                }
            }
            
            // Limit background scan... (existing code)
            if (!$full && $this->scanned > 5000) return;
        }
    }

    private $updatedFolders = [];

    private function markFolderUpdated($pathId, $folderRelativePath)
    {
        // Normalize path separators
        $folderRelativePath = str_replace('\\', '/', $folderRelativePath);
        $key = $pathId . '|' . $folderRelativePath;

        if (isset($this->updatedFolders[$key])) return;

        // Update updated_at for this folder
        $stmt = $this->db->prepare("UPDATE media_items SET updated_at = datetime('now','localtime') WHERE path_id = ? AND relative_path = ? AND mime_type = 'directory'");
        $stmt->execute([$pathId, $folderRelativePath]);

        $this->updatedFolders[$key] = true;
    }
}
