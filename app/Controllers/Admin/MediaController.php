<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Helpers\PathHelper;

class MediaController
{
    public function __construct() {
        if (empty($_SESSION['admin_logged_in'])) {
            header('Location: /estraha/public/admin/login');
            exit;
        }
    }

    public function index(Request $request, Response $response) {
        // List media logic (reusing Home Controller logic but for admin view)
    }

    public function delete(Request $request, Response $response) {
        $path = $request->getBody()['file'] ?? '';
        if (empty($path)) return;

        $realPath = PathHelper::decrypt($path);
        if (file_exists($realPath) && is_writable($realPath)) {
            unlink($realPath);
        }
        
        $response->redirect('/estraha/public/admin/dashboard');
    }
}
