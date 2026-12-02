<?php
/**
 * @file backup_db.php
 * @description Safe CLI backup script using SQLite VACUUM INTO. 
 * Prevents WAL-related corruption by creating a clean snapshot.
 */

require_once __DIR__ . '/../vendor/autoload.php';

$dbPath = realpath(__DIR__ . '/../db/database.sqlite');
if (!$dbPath) {
    die("Database not found.\n");
}

$backupDir = dirname($dbPath) . '/backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0775, true);
}

$timestamp = date('Ymd_His');
$backupFile = $backupDir . "/database_backup_$timestamp.sqlite";

echo "Starting safe SQLite backup...\n";

try {
    // Connect to the active database
    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_TIMEOUT, 60); // 60 seconds timeout
    
    // Execute VACUUM INTO to create a safe, fully-consolidated backup
    // This is safe to run while the database is actively in use (WAL mode).
    $pdo->exec("VACUUM INTO '$backupFile'");
    
    echo "Success: Clean backup created at $backupFile\n";
    echo "Filesize: " . round(filesize($backupFile) / 1024 / 1024, 2) . " MB\n";
    
} catch (Exception $e) {
    echo "Error during backup: " . $e->getMessage() . "\n";
    exit(1);
}
