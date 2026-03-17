<?php

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Core\Database;
use App\Helpers\SettingsHelper;

class ClientAuthController
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    /**
     * Display Login Page
     */
    public function login(Request $request, Response $response)
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        
        // Already logged in?
        if (!empty($_SESSION['user_id'])) {
            $response->redirect('/estraha/public/');
            return;
        }

        if ($request->getMethod() === 'post') {
            $data = $request->getBody();
            $username = trim($data['username'] ?? '');
            $password = $data['password'] ?? '';

            $stmt = $this->db->prepare("SELECT * FROM client_users WHERE username = ? OR email = ? LIMIT 1");
            $stmt->execute([$username, $username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                if ($user['status'] !== 'active') {
                    $error = ($user['status'] === 'pending') ? 'حسابك بانتظار الموافقة' : 'حسابك محظور من الدخول';
                    return View::render('auth/login', ['error' => $error, 'username' => $username]);
                }

                $_SESSION['user_logged_in'] = true;
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_username'] = $user['username'];
                $_SESSION['user_name'] = $user['full_name'];

                // Update last login
                $this->db->prepare("UPDATE client_users SET last_login = datetime('now','localtime'), last_ip = ? WHERE id = ?")
                    ->execute([$_SERVER['REMOTE_ADDR'] ?? '', $user['id']]);

                $response->redirect('/estraha/public/');
                return;
            }

            return View::render('auth/login', [
                'error' => 'اسم المستخدم أو كلمة المرور غير صحيحة',
                'username' => $username,
            ]);
        }

        return View::render('auth/login');
    }

    /**
     * Display Registration Page
     */
    public function register(Request $request, Response $response)
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        
        // Check if registration is enabled
        if (SettingsHelper::get('enable_registration', '0') !== '1') {
            $response->redirect('/estraha/public/login?error=' . urlencode('التسجيل مغلق حالياً'));
            return;
        }

        if ($request->getMethod() === 'post') {
            $data = $request->getBody();
            $username = trim($data['username'] ?? '');
            $email = trim($data['email'] ?? '');
            $password = $data['password'] ?? '';
            $fullName = trim($data['full_name'] ?? '');

            if (empty($username) || empty($password) || empty($email)) {
                return View::render('auth/register', ['error' => 'جميع الحقول مطلوبة', 'data' => $data]);
            }

            // Check if exists
            $stmt = $this->db->prepare("SELECT id FROM client_users WHERE username = ? OR email = ?");
            $stmt->execute([$username, $email]);
            if ($stmt->fetch()) {
                return View::render('auth/register', ['error' => 'اسم المستخدم أو البريد الإلكتروني موجود مسبقاً', 'data' => $data]);
            }

            $autoApprove = SettingsHelper::get('auto_approve_users', '0') === '1';
            $status = $autoApprove ? 'active' : 'pending';

            $stmt = $this->db->prepare("INSERT INTO client_users (username, email, password, full_name, status) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([
                $username,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                $fullName,
                $status
            ]);

            $msg = $autoApprove ? 'تم التسجيل بنجاح. يمكنك تسجيل الدخول الآن.' : 'تم التسجيل بنجاح. حسابك بانتظار الموافقة.';
            $response->redirect('/estraha/public/login?success=' . urlencode($msg));
            return;
        }

        return View::render('auth/register');
    }

    /**
     * Logout
     */
    public function logout(Request $request, Response $response)
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        unset($_SESSION['user_logged_in']);
        unset($_SESSION['user_id']);
        unset($_SESSION['user_username']);
        unset($_SESSION['user_name']);
        
        $response->redirect('/estraha/public/login');
    }
}
