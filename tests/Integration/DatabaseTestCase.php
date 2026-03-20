<?php

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use PDO;
use App\Database;

abstract class DatabaseTestCase extends TestCase {
    protected PDO $pdo;
    protected Database $db;

    protected function setUp(): void {
        $this->dbPath = tempnam(sys_get_temp_dir(), 'fc_test_');
        $this->db = new Database($this->dbPath);
        $this->pdo = $this->db->getPdo();

        // Load schema
        $schema = file_get_contents(__DIR__ . '/../../db/schema.sql');
        $this->pdo->exec($schema);
    }

    protected function tearDown(): void {
        if (file_exists($this->dbPath)) {
            unlink($this->dbPath);
        }
    }
}
