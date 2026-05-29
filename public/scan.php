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

// Fetch Site URL
$stmt = $pdo->prepare("SELECT * FROM sites WHERE id = ?");
$stmt->execute([$site_id]);
$site = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$site) {
    die("Site not found");
}

// Parse Sitemap (only if sitemap mode)
if (($site['discovery_mode'] ?? 'sitemap') === 'sitemap') {
    $parser = new SitemapParser($db);
    try {
        $urls = $parser->parse($site['base_url']); // Assuming base_url is the sitemap URL
        
        // Insert Pages
        $insertCmd = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
        $stmt = $pdo->prepare("$insertCmd INTO pages (site_id, url, status) VALUES (?, ?, ?)");
        foreach ($urls as $url) {
            $status = $parser->isExcluded($url) ? 'excluded' : 'new';
            $stmt->execute([$site_id, $url, $status]);
        }
    } catch (Exception $e) {
        die("Error parsing sitemap: " . $e->getMessage());
    }
}
