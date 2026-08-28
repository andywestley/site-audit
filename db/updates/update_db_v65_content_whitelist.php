<?php
/**
 * Migration v65: Add Content Whitelist Column to Sites
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v65 (Content Whitelist Column)...\n";
    
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $whitelistExists = false;
    
    if ($driver === 'mysql') {
        $stmt = $pdo->query("SHOW COLUMNS FROM sites");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['Field'] === 'content_whitelist') {
                $whitelistExists = true;
                break;
            }
        }
    } else {
        $stmt = $pdo->query("PRAGMA table_info(sites)");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['name'] === 'content_whitelist') {
                $whitelistExists = true;
                break;
            }
        }
    }

    if (!$whitelistExists) {
        $pdo->exec("ALTER TABLE sites ADD COLUMN content_whitelist TEXT DEFAULT NULL");
        echo "Added column content_whitelist to sites table.\n";
    } else {
        echo "Column content_whitelist already exists in sites table.\n";
    }

    echo "Update v65 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
