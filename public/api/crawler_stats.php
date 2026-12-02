<?php
/**
 * @file crawler_stats.php
 * @description API for retrieving real-time metrics, history, and page status counts for the Discovery Crawler.
 * 
 * @package Site Audit\API\Monitor
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;

$auth = getAuth();
$auth->requireLogin();

header('Content-Type: application/json');

$db = getDatabase();
$pdo = $db->getPdo();

try {
    // 1. Get currently active crawler run
    $stmtActive = $pdo->query("
        SELECT cr.*, s.name as site_name, s.base_url as site_url
        FROM crawler_runs cr 
        JOIN sites s ON cr.site_id = s.id 
        WHERE cr.status = 'running' 
        ORDER BY cr.started_at DESC 
        LIMIT 1
    ");
    $activeRun = $stmtActive->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($activeRun) {
        $activeRun['elapsed'] = time() - strtotime($activeRun['started_at'] . ' UTC');
    }

    // 2. Get recent crawls (completed or failed)
    $stmtHistory = $pdo->query("
        SELECT cr.*, s.name as site_name, s.base_url as site_url
        FROM crawler_runs cr 
        JOIN sites s ON cr.site_id = s.id 
        WHERE cr.status != 'running' 
        ORDER BY cr.completed_at DESC 
        LIMIT 20
    ");
    $history = $stmtHistory->fetchAll(PDO::FETCH_ASSOC) ?: [];

    foreach ($history as &$run) {
        if ($run['completed_at'] && $run['started_at']) {
            $run['duration'] = strtotime($run['completed_at'] . ' UTC') - strtotime($run['started_at'] . ' UTC');
        } else {
            $run['duration'] = 0;
        }
    }

    // 3. Get page discovery breakdown by site & status
    $stmtBreakdown = $pdo->query("
        SELECT p.site_id, s.name as site_name, p.status, count(*) as cnt 
        FROM pages p 
        JOIN sites s ON p.site_id = s.id 
        GROUP BY p.site_id, p.status
        ORDER BY s.name ASC
    ");
    $breakdownRaw = $stmtBreakdown->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // Pivot breakdown data by site
    $siteStats = [];
    foreach ($breakdownRaw as $row) {
        $sid = $row['site_id'];
        if (!isset($siteStats[$sid])) {
            $siteStats[$sid] = [
                'site_id' => $sid,
                'site_name' => $row['site_name'],
                'new' => 0,
                'queued' => 0,
                'processing' => 0,
                'scanned' => 0,
                'excluded' => 0,
                'discovered' => 0,
                'total' => 0
            ];
        }
        $statusKey = $row['status'];
        if (array_key_exists($statusKey, $siteStats[$sid])) {
            $siteStats[$sid][$statusKey] = (int)$row['cnt'];
        }
        $siteStats[$sid]['total'] += (int)$row['cnt'];
    }
    $siteStats = array_values($siteStats);

    // 4. Get list of sites configured for Web Crawler
    $stmtSites = $pdo->query("
        SELECT id, name, base_url, max_pages, crawl_throttle, last_scan_date
        FROM sites 
        WHERE discovery_mode = 'crawl' AND enabled = 1
        ORDER BY name ASC
    ");
    $crawlSites = $stmtSites->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // 4b. Get list of ALL enabled sites with their discovery modes (crawl vs sitemap)
    $stmtAllSites = $pdo->query("
        SELECT id, name, base_url, discovery_mode, sitemap_url, max_pages, crawl_throttle, last_scan_date
        FROM sites 
        WHERE enabled = 1
        ORDER BY discovery_mode ASC, name ASC
    ");
    $allSitesDiscovery = $stmtAllSites->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // 5. Read last 100 lines of crawler log for real-time console
    $logFile = __DIR__ . '/../../logs/discovery_crawler.log';
    $logTail = "";
    if (file_exists($logFile)) {
        $lines = file($logFile);
        $lastLines = array_slice($lines, -100);
        $logTail = implode("", $lastLines);
    }

    echo json_encode([
        'success' => true,
        'active_run' => $activeRun,
        'history' => $history,
        'site_stats' => $siteStats,
        'crawl_sites' => $crawlSites,
        'all_sites_discovery' => $allSitesDiscovery,
        'log_tail' => $logTail
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
