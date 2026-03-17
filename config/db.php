<?php
/**
 * Unified Database Connection (SQLite)
 * This file provides both:
 *   - $pdo: PDO connection (preferred)
 *   - $conn: Legacy mysqli-compatible wrapper for backward compatibility
 * 
 * All new code should use $pdo directly.
 * Legacy code using $conn will work via the compatibility wrapper.
 */

// License check
if (file_exists(__DIR__ . '/../license/check.php')) {
    @require_once __DIR__ . '/../license/check.php';
}

// Prevent re-inclusion
if (defined('DB_CONNECTION_LOADED')) {
    return;
}
define('DB_CONNECTION_LOADED', true);

// Database path
define('DB_PATH', __DIR__ . '/../storage/database/app.db');

// Ensure database directory exists
$dbDir = dirname(DB_PATH);
if (!is_dir($dbDir)) {
    mkdir($dbDir, 0755, true);
}

// Create PDO SQLite connection
try {
    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    
    // Performance optimizations
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA synchronous = NORMAL');
    $pdo->exec('PRAGMA cache_size = -8000');
    $pdo->exec('PRAGMA temp_store = MEMORY');
    $pdo->exec('PRAGMA foreign_keys = ON');
    
} catch (PDOException $e) {
    error_log("SQLite connection failed: " . $e->getMessage());
    $pdo = null;
}

/**
 * Legacy Compatibility Wrapper
 * Wraps PDO to provide familiar $conn->query(), $conn->prepare(), etc.
 * Used by all legacy manager/*.php files
 */
class SQLiteCompat
{
    private $pdo;
    public $connect_error = null;
    public $connect_errno = 0;
    public $error = '';
    public $insert_id = 0;
    public $affected_rows = 0;

    public function __construct(?PDO $pdo)
    {
        $this->pdo = $pdo;
        if (!$pdo) {
            $this->connect_error = 'PDO SQLite connection failed';
            $this->connect_errno = 1;
        }
    }

    /**
     * Execute a query and return a result wrapper
     */
    public function query($sql)
    {
        if (!$this->pdo) return false;
        try {
            // Convert MySQL-specific syntax to SQLite
            $sql = $this->convertSQL($sql);
            $stmt = $this->pdo->query($sql);
            $this->affected_rows = $stmt->rowCount();
            $this->insert_id = $this->pdo->lastInsertId();
            $this->error = '';
            return new SQLiteResultCompat($stmt);
        } catch (PDOException $e) {
            $this->error = $e->getMessage();
            error_log("SQLite query error: " . $e->getMessage() . " | SQL: " . substr($sql, 0, 200));
            return false;
        }
    }

    /**
     * Prepare a statement
     */
    public function prepare($sql)
    {
        if (!$this->pdo) return false;
        try {
            $sql = $this->convertSQL($sql);
            $stmt = $this->pdo->prepare($sql);
            return new SQLiteStmtCompat($stmt, $this);
        } catch (PDOException $e) {
            $this->error = $e->getMessage();
            error_log("SQLite prepare error: " . $e->getMessage() . " | SQL: " . substr($sql, 0, 200));
            return false;
        }
    }

    /**
     * Escape a string (for legacy code)
     */
    public function real_escape_string($str)
    {
        // PDO doesn't need real_escape_string, but for compat:
        return str_replace("'", "''", $str);
    }

    /**
     * Set charset (no-op for SQLite)
     */
    public function set_charset($charset)
    {
        return true;
    }

    /**
     * Autocommit (no-op wrapper)
     */
    public function autocommit($mode)
    {
        return true;
    }

    /**
     * Begin transaction
     */
    public function begin_transaction()
    {
        if ($this->pdo) {
            return $this->pdo->beginTransaction();
        }
        return false;
    }

    /**
     * Commit transaction
     */
    public function commit()
    {
        if ($this->pdo) {
            return $this->pdo->commit();
        }
        return false;
    }

    /**
     * Rollback transaction
     */
    public function rollback()
    {
        if ($this->pdo) {
            return $this->pdo->rollBack();
        }
        return false;
    }

    /**
     * Close (no-op)
     */
    public function close()
    {
        return true;
    }

    /**
     * Get the underlying PDO instance
     */
    public function getPDO(): ?PDO
    {
        return $this->pdo;
    }

    /**
     * Convert MySQL-specific SQL to SQLite-compatible SQL
     */
    private function convertSQL($sql)
    {
        // Remove backticks (SQLite allows them but doesn't need them)
        // $sql = str_replace('`', '"', $sql); // Keep backticks, SQLite handles them

        // SHOW TABLES → SQLite equivalent
        if (preg_match('/^\s*SHOW\s+TABLES/i', $sql)) {
            return "SELECT name FROM sqlite_master WHERE type='table' ORDER BY name";
        }

        // SHOW CREATE TABLE → approximate
        if (preg_match('/^\s*SHOW\s+CREATE\s+TABLE\s+[`"]?(\w+)[`"]?/i', $sql, $m)) {
            return "SELECT sql as 'Create Table' FROM sqlite_master WHERE type='table' AND name='" . $m[1] . "'";
        }

        // SET SESSION ... → no-op
        if (preg_match('/^\s*SET\s+SESSION/i', $sql)) {
            return "SELECT 1";
        }

        // INSERT IGNORE → INSERT OR IGNORE
        $sql = preg_replace('/\bINSERT\s+IGNORE\b/i', 'INSERT OR IGNORE', $sql);

        // ON UPDATE CURRENT_TIMESTAMP → remove (handled at app level)
        $sql = preg_replace('/\s+ON\s+UPDATE\s+CURRENT_TIMESTAMP/i', '', $sql);

        // AUTO_INCREMENT → AUTOINCREMENT (handled by INTEGER PRIMARY KEY)
        $sql = preg_replace('/\bAUTO_INCREMENT\b/i', 'AUTOINCREMENT', $sql);

        // ENGINE=... → remove
        $sql = preg_replace('/\s*ENGINE\s*=\s*\w+/i', '', $sql);

        // CHARSET=... COLLATE=... → remove
        $sql = preg_replace('/\s*(DEFAULT\s+)?CHARSET\s*=\s*\w+/i', '', $sql);
        $sql = preg_replace('/\s*COLLATE\s*=?\s*\w+/i', '', $sql);

        // enum('a','b') → TEXT CHECK(column IN ('a','b'))
        // This is a best-effort conversion; complex enums may need manual fixes
        
        // LIMIT x,y (MySQL offset) → LIMIT y OFFSET x (SQLite)
        // Actually both MySQL and SQLite support "LIMIT count OFFSET offset"
        // MySQL also supports "LIMIT offset, count" which SQLite doesn't
        // Convert: LIMIT offset, count → LIMIT count OFFSET offset
        $sql = preg_replace_callback('/\bLIMIT\s+(\d+)\s*,\s*(\d+)/i', function($m) {
            return "LIMIT {$m[2]} OFFSET {$m[1]}";
        }, $sql);

        return $sql;
    }
}

/**
 * SQLite Result Wrapper (mimics mysqli_result)
 */
class SQLiteResultCompat
{
    private $stmt;
    private $rows = null;
    public $num_rows = 0;

    public function __construct(PDOStatement $stmt)
    {
        $this->stmt = $stmt;
        $this->rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $this->num_rows = count($this->rows);
    }

    public function fetch_assoc()
    {
        if (empty($this->rows)) return null;
        return array_shift($this->rows);
    }

    public function fetch_row()
    {
        $row = $this->fetch_assoc();
        return $row ? array_values($row) : null;
    }

    public function fetch_array($type = null)
    {
        return $this->fetch_assoc();
    }

    public function fetch_all($mode = null)
    {
        $result = $this->rows;
        $this->rows = [];
        return $result;
    }

    public function free()
    {
        $this->rows = [];
    }

    public function free_result()
    {
        $this->free();
    }

    public function data_seek($offset)
    {
        // Re-fetch is not possible, but we can fake it for simple cases
        return false;
    }
}

/**
 * SQLite Prepared Statement Wrapper (mimics mysqli_stmt)
 */
class SQLiteStmtCompat
{
    private $stmt;
    private $parent;
    private $params = [];
    private $result = null;

    public function __construct(PDOStatement $stmt, SQLiteCompat $parent)
    {
        $this->stmt = $stmt;
        $this->parent = $parent;
    }

    /**
     * Bind parameters (mimics mysqli bind_param)
     */
    public function bind_param($types, &...$vars)
    {
        $this->params = [];
        foreach ($vars as $i => &$v) {
            $this->params[$i + 1] = &$v;
        }
        return true;
    }

    /**
     * Execute the prepared statement
     */
    public function execute($params = null)
    {
        try {
            if ($params !== null) {
                $result = $this->stmt->execute($params);
            } elseif (!empty($this->params)) {
                // Bind the stored params
                foreach ($this->params as $i => &$v) {
                    $this->stmt->bindValue($i, $v);
                }
                $result = $this->stmt->execute();
            } else {
                $result = $this->stmt->execute();
            }
            return $result;
        } catch (PDOException $e) {
            error_log("SQLite stmt execute error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get result set
     */
    public function get_result()
    {
        return new SQLiteResultCompat($this->stmt);
    }

    /**
     * Close the statement
     */
    public function close()
    {
        $this->stmt->closeCursor();
        return true;
    }
}

// Create the global $conn wrapper for legacy compatibility
$conn = new SQLiteCompat($pdo);
