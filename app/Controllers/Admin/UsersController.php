<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Core\Database;

class UsersController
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
     * Admin Users List
     */
    public function admins(Request $request, Response $response)
    {
        $users = $this->db->query("SELECT * FROM users ORDER BY id ASC")->fetchAll();
        return View::render('admin/users_admins', [
            'users' => $users,
            'saved' => isset($_GET['saved']),
            'error' => $_GET['error'] ?? null,
        ]);
    }

    /**
     * Add Admin User
     */
    public function addAdmin(Request $request, Response $response)
    {
        if ($request->getMethod() !== 'post') {
            $response->redirect('/estraha/public/admin/users/admins');
            return;
        }

        $data = $request->getBody();
        $username = trim($data['username'] ?? '');
        $password = $data['password'] ?? '';
        $fullName = trim($data['full_name'] ?? '');
        $role = $data['role'] ?? 'moderator';

        if (empty($username) || empty($password)) {
            $response->redirect('/estraha/public/admin/users/admins?error=' . urlencode('اسم المستخدم وكلمة المرور مطلوبان'));
            return;
        }

        // Check existing
        $check = $this->db->prepare("SELECT id FROM users WHERE username = ?");
        $check->execute([$username]);
        if ($check->fetch()) {
            $response->redirect('/estraha/public/admin/users/admins?error=' . urlencode('اسم المستخدم موجود مسبقاً'));
            return;
        }

        $this->db->prepare("INSERT INTO users (username, password, full_name, role, status) VALUES (?, ?, ?, ?, 'active')")
            ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $fullName, $role]);

        $this->logAction('user_add', "Added admin: $username");
        $response->redirect('/estraha/public/admin/users/admins?saved=1');
    }

    /**
     * Delete Admin User
     */
    public function deleteAdmin(Request $request, Response $response)
    {
        $id = intval($_GET['id'] ?? 0);

        if ($id > 0 && $id !== intval($_SESSION['admin_id'] ?? 0)) {
            $user = $this->db->prepare("SELECT username FROM users WHERE id = ?");
            $user->execute([$id]);
            $u = $user->fetch();
            
            $this->db->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
            $this->logAction('user_delete', "Deleted admin: " . ($u['username'] ?? $id));
        }
        $response->redirect('/estraha/public/admin/users/admins?saved=1');
    }

    /**
     * Client Users List with Search & Pagination
     */
    public function clients(Request $request, Response $response)
    {
        $search = trim($_GET['search'] ?? '');
        $page = intval($_GET['page'] ?? 1);
        $limit = 20;
        $offset = ($page - 1) * $limit;

        $where = "";
        $params = [];
        if (!empty($search)) {
            $where = "WHERE username LIKE ? OR email LIKE ? OR full_name LIKE ?";
            $params = ["%$search%", "%$search%", "%$search%"];
        }

        // Count total
        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM client_users $where");
        $countStmt->execute($params);
        $total = $countStmt->fetchColumn();
        $totalPages = ceil($total / $limit);

        // Fetch paginated
        $stmt = $this->db->prepare("SELECT * FROM client_users $where ORDER BY id DESC LIMIT $limit OFFSET $offset");
        $stmt->execute($params);
        $users = $stmt->fetchAll();

        return View::render('admin/users_clients', [
            'users' => $users,
            'search' => $search,
            'page' => $page,
            'totalPages' => $totalPages,
            'saved' => isset($_GET['saved']),
            'error' => $_GET['error'] ?? null,
        ]);
    }

    /**
     * Add Client User
     */
    public function addClient(Request $request, Response $response)
    {
        if ($request->isPost()) {
            $data = $request->getBody();
            $username = trim($data['username'] ?? '');
            $password = $data['password'] ?? '';
            $email = trim($data['email'] ?? '');
            $fullName = trim($data['full_name'] ?? '');
            $status = $data['status'] ?? 'active';

            if (empty($username) || empty($password)) {
                $response->redirect('/estraha/public/admin/users/clients?error=' . urlencode('البيانات الناقصة'));
                return;
            }

            // Check exists
            $check = $this->db->prepare("SELECT id FROM client_users WHERE username = ?");
            $check->execute([$username]);
            if ($check->fetch()) {
                $response->redirect('/estraha/public/admin/users/clients?error=' . urlencode('اسم المستخدم موجود مسبقاً'));
                return;
            }

            $stmt = $this->db->prepare("INSERT INTO client_users (username, password, email, full_name, status, created_at) VALUES (?, ?, ?, ?, ?, datetime('now','localtime'))");
            $stmt->execute([
                $username,
                password_hash($password, PASSWORD_DEFAULT),
                $email,
                $fullName,
                $status
            ]);

            $this->logAction('client_add', "Added client: $username");
            $response->redirect('/estraha/public/admin/users/clients?saved=1');
        }
    }

    /**
     * Edit Client User
     */
    public function editClient(Request $request, Response $response)
    {
        if ($request->isPost()) {
            $data = $request->getBody();
            $id = intval($data['id'] ?? 0);
            $username = trim($data['username'] ?? '');
            $password = $data['password'] ?? '';
            $email = trim($data['email'] ?? '');
            $fullName = trim($data['full_name'] ?? '');
            $status = $data['status'] ?? 'active';

            if ($id <= 0 || empty($username)) {
                $response->redirect('/estraha/public/admin/users/clients?error=' . urlencode('بيانات غير صالحة'));
                return;
            }

            // Check exists other than self
            $check = $this->db->prepare("SELECT id FROM client_users WHERE username = ? AND id != ?");
            $check->execute([$username, $id]);
            if ($check->fetch()) {
                $response->redirect('/estraha/public/admin/users/clients?error=' . urlencode('اسم المستخدم موجود مسبقاً'));
                return;
            }

            if (!empty($password)) {
                $stmt = $this->db->prepare("UPDATE client_users SET username=?, password=?, email=?, full_name=?, status=?, updated_at=datetime('now','localtime') WHERE id=?");
                $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), $email, $fullName, $status, $id]);
            } else {
                $stmt = $this->db->prepare("UPDATE client_users SET username=?, email=?, full_name=?, status=?, updated_at=datetime('now','localtime') WHERE id=?");
                $stmt->execute([$username, $email, $fullName, $status, $id]);
            }

            $this->logAction('client_edit', "Edited client ID: $id");
            $response->redirect('/estraha/public/admin/users/clients?saved=1');
        }
    }

    /**
     * Toggle Client Status
     */
    public function toggleClient(Request $request, Response $response)
    {
        $id = intval($_GET['id'] ?? 0);
        if ($id > 0) {
            $this->db->prepare("UPDATE client_users SET status = CASE WHEN status = 'active' THEN 'blocked' ELSE 'active' END WHERE id = ?")
                ->execute([$id]);
            $this->logAction('client_toggle', "Toggled client ID: $id");
        }
        $response->redirect('/estraha/public/admin/users/clients?saved=1');
    }

    /**
     * Delete Client
     */
    public function deleteClient(Request $request, Response $response)
    {
        $id = intval($_GET['id'] ?? 0);
        if ($id > 0) {
            $this->db->prepare("DELETE FROM client_users WHERE id = ?")->execute([$id]);
            $this->logAction('client_delete', "Deleted client ID: $id");
        }
        $response->redirect('/estraha/public/admin/users/clients?saved=1');
    }

    /**
     * Active Users / Online Sessions
     */
    public function active(Request $request, Response $response)
    {
        // Get sessions active in last 15 minutes
        $sessions = $this->db->query("SELECT * FROM active_sessions WHERE last_activity >= datetime('now', '-15 minutes', 'localtime') ORDER BY last_activity DESC")->fetchAll();
        
        // Also get recent stats
        $todayViews = $this->db->query("SELECT COUNT(*) as cnt FROM statistics WHERE date(created_at) = date('now','localtime')")->fetch()['cnt'] ?? 0;
        
        return View::render('admin/users_active', [
            'sessions' => $sessions,
            'today_views' => $todayViews,
        ]);
    }

    private function logAction($action, $details)
    {
        $this->db->prepare("INSERT INTO logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)")
            ->execute([$_SESSION['admin_id'] ?? 0, $action, $details, $_SERVER['REMOTE_ADDR'] ?? '']);
    }
}
