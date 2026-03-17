<?php
// تحميل تحسينات الأداء أولاً
if (file_exists(__DIR__ . '/performance.php')) {
    require_once __DIR__ . '/performance.php';
}

if (!defined('SKIP_LICENSE_CHECK') || SKIP_LICENSE_CHECK !== true) {
// حمّل كلاس الترخيص (ملفك داخل /estraha/config/ والـ License في /estraha/public/assets/e/)
require_once __DIR__ . '/../license/License.php';

// ابنِ رابط التفعيل المطلق ثم افحص الترخيص
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base   = basename(dirname(__DIR__)); // اسم مجلد المشروع: estraha
$activateUrl = $scheme . '://' . $host . '/' . $base . '/license/activate.php';

if (!LicenseManager::isLicensed()) {
    header('Location: ' . $activateUrl);
    exit;
}
}
// دالة مساعدة لبناء المسار بطريقة محمولة
if (!function_exists('path_join')) {
    function path_join(...$parts) {
        $parts = array_map(function($p){ return trim($p, "/\\"); }, $parts);
        return implode(DIRECTORY_SEPARATOR, $parts);
    }
}

// ملفات الإعدادات
define('SETTINGS_FILE', __DIR__ . '/settings.json');
define('PATHS_FILE',    __DIR__ . '/paths.json');
define('FOLDERS_FILE',  __DIR__ . '/folders.json');

// دالة تحميل JSON آمنة
if (!function_exists('load_json_file')) {
    function load_json_file($file, $default = []) {
        if (!is_readable($file)) return $default;
        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') return $default;
        $data = json_decode($raw, true);
        return is_array($data) ? $data : $default;
    }
}

// الامتدادات
define('AUDIO_EXT', ['mp3','wav','flac','aac','ogg','wma']);
define('VIDEO_EXT', ['mp4','avi','mkv','mov','flv','wmv','webm','ts']);
define('DOC_EXT', ['pdf', 'doc', 'docx', 'txt']);
define('APP_EXT', ['apk', 'exe']); // ملفات التطبيقات
define('URL_EXT', ['url']); // ملفات الروابط
define('MEDIA_EXT', array_merge(AUDIO_EXT, VIDEO_EXT, DOC_EXT, APP_EXT, URL_EXT));
define('ALLOWED_EXTENSIONS', MEDIA_EXT);
define('THUMBNAIL_EXTENSIONS', ['jpg','jpeg','png','webp','gif','bmp']);

// تحميل البيانات من JSON مع قيم افتراضية
$paths    = load_json_file(PATHS_FILE,   []);
$folders  = load_json_file(FOLDERS_FILE, []);
$settings = load_json_file(SETTINGS_FILE, []);

// قيَم افتراضية تمنع التحذيرات (site_name, live_url, ...)
// عدِّل الافتراضيات حسب احتياجك
$defaults = [
    'site_name' => 'اسم الموقع',
    'live_url'  => '#',
];
$settings = array_merge($defaults, $settings);

// تثبيت ثوابت من المصفوفات (مدعوم منذ PHP 7)
define('MEDIA_LIBRARIES', $paths);
define('FOLDERS',         $folders);
define('SETTINGS',        $settings);

// بروتوكول آمن
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';

// روابط الجذر والوسائط
$baseName  = basename(dirname(__DIR__)); // اسم مجلد المشروع مثل estraha
$host      = $_SERVER['HTTP_HOST'] ?? 'localhost';

define('MEDIA_LINK', $scheme . '://' . $host . '/' . $baseName . '/manager/shortcuts/');
define('ROOT_LINK',  $scheme . '://' . $host . '/' . $baseName . '/');

// صور افتراضية
define('DEFAULT_THUMBNAILS', [
    'video'  => ROOT_LINK . 'public/assets/images/image_7.jpg',
    'audio'  => ROOT_LINK . 'public/assets/images/image_4.jpg',
    'folder' => ROOT_LINK . 'public/assets/images/folderdark.png',
    'live'   => ROOT_LINK . 'public/assets/images/live.png',
    'pdf'    => ROOT_LINK . 'public/assets/images/pdf.png',
    'apk'    => ROOT_LINK . 'public/assets/images/apk.png',
    'exe'    => ROOT_LINK . 'public/assets/images/exe.png',
    'url'    => ROOT_LINK . 'public/assets/images/link.png',
]);


// استخدم القيمة من $settings مباشرة لتجنب أي تحذير
$liveUrl = $settings['live_url'] ?: '#';

$links = [
    [
        'name'        => 'البث المباشر',
        'url'         => $liveUrl,
        'description' => 'مشاهده البث المباشر',
        'image_url'   => DEFAULT_THUMBNAILS['live'],
    ],
];
define('LINKS', $links);

// FFMPEG Path
define('FFMPEG_PATH', __DIR__ . '/../ffmpeg/ffmpeg.exe');

