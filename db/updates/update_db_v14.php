<?php
// update_db_v14.php
// Remove duplicates from 'pages' table and add UNIQUE index

// $db IS AVAILABLE (provided by migrate.php)
$pdo = $db->getPdo();

echo "Starting Deduplication...\n";

// 1. Find duplicates
$stmt = $pdo->query("SELECT site_id, url, COUNT(*) as c FROM pages GROUP BY site_id, url HAVING c > 1");
$dupes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalDupes = 0;
foreach ($dupes as $d) {
    // echo " - Found {$d['c']} copies of {$d['url']} (Site {$d['site_id']})\n";
    $totalDupes += ($d['c'] - 1);
}

if ($totalDupes > 0) {
    echo "Found $totalDupes duplicates. Removing...\n";
    // Delete all except the one with MIN(id)
    $sql = "DELETE FROM pages 
            WHERE id NOT IN (
                SELECT MIN(id) 
                FROM pages 
                GROUP BY site_id, url
            )";
    $pdo->exec($sql);
    echo "Duplicates removed.\n";
} else {
    echo "No duplicates found.\n";
}

// 2. Add Unique Index
// Note: We cannot easily check if index exists in raw SQL without querying sqlite_master, 
// so IF NOT EXISTS is best.
try {
    echo "Creating Unique Index...\n";
    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_pages_site_url ON pages (site_id, url)");
    echo "Success: Unique Index 'idx_pages_site_url' enforced on (site_id, url).\n";
} catch (Exception $e) {
    echo "Error creating index: " . $e->getMessage() . "\n";
}

echo "Database migration v14 completed.\n";
