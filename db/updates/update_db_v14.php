<?php
// Migration v14: Deduplication and Unique Index
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

echo "Starting Deduplication...\n";

// 1. Find duplicates
$stmt = $pdo->query("SELECT site_id, url, COUNT(*) as c FROM pages GROUP BY site_id, url HAVING c > 1");
$dupes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalDupes = 0;
foreach ($dupes as $d) {
    $totalDupes += ($d['c'] - 1);
}

if ($totalDupes > 0) {
    echo "Found $totalDupes duplicates. Removing...\n";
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
try {
    echo "Creating Unique Index...\n";
    @$pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_pages_site_url ON pages (site_id, url)");
    echo "Success: Unique Index enforced.\n";
} catch (Exception $e) {
    echo "Index info: " . $e->getMessage() . "\n";
}

echo "Database migration v14 completed.\n";
