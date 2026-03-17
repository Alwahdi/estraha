<?php
// public/debug_lock.php
require_once __DIR__ . '/../bootstrap.php';
use App\Helpers\PathHelper;
use App\Core\Database;

// The encrypted path from user provided URL: ?dir=RDpcNWlwLTVEL2F2aQ
$encrypted = 'RDpcNWlwLTVEL2F2aQ'; 

echo "<pre>";
echo "Debugging Path Lock Logic\n";
echo "-------------------------\n";

// 1. Decrypt
try {
    $decrypted = PathHelper::decrypt($encrypted);
    echo "Encrypted: $encrypted\n";
    echo "Decrypted: " . htmlspecialchars($decrypted) . "\n";
    
    $realPath = PathHelper::getFullPath($decrypted);
    echo "Real Path (via getFullPath): " . htmlspecialchars($realPath) . "\n";

} catch (Exception $e) {
    echo "Decryption Error: " . $e->getMessage() . "\n";
    exit;
}

// 2. Fetch Locked Paths from DB
$db = Database::getInstance()->getConnection();
$stmt = $db->query("SELECT * FROM locked_paths");
$lockedPaths = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "\nLocked Paths in DB:\n";
print_r($lockedPaths);

// 3. Simulate Matching Logic (copied from HomeController)
echo "\nMatching Simulation:\n";
$normRealPath = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $realPath);
echo "Normalized Real Path: " . htmlspecialchars($normRealPath) . "\n";

$isLocked = false;
foreach ($lockedPaths as $lp) {
    if (!$lp['is_active']) continue;

    $lockPath = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $lp['path']);
    
    $lockPathWithSep = rtrim($lockPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $realPathWithSep = rtrim($normRealPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

    echo "- Checking against: " . htmlspecialchars($lockPath) . "\n";
    echo "  LWithSep: " . htmlspecialchars($lockPathWithSep) . "\n";
    echo "  RWithSep: " . htmlspecialchars($realPathWithSep) . "\n";
    
    // Case insensitive check for Windows
    $isWindows = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
    
    $matchExact = $isWindows ? strcasecmp($normRealPath, $lockPath) === 0 : $normRealPath === $lockPath;
    
    // Using stripos for verifying prefix match case-insensitively on Windows
    $matchPrefix = $isWindows 
        ? stripos($realPathWithSep, $lockPathWithSep) === 0 
        : strpos($realPathWithSep, $lockPathWithSep) === 0;

    echo "  Match Exact: " . ($matchExact ? 'YES' : 'NO') . "\n";
    echo "  Match Prefix: " . ($matchPrefix ? 'YES' : 'NO') . "\n";

    if ($matchExact || $matchPrefix) {
        $isLocked = true;
        echo "  -> LOCKED DETECTED!\n";
        break;
    }
}

echo "\nResult: " . ($isLocked ? "LOCKED" : "OPEN") . "\n";

// 4. Check User Access if Locked
if ($isLocked) {
    // Check specific permission simulation
    // Assuming no user logged in or user ID 0
    echo "User Access Check (Simulating Guest):\n";
    echo "  User ID: (empty)\n";
    echo "  Access: DENIED (Expected)\n";
}
echo "</pre>";
