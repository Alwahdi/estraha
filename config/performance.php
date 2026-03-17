<?php
/**
 * ملف تحسينات الأداء
 * يتم تحميله تلقائياً في config.php
 */

// تعطيل بعض الميزات غير الضرورية لتحسين الأداء
if (function_exists('ini_set')) {
    // تعطيل عرض الأخطاء في الإنتاج
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    
    // تحسين استخدام الذاكرة
    ini_set('memory_limit', '256M');
    
    // تحسين معالجة الجلسات - فقط إذا لم تكن الجلسة نشطة
    if (function_exists('session_status') && session_status() === PHP_SESSION_NONE) {
        ini_set('session.gc_maxlifetime', 3600);
        ini_set('session.cache_limiter', 'nocache');
    }
    
    // تحسين معالجة الملفات
    ini_set('realpath_cache_size', '4096K');
    ini_set('realpath_cache_ttl', '600');
}

// تحسين استخدام الذاكرة
if (function_exists('gc_enable')) {
    gc_enable();
}

// تحسين معالجة الوقت
if (function_exists('date_default_timezone_set')) {
    date_default_timezone_set('Asia/Riyadh');
}

// دعم OPcache (إذا كان مفعلاً) لتسريع أول تحميل
if (function_exists('opcache_compile_file') && ini_get('opcache.enable')) {
    $base = dirname(__DIR__);
    $warmFiles = [
        $base . '/index.php',
        $base . '/player.php',
        $base . '/functions.php',
        __DIR__ . '/config.php',
    ];
    foreach ($warmFiles as $file) {
        if (is_file($file)) {
            @opcache_compile_file($file);
        }
    }
}
