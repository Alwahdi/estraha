<?php
define('SKIP_LICENSE_CHECK', true);
require_once __DIR__ . '/bootstrap.php';

use App\Core\Database;

$db = Database::getInstance()->getConnection();

// 1. Enable Speed Limit (512 KB/s)
echo "Enabling Speed Limit (512 KB/s)...\n";
$db->exec("INSERT INTO settings (key, value) VALUES ('download_speed_limit_enabled', '1') ON CONFLICT(key) DO UPDATE SET value = excluded.value");
$db->exec("INSERT INTO settings (key, value) VALUES ('download_speed_limit', '512') ON CONFLICT(key) DO UPDATE SET value = excluded.value");
$db->exec("INSERT INTO settings (key, value) VALUES ('enable_download', '1') ON CONFLICT(key) DO UPDATE SET value = excluded.value");

echo "Settings updated.\n";

// 2. Find a file to test with
$stmt = $db->query("SELECT mi.relative_path, p.real_path FROM media_items mi JOIN paths p ON mi.path_id = p.id LIMIT 1");
$row = $stmt->fetch();

if (!$row) {
    die("No media items found in database.\n");
}

$fullPath = rtrim($row['real_path'], '/\\') . $row['relative_path'];
$encrypted = \App\Helpers\PathHelper::encrypt($fullPath);

echo "Test File: " . $fullPath . "\n";
echo "Encrypted Path: " . $encrypted . "\n";
echo "Download URL (Local): http://localhost/estraha/public/stream?file=" . urlencode($encrypted) . "&download=1\n";
echo "Run this command to test speed:\n";
echo "curl -o NUL -v \"http://localhost/estraha/public/stream?file=" . urlencode($encrypted) . "&download=1\"\n";
