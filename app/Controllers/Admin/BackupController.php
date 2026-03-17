<?php

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Core\Database;

class BackupController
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
     * Backup & Restore Page
     */
    public function index(Request $request, Response $response)
    {
        $backupDir = dirname(Database::getDbPath()) . '/backups';
        $backups = [];
        if (is_dir($backupDir)) {
            $files = glob($backupDir . '/*.db');
            foreach ($files as $f) {
                $backups[] = [
                    'name' => basename($f),
                    'size' => filesize($f),
                    'date' => date('Y-m-d H:i:s', filemtime($f)),
                    'path' => $f,
                ];
            }
            usort($backups, fn($a, $b) => $b['date'] <=> $a['date']);
        }

        $dbSize = file_exists(Database::getDbPath()) ? filesize(Database::getDbPath()) : 0;

        return View::render('admin/backup', [
            'backups' => $backups,
            'dbSize' => $dbSize,
            'saved' => isset($_GET['saved']),
            'error' => $_GET['error'] ?? null,
        ]);
    }

    /**
     * Create Backup
     */
    public function create(Request $request, Response $response)
    {
        $dbPath = Database::getDbPath();
        $backupDir = dirname($dbPath) . '/backups';

        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }

        $backupName = 'backup_' . date('Y-m-d_H-i-s') . '.db';
        $backupPath = $backupDir . '/' . $backupName;

        if (copy($dbPath, $backupPath)) {
            $this->logAction('backup_create', "Created backup: $backupName");
            $response->redirect('/estraha/public/admin/backup?saved=1');
        } else {
            $response->redirect('/estraha/public/admin/backup?error=' . urlencode('فشل في إنشاء النسخة الاحتياطية'));
        }
    }

    /**
     * Restore from Backup
     */
    public function restore(Request $request, Response $response)
    {
        $file = $_GET['file'] ?? '';
        if (empty($file) || preg_match('/[\/\\\\]/', $file)) {
            $response->redirect('/estraha/public/admin/backup?error=' . urlencode('ملف غير صالح'));
            return;
        }

        $backupDir = dirname(Database::getDbPath()) . '/backups';
        $backupPath = $backupDir . '/' . $file;

        if (!file_exists($backupPath)) {
            $response->redirect('/estraha/public/admin/backup?error=' . urlencode('الملف غير موجود'));
            return;
        }

        $dbPath = Database::getDbPath();

        // Create a safety backup before restoring
        $safetyName = 'pre_restore_' . date('Y-m-d_H-i-s') . '.db';
        copy($dbPath, $backupDir . '/' . $safetyName);

        // CRITICAL for Windows: Close current connection and force garbage collection
        // to release the file handle
        $this->db = null;
        Database::reset();
        gc_collect_cycles();
        
        // Try to copy the backup file to the database path
        if (@copy($backupPath, $dbPath)) {
            // Re-initialize connection to log the success
            $this->logAction('backup_restore', "Restored from: $file");
            $response->redirect('/estraha/public/admin/backup?saved=1');
        } else {
            $error = error_get_last();
            $msg = $error ? $error['message'] : 'فشل في الاستعادة';
            $response->redirect('/estraha/public/admin/backup?error=' . urlencode($msg));
        }
    }

    /**
     * Reset App Data (Truncate Tables)
     */
    public function truncate(Request $request, Response $response)
    {
        $dbPath = Database::getDbPath();
        $backupDir = dirname($dbPath) . '/backups';
        if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

        // Safety backup first
        $safetyName = 'pre_reset_' . date('Y-m-d_H-i-s') . '.db';
        copy($dbPath, $backupDir . '/' . $safetyName);

        try {
            // Tables to clear entirely
            $tablesToClear = [
                'paths', 'media_items', 'logs', 'statistics', 
                'messages', 'ticker_items', 'carousel_items',
                'banners', 'active_sessions', 'blocked_devices', 'registration_requests',
                'locked_paths', 'protected_paths'
            ];

            $this->db->beginTransaction();
            
            foreach ($tablesToClear as $table) {
                $this->db->exec("DELETE FROM $table");
                $this->db->exec("DELETE FROM sqlite_sequence WHERE name = '$table'");
            }

            // Cleanup client users but keep admins
            $this->db->exec("DELETE FROM client_users");

            $this->db->commit();
            $this->logAction('db_reset', "Database cleared (App data truncated)");
            
            $response->redirect('/estraha/public/admin/backup?saved=1');
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $response->redirect('/estraha/public/admin/backup?error=' . urlencode('خطأ: ' . $e->getMessage()));
        }
    }

    /**
     * Delete Backup
     */
    public function delete(Request $request, Response $response)
    {
        $file = $_GET['file'] ?? '';
        if (empty($file) || preg_match('/[\/\\\\]/', $file)) {
            $response->redirect('/estraha/public/admin/backup');
            return;
        }

        $backupDir = dirname(Database::getDbPath()) . '/backups';
        $path = $backupDir . '/' . $file;

        if (file_exists($path)) {
            unlink($path);
            $this->logAction('backup_delete', "Deleted backup: $file");
        }
        $response->redirect('/estraha/public/admin/backup?saved=1');
    }

    /**
     * Download Backup
     */
    public function download(Request $request, Response $response)
    {
        $file = $_GET['file'] ?? '';
        if (empty($file) || preg_match('/[\/\\\\]/', $file)) {
            $response->redirect('/estraha/public/admin/backup');
            return;
        }

        $backupDir = dirname(Database::getDbPath()) . '/backups';
        $path = $backupDir . '/' . $file;

        if (!file_exists($path)) {
            $response->redirect('/estraha/public/admin/backup?error=' . urlencode('الملف غير موجود'));
            return;
        }

        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    /**
     * Export Settings as JSON
     */
    public function exportSettings(Request $request, Response $response)
    {
        $settings = $this->db->query("SELECT key, value FROM settings ORDER BY key")->fetchAll();
        $export = ['exported_at' => date('Y-m-d H:i:s'), 'settings' => $settings];

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="settings_export_' . date('Y-m-d') . '.json"');
        echo json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Import Settings from JSON
     */
    public function importSettings(Request $request, Response $response)
    {
        if (empty($_FILES['settings_file']['tmp_name'])) {
            $response->redirect('/estraha/public/admin/backup?error=' . urlencode('لم يتم اختيار ملف'));
            return;
        }

        $json = file_get_contents($_FILES['settings_file']['tmp_name']);
        $data = json_decode($json, true);

        if (!$data || !isset($data['settings'])) {
            $response->redirect('/estraha/public/admin/backup?error=' . urlencode('ملف غير صالح'));
            return;
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES (?, ?)");
            foreach ($data['settings'] as $s) {
                $stmt->execute([$s['key'], $s['value']]);
            }
            $this->db->commit();
            $this->logAction('settings_import', 'Imported ' . count($data['settings']) . ' settings');
            $response->redirect('/estraha/public/admin/backup?saved=1');
        } catch (\Throwable $e) {
            $this->db->rollBack();
            $response->redirect('/estraha/public/admin/backup?error=' . urlencode('خطأ: ' . $e->getMessage()));
        }
    }

    private function logAction($action, $details)
    {
        try {
            $db = Database::getInstance()->getConnection();
            $db->prepare("INSERT INTO logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)")
                ->execute([$_SESSION['admin_id'] ?? 0, $action, $details, $_SERVER['REMOTE_ADDR'] ?? '']);
        } catch (\Throwable $e) {
            // Logging may fail after DB reset
        }
    }
}
