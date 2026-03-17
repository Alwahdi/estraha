<?php

namespace App\Models;

use App\Core\Database;

class Media
{
    public static function create($data)
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("INSERT INTO media_items (path_id, filename, relative_path, file_ext, file_size, mime_type, thumbnail, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, datetime('now','localtime'))");
        $stmt->execute([
            $data['path_id'],
            $data['filename'],
            $data['relative_path'],
            $data['file_ext'] ?? strtolower(pathinfo($data['filename'], PATHINFO_EXTENSION)),
            $data['file_size'] ?? 0,
            $data['mime_type'] ?? '',
            $data['thumbnail'] ?? null,
        ]);
        return $db->lastInsertId();
    }

    public static function exists($path_id, $relative_path)
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT id FROM media_items WHERE path_id = ? AND relative_path = ? LIMIT 1");
        $stmt->execute([$path_id, $relative_path]);
        return $stmt->fetch() !== false;
    }
    
    public static function getByPathId($path_id, $page = 1, $limit = 24)
    {
        $db = Database::getInstance()->getConnection();
        $offset = ($page - 1) * $limit;
        $stmt = $db->prepare("SELECT * FROM media_items WHERE path_id = ? ORDER BY filename ASC LIMIT ? OFFSET ?");
        $stmt->execute([$path_id, $limit, $offset]);
        return $stmt->fetchAll();
    }

    public static function search($query, $limit = 24)
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT mi.*, p.display_name as path_name, p.real_path FROM media_items mi JOIN paths p ON mi.path_id = p.id WHERE mi.filename LIKE ? ORDER BY mi.filename ASC LIMIT ?");
        $stmt->execute(["%$query%", $limit]);
        return $stmt->fetchAll();
    }

    public static function getRecent($limit = 12)
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT mi.*, p.display_name as path_name, p.real_path FROM media_items mi JOIN paths p ON mi.path_id = p.id ORDER BY mi.created_at DESC LIMIT ?");
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    }

    public static function countByPathId($path_id)
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT COUNT(*) as total FROM media_items WHERE path_id = ?");
        $stmt->execute([$path_id]);
        $row = $stmt->fetch();
        return $row ? $row['total'] : 0;
    }

    public static function getMergedMedia($page = 1, $limit = 24)
    {
        $db = Database::getInstance()->getConnection();
        $offset = ($page - 1) * $limit;
        
        // Fetch items from all active paths
        $sql = "SELECT mi.*, p.display_name as path_name, p.real_path 
                FROM media_items mi 
                JOIN paths p ON mi.path_id = p.id 
                WHERE p.is_active = 1 
                ORDER BY mi.created_at DESC 
                LIMIT ? OFFSET ?";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([$limit, $offset]);
        return $stmt->fetchAll();
    }

    public static function countMergedMedia()
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->query("SELECT COUNT(*) as total FROM media_items mi JOIN paths p ON mi.path_id = p.id WHERE p.is_active = 1");
        $row = $stmt->fetch();
        return $row ? $row['total'] : 0;
    }

    public static function delete($id)
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("DELETE FROM media_items WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public static function deleteByPathId($path_id)
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("DELETE FROM media_items WHERE path_id = ?");
        return $stmt->execute([$path_id]);
    }
}
