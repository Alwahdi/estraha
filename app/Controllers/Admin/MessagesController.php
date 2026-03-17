<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Core\Database;

class MessagesController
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
     * Messages List
     */
    public function index(Request $request, Response $response)
    {
        $messages = $this->db->query("SELECT * FROM messages ORDER BY created_at DESC")->fetchAll();
        return View::render('admin/messages', [
            'messages' => $messages,
            'saved' => isset($_GET['saved']),
        ]);
    }

    /**
     * View / Read Message
     */
    public function view(Request $request, Response $response)
    {
        $id = intval($_GET['id'] ?? 0);
        if ($id <= 0) {
            $response->redirect('/estraha/public/admin/messages');
            return;
        }

        $msg = $this->db->prepare("SELECT * FROM messages WHERE id = ?");
        $msg->execute([$id]);
        $message = $msg->fetch();

        if (!$message) {
            $response->redirect('/estraha/public/admin/messages');
            return;
        }

        // Mark as read
        if ($message['status'] === 'new') {
            $this->db->prepare("UPDATE messages SET status = 'read' WHERE id = ?")->execute([$id]);
            $message['status'] = 'read';
        }

        return View::render('admin/message_view', ['message' => $message]);
    }

    /**
     * Delete Message
     */
    public function delete(Request $request, Response $response)
    {
        $id = intval($_GET['id'] ?? 0);
        if ($id > 0) {
            $this->db->prepare("DELETE FROM messages WHERE id = ?")->execute([$id]);
        }
        $response->redirect('/estraha/public/admin/messages?saved=1');
    }

    /**
     * Mark All Read
     */
    public function markAllRead(Request $request, Response $response)
    {
        $this->db->exec("UPDATE messages SET status = 'read' WHERE status = 'new'");
        $response->redirect('/estraha/public/admin/messages?saved=1');
    }
}
