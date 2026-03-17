<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Core\Database;
use App\Services\SecurityService;

class StatisticsController
{
    public function index(Request $request, Response $response)
    {
        SecurityService::checkAdmin();

        $db = Database::getInstance()->getConnection();
        $days = (int)($request->getQueryParams()['days'] ?? 30);
        if ($days <= 0) $days = 30;

        $dateFilter = "datetime('now', 'localtime', '-$days days')";

        // General Stats
        $totalViews = $db->query("SELECT COUNT(*) FROM statistics WHERE created_at >= $dateFilter")->fetchColumn() ?: 0;
        $uniqueVisitors = $db->query("SELECT COUNT(DISTINCT ip_address) FROM statistics WHERE created_at >= $dateFilter")->fetchColumn() ?: 0;
        $uniqueFiles = $db->query("SELECT COUNT(DISTINCT file_path) FROM statistics WHERE file_path IS NOT NULL AND created_at >= $dateFilter")->fetchColumn() ?: 0;

        // Most Viewed Files
        $mostViewed = $db->query("
            SELECT file_path, file_type, COUNT(*) as views, COUNT(DISTINCT ip_address) as unique_ips
            FROM statistics
            WHERE created_at >= $dateFilter
            GROUP BY file_path
            ORDER BY views DESC
            LIMIT 20
        ")->fetchAll();

        // Stats by Section
        $sectionStats = $db->query("
            SELECT section, COUNT(*) as total_views, COUNT(DISTINCT ip_address) as unique_visitors, COUNT(DISTINCT file_path) as unique_files
            FROM statistics
            WHERE created_at >= $dateFilter
            GROUP BY section
            ORDER BY total_views DESC
        ")->fetchAll();

        // Device Stats
        $deviceStats = $db->query("
            SELECT device_type, device_name, browser, os, COUNT(*) as views
            FROM statistics
            WHERE created_at >= $dateFilter
            GROUP BY device_type, device_name, browser, os
            ORDER BY views DESC
            LIMIT 15
        ")->fetchAll();

        // IP Stats
        $ipStats = $db->query("
            SELECT ip_address, COUNT(*) as views, COUNT(DISTINCT file_path) as files_viewed, MAX(created_at) as last_visit, GROUP_CONCAT(DISTINCT device_name) as devices
            FROM statistics
            WHERE created_at >= $dateFilter
            GROUP BY ip_address
            ORDER BY views DESC
            LIMIT 20
        ")->fetchAll();

        return View::render('admin/statistics', [
            'pageTitle' => 'الإحصائيات',
            'activePage' => 'statistics',
            'days' => $days,
            'totalViews' => $totalViews,
            'uniqueVisitors' => $uniqueVisitors,
            'uniqueFiles' => $uniqueFiles,
            'mostViewed' => $mostViewed,
            'sectionStats' => $sectionStats,
            'deviceStats' => $deviceStats,
            'ipStats' => $ipStats
        ]);
    }

    public function reset(Request $request, Response $response)
    {
        SecurityService::checkAdmin();
        
        if (!$request->isPost()) {
            return $response->redirect('/estraha/public/admin/statistics');
        }

        $db = Database::getInstance()->getConnection();
        $db->exec("DELETE FROM statistics");

        // Log the action
        $userId = $_SESSION['user_id'] ?? null;
        $stmt = $db->prepare("INSERT INTO logs (user_id, action, details) VALUES (?, 'reset_statistics', 'Admin reset all statistics')");
        $stmt->execute([$userId]);

        return json_encode(['success' => true]);
    }
}
