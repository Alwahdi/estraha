<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Core\Database;

class SettingsController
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
        if ($request->getMethod() === 'post') {
            $data = $request->getBody();
            
            // SQLite UPSERT
            $stmt = $this->db->prepare("INSERT INTO settings (key, value, updated_at) VALUES (?, ?, datetime('now','localtime')) ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at");
            
            foreach ($data as $key => $value) {
                if ($key === '_token') continue; // Skip CSRF
                $stmt->execute([$key, $value]);
            }

            // Log
            $this->db->prepare("INSERT INTO logs (user_id, action, details, ip_address) VALUES (?, 'settings_update', ?, ?)")
                ->execute([
                    $_SESSION['admin_id'],
                    'Updated settings: ' . implode(', ', array_keys($data)),
                    $_SERVER['REMOTE_ADDR'] ?? ''
                ]);

            $response->redirect('/estraha/public/admin/settings?saved=1');
            return;
        }

        // Fetch all settings
        $rows = $this->db->query("SELECT key, value FROM settings")->fetchAll();
        $settings = [];
        foreach ($rows as $row) {
            $settings[$row['key']] = $row['value'];
        }

        // Fetch file extensions
        $extensions = $this->db->query("SELECT * FROM file_extensions ORDER BY extension ASC")->fetchAll();

        return View::render('admin/settings', [
            'settings' => $settings,
            'extensions' => $extensions,
            'saved' => isset($_GET['saved']),
        ]);
    }
}
