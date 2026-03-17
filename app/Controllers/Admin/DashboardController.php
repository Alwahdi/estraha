<?php

namespace App\Controllers\Admin;

use App\Core\View;
use App\Core\Database;

class DashboardController
{
    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        if (empty($_SESSION['admin_logged_in'])) {
            header('Location: /estraha/public/admin/login');
            exit;
        }
    }

    public function index()
    {
        $db = Database::getInstance()->getConnection();

        // Get stats
        $totalMedia = $db->query("SELECT COUNT(*) as cnt FROM media_items")->fetch()['cnt'] ?? 0;
        $totalPaths = $db->query("SELECT COUNT(*) as cnt FROM paths")->fetch()['cnt'] ?? 0;
        $activePaths = $db->query("SELECT COUNT(*) as cnt FROM paths WHERE is_active = 1")->fetch()['cnt'] ?? 0;
        $totalUsers = $db->query("SELECT COUNT(*) as cnt FROM client_users")->fetch()['cnt'] ?? 0;
        $totalAdmins = $db->query("SELECT COUNT(*) as cnt FROM users")->fetch()['cnt'] ?? 0;
        $totalMessages = $db->query("SELECT COUNT(*) as cnt FROM messages WHERE status = 'new'")->fetch()['cnt'] ?? 0;
        
        // Recent logs
        $recentLogs = $db->query("SELECT l.*, u.username FROM logs l LEFT JOIN users u ON l.user_id = u.id ORDER BY l.created_at DESC LIMIT 10")->fetchAll();

        // DB size
        $dbPath = Database::getDbPath();
        $dbSize = file_exists($dbPath) ? filesize($dbPath) : 0;
        $dbSizeFormatted = $dbSize > 1048576 ? round($dbSize / 1048576, 1) . ' MB' : round($dbSize / 1024, 1) . ' KB';

        return View::render('admin/dashboard', [
            'stats' => [
                'total_media' => $totalMedia,
                'total_paths' => $totalPaths,
                'active_paths' => $activePaths,
                'total_users' => $totalUsers,
                'total_admins' => $totalAdmins,
                'new_messages' => $totalMessages,
                'db_size' => $dbSizeFormatted,
            ],
            'recent_logs' => $recentLogs,
            'admin_name' => $_SESSION['admin_name'] ?? 'Admin',
        ]);
    }
}
