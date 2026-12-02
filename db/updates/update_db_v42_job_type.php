<?php
// Migration v42: Add job_type to export_jobs
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    $pdo->exec("ALTER TABLE export_jobs ADD COLUMN job_type TEXT DEFAULT 'audit'");
    echo "Migration v42 Complete (job_type column added to export_jobs).\n";
} catch (Exception $e) {
    echo "Migration v42 Info: " . $e->getMessage() . "\n";
}
