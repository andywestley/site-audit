<?php
/**
 * Migration v79: Add wcag3_assertions to sites table.
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v79 (WCAG 3.0 Assertions)...\n";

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

    if (!isset($existingCols['wcag3_assertions'])) {
        $pdo->exec("ALTER TABLE sites ADD COLUMN wcag3_assertions TEXT DEFAULT NULL");
        echo "Added column wcag3_assertions to sites table.\n";
    } else {
        echo "Column wcag3_assertions already exists in sites table.\n";
    }

    echo "Update v79 completed successfully.\n";
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
