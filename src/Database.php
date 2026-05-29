<?php
/**
 * @file Database.php
 * @description Database wrapper with support for SQLite and MySQL.
 * @package Site Audit\Core
 * @author  Site Audit
 * @addtogroup App_Core
 */

namespace App;

use PDO;
use Exception;
require_once __DIR__ . '/../public/includes/env_loader.php';

/**
 * Database Management Class
 */
class Database {
    /** @var \PDO The underlying PDO connection. */
    protected $pdo;
    
    /** @var string The active database connection type ('sqlite' or 'mysql'). */
    protected $connectionType;

    /**
     * Database constructor.
     * 
     * @param string $sqliteDbPath Absolute path to the SQLite database file (fallback).
     */
    public function __construct($sqliteDbPath, ?PDO $pdoOverride = null) {
        if ($pdoOverride !== null) {
            $this->pdo = $pdoOverride;
            $this->connectionType = 'sqlite';
            return;
        }
        $this->connectionType = $_ENV['DB_CONNECTION'] ?? 'sqlite';

        if ($this->connectionType === 'mysql') {
            $this->connectMysql();
        } else {
            $this->connectSqlite($sqliteDbPath);
        }
    }
    
    protected function connectMysql() {
        $host = $_ENV['DB_HOST'] ?? '127.0.0.1';
        $port = $_ENV['DB_PORT'] ?? '3306';
        $db   = $_ENV['DB_DATABASE'] ?? 'site_audit';
        $user = $_ENV['DB_USERNAME'] ?? 'root';
        $pass = $_ENV['DB_PASSWORD'] ?? '';

        $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4";
        
        try {
            $this->pdo = new PDO($dsn, $user, $pass);
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->pdo->setAttribute(PDO::ATTR_TIMEOUT, 5);
            $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        } catch (Exception $e) {
            error_log("MySQL Connection Error: " . $e->getMessage());
            throw $e;
        }
    }

    protected function connectSqlite($dbPath) {
        $this->pdo = new PDO('sqlite:' . $dbPath);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_TIMEOUT, 5); // 5 seconds busy timeout
        
        // Concurrent access improvements
        $this->pdo->exec("PRAGMA journal_mode = WAL;");
        $this->pdo->exec("PRAGMA synchronous = NORMAL;");
        
        // Enable Foreign Keys for SQLite (Important for Cascading Deletes)
        $this->pdo->exec("PRAGMA foreign_keys = ON;");

        // Register REGEXP function for SQLite
        $this->pdo->sqliteCreateFunction('regexp', function($pattern, $value) {
            return (int)preg_match('/' . str_replace('/', '\/', $pattern) . '/i', $value);
        }, 2);
    }
    
    /**
     * Check if the active connection is MySQL.
     * @return bool
     */
    public function isMysql() {
        return $this->connectionType === 'mysql';
    }

    /**
     * Check if the active connection is SQLite.
     * @return bool
     */
    public function isSqlite() {
        return $this->connectionType === 'sqlite';
    }

    /**
     * Get the raw PDO instance.
     * 
     * @return \PDO
     */
    public function getPdo() {
        return $this->pdo;
    }

    /**
     * Execute a SQL query.
     * 
     * @param string $sql The SQL statement to prepare.
     * @param array $params Optional parameters to bind.
     * @return \PDOStatement
     */
    public function query($sql, $params = []) {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function getSetting(string $key): ?string {
        $stmt = $this->pdo->prepare("SELECT value FROM settings WHERE `key` = ?");
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return $val !== false ? $val : null;
    }
}
