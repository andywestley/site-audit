<?php
// Enable Error Reporting for Debugging
ini_set('display_errors', 0); 
ini_set('log_errors', 1);

// Log to db folder (usually writable)
$logFile = __DIR__ . '/../../db/debug_export.log';
ini_set('error_log', $logFile);

function debugLog($msg) {
    global $logFile;
    // timestamp
    $entry = date('[Y-m-d H:i:s] ') . $msg . "\n";
    file_put_contents($logFile, $entry, FILE_APPEND);
}

use App\Database;
use App\TemplateRenderer;
use App\ReportRepository;

debugLog("Starting Export Statement Script...");

try {
    require_once __DIR__ . '/../../vendor/autoload.php';
    debugLog("Autoload loaded.");

    $db = new Database(__DIR__ . '/../../db/database.sqlite');
    $pdo = $db->getPdo();
    debugLog("DB Connected.");

    $repo = new ReportRepository($db);
    debugLog("Repo Initialized.");

    $site_id = $_GET['id'] ?? null;
    if (!$site_id) throw new Exception("Site ID required");

    // Fetch Site
    $site = $repo->getSite($site_id);
    if (!$site) throw new Exception("Site not found for ID: $site_id");
    debugLog("Site fetched: " . $site['name']);

    // --- 1. Fetch Issues with Location Data (Enhanced) ---
    debugLog("Fetching IssuesWithLocations...");
    $issuesDisplay = $repo->getIssuesWithLocations($site_id);
    debugLog("Fetched " . count($issuesDisplay) . " issues.");

    // Sanitize Logic
    foreach ($issuesDisplay as &$i) {
        $i['message'] = htmlspecialchars($i['message']);
        $i['location_text'] = htmlspecialchars($i['location_text']);
    }
    unset($i);

    // --- 2. Build WCAG Appendix Table ---
    debugLog("Fetching WcagDefinitions...");
    $wcagCriteria = $repo->getWcagDefinitions();
    debugLog("Fetched " . count($wcagCriteria) . " definitions.");

    // Determine Fail Counts based on repository mapping
    $failingCriteriaCounts = [];
    foreach ($issuesDisplay as $issue) {
        if (empty($issue['criterion'])) continue;
        $ids = explode(',', $issue['criterion']);
        foreach ($ids as $id) {
            $id = trim($id);
            $failingCriteriaCounts[$id] = ($failingCriteriaCounts[$id] ?? 0) + $issue['total_instances'];
        }
    }

    // Build Appendix Rows
    $appendixRows = [];
    foreach ($wcagCriteria as $c) {
        $id = $c['id'];
        $failCount = $failingCriteriaCounts[$id] ?? 0;
        
        $row = [
            'id' => $id,
            'name' => htmlspecialchars($c['name']),
            'desc' => htmlspecialchars($c['description'] ?? ''), 
            'level' => $c['level'],
            'status' => 'Pass', 
            'status_class' => 'status-pass',
            'issue_count' => 0
        ];
        
        if ($failCount > 0) {
            $row['status'] = 'Fail';
            $row['status_class'] = 'status-fail';
            $row['issue_count'] = $failCount;
        }
        
        $appendixRows[] = $row;
    }

    $complianceStatus = count($issuesDisplay) === 0 ? "fully compliant" : "partially compliant";

    // Prepare Data
    $data = [
        'site_name' => $site['name'],
        'site_url' => $site['base_url'],
        'compliance_status' => $complianceStatus,
        'date_prepared' => date('j F Y'),
        'date_reviewed' => date('j F Y'),
        'date_tested' => date('j F Y'),
        'issues' => array_values($issuesDisplay),
        'appendix_rows' => $appendixRows
    ];

    debugLog("Rendering template...");
    
    // Render
    $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
    $content = $renderer->render('statement.html', $data);

    debugLog("Render complete. Outputting...");

    header('Content-Type: text/html; charset=utf-8');
    echo $content;

} catch (Throwable $e) {
    $err = "FATAL ERROR: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine();
    debugLog($err);
    http_response_code(500);
    echo "<h1>500 Internal Server Error</h1>";
    echo "<p>Error logged to db/debug_export.log</p>";
    echo "<pre>" . htmlspecialchars($e->getMessage()) . "</pre>";
}
