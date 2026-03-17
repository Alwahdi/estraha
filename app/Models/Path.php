<?php

namespace App\Models;

use App\Core\Database;

class Path
{
    public static function getAllActive()
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->query("SELECT * FROM paths WHERE is_active = 1 ORDER BY sort_order ASC");
        return $stmt->fetchAll();
    }

    public static function getById($id)
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT * FROM paths WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public static function getAll()
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->query("SELECT * FROM paths ORDER BY sort_order ASC, id ASC");
        return $stmt->fetchAll();
    }

    public static function create($data)
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("INSERT INTO paths (real_path, display_name, is_active, sort_order, thumbnail) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([
            $data['real_path'],
            $data['display_name'] ?? basename($data['real_path']),
            $data['is_active'] ?? 1,
            $data['sort_order'] ?? 0,
            $data['thumbnail'] ?? null,
        ]);
        return $db->lastInsertId();
    }

    public static function update($id, $data)
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("UPDATE paths SET real_path = ?, display_name = ?, is_active = ?, sort_order = ?, thumbnail = ?, updated_at = datetime('now','localtime') WHERE id = ?");
        return $stmt->execute([
            $data['real_path'],
            $data['display_name'],
            $data['is_active'] ?? 1,
            $data['sort_order'] ?? 0,
            $data['thumbnail'] ?? null,
            $id,
        ]);
    }

    public static function delete($id)
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("DELETE FROM paths WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public static function toggleActive($id)
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("UPDATE paths SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
