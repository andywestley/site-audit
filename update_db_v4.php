<?php
require __DIR__ . '/vendor/autoload.php';
use App\Database;

$dbFile = __DIR__ . '/db/database.sqlite';
$db = new Database($dbFile);
$pdo = $db->getPdo();

echo "Applying migration v4: Adding settings table...\n";

try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
        )
    ");
    
    // Insert defaults if not exist
    $pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('worker_limit', '10')");
    $pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('scan_delay', '1')");
    
    echo "Migration v4 successful.\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
