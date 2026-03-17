<?php

namespace App\Controllers\Admin;

use App\Core\View;
use App\Core\Request;
use App\Core\Response;
use App\Services\SecurityService;
use App\Helpers\SettingsHelper;
use App\Core\Database;

class FileControlController
{
    public function index(Request $request, Response $response)
    {
        SecurityService::checkAdmin();
        
        $settings = SettingsHelper::getAll();
        
        // Default values if not set
        $playable = $settings['playable_extensions'] ?? 'mp4,mkv,avi,mov,wmv,flv,webm,mp3,m4a,wav,ogg';
        $downloadable = $settings['downloadable_extensions'] ?? 'apk,exe,pdf,doc,docx,zip,rar,iso,txt';
        
        if ($request->isPost()) {
            $data = $request->getBody();
            $playable = trim($data['playable_extensions'] ?? '');
            $downloadable = trim($data['downloadable_extensions'] ?? '');
            
            // Basic validation: ensure commas are used, remove spaces
            $playable = implode(',', array_map('trim', explode(',', $playable)));
            $downloadable = implode(',', array_map('trim', explode(',', $downloadable)));
            
            $db = Database::getInstance()->getConnection();
            
            // Upsert Playable
            $stmt = $db->prepare("INSERT INTO settings (key, value) VALUES ('playable_extensions', ?) 
                                  ON CONFLICT(key) DO UPDATE SET value = excluded.value");
            $stmt->execute([$playable]);
            
            // Upsert Downloadable
            $stmt = $db->prepare("INSERT INTO settings (key, value) VALUES ('downloadable_extensions', ?) 
                                  ON CONFLICT(key) DO UPDATE SET value = excluded.value");
            $stmt->execute([$downloadable]);
            
            // Clear settings cache if implemented or just reload
            // (SettingsHelper usually fetches fresh or we rely on page reload)
            
            $response->redirect('/estraha/public/admin/file-control?success=1');
            return;
        }

        return View::render('admin/file_control', [
            'pageTitle' => 'التحكم بالملفات',
            'activePage' => 'file_control',
            'playable' => $playable,
            'downloadable' => $downloadable,
            'success' => isset($_GET['success'])
        ]);
    }
}
