<?php
/**
 * Migration v77: Add content_ignore_ugc and content_exclude_selectors to sites table.
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v77 (Content UGC exclusion settings)...\n";
    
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

    if (!isset($existingCols['content_ignore_ugc'])) {
        $colDef = ($driver === 'mysql') ? "INT DEFAULT 0" : "INTEGER DEFAULT 0";
        $pdo->exec("ALTER TABLE sites ADD COLUMN content_ignore_ugc {$colDef}");
        echo "Added column content_ignore_ugc to sites table.\n";
    } else {
        echo "Column content_ignore_ugc already exists in sites table.\n";
    }

    if (!isset($existingCols['content_exclude_selectors'])) {
        $colDef = "TEXT DEFAULT NULL";
        $pdo->exec("ALTER TABLE sites ADD COLUMN content_exclude_selectors {$colDef}");
        echo "Added column content_exclude_selectors to sites table.\n";
    } else {
        echo "Column content_exclude_selectors already exists in sites table.\n";
    }

    echo "Update v77 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
