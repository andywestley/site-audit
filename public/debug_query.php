<?php
require_once __DIR__ . '/../src/Database.php';

use App\Database;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

$siteId = 1; // Assuming site ID 1 for testing, or fetch first
$stmt = $pdo->query("SELECT id FROM sites LIMIT 1");
$siteId = $stmt->fetchColumn();

echo "Testing Query for Site ID: $siteId\n";

$sql = "SELECT p.url, COUNT(i.id) as issue_count
        FROM pages p 
        LEFT JOIN issues i ON p.id = i.page_id 
        WHERE p.site_id = ? 
        GROUP BY p.id";

$stmt = $pdo->prepare($sql);
$stmt->execute([$siteId]);
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Row Count: " . count($results) . "\n";
echo "First 5 Rows:\n";
foreach (array_slice($results, 0, 5) as $r) {
    print_r($r);
}

// Check for duplicates in result
$urls = array_column($results, 'url');
$counts = array_count_values($urls);
$dupes = array_filter($counts, function($c) { return $c > 1; });

if (!empty($dupes)) {
    echo "QUERY RETURNS DUPLICATES!\n";
    print_r($dupes);
} else {
    echo "Query returns unique IDs/URLs.\n";
}
