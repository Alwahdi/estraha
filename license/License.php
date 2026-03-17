<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/utils.php';

class LicenseManager {
    public static function getRequestCode(): string {
        return generate_request_code();
    }

    // مرخّص؟
    public static function isLicensed(): bool {
        if (!file_exists(LICENSE_FILE)) return false;
        $token = trim(@file_get_contents(LICENSE_FILE));
        return self::verifyToken($token);
    }

    // تحقّق وحفظ
    public static function activate(string $token): array {
        // تنظيف المفتاح من المسافات
        $token = trim($token);
        if (empty($token)) {
            return [false, 'من فضلك أدخل مفتاح التفعيل.'];
        }
        
        // عند التفعيل، تحقق من تطابق كود الطلب الحالي
        $result = self::verifyToken($token, $payload, $errorMsg, true);
        if (!$result) {
            return [false, $errorMsg ?? 'مفتاح التفعيل غير صالح.'];
        }

        // حفظ التوكن
        @file_put_contents(LICENSE_FILE, $token, LOCK_EX);
        
        // حفظ كود الطلب المستخدم في التفعيل
        if (isset($payload['r'])) {
            @file_put_contents(REQUEST_CODE_FILE, trim($payload['r']), LOCK_EX);
        }
        
        return [true, 'تم تفعيل الموقع بنجاح.'];
    }

    // التحقق من صحة المفتاح
    // $strictRequestCode: إذا كان true، يتحقق من تطابق كود الطلب الحالي (للتفعيل)
    //                    إذا كان false، يستخدم الكود المحفوظ (للتحقق بعد التفعيل)
    public static function verifyToken(string $token, ?array &$payloadOut = null, ?string &$errorMsg = null, bool $strictRequestCode = false): bool {
        // تنظيف المفتاح من المسافات
        $token = trim($token);
        if (empty($token)) {
            $errorMsg = 'المفتاح فارغ.';
            return false;
        }
        
        // الشكل: LKV1.<payloadB64>.<sigB64>
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            $errorMsg = 'تنسيق المفتاح غير صحيح. يجب أن يكون على شكل LKV1.xxxxx.yyyyy';
            return false;
        }
        [$prefix, $payloadB64, $sigB64] = $parts;
        if ($prefix !== 'LKV1') {
            $errorMsg = 'بادئة المفتاح غير صحيحة. يجب أن تبدأ بـ LKV1';
            return false;
        }

        $reSig = b64url_encode(hash_hmac('sha256', $payloadB64, SECRET_KEY, true));
        if (!hash_equals($reSig, $sigB64)) {
            $errorMsg = 'التوقيع غير صحيح. تأكد من أن المفتاح صحيح وأن SECRET_KEY متطابق.';
            return false;
        }

        $json = b64url_decode($payloadB64);
        $pl   = json_decode($json, true);
        if (!is_array($pl)) {
            $errorMsg = 'بيانات المفتاح غير صحيحة.';
            return false;
        }

        // حقول لازمة: r,t,e,i,v
        foreach (['r','t','e','i','v'] as $k) {
            if (!array_key_exists($k, $pl)) {
                $errorMsg = "حقل '$k' مفقود في بيانات المفتاح.";
                return false;
            }
        }
        if ((int)$pl['v'] !== 1) {
            $errorMsg = 'إصدار المفتاح غير مدعوم.';
            return false;
        }

        // تطابق كود الطلب
        $reqToken = strtoupper(trim($pl['r'] ?? ''));
        
        if ($strictRequestCode) {
            // عند التفعيل: تحقق من تطابق كود الطلب الحالي
            $reqNow = self::getRequestCode();
            $reqCurrent = strtoupper(trim($reqNow));
            if ($reqToken !== $reqCurrent) {
                $errorMsg = 'كود الطلب غير متطابق. تأكد من أن المفتاح صادر لنفس السيرفر.';
                return false;
            }
        } else {
            // بعد التفعيل: تحقق دائمًا من كود الطلب الحالي للجهاز
            $reqNow = self::getRequestCode();
            $reqCurrent = strtoupper(trim($reqNow));
            if ($reqToken !== $reqCurrent) {
                $errorMsg = 'كود الطلب غير متطابق. تأكد من أن المفتاح صادر لنفس السيرفر.';
                return false;
            }
        }

        // ربط بالدومين (اختياري)
        if (BIND_TO_DOMAIN) {
            $hostRaw = $_SERVER['HTTP_HOST'] ?? php_uname('n');
            // تطبيع الدومين - إزالة المنفذ وأي شيء إضافي
            $normalized = strtoupper(parse_url('http://' . $hostRaw, PHP_URL_HOST) ?: $hostRaw);
            $normNoWWW = preg_replace('/^WWW\./', '', $normalized);
            
            if (!isset($pl['d'])) {
                $errorMsg = 'المفتاح لا يحتوي على معلومات الدومين.';
                return false;
            }
            
            $d = strtoupper(trim($pl['d']));
            $dNoWWW = preg_replace('/^WWW\./', '', $d);
            
            if ($d !== $normalized && $dNoWWW !== $normNoWWW) {
                $errorMsg = "الدومين غير متطابق. المتوقع: $normalized (أو بدون www)";
                return false;
            }
        }

        // نوع الترخيص
        $type = strtoupper(trim($pl['t'] ?? '')); // A=سنوي, L=مدى الحياة
        if (!in_array($type, ['A','L'], true)) {
            $errorMsg = 'نوع الترخيص غير صحيح. يجب أن يكون A (سنوي) أو L (مدى الحياة).';
            return false;
        }

        // انتهاء الترخيص إن كان سنويًا
        if ($type === 'A') {
            $now = time();
            $expiry = (int)($pl['e'] ?? 0);
            if ($now > $expiry) {
                $errorMsg = 'الترخيص منتهي الصلاحية.';
                return false;
            }
        }

        $payloadOut = $pl;
        return true;
    }
}
