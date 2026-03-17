<?php
// c:/xampp/htdocs/estraha/storage/database/update_db_locked_paths.php

require_once __DIR__ . '/../../bootstrap.php';
use App\Core\Database;

try {
    $db = Database::getInstance()->getConnection();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "=== Updating Database for Locked Paths System ===\n";

    // 1. Create locked_path_users table
    $sql = "CREATE TABLE IF NOT EXISTS locked_path_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        locked_path_id INTEGER NOT NULL,
        user_id INTEGER NOT NULL,
        created_at TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (locked_path_id) REFERENCES locked_paths(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES client_users(id) ON DELETE CASCADE,
        UNIQUE(locked_path_id, user_id)
    )";
    $db->exec($sql);
    echo "✓ Table 'locked_path_users' created or exists.\n";

    // 2. Check and Alter locked_paths table
    $columns = [];
    $stmt = $db->query("PRAGMA table_info(locked_paths)");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $columns[] = $row['name'];
    }

    // Add 'name' if missing
    if (!in_array('name', $columns)) {
        $db->exec("ALTER TABLE locked_paths ADD COLUMN name TEXT");
        echo "✓ Column 'name' added to 'locked_paths'.\n";
    }

    // Add 'description' if missing
    if (!in_array('description', $columns)) {
        $db->exec("ALTER TABLE locked_paths ADD COLUMN description TEXT");
        echo "✓ Column 'description' added to 'locked_paths'.\n";
    }
    
    // Add 'created_by' if missing
    if (!in_array('created_by', $columns)) {
         $db->exec("ALTER TABLE locked_paths ADD COLUMN created_by INTEGER DEFAULT 0");
         echo "✓ Column 'created_by' added to 'locked_paths'.\n";
    }

    echo "Database update completed successfully.\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
