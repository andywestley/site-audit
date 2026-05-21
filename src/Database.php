<?php
/**
 * @file Database.php
 * @description SQLite database wrapper with foreign key and regex support.
 * @package Site Audit\Core
 * @author  Site Audit
 * @addtogroup App_Core
 */

namespace App;

use PDO;

/**
 * Database Management Class
 */
class Database {
    /** @var \PDO The underlying PDO connection. */
    protected $pdo;

    /**
     * Database constructor.
     * 
     * @param string $dbPath Absolute path to the SQLite database file.
     */
    public function __construct($dbPath) {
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
}
