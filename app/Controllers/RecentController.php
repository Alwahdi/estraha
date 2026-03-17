<?php

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\Media;
use App\Models\Path;
use App\Helpers\PathHelper;
use App\Helpers\MediaHelper;

class RecentController
{
    public function index(Request $request, Response $response)
    {
        $limit = 50;
        $items = Media::getRecent($limit);
        
        $processedItems = [];
        $imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];

        foreach ($items as $item) {
            // Filter out folders
            if ($item['file_ext'] === 'folder') continue;

            $ext = strtolower(pathinfo($item['filename'], PATHINFO_EXTENSION));
            
            // Skip images used as thumbnails (expanded list)
            // User requested: "Recent bar should show only new files, not new images"
            $excludedExts = array_merge($imageExtensions, ['svg', 'ico', 'tiff', 'tif']);
            if (in_array($ext, $excludedExts)) continue;

            $item['encrypted_path'] = PathHelper::encrypt($item['relative_path']);
            $item['info'] = MediaHelper::getInfo($item['filename']);
            
            // Find thumbnail
            $isFolder = ($item['file_ext'] === 'folder');
            $realPath = ($item['real_path'] ?? '') . $item['relative_path'];
            
            $item['thumb'] = MediaHelper::getThumbnail($realPath, $isFolder);
            $item['is_new'] = true; // They are in the "Recent" page after all
            
            $processedItems[] = $item;
        }

        return View::render('recent', [
            'siteName' => 'المضاف حديثاً',
            'items' => $processedItems
        ], 'main');
    }
}
