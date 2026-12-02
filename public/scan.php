<?php
/**
 * Manual Page Discovery.
 *
 * Ad-hoc utility for manual sitemap parsing and page discovery.
 * 
 * @package Site Audit\UI
 * @author  Site Audit
 */

require_once __DIR__ . '/includes/init.php';
use App\Database;
use App\SitemapParser;

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();
$pdo = $db->getPdo();

$site_id = $_GET['site_id'] ?? null;

if (!$site_id) {
    abort404("Site ID is required.", "Site Not Specified", "bi-globe");
}

$reportRepo = new \App\ReportRepository($db);
$pageRepo = new \App\PageRepository($db);

// Fetch Site URL
$site = $reportRepo->getSite((int)$site_id);

if (!$site) {
    abort404("The site with ID #{$site_id} could not be found.", "Site Not Found", "bi-globe");
}

// Parse Sitemap (only if sitemap mode)
if (($site['discovery_mode'] ?? 'sitemap') === 'sitemap') {
    try {
        $syncService = new \App\SitemapSyncService($db);
        $result = $syncService->sync((int)$site_id, null, $site);
        if (!$result['success']) {
            die("Error parsing sitemap: " . ($result['error'] ?? 'Unknown error'));
        }
    } catch (Exception $e) {
        die("Error parsing sitemap: " . $e->getMessage());
    }
}
