<?php
/**
 * Migration v58: Add NLP Thresholds and Rules Config columns to sites
 */
require_once __DIR__ . '/../../src/Database.php';

if (!isset($pdo)) {
    require_once __DIR__ . '/../../src/Database.php';
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();
}

try {
    echo "Starting database update v58 (NLP Thresholds and Rules Config)...\n";
    
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    
    $tablesAndColumns = [
        'content_max_nlp_issues' => 'INTEGER DEFAULT 20',
        'values_max_nlp_issues' => 'INTEGER DEFAULT 100',
        'content_rules_config' => 'TEXT DEFAULT NULL',
        'values_rules_config' => 'TEXT DEFAULT NULL'
    ];

    foreach ($tablesAndColumns as $column => $definition) {
        $columnExists = false;
        
        if ($driver === 'mysql') {
            $stmt = $pdo->query("SHOW COLUMNS FROM sites");
            $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($columns as $col) {
                if ($col['Field'] === $column) {
                    $columnExists = true;
                    break;
                }
            }
        } else {
            $stmt = $pdo->query("PRAGMA table_info(sites)");
            $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($columns as $col) {
                if ($col['name'] === $column) {
                    $columnExists = true;
                    break;
                }
            }
        }

        if (!$columnExists) {
            $pdo->exec("ALTER TABLE sites ADD COLUMN {$column} {$definition}");
            echo "Added column {$column} to sites table.\n";
        } else {
            echo "Column {$column} already exists in sites table.\n";
        }
    }

    echo "Update v58 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
