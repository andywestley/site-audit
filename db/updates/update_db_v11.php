<?php
// Migration v11: Scan history metrics
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

echo "Updating database to v11...\n";

// Add error_count and warning_count to scan_history
try {
    @$pdo->exec("ALTER TABLE scan_history ADD COLUMN error_count INTEGER DEFAULT 0");
    echo "Added error_count column or it exists.\n";
} catch (Exception $e) {
    echo "error_count info: " . $e->getMessage() . "\n";
}

try {
    @$pdo->exec("ALTER TABLE scan_history ADD COLUMN warning_count INTEGER DEFAULT 0");
    echo "Added warning_count column or it exists.\n";
} catch (Exception $e) {
    echo "warning_count info: " . $e->getMessage() . "\n";
}

echo "Database updated to v11 successfully.\n";
