<?php

namespace App;

use PDO;

class Database {
    private $pdo;

    public function __construct($dbPath) {
        $this->pdo = new PDO('sqlite:' . $dbPath);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // Enable Foreign Keys for SQLite (Important for Cascading Deletes)
        $this->pdo->exec("PRAGMA foreign_keys = ON;");
    }

    public function getPdo() {
        return $this->pdo;
    }

    public function query($sql, $params = []) {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }
}
