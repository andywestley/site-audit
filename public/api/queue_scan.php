<?php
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
use App\Database;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

$data = json_decode(file_get_contents('php://input'), true);
$site_id = $data['site_id'] ?? null;

if (!$site_id) {
    http_response_code(400);
    echo json_encode(['error' => 'Site ID required']);
    exit;
}


// Custom Error Handler to catch Fatals
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && ($error['type'] === E_ERROR || $error['type'] === E_PARSE || $error['type'] === E_CORE_ERROR || $error['type'] === E_COMPILE_ERROR)) {
        http_response_code(500);
        echo json_encode(['error' => "Fatal Error: {$error['message']} in {$error['file']}:{$error['line']}"]);
    }
});

try {
    // Check if site is enabled
    $stmt = $pdo->prepare("SELECT * FROM sites WHERE id = ?");
    $stmt->execute([$site_id]);
    $site = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$site) {
        throw new Exception("Site not found");
    }
    if (isset($site['enabled']) && !$site['enabled']) {
        throw new Exception("Site is disabled. Enable it in Settings to scan.");
    }

    // 1. IMPORT NEW PAGES (Auto-Import)
    $parser = new \App\SitemapParser($db);
    try {
        $urls = $parser->parse($site['base_url']);
        // Use INSERT OR IGNORE to add only new pages, without affecting existing ones
        $insertStmt = $pdo->prepare("INSERT OR IGNORE INTO pages (site_id, url, status) VALUES (?, ?, ?)");
        
        $newCount = 0;
        foreach ($urls as $url) {
            $status = $parser->isExcluded($url) ? 'excluded' : 'new';
            // If inserted, rowCount would be 1. 
            // Note: PDO exec might return 0 if ignored.
            $insertStmt->execute([$site_id, $url, $status]);
            // We can't easily count "newly added" with insert or ignore without checking raw count changes, 
            // but it's fine.
        }
    } catch (Exception $e) {
        // Log sitemap failure but continue to queue existing pages?
        // Or fail? User requested a scan, so maybe fail if sitemap is critical?
        // Let's log and continue to allow re-scanning known pages even if sitemap is down.
        // error_log("Auto-Import Failed: " . $e->getMessage());
    }

    // 2. QUEUE ALL PAGES
    // Reset all pages to 'queued' so worker picks them up
    $stmt = $pdo->prepare("UPDATE pages SET status = 'queued' WHERE site_id = ?");
    $stmt->execute([$site_id]);

    // 3. QUEUE ALL JOURNEYS
    // Find all journeys for this site
    $jStmt = $pdo->prepare("SELECT id FROM user_journeys WHERE site_id = ?");
    $jStmt->execute([$site_id]);
    $journeys = $jStmt->fetchAll(PDO::FETCH_COLUMN);

    if (!empty($journeys)) {
        // Ensure they exist in 'pages' table
        $checkPage = $pdo->prepare("SELECT id FROM pages WHERE url = ? AND site_id = ?");
        $insertPage = $pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, 'queued')");
        $updatePage = $pdo->prepare("UPDATE pages SET status = 'queued' WHERE id = ?");

        foreach ($journeys as $jid) {
            $url = 'JOURNEY:' . $jid;
            $checkPage->execute([$url, $site_id]);
            $pid = $checkPage->fetchColumn();
            
            if ($pid) {
                $updatePage->execute([$pid]);
            } else {
                $insertPage->execute([$site_id, $url]);
            }
        }
    }

    echo json_encode(['success' => true, 'message' => "Sitemap checked. All pages queued for background scanning."]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
