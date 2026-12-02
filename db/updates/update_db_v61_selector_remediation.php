<?php
/**
 * Migration v61: Add CSS Selector to Remediation Rules
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v61 (CSS Selector Remediation)...\n";
    
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $columnExists = false;
    
    if ($driver === 'mysql') {
        $stmt = $pdo->query("SHOW COLUMNS FROM remediation_rules");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['Field'] === 'css_selector') {
                $columnExists = true;
                break;
            }
        }
    } else {
        $stmt = $pdo->query("PRAGMA table_info(remediation_rules)");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['name'] === 'css_selector') {
                $columnExists = true;
                break;
            }
        }
    }

    if (!$columnExists) {
        $pdo->exec("ALTER TABLE remediation_rules ADD COLUMN css_selector TEXT DEFAULT NULL");
        echo "Added column css_selector to remediation_rules table.\n";
    } else {
        echo "Column css_selector already exists in remediation_rules table.\n";
    }

    echo "Update v61 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
