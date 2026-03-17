<?php
// فحص ترخيص عام (يمكن تضمينه في أي صفحة)
if (defined('LICENSE_CHECKED')) {
    return;
}
define('LICENSE_CHECKED', true);

// تخطّي الفحص في سطر الأوامر
if (PHP_SAPI === 'cli') {
    return;
}

// تخطّي الفحص عند الطلب
if (defined('SKIP_LICENSE_CHECK') && SKIP_LICENSE_CHECK === true) {
    return;
}

// السماح لصفحات الترخيص نفسها
$uri = $_SERVER['REQUEST_URI'] ?? '';
$script = $_SERVER['PHP_SELF'] ?? '';
if (strpos($uri, '/license/') !== false || strpos($script, '/license/') !== false) {
    return;
}

require_once __DIR__ . '/License.php';

// بناء رابط التفعيل المطلق
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base   = basename(dirname(__DIR__)); // اسم مجلد المشروع
$activateUrl = $scheme . '://' . $host . '/' . $base . '/license/activate.php';

if (!LicenseManager::isLicensed()) {
    if (!headers_sent()) {
        header('Location: ' . $activateUrl);
    } else {
        echo '<script>location.href=' . json_encode($activateUrl) . ';</script>';
    }
    exit;
}
