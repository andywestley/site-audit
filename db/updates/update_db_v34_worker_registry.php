<?php
require_once __DIR__ . '/../../public/includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/../database.sqlite');
$pdo = $db->getPdo();

echo "Starting Migration v34: Worker Registry Table...\n";

try {
    $pdo->beginTransaction();

    // 1. Create workers table
    $pdo->exec("CREATE TABLE IF NOT EXISTS workers (
        id TEXT PRIMARY KEY,
        hostname TEXT,
        pid INTEGER,
        last_heartbeat DATETIME DEFAULT CURRENT_TIMESTAMP,
        started_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    echo "Created 'workers' table.\n";

    // 2. Add setting for max concurrent workers
    $stmt = $pdo->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES ('max_workers', '3')");
    $stmt->execute();
    echo "Ensured 'max_workers' setting exists (Default: 3).\n";

    $pdo->commit();
    echo "Migration v34 Complete.\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Migration Failed: " . $e->getMessage() . "\n";
    exit(1);
}
