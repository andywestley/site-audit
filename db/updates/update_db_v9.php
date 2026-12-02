<?php
// Migration v9: Site description
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    @$pdo->exec("ALTER TABLE sites ADD COLUMN description TEXT DEFAULT NULL");
    echo "Migration v9 successful or column already exists.\n";
} catch (Exception $e) {
    echo "Migration v9 info: " . $e->getMessage() . "\n";
}
