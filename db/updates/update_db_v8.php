<?php
// Migration v8: Issue line number
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    @$pdo->exec("ALTER TABLE issues ADD COLUMN line_number INTEGER DEFAULT NULL");
    echo "Migration v8 successful or column already exists.\n";
} catch (Exception $e) {
    echo "Migration v8 info: " . $e->getMessage() . "\n";
}
