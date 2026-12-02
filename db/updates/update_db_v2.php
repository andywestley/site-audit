<?php
// Migration v2: Add scan_history table
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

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
    echo "Migration v2 successful or table already exists.\n";
} catch (Exception $e) {
    echo "Migration v2 info: " . $e->getMessage() . "\n";
}
