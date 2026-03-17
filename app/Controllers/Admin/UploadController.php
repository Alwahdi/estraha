<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;

class UploadController
{
    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        if (empty($_SESSION['admin_logged_in'])) {
            $this->sendJson(['error' => 'Unauthorized'], 403);
        }
    }

    public function upload(Request $request, Response $response)
    {
        // Prevent HTML errors from breaking JSON
        ini_set('display_errors', 0);
        error_reporting(E_ALL);

        if ($request->getMethod() !== 'post') {
            $this->sendJson(['error' => 'Invalid method'], 405);
        }

        if (!isset($_FILES['file'])) {
            $this->sendJson(['error' => 'No file uploaded'], 400);
        }

        $file = $_FILES['file'];
        
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $this->sendJson(['error' => 'Upload failed with error code ' . $file['error']], 500);
        }

        // Validate type
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mime, $allowedTypes)) {
            $this->sendJson(['error' => 'Invalid file type. Only images are allowed.'], 400);
        }

        // Generate filename
        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = 'logo_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        
        // Path: Go up 3 levels from App/Controllers/Admin -> estraha/ -> public/
        // Absolute path is safer
        $publicDir = realpath(__DIR__ . '/../../../public');
        if (!$publicDir) {
             error_log("Cannot find public directory from " . __DIR__);
             $this->sendJson(['error' => 'Server configuration error: Public directory not found'], 500);
        }

        $uploadDir = $publicDir . '/assets/images/uploads/';
        
        // Create directory if not exists
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) {
                error_log("Failed to create directory: " . $uploadDir);
                $this->sendJson(['error' => 'Failed to create upload directory'], 500);
            }
        }

        $targetPath = $uploadDir . $filename;
        
        if (move_uploaded_file($file['tmp_name'], $targetPath)) {
            // Return path relative to public/ for consistency with frontend
            $publicUrl = 'assets/images/uploads/' . $filename;
            $this->sendJson(['url' => $publicUrl]);
        } else {
            error_log("move_uploaded_file failed. Target: " . $targetPath);
            $this->sendJson(['error' => 'Failed to save file'], 500);
        }
    }

    private function sendJson($data, $status = 200)
    {
        ob_clean(); // Clear any previous output
        header('Content-Type: application/json');
        http_response_code($status);
        echo json_encode($data);
        exit;
    }
}
