<?php
/**
 * Migration v54: Add Journey Engine Toggle
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v54 (Journey Engine Toggle)...\n";
    
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $columnExists = false;
    
    if ($driver === 'mysql') {
        $stmt = $pdo->query("SHOW COLUMNS FROM sites");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['Field'] === 'engines_journey') {
                $columnExists = true;
                break;
            }
        }
    } else {
        $stmt = $pdo->query("PRAGMA table_info(sites)");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['name'] === 'engines_journey') {
                $columnExists = true;
                break;
            }
        }
    }

    if (!$columnExists) {
        $pdo->exec("ALTER TABLE sites ADD COLUMN engines_journey INTEGER DEFAULT 1");
        echo "Added column engines_journey to sites table.\n";
    } else {
        echo "Column engines_journey already exists in sites table.\n";
    }

    echo "Update v54 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
