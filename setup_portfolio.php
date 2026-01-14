<?php
require_once __DIR__ . '/vendor/autoload.php';
use App\Database;
use App\SitemapParser;

$db = new Database(__DIR__ . '/db/database.sqlite');
$pdo = $db->getPdo();

echo "Clearing existing sites...\n";
$pdo->exec("DELETE FROM sites");
$pdo->exec("DELETE FROM pages");
$pdo->exec("DELETE FROM issues");
$pdo->exec("DELETE FROM scan_history");

echo "Inserting Accessibility Honeytrap...\n";
$name = "Inaccessible Honeytrap";
$sitemapUrl = "https://inaccessible.andrewwestley.co.uk/sitemap.xml";
$frequency = "cron"; // Continuous

// Insert Site
$stmt = $pdo->prepare("INSERT INTO sites (name, base_url, frequency, last_scan_date, enabled) VALUES (?, ?, ?, NULL, 1)");
$stmt->execute([$name, $sitemapUrl, $frequency]);
$site_id = $pdo->lastInsertId();

echo "Site ID: $site_id\n";
echo "Importing pages from sitemap...\n";

// Import Pages
$parser = new SitemapParser();
try {
    $urls = $parser->parse($sitemapUrl);
    echo "Found " . count($urls) . " URLs.\n";
    
    $stmt = $pdo->prepare("INSERT OR IGNORE INTO pages (site_id, url, status) VALUES (?, ?, 'queued')"); // Default to queued so worker picks them up immediately
    foreach ($urls as $url) {
        echo " - Adding $url\n";
        $stmt->execute([$site_id, $url]);
    }
} catch (Exception $e) {
    echo "Error parsing sitemap: " . $e->getMessage() . "\n";
}

echo "Setup complete. Please run the worker to start scanning.\n";
