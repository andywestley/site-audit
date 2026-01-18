<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

$dbPath = __DIR__ . '/db/database.sqlite';
if (!file_exists($dbPath)) {
    die("Error: DB Not Found at $dbPath\n");
}

require_once __DIR__ . '/public/includes/init.php';
// Reset again just in case init.php disabled it
ini_set('display_errors', 1);

use App\Database;

echo "Connecting to $dbPath...\n";
$db = new Database($dbPath);
$pdo = $db->getPdo();

echo "1. Checking for duplicates...\n";
$stmt = $pdo->query("SELECT site_id, url, COUNT(*) as c FROM pages GROUP BY site_id, url HAVING c > 1");
if (!$stmt) {
    print_r($pdo->errorInfo());
    die("Query Failed\n");
}
$dupes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalDupes = 0;
foreach ($dupes as $d) {
    echo " - Found {$d['c']} copies of {$d['url']} (Site {$d['site_id']})\n";
    $totalDupes += ($d['c'] - 1);
}

if ($totalDupes > 0) {
    echo "\n2. Removing $totalDupes duplicates (keeping oldest ID)...\n";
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

echo "\n3. Creating Unique Index...\n";
try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_pages_site_url ON pages (site_id, url)");
    echo "Index 'idx_pages_site_url' created successfully.\n";
} catch (Exception $e) {
    echo "Failed to create index: " . $e->getMessage() . "\n";
}

echo "\nVerification:\n";
$stmt = $pdo->query("PRAGMA index_list('pages')");
$indices = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($indices as $idx) {
    echo " - " . $idx['name'] . " (Unique: " . $idx['unique'] . ")\n";
}
