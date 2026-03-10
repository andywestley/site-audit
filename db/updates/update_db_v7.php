<?php
// Migration v7: Issue criteria
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    @$pdo->exec("ALTER TABLE issues ADD COLUMN wcag_criteria TEXT DEFAULT NULL");
    echo "Migration v7 successful or column already exists.\n";
} catch (Exception $e) {
    echo "Migration v7 info: " . $e->getMessage() . "\n";
}
