<?php

// فحص الترخيص مبكراً
require_once __DIR__ . '/../license/check.php';

function check_session($session_nam, $if_in, $if_out)
{
    if (isset($_SESSION[$session_nam])) {
        if ($_SESSION[$session_nam] == "in") {
            if ($if_in != "") {
                header("location:$if_in");
                exit();
            }
        } elseif ($_SESSION[$session_nam] == "out") {
            header("location:$if_out");
        }
    } else {
        header("location:$if_out");
    }
}



function updateSettingsInDBAndFile($conn,$settingsFile=SETTINGS_FILE)
{
    // التحقق من اتصال قاعدة البيانات
    if (!$conn) {
        throw new Exception("فشل في الاتصال بقاعدة البيانات.");
    }

    // استعلام قاعدة البيانات للحصول على الإعدادات
    $sql = "SELECT `key`, `value` FROM settings";
    $result = $conn->query($sql);

    // التحقق من وجود نتائج
    if (!$result) {
        throw new Exception("فشل في تنفيذ الاستعلام: " . $conn->error);
    }

    // تحويل النتائج إلى مصفوفة
    $settings = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $settings[$row['key']] = $row['value'];
        }
    }

    // تحويل المصفوفة إلى JSON
    $tojson = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

    // التحقق من نجاح التحويل إلى JSON
    if ($tojson === false) {
        throw new Exception("فشل في تحويل البيانات إلى تنسيق JSON.");
    }
    
    // كتابة البيانات إلى ملف settings.json
    $filePath = $settingsFile;
    if (file_put_contents($filePath, $tojson) === false) {
        throw new Exception("فشل في كتابة البيانات إلى الملف.");
    }

    return true;
}
function update_path($conn, $outputFile, $command = "")
{
    $sql = "SELECT virtual_parent, real_path FROM paths";
    $result = $conn->query($sql);
    $fileHandle = fopen("a_directory.ps1", 'w');
    $paths = []; // Array لتخزين مسارات real_path

    if ($result->num_rows > 0) {
        // بدء ملف PowerShell Script
        fwrite($fileHandle, "# PowerShell Script لإنشاء روابط رمزية\n\n");

        while ($row = $result->fetch_assoc()) {
            $vir_parent = $row["virtual_parent"];
            $real_path = $row["real_path"];
            $isdir = is_dir($real_path) ? true : false;

            // إضافة المسار إلى المصفوفة
            $paths[] = $real_path;

            // إضافة أمر New-Item إلى ملف PowerShell Script
            $content = <<<EOT
New-Item -ItemType SymbolicLink -Path "C:\\xampp\\htdocs\\shortcuts\\$vir_parent" -Target "$real_path"\n
EOT;

            if ($isdir && !is_dir("C:\\xampp\\htdocs\\shortcuts\\$vir_parent")) {
                fwrite($fileHandle, $content);
            }
        }

        fclose($fileHandle);

        // حفظ مسارات real_path في ملف paths.json
        $jsonData = json_encode(["paths" => $paths], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        file_put_contents("conf/paths.json", $jsonData);

        if ($command != "") {
            exec("$command -k stop");
            sleep(3);
            exec("$command -k start");
        }

        try {
            // Execute PowerShell script
            $output = shell_exec("powershell -ExecutionPolicy Bypass -File " . escapeshellarg('mkli.ps1') . " 2>&1");

            if ($output === null) {
                throw new Exception("PowerShell script execution failed");
            }

            $response = [
                'success' => true,
                'message' => 'Symbolic links created successfully',
                'output' => $output
            ];
        } catch (Exception $e) {
            $response = [
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
                'output' => $output ?? ''
            ];
        }

        return json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
}

