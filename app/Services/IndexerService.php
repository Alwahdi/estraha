<?php

namespace App\Services;

use App\Models\Path;
use App\Models\Media;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class IndexerService
{
    public function indexAll()
    {
        $result = Path::getAllActive();
        if ($result) {
            while ($pathData = $result->fetch_assoc()) {
                $this->indexPath($pathData);
            }
        }
    }

    public function indexPath($pathData)
    {
        $realPath = $pathData['real_path'];
        if (!is_dir($realPath)) return;
        
        // Normalize path for consistent storage
        $realPath = str_replace('\\', '/', $realPath);

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($realPath, RecursiveDirectoryIterator::SKIP_DOTS)
            );
    
            foreach ($iterator as $fileInfo) {
                if ($fileInfo->isFile()) {
                    $this->processFile($fileInfo, $pathData, $realPath);
                }
            }
        } catch (\Exception $e) {
            // Log error or skip invalid paths
        }
    }

    private function processFile(SplFileInfo $fileInfo, $pathData, $rootPath)
    {
        $filename = $fileInfo->getFilename();
        if (str_starts_with($filename, '.')) return;
        
        $ext = strtolower($fileInfo->getExtension());
        $allowedVideo = ['mp4', 'mkv', 'avi', 'mov', 'webm'];
        $allowedAudio = ['mp3', 'wav', 'm4a'];
        
        $type = 'other';
        if (in_array($ext, $allowedVideo)) $type = 'video';
        elseif (in_array($ext, $allowedAudio)) $type = 'audio';
        else return; 

        $fullPath = $fileInfo->getPathname();
        $fullPath = str_replace('\\', '/', $fullPath);
        
        // Calculate relative path correctly
        // root: D:/Movies/Action
        // file: D:/Movies/Action/2023/movie.mp4
        // relative: /2023/movie.mp4
        
        $relativePath = str_replace($rootPath, '', $fullPath);
        // Ensure leading slash
        if (!str_starts_with($relativePath, '/')) {
            $relativePath = '/' . $relativePath;
        }

        if (!Media::exists($pathData['id'], $relativePath)) {
            Media::create([
                'path_id' => $pathData['id'],
                'filename' => $filename,
                'relative_path' => $relativePath,
                'type' => $type,
                'size' => $fileInfo->getSize(),
                'thumbnail' => null, 
            ]);
        }
    }
}
