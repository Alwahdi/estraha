<?php

namespace App\Services;

use App\Helpers\CacheHelper;
use DirectoryIterator;
use Exception;

class ThumbnailService
{
    const EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    const PREFERRED_NAMES = ['thumb', 'thumbnail', 'folder', 'cover', 'poster', 'image', 'img', 'photo'];

    public function find($folderPath)
    {
        if (!is_dir($folderPath)) return null;

        $key = 'thumb:' . md5($folderPath);
        // Long TTL for thumbnails
        return CacheHelper::remember($key, 86400, function() use ($folderPath) {
            foreach (self::PREFERRED_NAMES as $name) {
                foreach (self::EXTENSIONS as $ext) {
                    $test = $folderPath . '/' . $name . '.' . $ext;
                    if (is_file($test)) return $test;
                    
                    // Case insensitive check (Windows logic emulation if needed or just common variations)
                    $testUpper = $folderPath . '/' . ucfirst($name) . '.' . $ext;
                    if (is_file($testUpper)) return $testUpper;
                }
            }

            // Scan
            try {
                $iterator = new DirectoryIterator($folderPath);
                foreach ($iterator as $fileInfo) {
                    if ($fileInfo->isDot()) continue;
                    if ($fileInfo->isFile()) {
                        $ext = strtolower($fileInfo->getExtension());
                        if (in_array($ext, self::EXTENSIONS)) {
                            return str_replace('\\', '/', $fileInfo->getPathname());
                        }
                    }
                }
            } catch (Exception $e) {}

            return null; // Return default image logic usually happens in View
        });
    }
}
