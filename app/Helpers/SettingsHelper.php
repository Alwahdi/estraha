<?php

namespace App\Helpers;

use App\Core\Database;

class SettingsHelper
{
    private static $settings = null;

    public static function load()
    {
        if (self::$settings !== null) {
            return;
        }

        self::$settings = [];
        try {
            $db = Database::getInstance()->getConnection();
            $stmt = $db->query("SELECT `key`, `value` FROM settings");
            $rows = $stmt->fetchAll();
            foreach ($rows as $row) {
                self::$settings[$row['key']] = $row['value'];
            }
        } catch (\Throwable $e) {
            // Fallback empty or log error if needed
        }
    }

    public static function get($key, $default = null)
    {
        self::load();
        return self::$settings[$key] ?? $default;
    }

    public static function getAll()
    {
        self::load();
        return self::$settings;
    }
}
