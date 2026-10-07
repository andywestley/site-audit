<?php
/**
 * Migration v72: Add Export & AI Prompt Tool Toggles to Sites Table
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v72 (Export & AI Prompt Tool Toggles)...\n";
    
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

    $columnsToAdd = [
        'export_tools_enabled' => 'INTEGER DEFAULT 1',
        'export_ai_prompts_enabled' => 'INTEGER DEFAULT 1',
        'export_tickets_enabled' => 'INTEGER DEFAULT 1',
        'export_devtools_enabled' => 'INTEGER DEFAULT 1'
    ];

    foreach ($columnsToAdd as $colName => $colDef) {
        if (!isset($existingCols[$colName])) {
            $pdo->exec("ALTER TABLE sites ADD COLUMN $colName $colDef");
            echo "Added column $colName to sites table.\n";
        } else {
            echo "Column $colName already exists in sites table.\n";
        }
    }

    echo "Update v72 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
