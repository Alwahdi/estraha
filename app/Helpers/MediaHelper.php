<?php

namespace App\Helpers;

class MediaHelper
{
    /* ===============================
       Extensions
    ================================ */
    const IMAGE_EXTENSIONS  = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];
    const MEDIA_EXTENSIONS  = ['mp4', 'mkv', 'avi', 'mov', 'wmv', 'flv', 'webm', 'm4v', 'mpg', 'mpeg', '3gp', 'ts'];
    const AUDIO_EXTENSIONS  = ['mp3', 'wav', 'ogg', 'm4a', 'flac', 'aac', 'wma'];
    const PDF_EXTENSIONS    = ['pdf'];
    const ARCHIVE_EXTENSIONS = ['zip', 'rar', '7z', 'tar', 'gz'];
    const TEXT_EXTENSIONS   = ['txt', 'log', 'md', 'ini', 'json', 'srt', 'sub', 'ass'];
    const APK_EXTENSIONS    = ['apk'];

    /* ===============================
       Default Thumbnails (per type)
    ================================ */
    const DEFAULTS = [
        'folder'  => 'public/assets/images/folderdark.png',
        'video'   => 'public/assets/images/video.jpg',
        'audio'   => 'public/assets/images/audio.jpg',
        'pdf'     => 'public/assets/images/pdf.png',
        'apk'     => 'public/assets/images/apk.png',
        'exe'     => 'public/assets/images/exe.png',
        'url'     => 'public/assets/images/link.png',
        'archive' => 'public/assets/images/image_7.jpg',
        'text'    => 'public/assets/images/image_7.jpg',
        'file'    => 'public/assets/images/image_7.jpg',
    ];

    /* ===============================
       File Info / Badge
    ================================ */
    public static function getInfo($filename)
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (in_array($ext, self::MEDIA_EXTENSIONS)) {
            return ['icon' => 'fa-video', 'label' => 'فيديو', 'bg' => 'bg-red-500/80', 'color' => 'text-red-400'];
        }
        if (in_array($ext, self::AUDIO_EXTENSIONS)) {
            return ['icon' => 'fa-music', 'label' => 'صوت', 'bg' => 'bg-blue-500/80', 'color' => 'text-blue-400'];
        }
        if ($ext === 'pdf') {
            return ['icon' => 'fa-file-pdf', 'label' => 'PDF', 'bg' => 'bg-red-600/80', 'color' => 'text-red-400'];
        }
        if ($ext === 'apk') {
            return ['icon' => 'fa-mobile-alt', 'label' => 'APK', 'bg' => 'bg-green-600/80', 'color' => 'text-green-500'];
        }
        if ($ext === 'exe') {
            return ['icon' => 'fa-cog', 'label' => 'EXE', 'bg' => 'bg-blue-600/80', 'color' => 'text-yellow-500'];
        }
        if ($ext === 'folder' || empty($ext)) {
            return ['icon' => 'fa-folder', 'label' => 'مجلد', 'bg' => 'bg-yellow-500/80', 'color' => 'text-yellow-500'];
        }

        return ['icon' => 'fa-file', 'label' => 'ملف', 'bg' => 'bg-gray-600/80', 'color' => 'text-gray-400'];
    }

    /* ===============================
       MIME Type
    ================================ */
    public static function getMimeType($filename)
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        $mimes = [
            'mp4'  => 'video/mp4',
            'mkv'  => 'video/x-matroska',
            'avi'  => 'video/x-msvideo',
            'mov'  => 'video/quicktime',
            'wmv'  => 'video/x-ms-wmv',
            'flv'  => 'video/x-flv',
            'webm' => 'video/webm',
            'm4v'  => 'video/x-m4v',
            'mpg'  => 'video/mpeg',
            'mpeg' => 'video/mpeg',
            '3gp'  => 'video/3gpp',
            'ts'   => 'video/mp2t',

            'mp3'  => 'audio/mpeg',
            'wav'  => 'audio/wav',
            'ogg'  => 'audio/ogg',
            'm4a'  => 'audio/mp4',
            'flac' => 'audio/flac',
            'aac'  => 'audio/aac',
            'wma'  => 'audio/x-ms-wma',

            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'gif'  => 'image/gif',
            'webp' => 'image/webp',
            'pdf'  => 'application/pdf',
        ];

        return $mimes[$ext] ?? 'application/octet-stream';
    }

    /* ===============================
       Unified Entry Point
    ================================ */
    public static function getThumbnail($path, $isFolder = false)
    {
        if ($isFolder) {
            $service = new \App\Services\ThumbnailService();
            $thumb = $service->find($path);
            return self::resolveUrl($thumb ?: self::DEFAULTS['folder'], true);
        }
        // Pass parent directory to getFileThumbnail to check for folder thumb
        $parentDir = dirname($path);
        return self::getFileThumbnail($path, null, $parentDir);
    }

    /* ===============================
       File Thumbnail
       1) لو صورة → نفس الصورة
       2) لو يوجد صورة للمجلد الأب → صورة المجلد
       3) حسب الامتداد → صورة مخصصة
       4) صورة افتراضية
    ================================ */

    public static function getFileThumbnail($filePath, $ext = null, $parentDir = null)
    {
        if (!$ext) {
            $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        }

        // 1. لو كانت صورة ← حل الرابط لنفسها
        if (in_array(strtolower($ext), self::IMAGE_EXTENSIONS)) {
            return self::resolveUrl($filePath, true);
        }

        // 2. محاولة البحث عن صورة المجلد الأب (إذا لم تكن صورة أصلاً)
        if ($parentDir) {
            $service = new \App\Services\ThumbnailService();
            $folderThumb = $service->find($parentDir);
            if ($folderThumb) {
                return self::resolveUrl($folderThumb, true);
            }
        }

        // 3. حسب الثوابت أو الصورة الافتراضية
        return self::getDefault(self::mapExtToType($ext));
    }

    /**
     * Map file extension to default thumbnail type key.
     */
    private static function mapExtToType($ext)
    {
        $ext = strtolower($ext);
        if (in_array($ext, self::MEDIA_EXTENSIONS))   return 'video';
        if (in_array($ext, self::AUDIO_EXTENSIONS))   return 'audio';
        if (in_array($ext, self::PDF_EXTENSIONS))     return 'pdf';
        if (in_array($ext, self::APK_EXTENSIONS))     return 'apk';
        if ($ext === 'exe')                            return 'exe';
        if ($ext === 'url' || $ext === 'm3u8')         return 'url';
        if (in_array($ext, self::ARCHIVE_EXTENSIONS)) return 'archive';
        if (in_array($ext, self::TEXT_EXTENSIONS))    return 'text';
        return 'file';
    }

    /* ===============================
       Helpers
    ================================ */

    /**
     * Get default thumbnail for a type.
     * Uses DEFAULT_THUMBNAILS constant if defined, otherwise class defaults.
     */
    private static function getDefault($type)
    {
        if (defined('DEFAULT_THUMBNAILS') && isset(\DEFAULT_THUMBNAILS[$type])) {
            return \DEFAULT_THUMBNAILS[$type];
        }
        return self::resolveUrl(self::DEFAULTS[$type] ?? self::DEFAULTS['file'], false); // Defaults are small already
    }

    /**
     * Cache a thumbnail path and return the resolved URL.
     */
    private static function cacheAndReturn($dir, $path)
    {
        $resolved = self::resolveUrl($path, true);
        if (function_exists('setThumbnailCache')) {
            setThumbnailCache($dir, $resolved);
        }
        return $resolved;
    }

    /**
     * Convert a local file path to a URL.
     * Uses replaceRealpath() if available, otherwise wraps in encrypted proxy.
     */
    public static function resolveUrl($path, $isThumb = false)
    {
        if (empty($path)) return $path;
        
        // 1. Handle full URLs (already absolute)
        if (preg_match('~^https?://~', $path)) return $path;

        // Use a relative root instead of absolute ROOT_LINK
        $baseRel = '/estraha/public/';
        $cleanPath = str_replace('\\', '/', $path);

        // 2. Handle Windows absolute paths
        if (preg_match('/^[A-Za-z]:\//', $cleanPath)) {
            if (class_exists('\\App\\Helpers\\PathHelper')) {
                $url = "/estraha/public/stream?file=" . PathHelper::encrypt($path);
                if ($isThumb) $url .= "&thumb=1";
                return $url;
            }
        }

        // 3. Normalize: strip project root from start if present
        $projectBase = '/estraha/';
        if (stripos($cleanPath, $projectBase) === 0) {
            $cleanPath = substr($cleanPath, strlen($projectBase));
        }
        $cleanPath = ltrim($cleanPath, '/');

        // 4. Check if it's already resolved (starts with public/ or contains public/)
        if (stripos($cleanPath, 'public/') === 0) {
            // Already starts with public/, return relative to site root /estraha/
            $url = '/estraha/' . $cleanPath;
        } else {
            // Assume it's an asset or relative path needing public/
            $url = '/estraha/public/' . $cleanPath;
        }

        // 5. Add thumb parameter if needed
        if ($isThumb && !stripos($url, 'assets/') && strpos($url, 'thumb=1') === false) {
             $url .= (strpos($url, '?') === false ? '?' : '&') . 'thumb=1';
        }

        return $url;
    }
        /* ===============================
       Badge Helpers
    ================================ */
    public static function isNew($item)
    {
        $days = (int)SettingsHelper::get('new_content_days', 7);
        if ($days <= 0) return false;

        $createdAt = $item['created_at'] ?? null;
        if (!$createdAt) return false;

        // Check if created within last X days
        return (strtotime($createdAt) > (time() - ($days * 86400)));
    }

    public static function isUpdated($item)
    {
        $days = (int)SettingsHelper::get('new_content_days', 7);
        if ($days <= 0) return false;

        // "Updated" badge logic:
        // 1. Must have an updated_at date
        // 2. updated_at > created_at (otherwise it's just new, not updated)
        // 3. updated_at within window
        
        $updatedAt = $item['updated_at'] ?? null;
        $createdAt = $item['created_at'] ?? null;

        if (!$updatedAt) return false;

        // If updated same time as created, it's not "updated" in the sense of "changed later"
        // But for folders, the scanner might update `updated_at` on every scan if content changes.
        // Let's assume if updated_at is significantly greater than created_at (e.g. > 1 minute), it's an update.
        if ($createdAt && abs(strtotime($updatedAt) - strtotime($createdAt)) < 60) {
            return false; 
        }

        // Check if updated within last X days
        return (strtotime($updatedAt) > (time() - ($days * 86400)));
    }
}
