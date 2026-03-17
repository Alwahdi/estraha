<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Request;
use App\Core\Response;
use App\Core\Database;

class ContactController
{
    public function index(Request $request, Response $response)
    {
        $db = Database::getInstance()->getConnection();
        
        // Fetch settings
        $stmt = $db->query("SELECT value FROM settings WHERE key = 'site_name' LIMIT 1");
        $siteName = $stmt->fetchColumn() ?: 'مكتبة الوسائط';
        
        $stmt = $db->query("SELECT * FROM themes WHERE is_active = 1 LIMIT 1");
        $activeTheme = $stmt->fetch();

        if ($request->getMethod() === 'post') {
            $data = $request->getBody();
            $name = trim($data['name'] ?? '');
            $email = trim($data['email'] ?? '');
            $subject = trim($data['subject'] ?? '');
            $message = trim($data['message'] ?? '');

            if ($message) {
                $stmt = $db->prepare("INSERT INTO messages (sender_name, sender_email, subject, message, created_at) VALUES (?, ?, ?, ?, datetime('now','localtime'))");
                $stmt->execute([$name ?: 'زائر', '', $subject, $message]);
                
                return View::render('contact', [
                    'siteName' => $siteName,
                    'activeTheme' => $activeTheme,
                    'success' => 'تم إرسال رسالتك بنجاح. شكراً لك!'
                ], 'main');
            }
        }

        return View::render('contact', [
            'siteName' => $siteName,
            'activeTheme' => $activeTheme
        ], 'main');
    }
}
