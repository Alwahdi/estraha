<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Request;
use App\Core\Response;
use App\Services\MediaScanner;
use App\Helpers\PathHelper;

class HomeController
{
    private $scanner;

    public function __construct()
    {
        $this->scanner = new MediaScanner();
    }

    public function index(Request $request, Response $response)
    {
        // 1. Get Path parameter (default to root)
        $body = $request->getQueryParams(); 
        $path = $body['dir'] ?? '';
        
        $realPath = '';
        if (!empty($path)) {
            $decrypted = PathHelper::decrypt($path);
            $realPath = PathHelper::getFullPath($decrypted);
        }
        
        // Check Locked Paths
        if ($this->checkPathAccess($realPath) === false) {
             $redirectUrl = '/estraha/public/login-locked';
             if (!empty($path)) {
                 $redirectUrl .= '?redirect=' . urlencode($path); // Pass the ENCRYPTED path
             }
             header("Location: $redirectUrl");
             exit;
        }

        if (empty($realPath)) {
            $realPath = 'root';
        }

        // DEBUG: Trace path resolution
        /*
        error_log("Decrypted Path: " . ($decrypted ?? 'NONE'));
        error_log("Resolved RealPath: " . $realPath);
        if ($realPath !== 'root') {
            error_log("is_dir: " . (is_dir($realPath) ? 'YES' : 'NO'));
        }
        */

        // 3. Scan Directory
        $content = $this->scanner->scan($realPath);

        // Fetch settings for layout
        $db = \App\Core\Database::getInstance()->getConnection();
        $siteName = 'مكتبة الوسائط';
        $activeThemeName = 'default';
        
        try {
            $stmt = $db->query("SELECT value FROM settings WHERE key = 'site_name' LIMIT 1");
            $siteName = $stmt->fetchColumn() ?: $siteName;
            
            $stmt = $db->query("SELECT value FROM settings WHERE key = 'active_theme' LIMIT 1");
            $activeThemeName = $stmt->fetchColumn() ?: 'default';
        } catch (\Exception $e) {}

        $activeTheme = null;
        try {
            $stmt = $db->prepare("SELECT * FROM themes WHERE name = ? LIMIT 1");
            $stmt->execute([$activeThemeName]);
            $activeTheme = $stmt->fetch();
        } catch (\Exception $e) {}

        // --- TMDB FETCH (Legacy Style) ---
        $mediaInfo = null;
        $showMediaInfo = false;
        
        if ($realPath && $realPath !== 'root' && is_dir($realPath)) {
            $folderName = basename($realPath);
            // Use Service directly
            try {
                // Ensure class is loaded/available
                if (class_exists('App\Services\TmdbService')) {
                    $tmdbService = new \App\Services\TmdbService();
                    // Get detailed info (true)
                    $mediaInfo = $tmdbService->getInfo($folderName, true);
                    if ($mediaInfo && !empty($mediaInfo['found'])) {
                        $showMediaInfo = true;
                    }
                }
            } catch (\Throwable $e) {
                // Ignore TMDB errors to prevent page crash
                error_log("TMDB Fetch Error in HomeController: " . $e->getMessage());
            }
        }
        // ---------------------------------

        // 4. Render View with Layout
        return View::render('home', [
            'folders' => $content['folders'],
            'files' => $content['files'],
            'folderThumb' => $content['folder_thumb'] ?? null,
            'currentPath' => $realPath,
            'isRoot' => empty($realPath) || $realPath === 'root',
            'mediaInfo' => $mediaInfo ?? null, // Assuming $mediaInfo might not be defined yet
            'showMediaInfo' => $showMediaInfo ?? false, // Assuming $showMediaInfo might not be defined yet
            'encryptedPath' => PathHelper::encrypt($realPath),
            'siteName' => $siteName,
            'activeTheme' => $activeTheme
        ], 'main');
    }

    /**
     * Check if the current path is locked and if the user has access.
     * @param string $realPath
     * @return bool true if access granted (or not locked), false if access denied
     */
    private function checkPathAccess($realPath)
    {
        if (empty($realPath) || $realPath === 'root') {
            return true;
        }

        // 1. Get all locked paths
        $db = \App\Core\Database::getInstance()->getConnection();
        try {
            $stmt = $db->query("SELECT * FROM locked_paths WHERE is_active = 1");
            $lockedPaths = $stmt->fetchAll();
        } catch (\Exception $e) {
            return true;
        }

        if (empty($lockedPaths)) {
            return true;
        }

        $isLocked = false;
        $matchedLockId = null;

        // Normalize realPath for comparison
        $normRealPath = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $realPath);

        foreach ($lockedPaths as $lp) {
            $lockPath = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $lp['path']);
            
            $lockPathWithSep = rtrim($lockPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            $realPathWithSep = rtrim($normRealPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

            $isWindows = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
            
            // Check Exact Match
            $matchExact = $isWindows ? strcasecmp($normRealPath, $lockPath) === 0 : $normRealPath === $lockPath;
            
            // Check Parent Directory Match (Prefix) using case-insensitive search for Windows
            $matchPrefix = $isWindows 
                ? stripos($realPathWithSep, $lockPathWithSep) === 0 
                : strpos($realPathWithSep, $lockPathWithSep) === 0;

            if ($matchExact || $matchPrefix) {
                $isLocked = true;
                $matchedLockId = $lp['id'];
                break; 
            }
        }

        if (!$isLocked) {
           return true;
        }

        // 2. If Locked, check authentication

        // Admin always has access
        if (!empty($_SESSION['admin_logged_in'])) {
            return true;
        }

        // Check Client User
        if (empty($_SESSION['user_id'])) {
            return false;
        }

        // Check specific permission
        try {
            $permStmt = $db->prepare("SELECT id FROM locked_path_users WHERE locked_path_id = ? AND user_id = ?");
            $permStmt->execute([$matchedLockId, $_SESSION['user_id']]);
            if ($permStmt->fetch()) {
                return true;
            }
        } catch (\Exception $e) {}

        return false;
    }
}
