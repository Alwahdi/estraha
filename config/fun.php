<?php


function readConfig($path){
$config=array();
$file=fopen($path,'r');
$file=fopen($path,'r');
if($file){
$fileSize=filesize($path);
$filer=fread($file,$fileSize);
$config=json_decode($filer,true);
fclose($file);

}
return $config;
};


function test_input($data){
    $data=htmlspecialchars($data);
    $data=stripslashes($data);
    $data=trim($data);
    return $data;
}


function addSetting($key, $value, $conn) {
    $sql = "INSERT INTO settings (`key`, `value`) VALUES (?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $key, $value);
    return $stmt->execute();
}

// تعديل إعداد موجود
function updateSetting($oldKey, $newKey, $value, $conn) {
    // حذف الإعداد القديم
    deleteSetting($oldKey, $conn);

    // إضافة الإعداد الجديد
    $sql = "INSERT INTO settings (`key`, `value`) VALUES (?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $newKey, $value);
    return $stmt->execute();
}

function deleteSetting($key, $conn) {
    $sql = "DELETE FROM settings WHERE `key` = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $key);
    return $stmt->execute();
}

function getAllSettings($conn) {
    $sql = "SELECT `key`, `value` FROM settings";
    $result = $conn->query($sql);

    $settings = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $settings[$row['key']] = $row['value'];
        }
    }

    return $settings;
}

function getSpecificSettings($keys, $conn, $default = null) {
    // تحويل المفاتيح إلى نص SQL
    $keysList = "'" . implode("','", $keys) . "'";
    
    // استعلام SQL
    $sql = "SELECT `key`, `value` FROM settings WHERE `key` IN ($keysList)";
    $result = $conn->query($sql);

    $settings = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $settings[$row['key']] = $row['value'];
        }
    }

    // إضافة قيمة افتراضية للمفاتيح غير الموجودة
    foreach ($keys as $key) {
        if (!isset($settings[$key])) {
            $settings[$key] = $default;
        }
    }

    return $settings;
}


function getconf($key, $conn) {
    $sql = "SELECT `value` FROM settings WHERE `key` = '$key'";
    $result = $conn->query($sql);
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        return $row['value'];
    } else {
        return null;
    }
}