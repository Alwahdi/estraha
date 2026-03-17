<?php

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Core\Database;
use App\Helpers\PathHelper;

class LockedAuthController
{
    private $db;

    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $this->db = Database::getInstance()->getConnection();
    }

    public function login(Request $request, Response $response)
    {
        $redirect = $_GET['redirect'] ?? '';
        $error = $_GET['error'] ?? null;

        if ($request->isPost()) {
            $data = $request->getBody();
            $username = trim($data['username'] ?? '');
            $password = $data['password'] ?? '';
            $redirect = $data['redirect'] ?? '';

            // 1. Check if it's an Admin
            $admin = $this->db->prepare("SELECT * FROM users WHERE username = ?");
            $admin->execute([$username]);
            $adminUser = $admin->fetch();

            if ($adminUser && password_verify($password, $adminUser['password'])) {
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_id'] = $adminUser['id'];
                $_SESSION['admin_username'] = $adminUser['username'];
                // Redirect back
                header("Location: " . ($redirect ? '/estraha/public/?dir=' . $redirect : '/estraha/public/'));
                exit;
            }

            // 2. Check if Client User
            $stmt = $this->db->prepare("SELECT * FROM client_users WHERE username = ? AND status = 'active'");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_username'] = $user['username'];
                $_SESSION['user_name'] = $user['full_name'];
                
                // Update last login
                $this->db->prepare("UPDATE client_users SET last_login = datetime('now','localtime') WHERE id = ?")->execute([$user['id']]);

                header("Location: " . ($redirect ? '/estraha/public/?dir=' . $redirect : '/estraha/public/'));
                exit;
            }

            $error = 'بيانات الدخول غير صحيحة';
        }

        return View::render('auth/login_locked', [
            'redirect' => $redirect,
            'error' => $error
        ], 'blank'); // Use a blank layout or custom layout
    }
}
