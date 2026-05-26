<?php
/**
 * Migration v53: Add Granular Engine Configuration Toggles
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v53 (Granular Engine Toggles)...\n";
    
    $tablesAndColumns = [
        'engines_static' => 'INTEGER DEFAULT 1',
        'engines_metadata' => 'INTEGER DEFAULT 1',
        'engines_content' => 'INTEGER DEFAULT 1',
        'engines_heuristics' => 'INTEGER DEFAULT 1',
        'engines_lighthouse' => 'INTEGER DEFAULT 1'
    ];

    foreach ($tablesAndColumns as $column => $definition) {
        $stmt = $pdo->query("PRAGMA table_info(sites)");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $columnExists = false;
        foreach ($columns as $col) {
            if ($col['name'] === $column) {
                $columnExists = true;
                break;
            }
        }

        if (!$columnExists) {
            $pdo->exec("ALTER TABLE sites ADD COLUMN {$column} {$definition}");
            echo "Added column {$column} to sites table.\n";
        } else {
            echo "Column {$column} already exists in sites table.\n";
        }
    }

    echo "Update v53 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
