<?php
require __DIR__ . '/vendor/autoload.php';
use App\Database;

$dbFile = __DIR__ . '/db/database.sqlite';
$db = new Database($dbFile);
$pdo = $db->getPdo();

echo "Applying migration v3: Adding metrics to scan_history...\n";

try {
    // SQLite doesn't support adding multiple columns in one statement easily in older versions, 
    // but usually supports ADD COLUMN one by one.
    $pdo->exec("ALTER TABLE scan_history ADD COLUMN error_count INTEGER DEFAULT 0");
    $pdo->exec("ALTER TABLE scan_history ADD COLUMN warning_count INTEGER DEFAULT 0");
    
    echo "Migration v3 successful.\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
