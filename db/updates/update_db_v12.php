<?php
// Migration v12: Issue status
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    @$pdo->exec("ALTER TABLE issues ADD COLUMN status TEXT DEFAULT 'active'");
    echo "Migration v12 successful or column already exists.\n";
} catch (Exception $e) {
    echo "Migration v12 info: " . $e->getMessage() . "\n";
}
