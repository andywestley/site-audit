<?php
/**
 * Migration v70: Add Dedicated Sitemap URL Column to Sites Table
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v70 (Dedicated Sitemap URL Column)...\n";
    
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $existingCols = [];
    
    if ($driver === 'mysql') {
        $stmt = $pdo->query("SHOW COLUMNS FROM sites");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            $existingCols[$col['Field']] = true;
        }
    } else {
        $stmt = $pdo->query("PRAGMA table_info(sites)");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            $existingCols[$col['name']] = true;
        }
    }

    if (!isset($existingCols['sitemap_url'])) {
        $pdo->exec("ALTER TABLE sites ADD COLUMN sitemap_url VARCHAR(768) DEFAULT NULL");
        echo "Added column sitemap_url to sites table.\n";
    } else {
        echo "Column sitemap_url already exists in sites table.\n";
    }

    echo "Update v70 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
