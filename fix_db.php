<?php
require_once 'public/includes/init.php';
use App\Database;

try {
    $dbPath = __DIR__ . '/db/database.sqlite';
    echo "Connecting to DB at: $dbPath\n";
    $db = new Database($dbPath);
    $pdo = $db->getPdo();

    $schemaFile = __DIR__ . '/db/schema.sql';
    echo "Reading schema from: $schemaFile\n";
    $sql = file_get_contents($schemaFile);

    echo "Executing schema...\n";
    $pdo->exec($sql);
    echo "Schema applied successfully.\n";

    // Verify tables
    $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
    echo "Tables now in DB: " . implode(', ', $tables) . "\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
