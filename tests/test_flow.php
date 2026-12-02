<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;
use App\Scanner;

echo "Starting Integration Test...\n";

// 1. Setup DB
$dbPath = __DIR__ . '/../db/database.sqlite';
if (!file_exists($dbPath)) {
    die("Database not found at $dbPath. Run init_db.php first.\n");
}
$db = new Database($dbPath);
$pdo = $db->getPdo();

// Clean up old test data
$pdo->exec("DELETE FROM sites WHERE name = 'Test Site'");

// 2. Add Site
echo "Adding test site...\n";
$stmt = $pdo->prepare("INSERT INTO sites (name, base_url, last_scan_date) VALUES (?, ?, DATETIME('now'))");
$stmt->execute(['Test Site', 'https://example.com/sitemap.xml']); // example.com might not have sitemap, but we just need site_id
$siteId = $pdo->lastInsertId();
echo "Site ID: $siteId\n";

// 3. Add Page (mock sitemap parsing)
echo "Adding test page...\n";
$testUrl = 'https://example.com';
$stmt = $pdo->prepare("INSERT INTO pages (site_id, url) VALUES (?, ?)");
$stmt->execute([$siteId, $testUrl]);
$pageId = $pdo->lastInsertId();
echo "Page ID: $pageId\n";

// 4. Run Scan
echo "Running scan on $testUrl...\n";
$scanner = new Scanner($db);
try {
    $scanner->scanPage($pageId, $testUrl);
    echo "Scan complete.\n";
} catch (Exception $e) {
    echo "Scan failed: " . $e->getMessage() . "\n";
}

// 5. Check Results
$stmt = $pdo->prepare("SELECT * FROM pages WHERE id = ?");
$stmt->execute([$pageId]);
$page = $stmt->fetch();
echo "Page Status: " . $page['status'] . "\n";

$stmt = $pdo->prepare("SELECT COUNT(*) FROM issues WHERE page_id = ?");
$stmt->execute([$pageId]);
$issues = $stmt->fetchColumn();
echo "Issues Found: $issues\n";

if ($page['status'] === 'scanned') {
    echo "SUCCESS: Integration test passed.\n";
} else {
    echo "FAILURE: Page status not updated.\n";
}
