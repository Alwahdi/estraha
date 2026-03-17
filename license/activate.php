<?php
require_once __DIR__ . '/License.php';

// روابط أساسية
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base   = basename(dirname(__DIR__)); // اسم مجلد المشروع (مثلاً estraha)
$home   = $scheme . '://' . $host . '/' . $base . '/';

// لو الموقع مُرخّص أصلًا، رجّع المستخدم للصفحة الرئيسية
if (LicenseManager::isLicensed()) {
    header('Location: ' . $home);
    exit;
}

// حضّر المتغيّرات قبل الـ HTML
$reqCode = LicenseManager::getRequestCode();
$msg = null;
$ok  = false;

// معالجة نموذج التفعيل
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = trim($_POST['license_key'] ?? '');
    if ($token === '') {
        $msg = 'من فضلك أدخل مفتاح التفعيل.';
    } else {
        [$ok, $msg] = LicenseManager::activate($token);
        if ($ok) {
            // بعد نجاح التفعيل، حوّل مباشرةً للواجهة
            header('Location: ' . $home);
            exit;
        }
    }
}

// منع الأرشفة
header('X-Robots-Tag: noindex, nofollow', true);
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<title>تفعيل <?=htmlspecialchars(PRODUCT_NAME)?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Tajawal,Arial,sans-serif;background:#0b1220;color:#e5e7eb;}
.card{max-width:720px;margin:40px auto;padding:24px;background:#121a2b;border:1px solid #1f2a44;border-radius:14px}
h1{margin:0 0 12px;font-size:22px}
.code{font-family:ui-monospace,Consolas,monospace;background:#081022;padding:10px 12px;border:1px dashed #334155;border-radius:8px;display:inline-block}
label{display:block;margin:12px 0 6px}
input[type=text]{width:100%;padding:12px;border-radius:10px;border:1px solid #2b3a5b;background:#0b1327;color:#dbeafe}
button{padding:12px 16px;border:0;border-radius:10px;background:#2563eb;color:#fff;cursor:pointer}
.alert{margin:12px 0;padding:10px;border-radius:8px}
.ok{background:#063; border:1px solid #0a5}
.err{background:#3a0d12;border:1px solid #a11}
.small{opacity:.8;font-size:.95em}
</style>
</head>
<body>
<div class="card">
  <h1>تفعيل <?=htmlspecialchars(PRODUCT_NAME)?></h1>
  <p class="small">هذا الموقع يحتاج تفعيلًا. انسخ كود الطلب وأرسله لجهة الإصدار لتلقي مفتاح التفعيل.</p>

  <p>كود الطلب الخاص بهذا السيرفر:</p>
  <div class="code"><?=htmlspecialchars($reqCode, ENT_QUOTES, 'UTF-8')?></div>

  <form method="post" autocomplete="off">
    <label for="key">الصق مفتاح التفعيل هنا:</label>
    <input id="key" name="license_key" type="text" placeholder="LKV1.xxxxx.yyyyy" required>
    <div style="margin-top:12px">
      <button type="submit">تفعيل</button>
    </div>
  </form>

  <?php if($msg!==null): ?>
    <div class="alert <?=$ok?'ok':'err'?>"><?=htmlspecialchars($msg)?></div>
    <?php if($ok): ?>
      <p>يمكنك الآن الدخول إلى الموقع.</p>
    <?php endif; ?>
  <?php endif; ?>

  <p class="small">مربوط بـ: <?=BIND_TO_DOMAIN ? htmlspecialchars($_SERVER['HTTP_HOST'] ?? php_uname('n')) : 'بدون ربط دومين'?></p>
</div>
</body>
</html>
