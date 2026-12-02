<?php
// Migration v5: Site enabled flag
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    @$pdo->exec("ALTER TABLE sites ADD COLUMN enabled INTEGER DEFAULT 1");
    echo "Migration v5 successful or column already exists.\n";
} catch (Exception $e) {
    echo "Migration v5 info: " . $e->getMessage() . "\n";
}
