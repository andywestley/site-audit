<?php
// Migration v38: Metadata Penta-core
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    @$pdo->exec("ALTER TABLE pages ADD COLUMN og_score INTEGER");
    @$pdo->exec("ALTER TABLE pages ADD COLUMN og_details TEXT");
    echo "Migration v38 Complete.\n";
} catch (Exception $e) {
    echo "Migration v38 Info: " . $e->getMessage() . "\n";
}
