<?php
// Migration v23: Target Compliance
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    @$pdo->exec("ALTER TABLE sites ADD COLUMN target_version TEXT DEFAULT '2.2'");
    @$pdo->exec("ALTER TABLE sites ADD COLUMN target_level TEXT DEFAULT 'AA'");
    echo "Migration v23 Complete or columns exist.\n";
} catch (Exception $e) {
    echo "Info: " . $e->getMessage() . "\n";
}
