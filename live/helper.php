<?php
/**
 * helper.php
 * أدوات مساعدة لإدارة الإعدادات وبناء ملفات conf وإنشاء روابط وهمية (Windows Junction/Symlink).
 * متوافق مع PHP 8+ وبيئة Windows/لينُكس.
 */
declare(strict_types=1);

/* =========================
   أدوات عامة
   ========================= */

function readConfig(string $path): array {
    if (!is_file($path) || !is_readable($path)) return [];
    $json = file_get_contents($path);
    if ($json === false || $json === '') return [];
    $data = json_decode($json, true);
    return is_array($data) ? $data : [];
}

function test_input(string $data): string {
    $data = htmlspecialchars($data, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $data = stripslashes($data);
    $data = trim($data);
    return $data;
}

function log_error(string $message): void {
    $logsDir = __DIR__ . DIRECTORY_SEPARATOR . 'logs';
    if (!is_dir($logsDir)) @mkdir($logsDir, 0777, true);
    $log_file = $logsDir . DIRECTORY_SEPARATOR . 'symlink_errors.log';
    $timestamp = date('Y-m-d H:i:s');
    @file_put_contents($log_file, "[$timestamp] $message\n", FILE_APPEND);
}

function clean_path(string $path): string {
    $path = str_replace('/', DIRECTORY_SEPARATOR, $path);
    $path = preg_replace('#' . preg_quote(DIRECTORY_SEPARATOR) . '+#', DIRECTORY_SEPARATOR, $path);
    return rtrim($path, DIRECTORY_SEPARATOR);
}

/* =========================
   إعدادات (settings)
   ========================= */

function addSetting(string $key, string $value, mysqli $conn): bool {
    $sql = "INSERT INTO settings (`key`, `value`) VALUES (?, ?)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return false;
    $stmt->bind_param("ss", $key, $value);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/**
 * updateSetting:
 * - لو oldKey == newKey نعمل UPDATE للقيمة فقط.
 * - لو اختلفوا: نحذف القديم ونضيف الجديد داخل معاملة.
 */
function updateSetting(string $oldKey, string $newKey, string $value, mysqli $conn): bool {
    if ($oldKey === $newKey) {
        $sql = "UPDATE settings SET `value` = ? WHERE `key` = ?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) return false;
        $stmt->bind_param("ss", $value, $oldKey);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    try {
        $conn->begin_transaction();
        // احذف القديم
        $sqlDel = "DELETE FROM settings WHERE `key` = ?";
        $stmt = $conn->prepare($sqlDel);
        if (!$stmt) { $conn->rollback(); return false; }
        $stmt->bind_param("s", $oldKey);
        if (!$stmt->execute()) { $stmt->close(); $conn->rollback(); return false; }
        $stmt->close();

        // أضف الجديد
        $sqlIns = "INSERT INTO settings (`key`, `value`) VALUES (?, ?)";
        $stmt2 = $conn->prepare($sqlIns);
        if (!$stmt2) { $conn->rollback(); return false; }
        $stmt2->bind_param("ss", $newKey, $value);
        if (!$stmt2->execute()) { $stmt2->close(); $conn->rollback(); return false; }
        $stmt2->close();

        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        log_error("updateSetting TX error: " . $e->getMessage());
        return false;
    }
}

function deleteSetting(string $key, mysqli $conn): bool {
    $sql = "DELETE FROM settings WHERE `key` = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return false;
    $stmt->bind_param("s", $key);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function getAllSettings(mysqli $conn): array {
    $sql = "SELECT `key`, `value` FROM settings";
    $result = $conn->query($sql);
    $settings = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $settings[$row['key']] = $row['value'];
        }
        $result->close();
    }
    return $settings;
}

/**
 * getSpecificSettings: استرجاع مجموعة مفاتيح محددة باستخدام bind ديناميكي.
 * $default يُعاد للمفاتيح غير الموجودة.
 */
function getSpecificSettings(array $keys, mysqli $conn, $default = null): array {
    $settings = [];
    if (!$keys) return $settings;

    $placeholders = implode(',', array_fill(0, count($keys), '?'));
    $sql = "SELECT `key`, `value` FROM settings WHERE `key` IN ($placeholders)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        // في حالة فشل التحضير، رجّع default لكل المفاتيح
        foreach ($keys as $k) $settings[$k] = $default;
        return $settings;
    }

    $types = str_repeat('s', count($keys));
    // PHP 8+: تمرير المصفوفة كـ unpack
    $stmt->bind_param($types, ...$keys);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $settings[$row['key']] = $row['value'];
        }
        $res->close();
    }
    $stmt->close();

    foreach ($keys as $k) {
        if (!array_key_exists($k, $settings)) $settings[$k] = $default;
    }

    return $settings;
}

/**
 * getconf: استعلام مُحضّر لقيمة مفتاح مفرد.
 */
function getconf(string $key, mysqli $conn): ?string {
    $sql = "SELECT `value` FROM settings WHERE `key` = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return null;
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $stmt->bind_result($val);
    $value = null;
    if ($stmt->fetch()) $value = $val;
    $stmt->close();
    return $value;
}

/* =========================
   تحديث ملفات conf/ من جدول paths
   ========================= */

function updatePaths(mysqli $conn): void {
    $paths = [];
    $folders = [];

    $res = $conn->query("SELECT * FROM paths");
    if ($res && $res->num_rows > 0) {
        $order = 1;
        while ($row = $res->fetch_assoc()) {
            $real = (string)$row['real_path'];
            if (is_dir($real)) {
                $folders[] = [
                    'real_path'      => $real,
                    'virtual_parent' => (string)$row['virtual_parent'],
                ];
                $paths[] = [
                    'name'      => (string)$row['name'],
                    'path'      => $real,
                    'category'  => (string)$row['catigory'],
                    'order'     => $order++,
                    'thumbnail' => $real,
                    'type'      => 'video',
                ];
            }
        }
        $res->close();
    }

    $confDir = __DIR__ . DIRECTORY_SEPARATOR . 'conf';
    if (!is_dir($confDir)) @mkdir($confDir, 0777, true);

    @file_put_contents(
        $confDir . DIRECTORY_SEPARATOR . 'paths.json',
        json_encode($paths, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
    );
    @file_put_contents(
        $confDir . DIRECTORY_SEPARATOR . 'folders.json',
        json_encode($folders, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
    );
}

/* =========================
   تنظيف مجلد الروابط shortcuts/
   ========================= */

function deletSym(string $dir): void {
    if (!is_dir($dir)) return;

    $items = scandir($dir);
    if ($items === false) return;

    foreach (array_diff($items, ['.', '..']) as $name) {
        $p = $dir . DIRECTORY_SEPARATOR . $name;

        if (is_dir($p)) {
            // Junction/Dir: rmdir يزيل الرابط (على Junction) ولن يمس الهدف
            @rmdir($p);
            if (is_dir($p)) {
                // محاولة إضافية (أحياناً junction عنيد)
                @exec('cmd /c rmdir "' . $p . '" 2>&1');
            }
        } else {
            // ملف/رابط ملف
            @unlink($p);
        }
    }
}

/* =========================
   إنشاء الروابط الوهمية من paths
   ========================= */

function create_symlinks(mysqli $conn): array {
    $base_dir = __DIR__ . DIRECTORY_SEPARATOR . 'shortcuts';
    if (!is_dir($base_dir) && !@mkdir($base_dir, 0777, true)) {
        log_error("Failed to create directory: $base_dir");
        return [
            'success' => false,
            'message' => 'فشل إنشاء مجلد shortcuts',
            'created_count' => 0,
            'failed_count'  => 0,
            'failed_links'  => [],
        ];
    }

    $result = $conn->query("SELECT virtual_parent, real_path FROM paths");
    if (!$result) {
        $error = $conn->error;
        log_error("SQL Error: $error");
        return [
            'success' => false,
            'message' => "خطأ في استعلام SQL: $error",
            'created_count' => 0,
            'failed_count'  => 0,
            'failed_links'  => [],
        ];
    }

    // نظّف مجلد shortcuts أولاً
    deletSym($base_dir);

    $created = 0;
    $failed  = [];

    while ($row = $result->fetch_assoc()) {
        $vp     = trim((string)$row['virtual_parent']);
        $target = clean_path((string)$row['real_path']);

        if ($vp === '') {
            $failed[] = ['link' => '(اسم فارغ)', 'target' => $target, 'error' => 'virtual_parent فارغ'];
            continue;
        }
        if (!is_dir($target) && !is_file($target)) {
            $failed[] = ['link' => $vp, 'target' => $target, 'error' => 'المسار المستهدف غير موجود'];
            continue;
        }

        // اسم صالح على ويندوز
        if (DIRECTORY_SEPARATOR === '\\') {
            $vp = preg_replace('/[\\\\\\/:\\*\\?"<>\\|]/', '_', $vp);
        }

        $link = $base_dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $vp);
        $parent = dirname($link);

        if (!is_dir($parent) && !@mkdir($parent, 0777, true)) {
            $failed[] = ['link' => $link, 'target' => $target, 'error' => 'تعذّر إنشاء المجلد الأب للرابط'];
            continue;
        }

        // أزل أي بقايا قديمة بالاسم نفسه
        if (is_file($link)) @unlink($link);
        if (is_dir($link))  @rmdir($link); // يعمل مع junction أيضاً

        $ok = false;
        $out = [];
        $rc  = 0;
        $isDir = is_dir($target);

        if (DIRECTORY_SEPARATOR === '\\') {
            if ($isDir) {
                // 1) جرّب Junction (لا يحتاج صلاحيات Admin)
                $cmd = 'cmd /c mklink /J "' . $link . '" "' . $target . '"';
                @exec($cmd . ' 2>&1', $out, $rc);
                if ($rc === 0) {
                    $ok = true;
                } else {
                    // 2) سقوط إلى PowerShell Junction
                    $out = []; $rc = 0;
                    $ps = 'powershell -NoProfile -Command "New-Item -ItemType Junction -Path '
                        . "'" . str_replace("'", "''", $link) . "' -Target '" . str_replace("'", "''", $target) . "'\"";
                    @exec($ps . ' 2>&1', $out, $rc);
                    if ($rc === 0) $ok = true;
                }
            } else {
                // ملف: mklink عادي (قد يتطلب صلاحيات أعلى على بعض الأجهزة)
                $cmd = 'cmd /c mklink "' . $link . '" "' . $target . '"';
                @exec($cmd . ' 2>&1', $out, $rc);
                if ($rc === 0) $ok = true;
            }
        } else {
            // لينكس/ماك
            $ok = @symlink($target, $link);
        }

        if ($ok) {
            $created++;
        } else {
            $err = implode("\n", $out) ?: 'mklink فشل';
            $failed[] = ['link' => $link, 'target' => $target, 'error' => $err];
            log_error("Failed to create link: $link -> $target\n$err");
        }
    }
    $result->close();

    // حدّث ملفات conf/ بعد الإنشاء
    updatePaths($conn);

    // خزّن تقرير النتائج
    $logsDir = __DIR__ . DIRECTORY_SEPARATOR . 'logs';
    if (!is_dir($logsDir)) @mkdir($logsDir, 0777, true);
    @file_put_contents(
        $logsDir . DIRECTORY_SEPARATOR . 'links_results.json',
        json_encode([
            'created'   => $created,
            'failed'    => $failed,
            'timestamp' => date('Y-m-d H:i:s'),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
    );

    $failN = count($failed);
    return [
        'success'       => $failN === 0, // لو ما فيه أخطاء نعتبرها ناجحة حتى لو صفر إنشاء
        'created_count' => $created,
        'failed_count'  => $failN,
        'failed_links'  => $failed,
        'message'       => $failN
            ? "تم إنشاء {$created} رابط مع بعض الأخطاء"
            : "تم إنشاء {$created} رابط بنجاح"
    ];
}
