<?php
/**
 * Manual Page Discovery.
 *
 * Ad-hoc utility for manual sitemap parsing and page discovery.
 * 
 * @package Site Audit\UI
 * @author  Site Audit
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/includes/env_loader.php';
use App\Database;
use App\SitemapParser;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

$site_id = $_GET['site_id'] ?? null;

if (!$site_id) {
    die("Site ID required");
}

$reportRepo = new \App\ReportRepository($db);
$pageRepo = new \App\PageRepository($db);

// Fetch Site URL
$site = $reportRepo->getSite((int)$site_id);

if (!$site) {
    die("Site not found");
}

// Parse Sitemap (only if sitemap mode)
if (($site['discovery_mode'] ?? 'sitemap') === 'sitemap') {
    $parser = new SitemapParser($db);
    try {
        $urls = $parser->parse($site['base_url']); // Assuming base_url is the sitemap URL
        
        // Insert Pages
        foreach ($urls as $url) {
            $status = $parser->isExcluded($url) ? 'excluded' : 'new';
            $pageRepo->insertNewPage((int)$site_id, $url, $status);
        }
    } catch (Exception $e) {
        die("Error parsing sitemap: " . $e->getMessage());
    }
}
