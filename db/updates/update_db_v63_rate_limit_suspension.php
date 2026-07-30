<?php
/**
 * Migration v63: Add Rate Limit & Suspension Columns
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v63 (Rate Limit Suspension Columns)...\n";
    
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $rateLimitedExists = false;
    $suspensionReasonExists = false;
    
    if ($driver === 'mysql') {
        $stmt = $pdo->query("SHOW COLUMNS FROM sites");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['Field'] === 'rate_limited') {
                $rateLimitedExists = true;
            }
            if ($col['Field'] === 'suspension_reason') {
                $suspensionReasonExists = true;
            }
        }
    } else {
        $stmt = $pdo->query("PRAGMA table_info(sites)");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['name'] === 'rate_limited') {
                $rateLimitedExists = true;
            }
            if ($col['name'] === 'suspension_reason') {
                $suspensionReasonExists = true;
            }
        }
    }

    if (!$rateLimitedExists) {
        if ($driver === 'mysql') {
            $pdo->exec("ALTER TABLE sites ADD COLUMN rate_limited INT DEFAULT 0");
        } else {
            $pdo->exec("ALTER TABLE sites ADD COLUMN rate_limited INTEGER DEFAULT 0");
        }
        echo "Added column rate_limited to sites table.\n";
    } else {
        echo "Column rate_limited already exists in sites table.\n";
    }

    if (!$suspensionReasonExists) {
        if ($driver === 'mysql') {
            $pdo->exec("ALTER TABLE sites ADD COLUMN suspension_reason VARCHAR(255) DEFAULT NULL");
        } else {
            $pdo->exec("ALTER TABLE sites ADD COLUMN suspension_reason TEXT DEFAULT NULL");
        }
        echo "Added column suspension_reason to sites table.\n";
    } else {
        echo "Column suspension_reason already exists in sites table.\n";
    }

    echo "Update v63 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
