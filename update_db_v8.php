<?php
require_once __DIR__ . '/vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/db/database.sqlite');
$pdo = $db->getPdo();

echo "Migrating database v8 (Adding line_number)..." . PHP_EOL;

try {
    $pdo->exec("ALTER TABLE issues ADD COLUMN line_number INTEGER DEFAULT NULL");
    echo "Added 'line_number' column to 'issues' table." . PHP_EOL;
} catch (PDOException $e) {
    echo "Column 'line_number' might already exist: " . $e->getMessage() . PHP_EOL;
}

echo "Migration complete." . PHP_EOL;
