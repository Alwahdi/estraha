<?php
/**
 * SQLite Database Schema Initialization
 * Creates all tables required for the Media CMS
 * Run once: php storage/database/db_init.php
 */

// Determine base path
$basePath = dirname(__DIR__, 2);
$dbPath = __DIR__ . '/app.db';

echo "=== Media CMS — SQLite Database Initialization ===\n\n";
echo "Database: $dbPath\n\n";

try {
    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA foreign_keys = ON');

    // ========== TABLE DEFINITIONS ==========

    $tables = [];

    // 1. Admin Users
    $tables['users'] = "
    CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL UNIQUE,
        password TEXT NOT NULL,
        email TEXT,
        full_name TEXT,
        role TEXT DEFAULT 'admin' CHECK(role IN ('admin','moderator')),
        permissions TEXT, -- JSON array
        status TEXT DEFAULT 'active' CHECK(status IN ('active','inactive','suspended')),
        last_login TEXT,
        last_ip TEXT,
        created_at TEXT DEFAULT (datetime('now','localtime')),
        updated_at TEXT DEFAULT (datetime('now','localtime'))
    )";

    // 2. Client Users (separate from admin)
    $tables['client_users'] = "
    CREATE TABLE IF NOT EXISTS client_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL UNIQUE,
        password TEXT NOT NULL,
        email TEXT,
        full_name TEXT,
        status TEXT DEFAULT 'pending' CHECK(status IN ('active','inactive','suspended','pending')),
        last_login TEXT,
        last_ip TEXT,
        user_agent TEXT,
        created_at TEXT DEFAULT (datetime('now','localtime')),
        updated_at TEXT DEFAULT (datetime('now','localtime'))
    )";

    // 3. Registration Requests
    $tables['registration_requests'] = "
    CREATE TABLE IF NOT EXISTS registration_requests (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL,
        email TEXT NOT NULL,
        password TEXT NOT NULL,
        full_name TEXT,
        status TEXT DEFAULT 'pending' CHECK(status IN ('pending','approved','rejected')),
        ip_address TEXT,
        user_agent TEXT,
        status_changed_by INTEGER,
        status_changed_at TEXT,
        rejection_reason TEXT,
        created_at TEXT DEFAULT (datetime('now','localtime')),
        updated_at TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (status_changed_by) REFERENCES users(id) ON DELETE SET NULL
    )";

    // 4. Permissions
    $tables['permissions'] = "
    CREATE TABLE IF NOT EXISTS permissions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        description TEXT,
        category TEXT
    )";

    // 5. Settings (key-value store)
    $tables['settings'] = "
    CREATE TABLE IF NOT EXISTS settings (
        key TEXT PRIMARY KEY,
        value TEXT,
        updated_at TEXT DEFAULT (datetime('now','localtime'))
    )";

    // 6. Auth Settings
    $tables['auth_settings'] = "
    CREATE TABLE IF NOT EXISTS auth_settings (
        key TEXT PRIMARY KEY,
        value TEXT,
        updated_at TEXT DEFAULT (datetime('now','localtime'))
    )";

    // 7. Paths (media source directories)
    $tables['paths'] = "
    CREATE TABLE IF NOT EXISTS paths (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        real_path TEXT NOT NULL,
        display_name TEXT,
        is_active INTEGER DEFAULT 1,
        sort_order INTEGER DEFAULT 0,
        last_scanned_at TEXT DEFAULT NULL,
        created_at TEXT DEFAULT (datetime('now','localtime')),
        updated_at TEXT DEFAULT (datetime('now','localtime'))
    )";

    // 8. Media Items (indexed media files)
    $tables['media_items'] = "
    CREATE TABLE IF NOT EXISTS media_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        path_id INTEGER NOT NULL,
        filename TEXT NOT NULL,
        relative_path TEXT NOT NULL,
        file_size INTEGER DEFAULT 0,
        file_ext TEXT,
        mime_type TEXT,
        is_new INTEGER DEFAULT 0,
        created_at TEXT DEFAULT (datetime('now','localtime')),
        updated_at TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (path_id) REFERENCES paths(id) ON DELETE CASCADE
    )";

    // 9. Statistics / Analytics
    $tables['statistics'] = "
    CREATE TABLE IF NOT EXISTS statistics (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        file_path TEXT,
        file_type TEXT,
        section TEXT,
        action TEXT DEFAULT 'view' CHECK(action IN ('view','download','play')),
        ip_address TEXT,
        user_agent TEXT,
        device_type TEXT,
        device_name TEXT,
        browser TEXT,
        os TEXT,
        referrer TEXT,
        duration INTEGER,
        created_at TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    )";

    // 10. Protected Paths
    $tables['protected_paths'] = "
    CREATE TABLE IF NOT EXISTS protected_paths (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        path TEXT,
        pattern TEXT,
        is_active INTEGER DEFAULT 1,
        allowed_roles TEXT, -- JSON
        allowed_permissions TEXT, -- JSON
        description TEXT,
        created_at TEXT DEFAULT (datetime('now','localtime')),
        updated_at TEXT DEFAULT (datetime('now','localtime'))
    )";

    // 11. Locked Paths (with custom messages)
    $tables['locked_paths'] = "
    CREATE TABLE IF NOT EXISTS locked_paths (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        path TEXT NOT NULL,
        lock_type TEXT DEFAULT 'permanent' CHECK(lock_type IN ('permanent','temporary')),
        lock_message TEXT,
        allowed_user_id INTEGER,
        expires_at TEXT,
        is_active INTEGER DEFAULT 1,
        created_at TEXT DEFAULT (datetime('now','localtime')),
        updated_at TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (allowed_user_id) REFERENCES client_users(id) ON DELETE SET NULL
    )";

    // 12. Blocked Devices/IPs
    $tables['blocked_devices'] = "
    CREATE TABLE IF NOT EXISTS blocked_devices (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ip_address TEXT,
        device_fingerprint TEXT,
        block_type TEXT DEFAULT 'permanent' CHECK(block_type IN ('permanent','temporary')),
        reason TEXT,
        expires_at TEXT,
        blocked_by INTEGER,
        created_at TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (blocked_by) REFERENCES users(id) ON DELETE SET NULL
    )";

    // 13. Messages (contact form)
    $tables['messages'] = "
    CREATE TABLE IF NOT EXISTS messages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        sender_name TEXT,
        sender_email TEXT,
        sender_ip TEXT,
        subject TEXT,
        message TEXT NOT NULL,
        status TEXT DEFAULT 'new' CHECK(status IN ('new','read','replied')),
        parent_id INTEGER,
        is_admin_reply INTEGER DEFAULT 0,
        created_at TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (parent_id) REFERENCES messages(id) ON DELETE CASCADE
    )";

    // 14. Carousel Items (image slider)
    $tables['carousel_items'] = "
    CREATE TABLE IF NOT EXISTS carousel_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT,
        image_path TEXT NOT NULL,
        link_url TEXT,
        sort_order INTEGER DEFAULT 0,
        is_active INTEGER DEFAULT 1,
        created_at TEXT DEFAULT (datetime('now','localtime'))
    )";

    // 15. Banner
    $tables['banners'] = "
    CREATE TABLE IF NOT EXISTS banners (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT,
        image_path TEXT,
        link_url TEXT,
        position TEXT DEFAULT 'top',
        pages TEXT DEFAULT 'all', -- JSON array or 'all'
        is_active INTEGER DEFAULT 1,
        sort_order INTEGER DEFAULT 0,
        created_at TEXT DEFAULT (datetime('now','localtime'))
    )";

    // 16. Ticker (news marquee)
    $tables['ticker_items'] = "
    CREATE TABLE IF NOT EXISTS ticker_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        text TEXT NOT NULL,
        color TEXT DEFAULT '#ffffff',
        is_active INTEGER DEFAULT 1,
        sort_order INTEGER DEFAULT 0,
        created_at TEXT DEFAULT (datetime('now','localtime'))
    )";

    // 17. Themes
    $tables['themes'] = "
    CREATE TABLE IF NOT EXISTS themes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        config TEXT NOT NULL, -- JSON theme config
        is_active INTEGER DEFAULT 0,
        is_preset INTEGER DEFAULT 0,
        created_at TEXT DEFAULT (datetime('now','localtime')),
        updated_at TEXT DEFAULT (datetime('now','localtime'))
    )";

    // 18. Activity Log
    $tables['logs'] = "
    CREATE TABLE IF NOT EXISTS logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        action TEXT NOT NULL,
        details TEXT,
        ip_address TEXT,
        created_at TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    )";

    // 19. Active Sessions (for real-time tracking)
    $tables['active_sessions'] = "
    CREATE TABLE IF NOT EXISTS active_sessions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        session_id TEXT UNIQUE,
        user_id INTEGER,
        ip_address TEXT,
        user_agent TEXT,
        current_page TEXT,
        last_activity TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (user_id) REFERENCES client_users(id) ON DELETE CASCADE
    )";

    // 20. Backups
    $tables['backups'] = "
    CREATE TABLE IF NOT EXISTS backups (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        filename TEXT NOT NULL,
        file_size INTEGER DEFAULT 0,
        backup_type TEXT DEFAULT 'manual',
        notes TEXT,
        created_at TEXT DEFAULT (datetime('now','localtime'))
    )";

    // 21. File Extensions Config
    $tables['file_extensions'] = "
    CREATE TABLE IF NOT EXISTS file_extensions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        extension TEXT NOT NULL UNIQUE,
        handler TEXT DEFAULT 'player' CHECK(handler IN ('player','download','viewer','redirect')),
        icon TEXT DEFAULT 'fa-file',
        color TEXT DEFAULT '#6b7280',
        is_active INTEGER DEFAULT 1
    )";

    // ========== CREATE ALL TABLES ==========
    foreach ($tables as $name => $sql) {
        try {
            $pdo->exec($sql);
            echo "✓ Table '$name' created.\n";
        } catch (PDOException $e) {
            echo "✗ Table '$name' error: " . $e->getMessage() . "\n";
        }
    }

    // ========== CREATE INDEXES ==========
    $indexes = [
        "CREATE INDEX IF NOT EXISTS idx_media_items_path_id ON media_items(path_id)",
        "CREATE INDEX IF NOT EXISTS idx_media_items_ext ON media_items(file_ext)",
        "CREATE INDEX IF NOT EXISTS idx_media_items_relative ON media_items(relative_path)",
        "CREATE INDEX IF NOT EXISTS idx_statistics_action ON statistics(action)",
        "CREATE INDEX IF NOT EXISTS idx_statistics_created ON statistics(created_at)",
        "CREATE INDEX IF NOT EXISTS idx_statistics_ip ON statistics(ip_address)",
        "CREATE INDEX IF NOT EXISTS idx_logs_created ON logs(created_at)",
        "CREATE INDEX IF NOT EXISTS idx_logs_action ON logs(action)",
        "CREATE INDEX IF NOT EXISTS idx_active_sessions_last ON active_sessions(last_activity)",
        "CREATE INDEX IF NOT EXISTS idx_blocked_devices_ip ON blocked_devices(ip_address)",
        "CREATE INDEX IF NOT EXISTS idx_messages_status ON messages(status)",
        "CREATE INDEX IF NOT EXISTS idx_client_users_status ON client_users(status)",
    ];
    
    foreach ($indexes as $sql) {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            // Ignore if exists
        }
    }
    echo "\n✓ Indexes created.\n";

    // ========== SEED DEFAULT DATA ==========

    // Default permissions
    $defaultPerms = [
        ['users.view', 'عرض المستخدمين', 'users'],
        ['users.create', 'إضافة مستخدمين', 'users'],
        ['users.edit', 'تعديل المستخدمين', 'users'],
        ['users.delete', 'حذف المستخدمين', 'users'],
        ['stats.view', 'عرض الإحصائيات', 'statistics'],
        ['stats.export', 'تصدير الإحصائيات', 'statistics'],
        ['files.view', 'عرض الملفات', 'files'],
        ['files.upload', 'رفع الملفات', 'files'],
        ['files.delete', 'حذف الملفات', 'files'],
        ['settings.view', 'عرض الإعدادات', 'settings'],
        ['settings.edit', 'تعديل الإعدادات', 'settings'],
        ['paths.manage', 'إدارة المسارات', 'paths'],
        ['messages.view', 'عرض الرسائل', 'messages'],
        ['messages.reply', 'الرد على الرسائل', 'messages'],
        ['themes.manage', 'إدارة الثيمات', 'themes'],
        ['backup.manage', 'إدارة النسخ الاحتياطي', 'backup'],
    ];
    $stmtPerm = $pdo->prepare("INSERT OR IGNORE INTO permissions (name, description, category) VALUES (?, ?, ?)");
    foreach ($defaultPerms as $p) {
        $stmtPerm->execute($p);
    }
    echo "✓ Default permissions inserted.\n";

    // Default auth settings
    $authDefaults = [
        ['site_access_mode', 'open'],
        ['allow_registration', '1'],
        ['require_admin_approval', '1'],
        ['default_user_role', 'viewer'],
        ['session_timeout', '3600'],
    ];
    $stmtAuth = $pdo->prepare("INSERT OR IGNORE INTO auth_settings (key, value) VALUES (?, ?)");
    foreach ($authDefaults as $a) {
        $stmtAuth->execute($a);
    }
    echo "✓ Default auth settings inserted.\n";

    // Default site settings
    $siteDefaults = [
        ['site_name', 'استراحة ميديا'],
        ['site_logo', ''],
        ['player_logo', ''],
        ['default_player', 'plyr'],
        ['enable_download', '1'],
        ['maintenance_mode', '0'],
        ['maintenance_message', 'نحن نقوم بإجراء صيانة على الموقع. سنعود قريباً!'],
        ['tmdb_api_key', ''],
        ['enable_tmdb', '1'],
        ['enable_registration', '0'],
        ['auto_approve_users', '0'],
        ['site_locked', '0'],
        ['site_lock_message', 'الموقع مغلق حالياً'],
        ['allowed_admin_ips', ''],
        ['ticker_enabled', '0'],
        ['ticker_speed', '50'],
        ['url_txt_enabled', '1'],
        ['url_txt_target', '_blank'],
        ['enable_carousel', '0'],
        ['enable_banner', '0'],
        ['active_theme', 'dark_cinema'],
    ];
    $stmtSetting = $pdo->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)");
    foreach ($siteDefaults as $s) {
        $stmtSetting->execute($s);
    }
    echo "✓ Default site settings inserted.\n";

    // Default file extensions
    $defaultExts = [
        ['mp4', 'player', 'fa-film', '#ef4444'],
        ['mkv', 'player', 'fa-film', '#ef4444'],
        ['avi', 'player', 'fa-film', '#ef4444'],
        ['mov', 'player', 'fa-film', '#ef4444'],
        ['wmv', 'player', 'fa-film', '#ef4444'],
        ['flv', 'player', 'fa-film', '#ef4444'],
        ['webm', 'player', 'fa-film', '#ef4444'],
        ['m4v', 'player', 'fa-film', '#ef4444'],
        ['ts', 'player', 'fa-film', '#ef4444'],
        ['mp3', 'player', 'fa-music', '#8b5cf6'],
        ['m4a', 'player', 'fa-music', '#8b5cf6'],
        ['wav', 'player', 'fa-music', '#8b5cf6'],
        ['flac', 'player', 'fa-music', '#8b5cf6'],
        ['ogg', 'player', 'fa-music', '#8b5cf6'],
        ['aac', 'player', 'fa-music', '#8b5cf6'],
        ['wma', 'player', 'fa-music', '#8b5cf6'],
        ['opus', 'player', 'fa-music', '#8b5cf6'],
        ['pdf', 'viewer', 'fa-file-pdf', '#dc2626'],
        ['txt', 'viewer', 'fa-file-alt', '#6b7280'],
        ['exe', 'download', 'fa-windows', '#0ea5e9'],
        ['msi', 'download', 'fa-windows', '#0ea5e9'],
        ['zip', 'download', 'fa-file-archive', '#f59e0b'],
        ['rar', 'download', 'fa-file-archive', '#f59e0b'],
        ['7z', 'download', 'fa-file-archive', '#f59e0b'],
        ['iso', 'download', 'fa-compact-disc', '#10b981'],
        ['apk', 'download', 'fa-android', '#22c55e'],
        ['dmg', 'download', 'fa-apple', '#6b7280'],
        ['doc', 'download', 'fa-file-word', '#2563eb'],
        ['docx', 'download', 'fa-file-word', '#2563eb'],
        ['xls', 'download', 'fa-file-excel', '#16a34a'],
        ['xlsx', 'download', 'fa-file-excel', '#16a34a'],
        ['ppt', 'download', 'fa-file-powerpoint', '#ea580c'],
        ['pptx', 'download', 'fa-file-powerpoint', '#ea580c'],
        ['jpg', 'viewer', 'fa-image', '#ec4899'],
        ['jpeg', 'viewer', 'fa-image', '#ec4899'],
        ['png', 'viewer', 'fa-image', '#ec4899'],
        ['gif', 'viewer', 'fa-image', '#ec4899'],
        ['webp', 'viewer', 'fa-image', '#ec4899'],
        ['svg', 'viewer', 'fa-image', '#ec4899'],
        ['srt', 'download', 'fa-closed-captioning', '#f97316'],
        ['sub', 'download', 'fa-closed-captioning', '#f97316'],
        ['ass', 'download', 'fa-closed-captioning', '#f97316'],
    ];
    $stmtExt = $pdo->prepare("INSERT OR IGNORE INTO file_extensions (extension, handler, icon, color) VALUES (?, ?, ?, ?)");
    foreach ($defaultExts as $e) {
        $stmtExt->execute($e);
    }
    echo "✓ Default file extensions inserted.\n";

    // Default theme presets
    $darkCinemaTheme = json_encode([
        'colors' => [
            'bg_primary' => '#020617',
            'bg_secondary' => '#0F172A',
            'bg_card' => '#1E293B',
            'text_primary' => '#F1F5F9',
            'text_secondary' => '#94A3B8',
            'accent' => '#5D5CDE',
            'accent_hover' => '#4F46E5',
            'header_bg' => '#0F172A',
            'footer_bg' => '#020617',
            'link' => '#5D5CDE',
            'button_bg' => '#5D5CDE',
            'button_hover' => '#4F46E5',
            'button_text' => '#FFFFFF',
            'border' => '#334155',
        ],
        'fonts' => [
            'primary' => 'Tajawal',
            'heading' => 'Tajawal',
            'size_base' => '16px',
            'size_heading' => '24px',
            'weight_normal' => '400',
            'weight_heading' => '700',
        ],
        'layout' => [
            'content_width' => '1400px',
            'columns' => 4,
            'gap' => '1rem',
            'border_radius' => '12px',
            'card_shadow' => '0 4px 6px -1px rgba(0,0,0,0.3)',
        ],
        'buttons' => [
            'shape' => 'rounded',
            'size' => 'md',
            'shadow' => true,
            'hover_effect' => 'scale',
        ],
        'mode' => 'dark',
    ], JSON_UNESCAPED_UNICODE);

    $lightTheme = json_encode([
        'colors' => [
            'bg_primary' => '#F8FAFC',
            'bg_secondary' => '#FFFFFF',
            'bg_card' => '#FFFFFF',
            'text_primary' => '#1E293B',
            'text_secondary' => '#64748B',
            'accent' => '#5D5CDE',
            'accent_hover' => '#4F46E5',
            'header_bg' => '#FFFFFF',
            'footer_bg' => '#F8FAFC',
            'link' => '#5D5CDE',
            'button_bg' => '#5D5CDE',
            'button_hover' => '#4F46E5',
            'button_text' => '#FFFFFF',
            'border' => '#E2E8F0',
        ],
        'fonts' => [
            'primary' => 'Tajawal',
            'heading' => 'Tajawal',
            'size_base' => '16px',
            'size_heading' => '24px',
            'weight_normal' => '400',
            'weight_heading' => '700',
        ],
        'layout' => [
            'content_width' => '1400px',
            'columns' => 4,
            'gap' => '1rem',
            'border_radius' => '12px',
            'card_shadow' => '0 1px 3px rgba(0,0,0,0.1)',
        ],
        'buttons' => [
            'shape' => 'rounded',
            'size' => 'md',
            'shadow' => true,
            'hover_effect' => 'scale',
        ],
        'mode' => 'light',
    ], JSON_UNESCAPED_UNICODE);

    $stmtTheme = $pdo->prepare("INSERT OR IGNORE INTO themes (name, config, is_active, is_preset) VALUES (?, ?, ?, 1)");
    $stmtTheme->execute(['dark_cinema', $darkCinemaTheme, 1]);
    $stmtTheme->execute(['light_modern', $lightTheme, 0]);
    echo "✓ Default themes inserted.\n";

    // Create default admin user
    $checkAdmin = $pdo->query("SELECT COUNT(*) as cnt FROM users WHERE role = 'admin'")->fetch();
    if ($checkAdmin['cnt'] == 0) {
        $hash = password_hash('admin123', PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO users (username, password, full_name, role, status) VALUES (?, ?, ?, 'admin', 'active')")
            ->execute(['admin', $hash, 'مدير النظام']);
        echo "✓ Default admin created (admin / admin123)\n";
    }

    echo "\n✅ Database initialization complete!\n";
    echo "Database file: $dbPath\n";
    echo "Size: " . round(filesize($dbPath) / 1024, 1) . " KB\n";

} catch (PDOException $e) {
    echo "✗ FATAL ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
