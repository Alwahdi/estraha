<?php
require_once __DIR__ . '/../../bootstrap.php';
use App\Core\Database;

$db = Database::getInstance()->getConnection();

echo "Checking 'locked_paths' schema...\n";
try {
    $stmt = $db->query("PRAGMA table_info(locked_paths)");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($columns as $col) {
        echo "- {$col['name']} ({$col['type']})\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
