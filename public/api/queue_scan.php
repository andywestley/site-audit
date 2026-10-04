<?php
/**
 * @file queue_scan.php
 * @description Primary API for triggering new site scans, handling crawl depth and engine selection.
 * 
 * @package Site Audit\API\Queue
 * @author  Site Audit
 */

header('Content-Type: application/json');
ini_set('display_errors', 0); 
error_reporting(E_ALL); 
ini_set('error_log', __DIR__ . '/../../logs/php_errors.log');

// Register Shutdown Handler EARLY
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && ($error['type'] === E_ERROR || $error['type'] === E_PARSE || $error['type'] === E_CORE_ERROR || $error['type'] === E_COMPILE_ERROR)) {
        http_response_code(500);
        // Force JSON response
        echo json_encode(['error' => "Fatal Error: {$error['message']} in {$error['file']}:{$error['line']}"]);
        exit;
    }
});

require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\ReportRepository;
use App\PageRepository;
use App\JourneyRepository;

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();
$pdo = $db->getPdo();

$reportRepo = new ReportRepository($db);
$pageRepo = new PageRepository($db);
$journeyRepo = new JourneyRepository($pdo);

$data = json_decode(file_get_contents('php://input'), true);
$site_id = $data['site_id'] ?? null;
$page_id = $data['page_id'] ?? null;
$page_ids = $data['page_ids'] ?? null;
$journey_id = $data['journey_id'] ?? null;

if (!$site_id && !$page_id && !$journey_id && empty($page_ids)) {
    http_response_code(400);
    echo json_encode(['error' => 'Target ID required (site_id, page_id, page_ids, or journey_id)']);
    exit;
}

try {
    // 1. Resolve Site ID and validate
    if ($page_id) {
        $site_id = $pageRepo->getPageSiteId((int)$page_id);
    } elseif (!empty($page_ids) && is_array($page_ids) && !$site_id) {
        $site_id = $pageRepo->getPageSiteId((int)$page_ids[0]);
    } elseif ($journey_id) {
        $site_id = $journeyRepo->getJourneySiteId((int)$journey_id);
    }

    $site = $reportRepo->getSite((int)$site_id);

    if (!$site) throw new Exception("Site not found");

    $message = "";

    // 2. Granular Logic
    if (!empty($page_ids) && is_array($page_ids)) {
        // Multiple Specific Pages Scan
        $forcePassive = isset($data['force_passive']) ? (int)$data['force_passive'] : 0;
        $priority = (isset($data['priority']) && $data['priority'] === 'normal') ? 0 : 10;
        $queuedCount = $pageRepo->queuePages($page_ids, $forcePassive, $priority);
        $message = "Queued {$queuedCount} page(s) for re-scan.";
    } elseif ($page_id) {
        // Single Page Scan
        $forcePassive = isset($data['force_passive']) ? (int)$data['force_passive'] : 0;
        $priority = (isset($data['priority']) && $data['priority'] === 'normal') ? 0 : 10;
        $pageRepo->queuePageScan((int)$page_id, $forcePassive, $priority);
        $message = "Page queued for re-scan" . ($forcePassive ? " (Passive Explorer Forced)" : "") . ".";
    } elseif ($journey_id) {
        // Single Journey Scan
        $priority = (isset($data['priority']) && $data['priority'] === 'normal') ? 0 : 10;
        $pseudoUrl = "JOURNEY:" . $journey_id;
        $pageRepo->queueJourneyScan((int)$site_id, $pseudoUrl);
        
        $pid = $pageRepo->getPageIdByUrl((int)$site_id, $pseudoUrl);
        if ($pid) {
            $pageRepo->queuePageScan((int)$pid, 0, $priority);
        } else {
            $pageRepo->createJourneyPage((int)$site_id, $pseudoUrl, $priority);
        }
        $message = "Journey queued for re-scan.";
    } else {
        // Full Site Scan
        // 2a. IMPORT NEW PAGES (only if sitemap mode)
        if (($site['discovery_mode'] ?? 'sitemap') === 'sitemap') {
            $parser = new \App\SitemapParser($db);
            try {
                $urls = $parser->parse($site['base_url']);

                $existing = $pageRepo->getExistingNonJourneyUrls((int)$site_id);

                if (!empty($urls)) {
                    $sitemap_urls = array_flip($urls);
                    $to_delete = [];
                    foreach ($existing as $url) {
                        if (!isset($sitemap_urls[$url])) {
                            $to_delete[] = $url;
                        }
                    }

                    $pageRepo->deletePagesByUrls((int)$site_id, $to_delete);

                    foreach ($urls as $url) {
                        $status = $parser->isExcluded($url) ? 'excluded' : 'new';
                        $pageRepo->insertNewPage((int)$site_id, $url, $status);
                    }
                } elseif (empty($existing)) {
                    $pageRepo->insertNewPage((int)$site_id, $site['base_url'], 'new');
                }
            } catch (Exception $e) {
                if (empty($existing)) {
                    $pageRepo->insertNewPage((int)$site_id, $site['base_url'], 'new');
                }
            }
        } else {
            // Crawl mode: ensure base URL is in pages table
            $existing = $pageRepo->getExistingNonJourneyUrls((int)$site_id);
            if (empty($existing)) {
                $pageRepo->insertNewPage((int)$site_id, $site['base_url'], 'new');
            }
        }

        // 2b. QUEUE ALL
        $queuedPagesCount = $pageRepo->queueAllSitePages((int)$site_id);
        
        // Ensure all Journeys are in pages table
        $journeys = $journeyRepo->getJourneyIdsBySite((int)$site_id);
        $journeyCount = 0;

        foreach ($journeys as $jid) {
            $url = 'JOURNEY:' . $jid;
            $pid = $pageRepo->getPageIdByUrl((int)$site_id, $url);
            
            if ($pid) {
                $pageRepo->queuePageScan((int)$pid, 0, 0);
            } else {
                $pageRepo->createJourneyPage((int)$site_id, $url, 0);
            }
            $journeyCount++;
        }
        $message = "Full site scan queued ({$queuedPagesCount} page(s) and {$journeyCount} journey(s)).";
    }

    echo json_encode(['success' => true, 'message' => $message]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
