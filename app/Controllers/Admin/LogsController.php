<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Core\Database;

class LogsController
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

    /**
     * Logs List
     */
    public function index(Request $request, Response $response)
    {
        $page = intval($_GET['page'] ?? 1);
        $limit = 50;
        $offset = ($page - 1) * $limit;
        $action = $_GET['action_filter'] ?? '';
        $search = $_GET['search'] ?? '';

        $where = "1=1";
        $params = [];

        if (!empty($action)) {
            $where .= " AND l.action = ?";
            $params[] = $action;
        }
        if (!empty($search)) {
            $where .= " AND (l.details LIKE ? OR u.username LIKE ? OR l.ip_address LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        $totalStmt = $this->db->prepare("SELECT COUNT(*) as cnt FROM logs l LEFT JOIN users u ON l.user_id = u.id WHERE $where");
        $totalStmt->execute($params);
        $total = $totalStmt->fetch()['cnt'] ?? 0;

        $params[] = $limit;
        $params[] = $offset;
        $logs = $this->db->prepare("SELECT l.*, u.username, u.full_name FROM logs l LEFT JOIN users u ON l.user_id = u.id WHERE $where ORDER BY l.created_at DESC LIMIT ? OFFSET ?")->execute($params);
        
        // PDO execute returns bool, need to fetch
        $stmt = $this->db->prepare("SELECT l.*, u.username, u.full_name FROM logs l LEFT JOIN users u ON l.user_id = u.id WHERE $where ORDER BY l.created_at DESC LIMIT ? OFFSET ?");
        $stmt->execute($params);
        $logs = $stmt->fetchAll();

        // Get distinct actions for filter
        $actions = $this->db->query("SELECT DISTINCT action FROM logs ORDER BY action ASC")->fetchAll(\PDO::FETCH_COLUMN);

        return View::render('admin/logs', [
            'logs' => $logs,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'total_pages' => ceil($total / $limit),
            'actions' => $actions,
            'action_filter' => $action,
            'search' => $search,
        ]);
    }

    /**
     * Clear All Logs
     */
    public function clear(Request $request, Response $response)
    {
        $this->db->exec("DELETE FROM logs");
        $this->db->prepare("INSERT INTO logs (user_id, action, details, ip_address) VALUES (?, 'logs_cleared', 'All logs cleared', ?)")
            ->execute([$_SESSION['admin_id'] ?? 0, $_SERVER['REMOTE_ADDR'] ?? '']);
        
        $response->redirect('/estraha/public/admin/logs?saved=1');
    }
}
