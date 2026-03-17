<?php

namespace App\Services;

use App\Core\Database;

class SecurityService
{
    public static function check()
    {
        $path = $_SERVER['REQUEST_URI'] ?? '';
        
        // Skip security check for assets and specific bypass routes
        if (strpos($path, '/assets/') !== false || strpos($path, '/favicon.ico') !== false || (strpos($path, '/stream') !== false && strpos($path, 'thumb=1') !== false)) {
            return;
        }

        if (session_status() === PHP_SESSION_NONE) session_start();
        $isAdmin = !empty($_SESSION['admin_logged_in']);
        $isUser = !empty($_SESSION['user_id']);

        // 1. Check IP Blocking (Keeping this raw as it might be high frequency and specific table)
        // But for consistency and speed, we check Settings first
        
        // 2. Maintenance Mode Check (Highest Priority)
        if (\App\Helpers\SettingsHelper::get('maintenance_mode', '0') === '1') {
            if (!$isAdmin && strpos($path, '/admin') === false && strpos($path, '/auth') === false && strpos($path, '/login') === false) {
                $message = \App\Helpers\SettingsHelper::get('maintenance_message', 'الموقع قيد الصيانة حالياً. سنعود قريباً.');
                $siteName = \App\Helpers\SettingsHelper::get('site_name', 'استراحة');
                
                http_response_code(503);
                include __DIR__ . '/../../views/errors/maintenance.php';
                exit;
            }
        }

        // 3. Site Locked Check
        if (\App\Helpers\SettingsHelper::get('site_locked', '0') === '1') {
            // If locked, only allow logged in users (admins or clients) or auth pages
            $isAuthPage = strpos($path, '/login') !== false || strpos($path, '/register') !== false || strpos($path, '/admin') !== false;
            
            if (!$isAdmin && !$isUser && !$isAuthPage) {
                $lockMsg = \App\Helpers\SettingsHelper::get('site_lock_message', 'الموقع مغلق حالياً. يرجى تسجيل الدخول.');
                header('Location: /estraha/public/login?error=' . urlencode($lockMsg));
                exit;
            }
        }
    }
    public static function checkAdmin()
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        if (empty($_SESSION['admin_logged_in'])) {
            header('Location: /estraha/public/admin/login');
            exit;
        }
    }
}
