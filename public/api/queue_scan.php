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

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../includes/env_loader.php';
use App\Database;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

$data = json_decode(file_get_contents('php://input'), true);
$site_id = $data['site_id'] ?? null;
$page_id = $data['page_id'] ?? null;
$journey_id = $data['journey_id'] ?? null;

if (!$site_id && !$page_id && !$journey_id) {
    http_response_code(400);
    echo json_encode(['error' => 'Target ID required (site_id, page_id, or journey_id)']);
    exit;
}

try {
    // 1. Resolve Site ID and validate
    if ($page_id) {
        $stmt = $pdo->prepare("SELECT site_id FROM pages WHERE id = ?");
        $stmt->execute([$page_id]);
        $site_id = $stmt->fetchColumn();
    } elseif ($journey_id) {
        $stmt = $pdo->prepare("SELECT site_id FROM user_journeys WHERE id = ?");
        $stmt->execute([$journey_id]);
        $site_id = $stmt->fetchColumn();
    }

    $stmt = $pdo->prepare("SELECT * FROM sites WHERE id = ?");
    $stmt->execute([$site_id]);
    $site = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$site) throw new Exception("Site not found");
    if (isset($site['enabled']) && !$site['enabled']) {
        throw new Exception("Site is disabled. Enable it in Settings to scan.");
    }

    $message = "";

    // 2. Granular Logic
    if ($page_id) {
        // Single Page Scan
        $forcePassive = isset($data['force_passive']) ? (int)$data['force_passive'] : 0;
        $stmt = $pdo->prepare("UPDATE pages SET status = 'queued', force_passive = ?, priority = 10 WHERE id = ?");
        $stmt->execute([$forcePassive, $page_id]);
        $message = "Page queued for re-scan" . ($forcePassive ? " (Passive Explorer Forced)" : "") . ".";
    } elseif ($journey_id) {
        // Single Journey Scan
        $pseudoUrl = "JOURNEY:" . $journey_id;
        $stmt = $pdo->prepare("UPDATE pages SET status = 'queued', priority = 10 WHERE url = ? AND site_id = ?");
        $stmt->execute([$pseudoUrl, $site_id]);
        
        // If it doesn't exist in pages table, create it (should exist if journey exists)
        if ($stmt->rowCount() === 0) {
            $stmt = $pdo->prepare("INSERT INTO pages (site_id, url, status, priority) VALUES (?, ?, 'queued', 10)");
            $stmt->execute([$site_id, $pseudoUrl]);
        }
        $message = "Journey queued for re-scan.";
    } else {
        // Full Site Scan
        // 2a. IMPORT NEW PAGES (only if sitemap mode)
        if (($site['discovery_mode'] ?? 'sitemap') === 'sitemap') {
            $parser = new \App\SitemapParser($db);
            try {
                $urls = $parser->parse($site['base_url']);

                // Find existing URLs to remove stale ones
                $existing_stmt = $pdo->prepare("SELECT url FROM pages WHERE site_id = ? AND url NOT LIKE 'JOURNEY:%'");
                $existing_stmt->execute([$site_id]);
                $existing = $existing_stmt->fetchAll(PDO::FETCH_COLUMN);

                $sitemap_urls = array_flip($urls);
                $to_delete = [];
                foreach ($existing as $url) {
                    if (!isset($sitemap_urls[$url])) {
                        $to_delete[] = $url;
                    }
                }

                if (!empty($to_delete)) {
                    $chunks = array_chunk($to_delete, 100);
                    foreach ($chunks as $chunk) {
                        $placeholders = str_repeat('?,', count($chunk) - 1) . '?';
                        $del_stmt = $pdo->prepare("DELETE FROM pages WHERE site_id = ? AND url IN ($placeholders)");
                        $del_stmt->execute(array_merge([$site_id], $chunk));
                    }
                }

                $insertCmd = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
                $insertStmt = $pdo->prepare("$insertCmd INTO pages (site_id, url, status) VALUES (?, ?, ?)");
                foreach ($urls as $url) {
                    $status = $parser->isExcluded($url) ? 'excluded' : 'new';
                    $insertStmt->execute([$site_id, $url, $status]);
                }
            } catch (Exception $e) {}
        }

        // 2b. QUEUE ALL
        $stmt = $pdo->prepare("UPDATE pages SET status = 'queued' WHERE site_id = ?");
        $stmt->execute([$site_id]);
        
        // Ensure all Journeys are in pages table
        $jStmt = $pdo->prepare("SELECT id FROM user_journeys WHERE site_id = ?");
        $jStmt->execute([$site_id]);
        $journeys = $jStmt->fetchAll(PDO::FETCH_COLUMN);

        foreach ($journeys as $jid) {
            $url = 'JOURNEY:' . $jid;
            $checkPage = $pdo->prepare("SELECT id FROM pages WHERE url = ? AND site_id = ?");
            $checkPage->execute([$url, $site_id]);
            $pid = $checkPage->fetchColumn();
            
            if ($pid) {
                $pdo->prepare("UPDATE pages SET status = 'queued' WHERE id = ?")->execute([$pid]);
            } else {
                $pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, 'queued')")->execute([$site_id, $url]);
            }
        }
        $message = "Full site scan queued (including all journeys).";
    }

    echo json_encode(['success' => true, 'message' => $message]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
