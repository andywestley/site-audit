<?php
// Migration v24: Trinity Model
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

echo "Starting Migration v24: Trinity Model Source Types...\n";

try {
    @$pdo->exec("ALTER TABLE issues ADD COLUMN source_type TEXT DEFAULT 'static'");
    echo "Migration v24 Complete or column already exists.\n";
} catch (Exception $e) {
    echo "Info: " . $e->getMessage() . "\n";
}
