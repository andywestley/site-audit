<?php
// Migration v15: Site backup
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

echo "Running Migration v15...\n";
$dbPath = realpath(__DIR__ . '/../database.sqlite');
$backupPath = __DIR__ . '/../database_backup_v15.sqlite';

if (!file_exists($backupPath)) {
    if (copy($dbPath, $backupPath)) {
        echo "Backup created at $backupPath\n";
    } else {
        echo "Backup failed (likely permissions).\n";
    }
} else {
    echo "Backup already exists. Moving on.\n";
}

echo "Migration v15 complete.\n";
