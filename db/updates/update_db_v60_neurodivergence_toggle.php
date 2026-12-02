<?php
/**
 * Migration v60: Add Neurodivergence Engine Toggle
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v60 (Neurodivergence Engine Toggle)...\n";
    
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $columnExists = false;
    
    if ($driver === 'mysql') {
        $stmt = $pdo->query("SHOW COLUMNS FROM sites");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['Field'] === 'engines_neurodivergence') {
                $columnExists = true;
                break;
            }
        }
    } else {
        $stmt = $pdo->query("PRAGMA table_info(sites)");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['name'] === 'engines_neurodivergence') {
                $columnExists = true;
                break;
            }
        }
    }

    if (!$columnExists) {
        $pdo->exec("ALTER TABLE sites ADD COLUMN engines_neurodivergence INTEGER DEFAULT 1");
        echo "Added column engines_neurodivergence to sites table.\n";
    } else {
        echo "Column engines_neurodivergence already exists in sites table.\n";
    }

    echo "Update v60 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
