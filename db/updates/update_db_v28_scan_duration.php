<?php
// Update DB v28: Add last_scan_duration to pages table
$pdo = new PDO('sqlite:' . __DIR__ . '/../../db/database.sqlite');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

try {
    // Add column if not exists
    $pdo->exec("ALTER TABLE pages ADD COLUMN last_scan_duration INTEGER DEFAULT NULL");
    echo "Added last_scan_duration column to pages table.\n";
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'duplicate column name') !== false) {
        echo "Column last_scan_duration already exists.\n";
    } else {
        die("Error adding column: " . $e->getMessage() . "\n");
    }
}
