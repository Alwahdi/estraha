<?php

namespace App\Services;

use App\Core\Database;

class SessionService
{
    public static function update()
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        
        $db = Database::getInstance()->getConnection();
        $sessionId = session_id();
        $userId = $_SESSION['client_user_id'] ?? null;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $page = $_SERVER['REQUEST_URI'] ?? '';

        try {
            // 1. Clean up old sessions (> 15 mins)
            $db->exec("DELETE FROM active_sessions WHERE last_activity < datetime('now', '-15 minutes', 'localtime')");

            // 2. Upsert current session
            $stmt = $db->prepare("SELECT id FROM active_sessions WHERE session_id = ? LIMIT 1");
            $stmt->execute([$sessionId]);
            $existing = $stmt->fetch();

            if ($existing) {
                $stmt = $db->prepare("UPDATE active_sessions SET user_id = ?, ip_address = ?, user_agent = ?, current_page = ?, last_activity = datetime('now','localtime') WHERE session_id = ?");
                $stmt->execute([$userId, $ip, $ua, $page, $sessionId]);
            } else {
                $stmt = $db->prepare("INSERT INTO active_sessions (session_id, user_id, ip_address, user_agent, current_page, last_activity) VALUES (?, ?, ?, ?, ?, datetime('now','localtime'))");
                $stmt->execute([$sessionId, $userId, $ip, $ua, $page]);
            }
        } catch (\Exception $e) {
            // Silently fail to avoid crashing the frontend
        }
    }
}
