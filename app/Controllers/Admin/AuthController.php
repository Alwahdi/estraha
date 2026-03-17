<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Core\Database;

class AuthController
{
    public function login(Request $request, Response $response)
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        
        // Already logged in? Redirect to dashboard
        if (!empty($_SESSION['admin_logged_in'])) {
            $response->redirect('/estraha/public/admin/dashboard');
            return;
        }

        if ($request->getMethod() === 'post') {
            $data = $request->getBody();
            $username = trim($data['username'] ?? '');
            $password = $data['password'] ?? '';

            $db = Database::getInstance()->getConnection();
            $stmt = $db->prepare("SELECT * FROM users WHERE username = ? AND status = 'active' LIMIT 1");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_id'] = $user['id'];
                $_SESSION['admin_username'] = $user['username'];
                $_SESSION['admin_role'] = $user['role'];
                $_SESSION['admin_name'] = $user['full_name'];

                // Update last login
                $db->prepare("UPDATE users SET last_login = datetime('now','localtime'), last_ip = ? WHERE id = ?")
                   ->execute([$_SERVER['REMOTE_ADDR'] ?? '', $user['id']]);

                // Log
                $db->prepare("INSERT INTO logs (user_id, action, details, ip_address) VALUES (?, 'login', 'Admin login', ?)")
                   ->execute([$user['id'], $_SERVER['REMOTE_ADDR'] ?? '']);

                $response->redirect('/estraha/public/admin/dashboard');
                return;
            }

            return View::render('admin/login', [
                'error' => 'اسم المستخدم أو كلمة المرور غير صحيحة',
                'username' => $username,
            ]);
        }

        return View::render('admin/login');
    }

    public function logout(Request $request, Response $response)
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        
        // Log
        if (!empty($_SESSION['admin_id'])) {
            try {
                $db = Database::getInstance()->getConnection();
                $db->prepare("INSERT INTO logs (user_id, action, details, ip_address) VALUES (?, 'logout', 'Admin logout', ?)")
                   ->execute([$_SESSION['admin_id'], $_SERVER['REMOTE_ADDR'] ?? '']);
            } catch (\Throwable $e) {}
        }

        session_destroy();
        $response->redirect('/estraha/public/admin/login');
    }
}
