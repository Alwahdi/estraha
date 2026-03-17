<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Core\Database;

class BlockingController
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
     * Blocked Devices List
     */
    public function index(Request $request, Response $response)
    {
        $blocked = $this->db->query("SELECT * FROM blocked_devices ORDER BY created_at DESC")->fetchAll();
        return View::render('admin/blocking', [
            'blocked' => $blocked,
            'saved' => isset($_GET['saved']),
            'error' => $_GET['error'] ?? null,
        ]);
    }

    /**
     * Add Block
     */
    public function add(Request $request, Response $response)
    {
        if ($request->getMethod() !== 'post') {
            $response->redirect('/estraha/public/admin/blocking');
            return;
        }

        $data = $request->getBody();
        $identifier = trim($data['identifier'] ?? '');
        $blockType = $data['block_type'] ?? 'ip';
        $reason = trim($data['reason'] ?? '');

        if (empty($identifier)) {
            $response->redirect('/estraha/public/admin/blocking?error=' . urlencode('المعرّف مطلوب'));
            return;
        }

        $this->db->prepare("INSERT OR IGNORE INTO blocked_devices (identifier, block_type, reason, blocked_by) VALUES (?, ?, ?, ?)")
            ->execute([$identifier, $blockType, $reason, $_SESSION['admin_id'] ?? 0]);

        $this->logAction('block_add', "Blocked $blockType: $identifier");
        
        $redirect = $data['redirect'] ?? '/estraha/public/admin/blocking?saved=1';
        $response->redirect($redirect);
    }

    /**
     * Remove Block
     */
    public function delete(Request $request, Response $response)
    {
        $id = intval($_GET['id'] ?? 0);
        if ($id > 0) {
            $this->db->prepare("DELETE FROM blocked_devices WHERE id = ?")->execute([$id]);
            $this->logAction('block_remove', "Removed block ID: $id");
        }
        $response->redirect('/estraha/public/admin/blocking?saved=1');
    }

    private function logAction($action, $details)
    {
        $this->db->prepare("INSERT INTO logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)")
            ->execute([$_SESSION['admin_id'] ?? 0, $action, $details, $_SERVER['REMOTE_ADDR'] ?? '']);
    }
}
