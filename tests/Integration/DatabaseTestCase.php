<?php

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use PDO;
use App\Database;

abstract class DatabaseTestCase extends TestCase {
    protected PDO $pdo;
    protected Database $db;

    protected function setUp(): void {
        // Use an in-memory SQLite database for testing
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec("PRAGMA foreign_keys = ON;");

        // Load schema
        $schema = file_get_contents(__DIR__ . '/../../db/schema.sql');
        // Split by semicolon to run multiple statements if needed, 
        // though exec() usually handles multiple statements for SQLite if they don't return results.
        $this->pdo->exec($schema);

        // We wrap it in our Database class if needed, but repositories usually take PDO directly.
        $this->db = new Database(':memory:');
        // Actually, we should probably share the same PDO instance.
        // But Database.php creates its own. Let's assume for Repository tests we just use the PDO.
    }
}
