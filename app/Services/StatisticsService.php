<?php

namespace App\Services;

use App\Core\Database;
use App\Helpers\DeviceHelper;

class StatisticsService
{
    public static function log($action, $data = [])
    {
        file_put_contents('debug_stats_trace.log', date('Y-m-d H:i:s') . " Logging action: $action\n", FILE_APPEND);
        $db = Database::getInstance()->getConnection();
        
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $device = DeviceHelper::parseUserAgent($ua);
        $ip = DeviceHelper::getClientIP();
        
        $userId = $_SESSION['user_id'] ?? null;
        $filePath = $data['file_path'] ?? null;
        $fileType = $data['file_type'] ?? null;
        $section = $data['section'] ?? null;
        $referrer = $_SERVER['HTTP_REFERER'] ?? null;
        $duration = $data['duration'] ?? 0;

        if (!$fileType && $filePath) {
            $fileType = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        }

        if (!$section && $filePath) {
            // Determine section based on parent directory or library name
            // For now, let's use the parent folder name
            $section = basename(dirname($filePath));
        }

        try {
            $stmt = $db->prepare("INSERT INTO statistics (
                user_id, file_path, file_type, section, action, 
                ip_address, user_agent, device_type, device_name, 
                browser, os, referrer, duration
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            
            $stmt->execute([
                $userId,
                $filePath,
                $fileType,
                $section,
                $action,
                $ip,
                $ua,
                $device['device_type'],
                $device['device_name'],
                $device['browser'],
                $device['os'],
                $referrer,
                $duration
            ]);
            
            file_put_contents('debug_stats_trace.log', date('Y-m-d H:i:s') . " [StatsService] INSERT SUCCESS\n", FILE_APPEND);
            return true;
        } catch (\Throwable $e) {
            file_put_contents('debug_stats_error.log', date('Y-m-d H:i:s') . " [StatsService ERROR] " . $e->getMessage() . "\n", FILE_APPEND);
            file_put_contents('debug_stats_trace.log', date('Y-m-d H:i:s') . " [StatsService ERROR] check debug_stats_error.log\n", FILE_APPEND);
            return false;
        }
    }
}
