<?php
require_once  '../manager/bootstrap.php';
require_login('admin_state', '/estraha/manager/auth/login.php');
$active = 'license'; // أو 'paths' / 'add' / 'edit' / 'editpath' / 'search' / 'update' / 'license'

// (اختياري) عنوان العلامة التجارية في الشريط:
$brandTitle = 'نظام الإدارة';

// استدعِ الشريط:
require_once  '../manager/navbar.php';

//check_session('status_manager','','../manager/auth/login.php');
require_once __DIR__ . '/License.php';

// ========= إعداد روابط أساسية (رابط الجذر ورابط التفعيل) =========
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base   = basename(dirname(__DIR__)); // اسم مجلد مشروعك (مثلاً estraha)
$HOME   = $scheme . '://' . $host . '/' . $base . '/';
$ACTIV  = $scheme . '://' . $host . '/' . $base . '/license/activate.php';

// ========= معالجة تجديد/استبدال المفتاح =========
$msg = null; $ok = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_key'])) {
    $new = trim($_POST['new_key']);
    if ($new === '') {
        $msg = 'من فضلك أدخل مفتاح التفعيل.';
    } else {
        [$ok, $msg] = LicenseManager::activate($new);
        if ($ok) {
            // إعادة تحميل الصفحة بعد نجاح التفعيل لإظهار الحالة الجديدة
            header("Location: ".$_SERVER['REQUEST_URI']);
            exit;
        }
    }
}

// ========= قراءة الحالة الحالية =========
$now      = time();
$tokenStr = file_exists(LICENSE_FILE) ? trim(@file_get_contents(LICENSE_FILE)) : '';
$payload  = null;
$isValid  = $tokenStr ? LicenseManager::verifyToken($tokenStr, $payload) : false;

// معلومات من الحمولة إن وُجدت
$typeLabel = 'غير محدد';
$expiresAt = null;
$daysLeft  = null;
$domBind   = 'غير مقيّد';
$issuedAt  = null;

if (is_array($payload)) {
    $typeLabel = (strtoupper($payload['t']) === 'L') ? 'مدى الحياة' : 'سنوي';
    if (strtoupper($payload['t']) === 'A') {
        $expiresAt = (int)($payload['e'] ?? 0);
        if ($expiresAt > 0) {
            $daysLeft = (int)ceil(($expiresAt - $now) / 86400);
        }
    }
    if (isset($payload['d'])) $domBind = $payload['d'];
    if (isset($payload['i'])) $issuedAt = (int)$payload['i'];
}

// كود الطلب الحالي (للنسخ أو لإعادة الإصدار)
$reqNow = LicenseManager::getRequestCode();

// شارة الحالة
function status_badge($isValid, $typeLabel, $expiresAt, $daysLeft) {
    if (!$isValid) {
        return ['غير مرخّص', '#b91c1c']; // أحمر
    }
    // مرخّص
    if ($typeLabel === 'مدى الحياة') {
        return ['مرخّص — مدى الحياة', '#065f46']; // أخضر غامق
    }
    // سنوي
    if ($expiresAt !== null) {
        if ($daysLeft !== null && $daysLeft < 0) {
            return ['انتهى الترخيص', '#b91c1c'];
        }
        return ['مرخّص — سنوي', '#065f46'];
    }
    return ['مرخّص', '#065f46'];
}

list($statusText, $statusColor) = status_badge($isValid, $typeLabel, $expiresAt, $daysLeft);

?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<title>حالة الترخيص — <?=htmlspecialchars(PRODUCT_NAME)?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="/estraha/assets/fonts/google/tajawal/font.css" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" referrerpolicy="no-referrer" />
  <style>
    body { font-family: 'Tajawal', sans-serif; background-color:#0f172a; }
    .card { backdrop-filter: blur(6px); }
    .btn-tile { transition: transform .2s ease, box-shadow .2s ease; }
    .btn-tile:hover { transform: translateY(-3px); box-shadow: 0 12px 24px rgba(0,0,0,.25); }
  </style>
<style>
:root{color-scheme:dark light}
body{background:#0f172a;color:#e5e7eb;margin:0}
.wrap{max-width:900px;margin:32px auto;padding:0 16px}
.card{background:#121a2b;border:1px solid #1f2a44;border-radius:14px;padding:20px;margin-bottom:16px}
h1{margin:0 0 12px;font-size:22px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.row{display:flex;align-items:center;justify-content:space-between;border:1px dashed #2b3a5b;border-radius:10px;padding:10px 12px}
.k{opacity:.8}
.v{font-weight:600}
.badge{display:inline-block;padding:6px 10px;border-radius:999px;font-size:14px;color:#fff}
.code{font-family:ui-monospace,Consolas,monospace;background:#081022;padding:10px 12px;border:1px dashed #334155;border-radius:8px;display:flex;align-items:center;gap:10px}
.copybtn{padding:8px 10px;border-radius:8px;border:1px solid #2b3a5b;background:#0b1327;color:#dbeafe;cursor:pointer}
input[type=text]{width:100%;padding:12px;border-radius:10px;border:1px solid #2b3a5b;background:#0b1327;color:#dbeafe}
button{padding:12px 16px;border:0;border-radius:10px;background:#2563eb;color:#fff;cursor:pointer}
.alert{margin:12px 0;padding:10px;border-radius:8px}
.ok{background:#063; border:1px solid #0a5}
.err{background:#3a0d12;border:1px solid #a11}
.small{opacity:.8;font-size:.95em}
hr{border:none;border-top:1px solid #1f2a44;margin:16px 0}
@media (max-width:720px){.grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="wrap">

  <div class="card">
    <h1>حالة الترخيص — <?=htmlspecialchars(PRODUCT_NAME)?></h1>
    <div class="row" style="background:#0d162a">
      <div class="k">الحالة</div>
      <div class="v"><span class="badge" style="background:<?=$statusColor?>"><?=$statusText?></span></div>
    </div>

    <div class="grid">
      <div class="row"><div class="k">نوع الترخيص</div><div class="v"><?=$typeLabel?></div></div>

      <?php if ($typeLabel === 'سنوي'): ?>
        <div class="row"><div class="k">تاريخ الانتهاء</div>
          <div class="v"><?=$expiresAt? date('Y-m-d', $expiresAt): '—'?></div></div>
        <div class="row"><div class="k">الأيام المتبقية</div>
          <div class="v">
            <?php
              if ($expiresAt) {
                $d = (int)ceil(($expiresAt - $now)/86400);
                echo ($d >= 0) ? $d . ' يوم' : 'انتهى منذ ' . abs($d) . ' يوم';
              } else {
                echo '—';
              }
            ?>
          </div></div>
      <?php else: ?>
        <div class="row"><div class="k">تاريخ الانتهاء</div><div class="v">غير منتهٍ</div></div>
        <div class="row"><div class="k">الأيام المتبقية</div><div class="v">∞</div></div>
      <?php endif; ?>

      <div class="row"><div class="k">مربوط بالدومين</div><div class="v"><?=htmlspecialchars($domBind)?></div></div>
      <div class="row"><div class="k">تاريخ الإصدار</div><div class="v"><?=$issuedAt? date('Y-m-d', $issuedAt): '—'?></div></div>
    </div>

    <hr>

    <div class="row">
      <div class="k">كود الطلب الحالي (Server ID)</div>
      <div class="v" style="flex:1;margin-inline-start:12px">
        <div class="code" id="reqBox"><?=$reqNow?></div>
      </div>
      <button class="copybtn" onclick="copyText('reqBox')">نسخ</button>
    </div>

    <?php if (!$isValid): ?>
      <p class="alert err">الموقع غير مُفعّل حاليًا. أدخل مفتاح التفعيل لتجديد/تفعيل الترخيص.</p>
    <?php elseif ($typeLabel==='سنوي' && $expiresAt && $expiresAt < $now): ?>
      <p class="alert err">انتهى الترخيص السنوي. أدخل مفتاحًا جديدًا لتجديد الترخيص.</p>
    <?php else: ?>
      <p class="small">يمكنك استبدال المفتاح لترقية نوع الترخيص أو تمديده.</p>
    <?php endif; ?>

    <?php if ($msg !== null): ?>
      <div class="alert <?=$ok?'ok':'err'?>"><?=htmlspecialchars($msg)?></div>
    <?php endif; ?>

    <form method="post" autocomplete="off" class="card" style="background:#0f172a">
      <label for="new_key">تجديد / استبدال مفتاح التفعيل:</label>
      <input id="new_key" name="new_key" type="text" placeholder="LKV1.xxxxx.yyyyy" required>
      <div style="margin-top:12px;display:flex;gap:10px;flex-wrap:wrap">
        <button type="submit">حفظ المفتاح</button>
        <a href="<?=$ACTIV?>" style="color:#93c5fd;text-decoration:none;padding:12px 10px">صفحة التفعيل التقليدية</a>
        <a href="<?=$HOME?>" style="color:#93c5fd;text-decoration:none;padding:12px 10px">الصفحة الرئيسية</a>
      </div>
    </form>

    <?php if ($isValid && is_array($payload)): ?>
      <hr>
      <div class="small">البيانات المضمّنة في المفتاح (Payload):</div>
      <div class="code" style="white-space:pre;overflow:auto;max-height:280px">
<?=htmlspecialchars(json_encode($payload, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))?>
      </div>
    <?php endif; ?>

  </div>
</div>

<script>
function copyText(id){
  var el = document.getElementById(id);
  if(!el) return;
  var txt = el.innerText || el.textContent || '';
  if(!txt) return;
  if(navigator.clipboard && navigator.clipboard.writeText){
    navigator.clipboard.writeText(txt).then(function(){alert("تم نسخ كود الطلب.");});
  }else{
    var ta = document.createElement('textarea'); ta.value = txt;
    document.body.appendChild(ta); ta.select(); try{document.execCommand('copy');alert('تم النسخ');}catch(e){}
    document.body.removeChild(ta);
  }
}
</script>
</body>
</html>
