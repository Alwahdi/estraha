<?php
/**
 * Unified PDO SQLite Database Singleton
 * Replaces all mysqli connections across the entire CMS
 * 
 * Usage:
 *   $db = \App\Core\Database::getInstance()->getConnection();
 *   $stmt = $db->prepare("SELECT * FROM settings WHERE key = ?");
 *   $stmt->execute([$key]);
 *   $row = $stmt->fetch();
 */

namespace App\Core;

class Database
{
    private static $instance = null;
    private $pdo;
    private static $dbPath = null;

    private function __construct()
    {
        $path = self::getDbPath();
        $dir = dirname($path);
        
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        
        $this->pdo = new \PDO('sqlite:' . $path);
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
        $this->pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false);
        
        // SQLite performance optimizations
        $this->pdo->exec('PRAGMA journal_mode = WAL');
        $this->pdo->exec('PRAGMA synchronous = NORMAL');
        $this->pdo->exec('PRAGMA cache_size = -8000'); // 8MB cache
        $this->pdo->exec('PRAGMA temp_store = MEMORY');
        $this->pdo->exec('PRAGMA mmap_size = 268435456'); // 256MB mmap
        $this->pdo->exec('PRAGMA foreign_keys = ON');
    }

    /**
     * Get the database file path
     */
    public static function getDbPath(): string
    {
        if (self::$dbPath !== null) {
            return self::$dbPath;
        }
        
        // Check for config override
        $configPath = __DIR__ . '/../Config/config.php';
        if (file_exists($configPath)) {
            $config = require $configPath;
            if (is_array($config) && isset($config['db_path'])) {
                self::$dbPath = $config['db_path'];
                return self::$dbPath;
            }
        }
        
        // Default path
        self::$dbPath = dirname(__DIR__, 2) . '/storage/database/app.db';
        return self::$dbPath;
    }

    /**
     * Get singleton instance
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Get PDO connection
     */
    public function getConnection(): \PDO
    {
        return $this->pdo;
    }

    /**
     * Shortcut: execute a query and return statement
     */
    public function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * Shortcut: fetch single row
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $result = $this->query($sql, $params)->fetch();
        return $result ?: null;
    }

    /**
     * Shortcut: fetch all rows
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    /**
     * Shortcut: insert and return last ID
     */
    public function insert(string $sql, array $params = []): int
    {
        $this->query($sql, $params);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Execute within a transaction
     */
    public function transaction(callable $callback)
    {
        $this->pdo->beginTransaction();
        try {
            $result = $callback($this->pdo);
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Reset singleton (for testing)
     */
    public static function reset(): void
    {
        self::$instance = null;
        self::$dbPath = null;
    }
}
