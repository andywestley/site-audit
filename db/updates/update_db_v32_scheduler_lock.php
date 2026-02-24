<?php
// Migration v32: Add Scheduler Lock to prevent race conditions
require_once __DIR__ . '/../../public/includes/init.php';
use App\Database;

$db = new Database(__DIR__ . '/../database.sqlite');
$pdo = $db->getPdo();

echo "Starting Migration v32: Adding Scheduler Lock column...\n";

try {
    $pdo->beginTransaction();

    // Check if column exists
    $schema = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='sites'")->fetchColumn();
    if (strpos($schema, 'scheduling_lock_at') === false) {
        echo "Adding 'scheduling_lock_at' column to sites table...\n";
        $pdo->exec("ALTER TABLE sites ADD COLUMN scheduling_lock_at DATETIME DEFAULT NULL");
    } else {
        echo "Column 'scheduling_lock_at' already exists.\n";
    }

    $pdo->commit();
    echo "Migration v32 Complete.\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Migration Failed: " . $e->getMessage() . "\n";
    exit(1);
}
