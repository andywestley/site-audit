<?php
/**
 * Migration v69: Add Site Authentication Columns (HTTP Basic Auth & Form Login)
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v69 (Site Authentication Columns)...\n";
    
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

    $colsToAdd = [
        'auth_type' => "VARCHAR(50) DEFAULT 'none'",
        'auth_username' => "VARCHAR(255) DEFAULT NULL",
        'auth_password' => "VARCHAR(255) DEFAULT NULL",
        'auth_login_url' => "VARCHAR(768) DEFAULT NULL",
        'auth_user_selector' => "VARCHAR(255) DEFAULT NULL",
        'auth_pass_selector' => "VARCHAR(255) DEFAULT NULL",
        'auth_submit_selector' => "VARCHAR(255) DEFAULT NULL"
    ];

    foreach ($colsToAdd as $colName => $colDef) {
        if (!isset($existingCols[$colName])) {
            $pdo->exec("ALTER TABLE sites ADD COLUMN {$colName} {$colDef}");
            echo "Added column {$colName} to sites table.\n";
        } else {
            echo "Column {$colName} already exists in sites table.\n";
        }
    }

    echo "Update v69 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
