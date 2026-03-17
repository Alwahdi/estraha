<?php

namespace App\Helpers;

class CacheHelper
{
    public static function remember(string $key, int $ttl, callable $fn)
    {
        // Skip cache for player/download scripts check conceptually happens in Controller mainly
        
        // APCu
        if (function_exists('apcu_fetch') && ini_get('apc.enabled') && PHP_SAPI !== 'cli') {
            $data = apcu_fetch($key, $ok);
            if ($ok) return $data;
            
            $data = $fn();
            if ($ttl > 0) apcu_store($key, $data, $ttl);
            return $data;
        }

        // File Cache
        return self::fileCache($key, $ttl, $fn);
    }

    private static function fileCache(string $key, int $ttl, callable $fn)
    {
        $cacheDir = __DIR__ . '/../../storage/cache/data';
        if (!is_dir($cacheDir)) @mkdir($cacheDir, 0775, true);

        $cacheFile = $cacheDir . '/' . md5($key) . '.json';
        
        if (is_file($cacheFile)) {
            if ($ttl === 0 || (time() - @filemtime($cacheFile)) <= $ttl) {
                $raw = @file_get_contents($cacheFile);
                if ($raw) {
                    $data = @json_decode($raw, true);
                    if (is_array($data)) return $data;
                }
            }
        }

        $data = $fn();
        if ($ttl > 0) {
            @file_put_contents($cacheFile, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
        return $data;
    }

    public static function ttlByMtime(int $mtime): int
    {
        if ($mtime <= 0) return 60;
        $age = time() - $mtime;
        return ($age <= 300) ? 45 : 600;
    }
}
