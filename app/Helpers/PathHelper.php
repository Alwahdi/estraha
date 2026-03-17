<?php

namespace App\Helpers;

class PathHelper
{
    public static function b64url_enc(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    public static function b64url_dec(string $s): string|false
    {
        $s = strtr($s, '-_', '+/');
        $pad = strlen($s) % 4;
        if ($pad) $s .= str_repeat('=', 4 - $pad);
        return base64_decode($s, true);
    }

    public static function encrypt(string $path): string
    {
        $utf8 = $path;
        if (function_exists('mb_convert_encoding') && function_exists('mb_list_encodings')) {
            $candidates = ['UTF-8', 'Windows-1256', 'CP1256', 'ISO-8859-6', 'ISO-8859-1'];
            $available = array_map('strtolower', mb_list_encodings());
            $valid = [];
            foreach ($candidates as $enc) {
                if (in_array(strtolower($enc), $available, true)) {
                    $valid[] = $enc;
                }
            }
            if (!empty($valid)) {
                $from = implode(',', $valid);
                $converted = @mb_convert_encoding($path, 'UTF-8', $from);
                if ($converted !== false && $converted !== '') {
                    $utf8 = $converted;
                }
            }
        }
        return self::b64url_enc($utf8);
    }

    public static function decrypt(string $enc): string
    {
        if (empty($enc)) return '';
        
        $attempts = [
            $enc,
            rawurldecode($enc),
            urldecode($enc),
            rawurldecode(rawurldecode($enc)),
        ];
        
        foreach ($attempts as $attempt) {
            $bin = self::b64url_dec($attempt);
            if ($bin !== false && !empty($bin)) {
                $s = $bin;
                if (!mb_check_encoding($s, 'UTF-8')) {
                    $s = @mb_convert_encoding($s, 'UTF-8', 'Windows-1256,CP1256,ISO-8859-6,ISO-8859-1');
                }
                $s = preg_replace('/[\x00-\x1F\x7F]/u', '', $s) ?? $s;
                
                if (!empty($s)) {
                    return $s;
                }
            }
        }
        
        return '';
    }

    public static function normalize($path, $encode = true)
    {
        $path = str_replace('\\', '/', $path);
        $path = rtrim($path, '/');
        
        if ($encode) {
            $parts = explode('/', $path);
            foreach ($parts as &$part) {
                if (!preg_match('/^[A-Za-z]:$/', $part)) {
                    $part = rawurlencode($part);
                }
            }
            $path = implode('/', $parts);
        }
        
        return $path;
    }

    public static function getFullPath($relativePath)
    {
        if (empty($relativePath) || !is_string($relativePath)) {
            return '';
        }
        
        $relativePath = trim($relativePath);
        $relativePath = str_replace('\\', '/', $relativePath);
        
        if (preg_match('/^[A-Za-z]:/', $relativePath) || strpos($relativePath, '/') === 0) {
            $realPath = @realpath($relativePath);
            if ($realPath !== false && (is_dir($realPath) || is_file($realPath))) {
                return str_replace('\\', '/', $realPath);
            }
            if (is_dir($relativePath) || is_file($relativePath)) {
                return $relativePath;
            }
        }
        
        // Note: MEDIA_LIBRARIES logic should be moved or passed as dependency
        if (defined('MEDIA_LIBRARIES') && is_array(MEDIA_LIBRARIES)) {
            foreach (MEDIA_LIBRARIES as $library) {
                if (isset($library['path'])) {
                    $libraryPath = str_replace('\\', '/', $library['path']);
                    
                    if (strpos($relativePath, $libraryPath) === 0) {
                        $realPath = @realpath($relativePath);
                        if ($realPath !== false) return str_replace('\\', '/', $realPath);
                        if (is_dir($relativePath) || is_file($relativePath)) return $relativePath;
                    }
                    
                    $fullPath = rtrim($libraryPath, '/') . '/' . ltrim($relativePath, '/');
                    $realPath = @realpath($fullPath);
                    if ($realPath !== false) return str_replace('\\', '/', $realPath);
                    if (is_dir($fullPath) || is_file($fullPath)) return $fullPath;
                }
            }
        }
        
        $realPath = @realpath($relativePath);
        if ($realPath !== false) return str_replace('\\', '/', $realPath);
        
        return $relativePath;
    }
}
