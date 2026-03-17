<?php

namespace App\Helpers;

class UrlHelper
{
    public static function read(string $filePath): ?string
    {
        if (!file_exists($filePath) || !is_readable($filePath)) return null;
        
        $content = file_get_contents($filePath);
        if ($content === false) return null;
        
        if (preg_match('/URL\s*=\s*(.+)/i', $content, $matches)) {
            return trim($matches[1]);
        }
        
        $lines = explode("\n", $content);
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || strpos($line, '[') === 0 || strpos($line, 'URL=') === 0) continue;
            if (preg_match('/^https?:\/\//i', $line)) return $line;
        }
        
        return null;
    }

    public static function create(string $filePath, string $url, string $title = ''): bool
    {
        $dir = dirname($filePath);
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        
        $content = "[InternetShortcut]\nURL=" . $url . "\n";
        if (!empty($title)) {
            $content .= "IconFile=\nIconIndex=0\n";
        }
        
        return file_put_contents($filePath, $content) !== false;
    }

    public static function getThumbnail(string $urlFilePath): ?string
    {
        if (!file_exists($urlFilePath)) return null;
        
        $projectRoot = __DIR__ . '/../../'; // Adjust based on location
        $mappingFile = $projectRoot . 'public/assets/url-thumbnails/mapping.json';
        
        if (file_exists($mappingFile)) {
            $mappings = json_decode(file_get_contents($mappingFile), true);
            $normPath = realpath($urlFilePath) ?: str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $urlFilePath);
            
            if (isset($mappings[$normPath])) return $mappings[$normPath];
        }
        
        // Fallback checks (omitted for brevity, can be added if needed)
        return null;
    }
}
