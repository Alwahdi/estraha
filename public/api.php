<?php
/**
 * Standalone API Endpoint (SQLite)
 * Handles: /estraha/public/api.php?action=paths|media|search|recent|scan
 * Bypasses main router to avoid OPcache issues.
 */

ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

// Load full bootstrap (Config, Constants, Functions, Autoloader)
require_once __DIR__ . '/../bootstrap.php';

// Security check (custom for this standalone API if needed, but bootstrap handles most)
if (!defined('ROOT_LINK')) {
    echo json_encode(['error' => 'Bootstrap failed.']);
    exit;
}

// DB Connection (PDO SQLite)
$dbPath = __DIR__ . '/../storage/database/app.db';
try {
    $db = new PDO('sqlite:' . $dbPath);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $db->exec('PRAGMA journal_mode = WAL');
    $db->exec('PRAGMA foreign_keys = ON');
} catch (PDOException $e) {
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

// Route
$action = $_GET['action'] ?? '';

switch ($action) {
    case 'paths':
        handleGetPaths($db);
        break;
    case 'media':
        handleGetMedia($db);
        break;
    case 'search':
        handleSearch($db);
        break;
    case 'recent':
        handleRecent($db);
        break;
    case 'scan':
        handleScan($db);
        break;
    case 'background_scan':
        $scanner = new \App\Services\ScannerService();
        echo json_encode($scanner->backgroundScan());
        break;
    case 'tmdb_batch':
        handleTmdbBatch();
        break;
    case 'settings':
        handleGetSettings($db);
        break;
    default:
        echo json_encode(['error' => 'Invalid action. Use: paths, media, search, recent, scan, settings, background_scan']);
}

// ============================================
// ACTION HANDLERS
// ============================================

function handleGetPaths($db) {
    $stmt = $db->query("SELECT id, display_name as name, real_path, sort_order FROM paths WHERE is_active = 1 ORDER BY sort_order ASC, id ASC");
    $paths = $stmt->fetchAll();
    echo json_encode($paths);
}

function handleGetMedia($db) {
    $pathId = intval($_GET['path_id'] ?? 0);
    $page = max(1, intval($_GET['page'] ?? 1));
    $limit = min(100, max(1, intval($_GET['limit'] ?? 24)));
    $offset = ($page - 1) * $limit;

    if ($pathId > 0) {
        // Specific path
        $stmt = $db->prepare("SELECT mi.id, mi.filename, mi.relative_path, mi.file_ext, mi.file_size, mi.mime_type, mi.is_new, mi.created_at, p.display_name as path_name
                              FROM media_items mi 
                              JOIN paths p ON mi.path_id = p.id
                              WHERE mi.path_id = ? 
                              ORDER BY mi.filename ASC 
                              LIMIT ? OFFSET ?");
        $stmt->execute([$pathId, $limit, $offset]);
        $countStmt = $db->prepare("SELECT COUNT(*) as total FROM media_items WHERE path_id = ?");
        $countStmt->execute([$pathId]);
    } else {
        // Merged View (Top-Level Folders Only, Newest First)
        $stmt = $db->prepare("SELECT mi.id, mi.filename, mi.relative_path, mi.file_ext, mi.file_size, mi.mime_type, mi.is_new, mi.created_at, p.display_name as path_name
                              FROM media_items mi
                              JOIN paths p ON mi.path_id = p.id
                              WHERE p.is_active = 1 
                                AND mi.file_ext = 'folder' 
                                AND mi.relative_path NOT LIKE '/%/%'
                              ORDER BY mi.filename ASC 
                              LIMIT ? OFFSET ?");
        $stmt->execute([$limit, $offset]);
        $countStmt = $db->query("SELECT COUNT(*) as total FROM media_items mi JOIN paths p ON mi.path_id = p.id WHERE p.is_active = 1 AND mi.file_ext = 'folder' AND mi.relative_path NOT LIKE '/%/%'");
    }

    $rows = $stmt->fetchAll();
    $total = $countStmt->fetch()['total'];

    $items = [];
    foreach ($rows as $row) {
        $row['formatted_size'] = formatFileSize($row['file_size'] ?? 0);
        
        // Use MediaHelper
        $row['is_new'] = \App\Helpers\MediaHelper::isNew($row);
        $row['is_updated'] = \App\Helpers\MediaHelper::isUpdated($row);
        
        $pStmt = $db->prepare("SELECT real_path FROM paths WHERE display_name = ? LIMIT 1");
        $pStmt->execute([$row['path_name']]);
        $pData = $pStmt->fetch();
        $realBase = $pData ? rtrim($pData['real_path'], '/\\') : '';
        $fullPath = $realBase . $row['relative_path'];
        
        $row['encrypted_path'] = \App\Helpers\PathHelper::encrypt($fullPath);
        
        // Add centralized info
        $row['info'] = \App\Helpers\MediaHelper::getInfo($row['file_ext'] === 'folder' ? 'folder' : $row['filename']);
        $row['type'] = ($row['file_ext'] === 'folder') ? 'folder' : 'file';

        // Add thumbnail path
        $thumb = null;
        if ($row['file_ext'] === 'folder') {
            $thumb = \App\Helpers\MediaHelper::getThumbnail($fullPath, true);
        } else {
            // For files, use file-specific thumbnail (by extension type)
            $thumb = \App\Helpers\MediaHelper::getThumbnail($fullPath, false);
        }
        $row['thumbnail'] = $thumb;
        
        $items[] = $row;
    }

    echo json_encode([
        'items' => $items,
        'total' => intval($total),
        'page' => $page,
        'limit' => $limit,
        'has_more' => ($page * $limit) < $total
    ]);
}

function handleSearch($db) {
    $query = trim($_GET['q'] ?? '');
    $limit = min(50, max(1, intval($_GET['limit'] ?? 24)));

    if (empty($query)) {
        echo json_encode(['items' => [], 'total' => 0]);
        return;
    }

    $searchTerm = "%$query%";
    $stmt = $db->prepare("SELECT mi.id, mi.filename, mi.relative_path, mi.file_ext, mi.file_size, p.display_name as path_name, p.real_path
                          FROM media_items mi 
                          JOIN paths p ON mi.path_id = p.id 
                          WHERE mi.filename LIKE ? 
                          ORDER BY mi.filename ASC 
                          LIMIT ?");
    $stmt->execute([$searchTerm, $limit]);
    $rows = $stmt->fetchAll();

    $items = [];
    foreach ($rows as $row) {
        // Construct full path for encryption
        $realBase = rtrim($row['real_path'], '/\\');
        $fullPath = $realBase . $row['relative_path'];

        $row['encrypted_path'] = \App\Helpers\PathHelper::encrypt($fullPath);
        $row['formatted_size'] = formatFileSize($row['file_size'] ?? 0);
        $row['is_new'] = \App\Helpers\MediaHelper::isNew($row);
        $row['is_updated'] = \App\Helpers\MediaHelper::isUpdated($row);
        
        // Add info and type
        $row['info'] = \App\Helpers\MediaHelper::getInfo($row['file_ext'] === 'folder' ? 'folder' : $row['filename']);
        $row['type'] = ($row['file_ext'] === 'folder') ? 'folder' : 'file';

        // Add thumbnail
        if ($row['file_ext'] === 'folder') {
            $thumb = \App\Helpers\MediaHelper::getThumbnail($fullPath, true);
        } else {
            // For files, use file-specific thumbnail (by extension type)
            $thumb = \App\Helpers\MediaHelper::getThumbnail($fullPath, false);
        }
        $row['thumbnail'] = $thumb;

        $items[] = $row;
    }

    echo json_encode(['items' => $items, 'total' => count($items)]);
}

function handleRecent($db) {
    $limit = min(50, max(1, intval($_GET['limit'] ?? 12)));

    $stmt = $db->prepare("SELECT mi.id, mi.filename, mi.relative_path, mi.file_ext, mi.file_size, mi.created_at, p.display_name as path_name, p.real_path
                          FROM media_items mi 
                          JOIN paths p ON mi.path_id = p.id 
                          ORDER BY mi.created_at DESC 
                          LIMIT ?");
    $stmt->execute([$limit]);
    $rows = $stmt->fetchAll();

    $items = [];
    foreach ($rows as $row) {
        if ($row['file_ext'] === 'folder') continue; // Filter out folders per request

        $ext = strtolower(pathinfo($row['filename'], PATHINFO_EXTENSION));
        $imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'ico', 'tiff', 'tif'];
        if (in_array($ext, $imageExtensions)) continue;

        $realBase = rtrim($row['real_path'] ?? '', '/\\');
        $fullPath = $realBase . $row['relative_path'];

        $row['encrypted_path'] = \App\Helpers\PathHelper::encrypt($fullPath);
        $row['formatted_size'] = formatFileSize($row['file_size'] ?? 0);
        $row['is_new'] = \App\Helpers\MediaHelper::isNew($row);
        $row['is_updated'] = \App\Helpers\MediaHelper::isUpdated($row);
        $row['type'] = ($row['file_ext'] === 'folder') ? 'folder' : 'file';
        $row['info'] = \App\Helpers\MediaHelper::getInfo($row['file_ext'] === 'folder' ? 'folder' : $row['filename']);

        // Add thumbnail
        if ($row['file_ext'] === 'folder') {
            $row['thumbnail'] = \App\Helpers\MediaHelper::getThumbnail($fullPath, true);
        } else {
            // For files, use file-specific thumbnail (by extension type)
            $row['thumbnail'] = \App\Helpers\MediaHelper::getThumbnail($fullPath, false);
        }

        $items[] = $row;
    }

    echo json_encode($items);
}

function handleScan($db) {
    try {
        $scanner = new \App\Services\ScannerService();
        $stmt = $db->query("SELECT id, real_path, last_scanned_at FROM paths WHERE is_active = 1");
        $paths = $stmt->fetchAll();

        foreach ($paths as $path) {
            // Manual scan is always "full" and recursive
            $scanner->scanPath($path['id'], $path['real_path'], 0, true);
            
            // Update last_scanned_at
            $db->prepare("UPDATE paths SET last_scanned_at = datetime('now','localtime') WHERE id = ?")
               ->execute([$path['id']]);
        }

        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function handleGetSettings($db) {
    $stmt = $db->query("SELECT key, value FROM settings");
    $rows = $stmt->fetchAll();
    $settings = [];
    foreach ($rows as $row) {
        $settings[$row['key']] = $row['value'];
    }
    echo json_encode($settings);
}

// ============================================
// HELPERS
// ============================================

function handleTmdbBatch() {
    if (\App\Helpers\SettingsHelper::get('enable_tmdb', '1') !== '1') {
        echo json_encode(['results' => []]);
        exit;
    }
    // Get raw POST data
    $json = file_get_contents('php://input');
    $data = json_decode($json, true);
    $folders = $data['folders'] ?? [];

    if (empty($folders)) {
        echo json_encode(['results' => []]);
        return;
    }

    $service = new \App\Services\TmdbService();
    $results = [];

    foreach ($folders as $folderName) {
        // Use getInfo to get full metadata including poster, backdrop, rating
        $info = $service->getInfo($folderName);
        if ($info['found']) {
            $results[$folderName] = $info;
        } else {
            // Return null or basic info if not found, to update cache/state on frontend
            $results[$folderName] = null; 
        }
    }

    echo json_encode(['results' => $results]);
}

function formatFileSize($bytes) {
    if ($bytes == 0) return '0 B';
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = floor(log(max($bytes, 1), 1024));
    return round($bytes / pow(1024, $i), 2) . ' ' . $units[$i];
}
