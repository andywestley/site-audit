<?php
/**
 * Migration v75: Add Site-by-Site Excluded Extensions and Migrate from Global Settings
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();

    echo "Starting database update v75 (Site Excluded Extensions)...\n";
    
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $columnExists = false;
    
    if ($driver === 'mysql') {
        $stmt = $pdo->query("SHOW COLUMNS FROM sites");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['Field'] === 'excluded_extensions') {
                $columnExists = true;
                break;
            }
        }
    } else {
        $stmt = $pdo->query("PRAGMA table_info(sites)");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['name'] === 'excluded_extensions') {
                $columnExists = true;
                break;
            }
        }
    }

    if (!$columnExists) {
        $pdo->exec("ALTER TABLE sites ADD COLUMN excluded_extensions TEXT DEFAULT NULL");
        echo "Added column excluded_extensions to sites table.\n";
    } else {
        echo "Column excluded_extensions already exists in sites table.\n";
    }

    // Migrate existing global settings to existing sites where column is currently null
    $globalExclusions = null;
    try {
        $stmt = $pdo->query("SELECT value FROM settings WHERE `key` = 'excluded_extensions'");
        $val = $stmt ? $stmt->fetchColumn() : null;
        if ($val && trim($val) !== '') {
            $globalExclusions = trim($val);
        }
    } catch (Exception $e) {
        // Settings table or key may not exist
    }

    if ($globalExclusions !== null) {
        $upd = $pdo->prepare("UPDATE sites SET excluded_extensions = ? WHERE excluded_extensions IS NULL OR excluded_extensions = ''");
        $upd->execute([$globalExclusions]);
        $migratedCount = $upd->rowCount();
        echo "Migrated global excluded_extensions ('$globalExclusions') to $migratedCount site(s).\n";
    } else {
        echo "No global excluded_extensions found to migrate.\n";
    }

    echo "Update v75 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
