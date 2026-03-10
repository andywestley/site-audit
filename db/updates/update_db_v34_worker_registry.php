<?php
// Migration v34: Worker Registry
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS workers (
        id TEXT PRIMARY KEY,
        hostname TEXT,
        pid INTEGER,
        last_heartbeat DATETIME DEFAULT CURRENT_TIMESTAMP,
        started_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    
    $stmt = $pdo->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES ('max_workers', '3')");
    $stmt->execute();
    echo "Migration v34 Complete.\n";
} catch (Exception $e) {
    echo "Migration v34 Info: " . $e->getMessage() . "\n";
}
