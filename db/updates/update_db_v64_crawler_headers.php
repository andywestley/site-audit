<?php
/**
 * Migration v64: Add Crawler Headers Column to Sites
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v64 (Crawler Headers Column)...\n";
    
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $crawlerHeadersExists = false;
    
    if ($driver === 'mysql') {
        $stmt = $pdo->query("SHOW COLUMNS FROM sites");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['Field'] === 'crawler_headers') {
                $crawlerHeadersExists = true;
                break;
            }
        }
    } else {
        $stmt = $pdo->query("PRAGMA table_info(sites)");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['name'] === 'crawler_headers') {
                $crawlerHeadersExists = true;
                break;
            }
        }
    }

    if (!$crawlerHeadersExists) {
        if ($driver === 'mysql') {
            $pdo->exec("ALTER TABLE sites ADD COLUMN crawler_headers TEXT DEFAULT NULL");
        } else {
            $pdo->exec("ALTER TABLE sites ADD COLUMN crawler_headers TEXT DEFAULT NULL");
        }
        echo "Added column crawler_headers to sites table.\n";
    } else {
        echo "Column crawler_headers already exists in sites table.\n";
    }

    echo "Update v64 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
