<?php
require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\TemplateRenderer;
use App\ReportRepository;
use App\JourneyRepository;

debugLog("Starting Export Statement Script...");

try {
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

    // --- 1. Fetch Static Issues (Enhanced) ---
    debugLog("Fetching IssuesWithLocations (Static)...");
    $staticIssues = $repo->getIssuesWithLocations($site_id);
    debugLog("Fetched " . count($staticIssues) . " static issues.");

    // Sanitize and Pre-render Logic for Template
    // Sanitize and Pre-render Logic for Template (Static)
    foreach ($staticIssues as &$i) {
        $i['message'] = htmlspecialchars($i['message']);
        
        // Fix: Do NOT escape location_text as it contains HTML links from Repo
        // $i['location_text'] is already safe HTML from ReportRepository
        
        // Pre-render criteria badge
        $i['criteria_badge'] = '';
        if (!empty($i['criterion'])) {
            $i['criteria_badge'] = '<span class="issue-criteria">WCAG ' . htmlspecialchars($i['criterion']) . '</span>';
        }
        
        // Pre-render location line
        $i['location_line'] = '';
        if (!empty($i['location_text'])) {
            $i['location_line'] = '<span class="issue-location">Found on: ' . $i['location_text'] . '</span>';
        }
    }
    unset($i);

    // --- 2. Build WCAG Appendix Table ---
    debugLog("Fetching WcagDefinitions...");
    $wcagCriteria = $repo->getWcagDefinitions();
    debugLog("Fetched " . count($wcagCriteria) . " definitions.");

    // Determine Fail Counts (Instances & Pages)
    $failingStats = []; // [id => ['instances' => 0, 'pages' => []]]

    foreach ($staticIssues as $issue) {
        if (empty($issue['criterion'])) continue;
        $ids = explode(',', $issue['criterion']);
        foreach ($ids as $id) {
            $id = trim($id);
            if (!isset($failingStats[$id])) {
                $failingStats[$id] = ['instances' => 0, 'pages' => []];
            }
            $failingStats[$id]['instances'] += $issue['total_instances'];
            // Merge page URLs to count unique pages later
            $failingStats[$id]['pages'] = array_unique(array_merge($failingStats[$id]['pages'], $issue['urls']));
        }
    }

    // Build Appendix Rows
    $appendixRows = [];
    foreach ($wcagCriteria as $c) {
        // 1. Filter: Only show A, AA, AAA
        $lvl = strtoupper($c['level']);
        if (!in_array($lvl, ['A', 'AA', 'AAA'])) {
            continue;
        }
        // Exclude generic container tags (e.g. wcag2a, section508)
        if (str_starts_with($c['id'], 'wcag2') || str_starts_with($c['id'], 'section')) {
            continue;
        }

        $id = $c['id'];
        $stats = $failingStats[$id] ?? ['instances' => 0, 'pages' => []];
        $instanceCount = $stats['instances'];
        $pageCount = count($stats['pages']);
        
        $row = [
            'id' => $id,
            'name' => htmlspecialchars($c['name']),
            'desc' => htmlspecialchars($c['description'] ?? ''), 
            'level' => $c['level'],
            'status' => 'Pass', 
            'status_class' => 'status-pass',
            'issue_count' => 'No issues found.' // Default text
        ];
        
        if ($instanceCount > 0) {
            $row['status'] = 'Fail';
            $row['status_class'] = 'status-fail';
            $row['issue_count'] = "$instanceCount instances on $pageCount page" . ($pageCount !== 1 ? 's' : '');
        }
        
        $appendixRows[] = $row;
    }

    $complianceStatus = count($staticIssues) === 0 ? "fully compliant" : "partially compliant";

    // Prepare Dynamic Statement Data (with fallbacks)
    $orgName = !empty($site['org_name']) ? htmlspecialchars($site['org_name']) : '[Organisation Name]';
    $contactEmail = !empty($site['statement_contact_email']) ? htmlspecialchars($site['statement_contact_email']) : '[email address]';
    $contactPhone = !empty($site['statement_contact_phone']) ? htmlspecialchars($site['statement_contact_phone']) : '[phone number]';
    $responseDays = !empty($site['statement_response_days']) ? htmlspecialchars($site['statement_response_days']) : '[number]';
    
    // Feedback contact can default to generic or the specific email/phone if provided
    $feedbackContactVal = '[contact details]';
    if (!empty($site['statement_feedback_contact'])) {
        $feedbackContactVal = htmlspecialchars($site['statement_feedback_contact']);
    } elseif (!empty($site['statement_contact_email'])) {
        // Fallback to email if dept not set
        $feedbackContactVal = htmlspecialchars($site['statement_contact_email']); 
    }
    
    
    // --- 3. Fetch User Journeys & Interaction Metrics ---
    $journeyRepo = new JourneyRepository($pdo);
    $journeys = $journeyRepo->getAllForSite($site_id);
    
    // Interaction Stats
    $interactionStats = [
        'total_interactions' => 0,
        'focus_events' => 0,
        'live_updates' => 0,
        'focus_drops' => 0
    ];

    foreach ($journeys as &$j) {
        $steps = json_decode($j['steps'] ?? '[]', true);
        $j['step_count'] = is_array($steps) ? count($steps) : 0;
        $j['description'] = htmlspecialchars($j['description'] ?? '');
        $j['name'] = htmlspecialchars($j['name']);

        // Fetch Issues for this Journey
        $j['issues'] = [];
        $j['issue_count'] = 0;
        $j['focus_count'] = 0;
        $j['live_count'] = 0;
        $j['focus_drops'] = 0;

        // Find the PAGE record for this journey
        $stmtPg = $pdo->prepare("SELECT id FROM pages WHERE site_id = ? AND url = ?");
        $stmtPg->execute([$site_id, "JOURNEY:" . $j['id']]);
        $pageId = $stmtPg->fetchColumn();

        if ($pageId) {
            $stmtIss = $pdo->prepare("SELECT * FROM issues WHERE page_id = ?");
            $stmtIss->execute([$pageId]);
            $rawIssues = $stmtIss->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rawIssues as $ri) {
                // If it's an interaction log, parse stats but don't list as "Issue" unless we want to?
                // Ideally we list real issues (errors).
                if ($ri['code'] === 'interaction-log') {
                    $parts = explode('|||', htmlspecialchars_decode($ri['context']));
                    if (isset($parts[1])) {
                        $logs = json_decode($parts[1], true);
                        if (is_array($logs)) {
                            foreach ($logs as $log) {
                                if ($log['type'] === 'focus') {
                                    $j['focus_count']++;
                                    $interactionStats['focus_events']++;
                                    if (strtolower($log['target']['tagName'] ?? '') === 'body') {
                                        $interactionStats['focus_drops']++;
                                        $j['focus_drops']++;
                                    }
                                } elseif ($log['type'] === 'live-region') {
                                    $j['live_count']++;
                                    $interactionStats['live_updates']++;
                                }
                            }
                        }
                    }
                } elseif ($ri['type'] === 'error') {
                     // It is a real issue
                     $cleanMessage = htmlspecialchars($ri['message']);
                     // Attempt to extract context step
                     $stepContext = '';
                     if (preg_match('/^\[(Step \d+.*?)\]/', $ri['context'], $match)) {
                         $stepContext = $match[1];
                     }
                     
                     $j['issues'][] = [
                         'code' => $ri['code'],
                         'message' => $cleanMessage,
                         'context' => $stepContext,
                         'selector' => htmlspecialchars($ri['selector'])
                     ];
                     $j['issue_count']++;
                }
            }
        }
        $interactionStats['total_interactions'] += $j['step_count'];
    }
    unset($j);

    $fixDate = !empty($site['statement_fix_date']) ? htmlspecialchars($site['statement_fix_date']) : '[Date]';

    // Prepare Data
    $data = [
        'site_name' => $site['name'],
        'site_url' => $site['base_url'],
        'compliance_status' => $complianceStatus,
        'date_prepared' => date('j F Y'),
        'date_reviewed' => date('j F Y'),
        'date_tested' => date('j F Y'),
        'date_tested' => date('j F Y'),
        'static_issues' => array_values($staticIssues), // Was 'issues'
        'journeys' => $journeys,
        'appendix_rows' => $appendixRows,
        
        // Statement Fields
        'org_name' => $orgName,
        'contact_email' => $contactEmail,
        'contact_phone' => $contactPhone,
        'response_days' => $responseDays,
        'feedback_details' => $feedbackContactVal,
        'fix_date' => $fixDate,
        'interaction_stats' => $interactionStats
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
