<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;
use App\SitemapParser;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

$site_id = $_GET['site_id'] ?? null;

if (!$site_id) {
    die("Site ID required");
}

// Fetch Site URL
$stmt = $pdo->prepare("SELECT * FROM sites WHERE id = ?");
$stmt->execute([$site_id]);
$site = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$site) {
    die("Site not found");
}

// Parse Sitemap
$parser = new SitemapParser($db);
try {
    $urls = $parser->parse($site['base_url']); // Assuming base_url is the sitemap URL
    
    // Insert Pages
    $stmt = $pdo->prepare("INSERT OR IGNORE INTO pages (site_id, url, status) VALUES (?, ?, ?)");
    foreach ($urls as $url) {
        $status = $parser->isExcluded($url) ? 'excluded' : 'new';
        // If it exists, we don't update status to excluded automatically unless we want to "clean" old ones?
        // INSERT OR IGNORE means existing ones keep their status.
        // User might want to re-classify existing ones? 
        // For now, let's stick to simple insert.
        $stmt->execute([$site_id, $url, $status]);
    }

    // Redirect to site report
    header("Location: site.php?id=" . $site_id);
    exit;

} catch (Exception $e) {
    die("Error parsing sitemap: " . $e->getMessage());
}
