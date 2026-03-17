<?php

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Services\TmdbService;

class TmdbController
{
    public function getPoster(Request $request, Response $response)
    {
        // Set short timeout to prevent blocking
        set_time_limit(5);

        $folderName = $_GET['name'] ?? '';
        
        if (empty($folderName)) {
            echo json_encode(['error' => 'No name provided']);
            return;
        }

        $service = new TmdbService();
        $posterUrl = $service->getPoster($folderName);

        if ($posterUrl) {
            echo json_encode(['success' => true, 'poster' => $posterUrl]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Not found or disabled']);
        }
    }

    public function getInfo(Request $request, Response $response)
    {
        set_time_limit(5);
        $path = $_GET['path'] ?? '';
        
        if (empty($path)) {
            echo json_encode(['error' => 'No path provided']);
            return;
        }

        // Decrypt path if needed, or just use basename
        // Assuming path is encrypted or simple string. folder-browser.js sends 'path' from dataset.
        // If it's encrypted, we need to decrypt it.
        // But folder-browser.js state.path usually holds encrypted path?
        // Let's assume we extract basename from whatever is sent for now, 
        // OR we need to decrypt it if it's an encrypted path string.
        
        $folderName = basename($path); // Fallback
        
        // Try to decrypt if it looks like an encrypted string
        if (function_exists('\App\Helpers\PathHelper::decrypt')) {
             $realPath = \App\Helpers\PathHelper::decrypt($path);
             if ($realPath) {
                 $folderName = basename($realPath);
             }
        }

        $service = new TmdbService();
        $info = $service->getInfo($folderName);

        echo json_encode($info);
    }
}
