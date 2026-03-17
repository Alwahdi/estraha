<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Core\Database;

class LockedPathsController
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
        // Fetch all locked paths with user count
        $sql = "SELECT lp.*, COUNT(lpu.user_id) as user_count 
                FROM locked_paths lp 
                LEFT JOIN locked_path_users lpu ON lp.id = lpu.locked_path_id 
                GROUP BY lp.id 
                ORDER BY lp.id DESC";
        $paths = $this->db->query($sql)->fetchAll();

        // Fetch all active clients for the assignment modal
        $users = $this->db->query("SELECT id, username, full_name FROM client_users WHERE status = 'active' ORDER BY username ASC")->fetchAll();

        // Fetch available root paths for suggestions
        $availablePaths = $this->db->query("SELECT real_path FROM paths WHERE is_active = 1 ORDER BY real_path ASC")->fetchAll(\PDO::FETCH_COLUMN);

        return View::render('admin/locked_paths', [
            'paths' => $paths,
            'users' => $users,
            'availablePaths' => $availablePaths,
            'saved' => isset($_GET['saved']),
            'error' => $_GET['error'] ?? null,
        ]);
    }

    public function save(Request $request, Response $response)
    {
        if ($request->isPost()) {
            $data = $request->getBody();
            $id = intval($data['id'] ?? 0);
            $path = trim($data['path'] ?? '');
            $name = trim($data['name'] ?? '');
            $description = trim($data['description'] ?? ''); // Optional
            
            // Explicitly get users from $_POST to ensure array handling works as expected
            $userIds = $_POST['users'] ?? []; 

            if (empty($path)) {
                $response->redirect('/estraha/public/admin/locked-paths?error=' . urlencode('مسار المجلد مطلوب'));
                return;
            }

            // Normalize path (remove trailing slashes, consistent DS)
            $path = rtrim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);

            $this->db->beginTransaction();
            try {
                if ($id > 0) {
                    // Update
                    $stmt = $this->db->prepare("UPDATE locked_paths SET path=?, name=?, description=?, updated_at=datetime('now','localtime') WHERE id=?");
                    $stmt->execute([$path, $name, $description, $id]);
                    $lpId = $id;

                    // Clear existing users
                    $this->db->prepare("DELETE FROM locked_path_users WHERE locked_path_id = ?")->execute([$id]);
                } else {
                    // Create
                    $stmt = $this->db->prepare("INSERT INTO locked_paths (path, name, description, created_by, is_active) VALUES (?, ?, ?, ?, 1)");
                    $stmt->execute([$path, $name, $description, $_SESSION['admin_id'] ?? 0]);
                    $lpId = $this->db->lastInsertId();
                }

                // Assign users
                if (!empty($userIds) && is_array($userIds)) {
                    $insertUser = $this->db->prepare("INSERT INTO locked_path_users (locked_path_id, user_id) VALUES (?, ?)");
                    foreach ($userIds as $uid) {
                        $insertUser->execute([$lpId, intval($uid)]);
                    }
                }

                $this->db->commit();
                $response->redirect('/estraha/public/admin/locked-paths?saved=1');

            } catch (\Exception $e) {
                $this->db->rollBack();
                $response->redirect('/estraha/public/admin/locked-paths?error=' . urlencode('خطأ في الحفظ: ' . $e->getMessage()));
            }
        }
    }

    public function delete(Request $request, Response $response)
    {
        $id = intval($_GET['id'] ?? 0);
        if ($id > 0) {
            $this->db->prepare("DELETE FROM locked_paths WHERE id = ?")->execute([$id]);
            // Cascade delete handles linked users via DB config, but good to be safe if SQLite foreign keys aren't enabled (PRAGMA foreign_keys=ON usually set in db_init)
            // But just in case:
            $this->db->prepare("DELETE FROM locked_path_users WHERE locked_path_id = ?")->execute([$id]); 
        }
        $response->redirect('/estraha/public/admin/locked-paths?saved=1');
    }

    // API to get assigned users for a path (used for Edit Modal)
    public function getUsers(Request $request, Response $response)
    {
        $id = intval($_GET['id'] ?? 0);
        $users = [];
        if ($id > 0) {
            $users = $this->db->query("SELECT user_id FROM locked_path_users WHERE locked_path_id = $id")->fetchAll(\PDO::FETCH_COLUMN);
        }
        header('Content-Type: application/json');
        echo json_encode($users);
        exit;
    }
}
