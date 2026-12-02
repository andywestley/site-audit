<?php
/**
 * @file update_db_v42_worker_roles.php
 * @description Migration to add worker roles and fix export_jobs schema.
 */

$dbPath = __DIR__ . '/../database.sqlite';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "Starting Migration v42...\n";

try {
    // 1. Add 'worker_id' to 'export_jobs' if it doesn't exist
    $stmt = $db->query("PRAGMA table_info(export_jobs)");
    $cols = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $hasWorkerId = false;
    foreach ($cols as $col) {
        if ($col['name'] === 'worker_id') {
            $hasWorkerId = true;
            break;
        }
    }

    if (!$hasWorkerId) {
        echo "Adding 'worker_id' column to 'export_jobs'...\n";
        $db->exec("ALTER TABLE export_jobs ADD COLUMN worker_id TEXT");
    } else {
        echo "'worker_id' already exists in 'export_jobs'.\n";
    }

    // 2. Add 'role' to 'workers' if it doesn't exist
    $stmt = $db->query("PRAGMA table_info(workers)");
    $cols = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $hasRole = false;
    foreach ($cols as $col) {
        if ($col['name'] === 'role') {
            $hasRole = true;
            break;
        }
    }

    if (!$hasRole) {
        echo "Adding 'role' column to 'workers'...\n";
        $db->exec("ALTER TABLE workers ADD COLUMN role TEXT DEFAULT 'scanner'");
    } else {
        echo "'role' already exists in 'workers'.\n";
    }

    echo "Migration v42 completed successfully.\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
