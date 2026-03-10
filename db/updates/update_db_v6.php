<?php
// Migration v6: Site frequency
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    @$pdo->exec("ALTER TABLE sites ADD COLUMN frequency TEXT DEFAULT 'hourly'");
    echo "Migration v6 successful or column already exists.\n";
} catch (Exception $e) {
    echo "Migration v6 info: " . $e->getMessage() . "\n";
}
