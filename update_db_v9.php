<?php
require_once __DIR__ . '/vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/db/database.sqlite');
$pdo = $db->getPdo();

echo "Migrating database v9 (Adding users table)..." . PHP_EOL;

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT UNIQUE NOT NULL,
        password TEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    echo "Created 'users' table." . PHP_EOL;
} catch (PDOException $e) {
    echo "Error creating table: " . $e->getMessage() . PHP_EOL;
}

echo "Migration complete." . PHP_EOL;
