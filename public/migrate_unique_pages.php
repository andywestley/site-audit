<?php
// public/migrate_unique_pages.php

require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;

// Simple authentication check or run confirmation
if (!isset($_GET['confirm']) || $_GET['confirm'] !== 'yes') {
    die("<h1>Database Migration</h1><p>This script will modify your database schema to prevent duplicate pages. It is recommended to back up your database first.</p><a href='?confirm=yes'>Click here to Confirm and Run Migration</a>");
}

echo "<pre>";

// Initialize Database connection
try {
    $dbPath = __DIR__ . '/../db/database.sqlite';
    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("PRAGMA foreign_keys = ON;");
    
    echo "Connected to database at $dbPath\n";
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
            
            // Delete duplicates (Cascades should handle issues/history if configured)
            $pdo->exec("DELETE FROM pages WHERE id IN ($toDelete)");
            $deletedCount += count($deleteIds);
        }
        echo "Removed $deletedCount duplicate pages.\n";
    } else {
        echo "No duplicates found.\n";
    }

    // 2. MIGRATE SCHEMA
    echo "Step 2: Migrating schema to enforce UNIQUE constraint...\n";
    
    // Check if UNIQUE constraint already exists to avoid error?
    // SQLite doesn't easily show constraints in PRAGMA without parsing.
    // We will assume if column count matches and we run this, we want to ensure it.
    // Rename existing table
    $pdo->exec("ALTER TABLE pages RENAME TO pages_old");
    
    // Create new table with UNIQUE constraint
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
    // Ensure we map columns correctly. OLD table might have issue_count if not updated yet, or might not.
    // We strictly select shared columns.
    // To be safe, we list columns.
    
    $pdo->exec("INSERT INTO pages (id, site_id, url, status, last_checked) 
                SELECT id, site_id, url, status, last_checked FROM pages_old");
    
    // Drop old table
    $pdo->exec("DROP TABLE pages_old");
    
    echo "Schema migration successful. UNIQUE(site_id, url) constraint added.\n";
    
    $pdo->commit();
    echo "Migration Complete.\n";
    echo "</pre>";
    echo '<p><a href="/">Return to Home</a></p>';
    
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
