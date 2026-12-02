<?php
/**
 * Migration v78: Add statement_third_party_systems to sites table.
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v78 (Site third-party systems)...\n";
    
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

    if (!isset($existingCols['statement_third_party_systems'])) {
        $colDef = "TEXT DEFAULT NULL";
        $pdo->exec("ALTER TABLE sites ADD COLUMN statement_third_party_systems {$colDef}");
        echo "Added column statement_third_party_systems to sites table.\n";
    } else {
        echo "Column statement_third_party_systems already exists in sites table.\n";
    }

    echo "Update v78 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
