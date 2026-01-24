<?php
require __DIR__ . '/vendor/autoload.php';
use App\Database;

$dbFile = __DIR__ . '/db/database.sqlite';
$db = new Database($dbFile);
$pdo = $db->getPdo();

echo "Applying migration: Adding scan_history table...\n";

$sql = "
CREATE TABLE IF NOT EXISTS scan_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    page_id INTEGER NOT NULL,
    status_code INTEGER,
    success BOOLEAN,
    message TEXT,
    duration_ms INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(page_id) REFERENCES pages(id) ON DELETE CASCADE
);
";

try {
    $pdo->exec($sql);
    echo "Migration successful.\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
