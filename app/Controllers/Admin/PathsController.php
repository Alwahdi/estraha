<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Core\Database;

class PathsController
{
    private $db;

    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        if (empty($_SESSION['admin_logged_in'])) {
            header('Location: /estraha/public/admin/login');
            exit;
        }
        $this->db = Database::getInstance()->getConnection();
    }

    public function index(Request $request, Response $response)
    {
        $paths = $this->db->query("SELECT p.*, (SELECT COUNT(*) FROM media_items WHERE path_id = p.id) as media_count FROM paths p ORDER BY p.sort_order ASC, p.id ASC")->fetchAll();

        return View::render('admin/paths', [
            'paths' => $paths,
            'saved' => isset($_GET['saved']),
            'error' => $_GET['error'] ?? null,
        ]);
    }

    public function add(Request $request, Response $response)
    {
        if ($request->getMethod() === 'post') {
            $data = $request->getBody();
            $realPath = trim($data['real_path'] ?? '');
            $displayName = trim($data['display_name'] ?? '');

            if (empty($realPath)) {
                $response->redirect('/estraha/public/admin/paths?error=' . urlencode('المسار مطلوب'));
                return;
            }

            if (empty($displayName)) {
                $displayName = basename($realPath);
            }

            // Validate path exists
            if (!is_dir($realPath)) {
                $response->redirect('/estraha/public/admin/paths?error=' . urlencode('المسار غير موجود: ' . $realPath));
                return;
            }

            $stmt = $this->db->prepare("INSERT INTO paths (real_path, display_name, is_active, sort_order) VALUES (?, ?, 1, 0)");
            $stmt->execute([$realPath, $displayName]);
            $newId = $this->db->lastInsertId();

            // Log
            $this->db->prepare("INSERT INTO logs (user_id, action, details, ip_address) VALUES (?, 'path_add', ?, ?)")
                ->execute([$_SESSION['admin_id'], "Added path: $realPath", $_SERVER['REMOTE_ADDR'] ?? '']);

            $response->redirect("/estraha/public/admin/paths/scan?id=$newId");
        }
    }

    /**
     * Server-side Directory Browser (JSON)
     */
    public function browse(Request $request, Response $response)
    {
        $path = $_GET['path'] ?? '';
        $folders = [];
        $currentPath = '';

        if (empty($path)) {
            // Windows Logical Drives listing (A-Z)
            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                foreach (range('A', 'Z') as $letter) {
                    $dPath = $letter . ':';
                    if (@is_dir($dPath . '\\')) {
                        $folders[] = [
                            'name' => "Disk ($dPath)",
                            'path' => $dPath . DIRECTORY_SEPARATOR,
                            'is_drive' => true
                        ];
                    }
                }
            } else {
                $path = DIRECTORY_SEPARATOR;
            }
        }

        if (!empty($path) || PHP_OS_FAMILY !== 'Windows') {
            if (is_dir($path)) {
                $currentPath = realpath($path);
                try {
                    $it = new \DirectoryIterator($path);
                    foreach ($it as $file) {
                        if ($file->isDot() || !$file->isDir()) continue;
                        $folders[] = [
                            'name' => $file->getFilename(),
                            'path' => $file->getPathname() . DIRECTORY_SEPARATOR,
                            'is_drive' => false
                        ];
                    }
                } catch (\Throwable $e) {}
            }
        }

        // Sort folders by name
        usort($folders, fn($a, $b) => strcasecmp($a['name'], $b['name']));

        header('Content-Type: application/json');
        echo json_encode([
            'current' => $currentPath,
            'parent' => (!empty($currentPath) && $currentPath !== dirname($currentPath)) ? dirname($currentPath) . DIRECTORY_SEPARATOR : null,
            'folders' => $folders
        ]);
        exit;
    }

    /**
     * Search for folders recursively (AJAX)
     */
    public function searchFolders(Request $request, Response $response)
    {
        $query = trim($_GET['q'] ?? '');
        $results = [];
        
        if (strlen($query) < 2) {
            echo json_encode([]);
            exit;
        }

        // Get all root paths
        $stmt = $this->db->query("SELECT real_path FROM paths WHERE is_active = 1");
        $roots = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        foreach ($roots as $root) {
            if (!is_dir($root)) continue;

            // Use RecursiveDirectoryIterator for searching
            try {
                $dir = new \RecursiveDirectoryIterator($root, \RecursiveDirectoryIterator::SKIP_DOTS);
                $ite = new \RecursiveIteratorIterator($dir, \RecursiveIteratorIterator::SELF_FIRST);

                foreach ($ite as $path => $file) {
                    if ($file->isDir()) {
                        // Check if path or name matches query
                        // We use stripos for case-insensitive search
                        if (stripos($path, $query) !== false) {
                            $results[] = str_replace('\\', '/', $path);
                        }
                    }
                    if (count($results) >= 20) break 2; // Limit results
                }
            } catch (\Throwable $e) {}
        }

        header('Content-Type: application/json');
        echo json_encode(array_values(array_unique($results)));
        exit;
    }

    public function toggle(Request $request, Response $response)
    {
        $id = intval($_GET['id'] ?? 0);
        if ($id > 0) {
            $this->db->prepare("UPDATE paths SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END, updated_at = datetime('now','localtime') WHERE id = ?")->execute([$id]);
        }
        $response->redirect('/estraha/public/admin/paths');
    }

    public function delete(Request $request, Response $response)
    {
        $id = intval($_GET['id'] ?? 0);
        if ($id > 0) {
            // Delete media items first
            $this->db->prepare("DELETE FROM media_items WHERE path_id = ?")->execute([$id]);
            $this->db->prepare("DELETE FROM paths WHERE id = ?")->execute([$id]);

            $this->db->prepare("INSERT INTO logs (user_id, action, details, ip_address) VALUES (?, 'path_delete', ?, ?)")
                ->execute([$_SESSION['admin_id'], "Deleted path ID: $id", $_SERVER['REMOTE_ADDR'] ?? '']);
        }
        $response->redirect('/estraha/public/admin/paths?saved=1');
    }

    public function scan(Request $request, Response $response)
    {
        $id = intval($_GET['id'] ?? 0);
        
        if ($id <= 0) {
            // Scan all active paths
            $paths = $this->db->query("SELECT id, real_path FROM paths WHERE is_active = 1")->fetchAll();
        } else {
            $paths = $this->db->query("SELECT id, real_path FROM paths WHERE id = $id")->fetchAll();
        }

        $totalAdded = 0;
        $totalScanned = 0;
        $videoExts = ['mp4','mkv','avi','mov','wmv','flv','webm','m4v','mpg','mpeg','ts'];
        $audioExts = ['mp3','m4a','wav','flac','ogg','wma','aac','opus'];
        $allExts = array_merge($videoExts, $audioExts, ['pdf','apk','exe','url','txt','doc','docx','zip','rar','7z','srt','sub','ass','jpg','jpeg','png','gif','webp','iso','msi']);

        $checkStmt = $this->db->prepare("SELECT id FROM media_items WHERE path_id = ? AND relative_path = ? LIMIT 1");
        $insertStmt = $this->db->prepare("INSERT INTO media_items (path_id, filename, relative_path, file_ext, file_size, mime_type) VALUES (?, ?, ?, ?, ?, ?)");

        $this->db->beginTransaction();
        try {
            foreach ($paths as $path) {
                $realPath = rtrim($path['real_path'], '/\\');
                $pathId = intval($path['id']);
                if (!is_dir($realPath)) continue;

                $this->scanDirectory($realPath, $realPath, $pathId, $allExts, $videoExts, $audioExts, $checkStmt, $insertStmt, $totalScanned, $totalAdded);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            $response->redirect('/estraha/public/admin/paths?error=' . urlencode('خطأ في المسح: ' . $e->getMessage()));
            return;
        }

        // If AJAX request
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'scanned' => $totalScanned, 'added' => $totalAdded]);
            exit;
        }

        $response->redirect('/estraha/public/admin/paths?saved=1');
    }

    private function scanDirectory($basePath, $currentPath, $pathId, $allExts, $videoExts, $audioExts, $checkStmt, $insertStmt, &$scanned, &$added)
    {
        try {
            $iterator = new \DirectoryIterator($currentPath);
        } catch (\Throwable $e) {
            return;
        }

        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isDot()) continue;
            $scanned++;

            $name = $fileInfo->getFilename();
            $relativePath = str_replace($basePath, '', $fileInfo->getPathname());
            $relativePath = str_replace('\\', '/', $relativePath);

            if ($fileInfo->isDir()) {
                $checkStmt->execute([$pathId, $relativePath]);
                if (!$checkStmt->fetch()) {
                    $insertStmt->execute([$pathId, $name, $relativePath, 'folder', 0, 'directory']);
                    $added++;
                }
                // Recurse into subdirectories
                $this->scanDirectory($basePath, $fileInfo->getPathname(), $pathId, $allExts, $videoExts, $audioExts, $checkStmt, $insertStmt, $scanned, $added);
            } else {
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (!in_array($ext, $allExts)) continue;

                $checkStmt->execute([$pathId, $relativePath]);
                if (!$checkStmt->fetch()) {
                    $mime = '';
                    if (in_array($ext, $videoExts)) $mime = 'video/' . $ext;
                    elseif (in_array($ext, $audioExts)) $mime = 'audio/' . $ext;
                    
                    $insertStmt->execute([$pathId, $name, $relativePath, $ext, $fileInfo->getSize(), $mime]);
                    $added++;
                }
            }
        }
    }
}
