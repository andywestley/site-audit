<?php
// db/migrate_unique_pages.php

require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;

// Initialize Database connection
try {
    $dbPath = __DIR__ . '/database.sqlite';
    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // Enable Foreign Keys to ensure ON DELETE CASCADE works if we rely on it, 
    // although we might handle cleanup manually to be safe.
    $pdo->exec("PRAGMA foreign_keys = ON;");
    
    echo "Connected to database: $dbPath\n";
} catch (Exception $e) {
    die("Database connection failed: " . $e->getMessage() . "\n");
}

try {
    $pdo->beginTransaction();

    // 1. CLEANUP DUPLICATES
    echo "Step 1: finding duplicates...\n";
    $sql = "
        SELECT site_id, url, COUNT(*) as c, MIN(id) as keep_id, GROUP_CONCAT(id) as all_ids
        FROM pages 
        GROUP BY site_id, url 
        HAVING c > 1
    ";
    
    $stmt = $pdo->query($sql);
    $duplicates = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $deletedCount = 0;
    
    if (count($duplicates) > 0) {
        echo "Found " . count($duplicates) . " URL groups with duplicates.\n";
        
        foreach ($duplicates as $dupe) {
            $keepId = $dupe['keep_id'];
            $allIds = explode(',', $dupe['all_ids']);
            $deleteIds = array_diff($allIds, [$keepId]);
            
            if (empty($deleteIds)) continue;
            
            $toDelete = implode(',', $deleteIds);
            
            // Delete duplicates (Cascades should handle issues/history if configured, but let's be explicit just in case)
            // Note: Schema says ON DELETE CASCADE for issues and scan_history.
            $pdo->exec("DELETE FROM pages WHERE id IN ($toDelete)");
            $deletedCount += count($deleteIds);
        }
        echo "Removed $deletedCount duplicate pages.\n";
    } else {
        echo "No duplicates found.\n";
    }

    // 2. MIGRATE SCHEMA
    echo "Step 2: Migrating schema to enforce UNIQUE constraint...\n";
    
    // Rename existing table
    $pdo->exec("ALTER TABLE pages RENAME TO pages_old");
    
    // Create new table with UNIQUE constraint
    // Copied from schema.sql but added UNIQUE(site_id, url)
    $createSql = "
    CREATE TABLE pages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        site_id INTEGER NOT NULL,
        url TEXT NOT NULL,
        status TEXT DEFAULT 'queued',
        last_checked DATETIME,
        FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE,
        UNIQUE(site_id, url)
    );";
    $pdo->exec($createSql);
    
    // Copy data back
    $pdo->exec("INSERT INTO pages (id, site_id, url, status, last_checked) 
                SELECT id, site_id, url, status, last_checked FROM pages_old");
    
    // Drop old table
    $pdo->exec("DROP TABLE pages_old");
    
    echo "Schema migration successful. UNIQUE(site_id, url) constraint added.\n";
    
    $pdo->commit();
    echo "Migration Complete.\n";
    
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
