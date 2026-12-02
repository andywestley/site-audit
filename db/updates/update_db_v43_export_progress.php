<?php
/**
 * @file update_db_v43_export_progress.php
 * @description Migration to add progress tracking to export jobs and separate worker limits.
 */
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;

$dbPath = __DIR__ . '/../database.sqlite';
$db = new Database($dbPath);
$pdo = $db->getPdo();

try {
    $pdo->beginTransaction();

    // 1. Add progress column to export_jobs
    // Check if column exists first
    $res = $pdo->query("PRAGMA table_info(export_jobs)");
    $cols = $res->fetchAll(PDO::FETCH_ASSOC);
    $hasProgress = false;
    foreach ($cols as $c) {
        if ($c['name'] === 'progress') {
            $hasProgress = true;
            break;
        }
    }

    if (!$hasProgress) {
        $pdo->exec("ALTER TABLE export_jobs ADD COLUMN progress TEXT DEFAULT NULL");
        echo "Added 'progress' column to 'export_jobs'.\n";
    } else {
        echo "'progress' column already exists.\n";
    }

    // 2. Initialize new settings
    $settings = [
        'max_scanner_workers' => 3,
        'max_exporter_workers' => 1
    ];

    foreach ($settings as $key => $val) {
        $stmt = $pdo->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)");
        $stmt->execute([$key, $val]);
        echo "Initialized setting: $key = $val\n";
    }

    $pdo->commit();
    echo "Migration v43 completed successfully.\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
