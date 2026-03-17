<?php

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Database;
use App\Helpers\PathHelper;
use App\Services\StatisticsService;

class ViewsController
{
    public function increment(Request $request, Response $response)
    {
        $body = $request->getBody();
        $encryptedPath = $body['path'] ?? null;
        $action = $body['action'] ?? 'view';
        
        // Detailed debug log
        $logMsg = date('Y-m-d H:i:s') . " [ViewsAPI] Action: $action, Path: " . ($encryptedPath ? substr($encryptedPath, 0, 20) . '...' : 'NULL') . "\n";
        file_put_contents('debug_stats_trace.log', $logMsg, FILE_APPEND);

        if (!$encryptedPath) {
            return json_encode(['success' => false, 'error' => 'Path required']);
        }

        // Decrypt Path
        $decrypted = PathHelper::decrypt($encryptedPath);
        $relativePath = $decrypted;
        
        // If it's an absolute path, we should try to extract the relative part if it matches a library
        // But StatisticsService will log it as is for now, which is better than nothing.
        
        $db = Database::getInstance()->getConnection();
        
        // 1. Log activity to statistics table (ALWAYS DO THIS)
        StatisticsService::log($action, [
            'file_path' => $relativePath
        ]);

        // 2. Try to update views count in media_items for UI display
        if ($action === 'view' && $relativePath) {
             // Canonical path (replace \ with / for consistency)
             $cleanRelative = str_replace('\\', '/', $relativePath);
             
             // Try several ways to match: relative_path exactly, or as part of a longer absolute path
             $stmt = $db->prepare("SELECT id FROM media_items 
                                   WHERE relative_path = ? 
                                   OR relative_path = ?
                                   OR '/' || LTRIM(relative_path, '/') = ?
                                   OR ? LIKE '%' || relative_path 
                                   OR ? LIKE '%' || relative_path
                                   LIMIT 1");
             $stmt->execute([$relativePath, $cleanRelative, $cleanRelative, $relativePath, $cleanRelative]);
             $item = $stmt->fetch();
             
             if ($item) {
                 $update = $db->prepare("UPDATE media_items SET views = views + 1 WHERE id = ?");
                 $update->execute([$item['id']]);
                 file_put_contents('debug_stats_trace.log', "[" . date('H:i:s') . "] Updated media_items ID: " . $item['id'] . " for path: $relativePath\n", FILE_APPEND);
             } else {
                 file_put_contents('debug_stats_trace.log', "[" . date('H:i:s') . "] No match in media_items for: $relativePath\n", FILE_APPEND);
             }
        }

        $response->json(['success' => true]);
        return;
    }
}
