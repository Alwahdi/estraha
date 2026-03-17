<?php

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Models\Media;
use App\Models\Path;
use App\Helpers\PathHelper;

class MediaController
{
    public function index(Request $request, Response $response)
    {
        $params = $request->getQueryParams();
        $pathId = $params['path_id'] ?? null;
        $page = $params['page'] ?? 1;
        $limit = $params['limit'] ?? 24;
        
        if (!$pathId) {
            // Merged view for all active paths
            $items = Media::getMergedMedia($page, $limit);
            $total = Media::countMergedMedia();
            $rootPath = ''; // No single root for merged
            $folderThumb = null;
        } else {
            // Fetch items from DB for specific path
            $items = Media::getByPathId($pathId, $page, $limit);
            $total = Media::countByPathId($pathId);
            
            // Fetch path info for thumbnail detection
            $pathData = Path::getById($pathId);
            $rootPath = $pathData ? $pathData['real_path'] : '';
            $folderThumb = $rootPath ? \App\Helpers\MediaHelper::getThumbnail($rootPath, true) : null;
        }
        
        $imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];
        $filteredItems = [];

        foreach ($items as $item) {
            $ext = strtolower(pathinfo($item['filename'], PATHINFO_EXTENSION));
            
            // User Request: Skip image files in listing
            if (in_array($ext, $imageExtensions)) continue;

            $item['encrypted_path'] = \App\Helpers\PathHelper::encrypt($item['relative_path']);
            $item['formatted_size'] = self::formatSize($item['file_size'] ?? 0);
            
            // Add thumbnail (MediaHelper now handles inheritance/fallback automatically)
            $isFolder = ($item['file_ext'] === 'folder');
            $pId = $item['path_id'];
            $pData = Path::getById($pId);
            $itemThumb = null;
            
            if ($pData) {
                $fullPath = rtrim($pData['real_path'], '/\\') . $item['relative_path'];
                $itemThumb = \App\Helpers\MediaHelper::getThumbnail($fullPath, $isFolder);
            }
            
            $item['thumbnail'] = $itemThumb;
            $filteredItems[] = $item;
        }

        $response->json([
            'items' => $filteredItems,
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
        ]);
    }

    public function getPaths(Request $request, Response $response)
    {
        $paths = \App\Models\Path::getAllActive();
        foreach ($paths as &$path) {
            $path['thumbnail'] = \App\Helpers\MediaHelper::getThumbnail($path['real_path'], true);
        }
        $response->json($paths);
    }

    private static function formatSize($bytes)
    {
        if ($bytes <= 0) return '0 B';
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = floor(log(max($bytes, 1), 1024));
        return round($bytes / pow(1024, $i), 2) . ' ' . $units[$i];
    }
}
