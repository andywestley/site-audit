<?php
// Migration v3: Add metrics to scan_history
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    @$pdo->exec("ALTER TABLE scan_history ADD COLUMN error_count INTEGER DEFAULT 0");
    @$pdo->exec("ALTER TABLE scan_history ADD COLUMN warning_count INTEGER DEFAULT 0");
    echo "Migration v3 successful or columns already exist.\n";
} catch (Exception $e) {
    echo "Migration v3 info: " . $e->getMessage() . "\n";
}
