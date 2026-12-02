<?php
/**
 * Migration v76: Add auth_test_url column to sites table.
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v76 (Site auth_test_url column)...\n";
    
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

    if (!isset($existingCols['auth_test_url'])) {
        $colDef = ($driver === 'mysql') ? "VARCHAR(768) DEFAULT NULL" : "TEXT DEFAULT NULL";
        $pdo->exec("ALTER TABLE sites ADD COLUMN auth_test_url {$colDef}");
        echo "Added column auth_test_url to sites table.\n";
    } else {
        echo "Column auth_test_url already exists in sites table.\n";
    }

    echo "Update v70 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
