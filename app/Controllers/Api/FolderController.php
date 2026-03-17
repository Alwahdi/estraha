<?php

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Services\MediaScanner;
use App\Helpers\PathHelper;
use App\Helpers\MediaHelper;

class FolderController
{
    private $scanner;

    public function __construct()
    {
        $this->scanner = new MediaScanner();
    }

    public function index(Request $request, Response $response)
    {
        // 1. Get Params
        $params = $request->getQueryParams();
        $path = $params['path'] ?? ''; // Encrypted path
        $offset = (int)($params['offset'] ?? 0);
        $limit = (int)($params['limit'] ?? 50);
        $sort = $params['sort'] ?? 'name'; // Not fully supported in Scanner yet, handled after scan
        
        // 2. Resolve Path
        $realPath = '';
        if (!empty($path)) {
             // If path is "root", handle it.
             if ($path === 'root') {
                 $realPath = 'root';
             } else {
                 $realPath = PathHelper::decrypt($path);
                 if (!$realPath) {
                     // Try as raw path if decrypt fails (fallback)?
                     // Security risk? path usually comes encrypted from frontend.
                     // But if 'dataset.currentPath' was empty or 'root', it's handled.
                     // If invalid, default to root or error?
                     echo json_encode(['ok' => false, 'error' => 'invalid_path']);
                     return;
                 }
                 // Ensure valid full path? PathHelper::getFullPath?
                 // MediaScanner expects full absolute path (or 'root')
                 $realPath = PathHelper::getFullPath($realPath); // Helper might behave specific way
                 // Actually Scanner expects absolute path.
             }
        } else {
            $realPath = 'root';
        }

        // 3. Scan
        // We fetch ALL items then slice for pagination
        $content = $this->scanner->scan($realPath);
        
        $folders = $content['folders'] ?? [];
        $files = $content['files'] ?? [];

        // 4. Merge & Sort (if needed)
        // Scanner returns separate arrays. Frontend expects combined request?
        // JS: appendItems separates them again. 
        // JS sends one request.
        // We should handle pagination across both arrays? 
        // JS `appendItems` takes `items` and filters by `kind`.
        // So we can return a mixed array.
        
        // Merge
        $all = [];
        foreach ($folders as $f) {
            $f['kind'] = 'folder';
            $all[] = $f;
        }
        foreach ($files as $f) {
            $f['kind'] = 'file';
            $all[] = $f;
        }

        // 5. Paginate
        $total = count($all);
        $sliced = array_slice($all, $offset, $limit);
        $hasMore = ($offset + $limit) < $total;

        // 6. Format for JSON
        $items = array_map(function($item) {
            $isFolder = ($item['kind'] === 'folder');
            
            // Link generation
            $encPath = PathHelper::encrypt($item['path']);
            $link = '';
            if ($isFolder) {
                $link = "?dir=" . $encPath;
            } else {
                $link = !empty($item['url']) ? $item['url'] : "player?file=" . $encPath;
            }

            return [
                'kind' => $item['kind'],
                'name' => $item['name'],
                'path' => $item['path'], // Raw path (debug?) or masked? Frontend uses dataset.name/path usually
                'enc_path' => $encPath,
                'link' => $link,
                'thumb' => $item['thumb'],
                'fallback_thumb' => null, // logic moved to thumb usually
                'date' => date('Y-m-d', $item['time']),
                'size_human' => $isFolder ? '' : self::formatSize($item['size'] ?? 0),
                'size_human' => $isFolder ? '' : self::formatSize($item['size'] ?? 0),
                'is_new' => $item['is_new'] ?? false,
                'is_updated' => $item['is_updated'] ?? false,
                'file_type' => $isFolder ? 'folder' : ($item['ext'] ?? 'file'),
                'target_blank' => !empty($item['url']),
                'dir' => 'auto'
            ];
        }, $sliced);

        echo json_encode([
            'ok' => true,
            'items' => $items,
            'has_more' => $hasMore,
            'total' => $total,
            'path' => $path // echoed back
        ]);
    }

    private static function formatSize($bytes)
    {
        if ($bytes <= 0) return '0 B';
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = floor(log($bytes, 1024));
        return round($bytes / pow(1024, $i), 2) . ' ' . $units[$i];
    }
}
