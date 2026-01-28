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

    // --- 4. Render HTML Sections (PHP-side rendering to avoid template limitations) ---
    
    // --- Helper for HTML Tables ---
    $fnRenderOverviewTable = function($counts) {
        $html = '<table class="appendix-table" style="margin-bottom: 2rem; width: 100%;">';
        $html .= '<thead><tr>
            <th style="width: 16%">Level A</th>
            <th style="width: 16%">Level AA</th>
            <th style="width: 16%">Level AAA</th>
            <th style="width: 16%">Best Practice</th>
            <th style="width: 16%">Needs Review</th>
            <th style="width: 16%">Section 508</th>
        </tr></thead><tbody><tr>';
        
        $badges = [
            'A' => ['bg'=>'#dc3545', 'fg'=>'#fff'],
            'AA' => ['bg'=>'#ffc107', 'fg'=>'#000'],
            'AAA' => ['bg'=>'#0d6efd', 'fg'=>'#fff'],
            'BP' => ['bg'=>'#198754', 'fg'=>'#fff'],
            'Review' => ['bg'=>'#ffc107', 'fg'=>'#000'], // Warning
            '508' => ['bg'=>'#6c757d', 'fg'=>'#fff'],
        ];

        foreach (['A', 'AA', 'AAA', 'BP', 'Review', '508'] as $k) {
            $c = $counts[$k] ?? 0;
            $b = $badges[$k];
            $html .= '<td style="text-align: center;">';
            $html .= '<div style="font-size: 1.5rem; font-weight: bold;">' . number_format($c) . '</div>';
            $html .= '<span style="display:inline-block; padding: 2px 6px; border-radius: 10px; font-size: 0.7em; background: '.$b['bg'].'; color: '.$b['fg'].';">Issues</span>';
            $html .= '</td>';
        }
        $html .= '</tr></tbody></table>';
        return $html;
    };

    // --- Static Analysis Section ---
    
    // 1. Overview
    // Calculate counts for static issues (we can reuse Repo->calculateScore logic or sum manually)
    // The issuesDisplay is flat list. We need to aggregate.
    // Actually, simple count is fine for now but Overview usually means strict A/AA/AAA counts.
    // Let's use getLiveSnapshot from repo to get accurate high-level counts, 
    // OR just count the $staticIssues array if it contains everything.
    // $staticIssues is "IssuesWithLocations" which groups by message. It's not a raw count.
    
    // Better to fetch the Score Snapshot for the counters
    $snap = $repo->getLiveSnapshot($site_id);
    $scoreStats = $repo->calculateScore($snap); 
    $staticOverviewHtml = $fnRenderOverviewTable($scoreStats['counts']);

    // 2. Details (Grouped by Criteria -> Subheadings)
    $staticDetailsHtml = '';
    if (empty($staticIssues)) {
        $staticDetailsHtml = '<p>No static analysis issues were found.</p>';
    } else {
        // Group by Criteria ID (e.g. "WCAG 1.1.1")
        // Issue['criterion'] string might be "1.1.1, 1.2.1". Split and duplicate? 
        // Or just Group by the Primary criteria.
        // Let's Group by the textual "Criterion Badge" or just the first ID.
        
        $groupedStatic = [];
        foreach ($staticIssues as $i) {
            $crit = $i['criterion'] ?: 'General';
            // If multiple, just use full string key
            if (!isset($groupedStatic[$crit])) $groupedStatic[$crit] = [];
            $groupedStatic[$crit][] = $i;
        }
        // SC sort
        ksort($groupedStatic, SORT_NATURAL);

        foreach ($groupedStatic as $crit => $issues) {
            $staticDetailsHtml .= '<h4>WCAG ' . htmlspecialchars($crit) . '</h4>';
            $staticDetailsHtml .= '<ul class="issue-list">';
            foreach ($issues as $i) {
                // $i['location_text'] is already HTML linked
                $staticDetailsHtml .= '<li class="issue-item">';
                $staticDetailsHtml .= '<strong>' . $i['message'] . '</strong>';
                // Bullet list of pages
                // Parse location text? It's "Found on: <a...>...</a>"
                // User wants "Lists of pages... bullet lists under subheadings".
                // $i['urls'] is available in the raw data from `getIssuesWithLocations`? 
                // formatted $staticIssues has 'urls' array! (See line 563 of Repo view)
                
                $pageList = '';
                if (!empty($i['urls'])) {
                     $pageList .= '<ul style="margin-top: 0.5rem; font-size: 0.9em; color: #555;">';
                     foreach ($i['urls'] as $u) {
                         $pageList .= '<li><a href="'.htmlspecialchars($u).'">'.htmlspecialchars($u).'</a></li>';
                     }
                     $pageList .= '</ul>';
                } else {
                     $pageList = '<div style="margin-top:0.2rem; font-style:italic;">' . $i['location_text'] . '</div>';
                }
                
                $staticDetailsHtml .= $pageList;
                $staticDetailsHtml .= '</li>';
            }
            $staticDetailsHtml .= '</ul>';
        }
    }


    // --- Journey Section ---
    
    // 1. Overview
    // Aggregate Journey stats
    $jCounts = ['A'=>0,'AA'=>0,'AAA'=>0,'BP'=>0,'Review'=>0,'508'=>0];
    // Need to sum up issues from ALL journeys.
    foreach ($journeys as $j) {
        if (!empty($j['issues'])) {
            // We just have raw issues. We need their WCAG level to fill the overview properly.
            // Currently $j['issues'] has 'code' (e.g. 'duplicate-id') but not level.
            // We'd need to lookup metadata.
            // For now, let's just count TOTAL issues in a generic way or skip the level-breakdown for Journey Overview?
            // User requested "Overview table much like the headers on site.php".
            // If we can't reliably get A/AA levels for journey issues without extra DB calls, 
            // maybe just a simple "Total Issues" table is better.
            // OR use the 'issue_count' sum.
            
            // Let's build a simpler Overview for Journeys: 
            // Total Journeys | Total Steps | Total Issues | Passed | Failed
        }
    }
    
    // Simpler Journey Overview
    $totalJ = count($journeys);
    $totalSteps = $interactionStats['total_interactions'];
    $failedJ = 0;
    $totalJIssues = 0;
    foreach($journeys as $j) {
        if($j['issue_count'] > 0) { $failedJ++; $totalJIssues += $j['issue_count']; }
    }
    $passedJ = $totalJ - $failedJ;

    $journeyOverviewHtml = '<table class="appendix-table" style="margin-bottom: 2rem; width: 100%; text-align: center;">
        <thead><tr>
            <th>Total Journeys</th>
            <th>Total Steps</th>
            <th>Journeys Passing</th>
            <th>Journeys Failing</th>
            <th>Total Issues</th>
        </tr></thead>
        <tbody><tr>
            <td class="display-6">' . $totalJ . '</td>
            <td class="display-6">' . $totalSteps . '</td>
            <td class="display-6 status-pass">' . $passedJ . '</td>
            <td class="display-6 status-fail">' . $failedJ . '</td>
            <td class="display-6 status-fail">' . $totalJIssues . '</td>
        </tr></tbody>
    </table>';

    // 2. Details
    $journeyDetailsHtml = '';
    if (empty($journeys)) {
        $journeyDetailsHtml = '<p>No user journeys have been defined or tested.</p>';
    } else {
        foreach ($journeys as $j) {
             $journeyDetailsHtml .= '<div class="journey-block" style="margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 1px solid #eee;">';
             // Heading: Journey Name
             $journeyDetailsHtml .= '<h3>Journey: ' . $j['name'] . '</h3>';
             
             // Description & Steps
             $journeyDetailsHtml .= '<p><strong>Description:</strong> ' . ($j['description'] ?: 'No description provided.') . '</p>';
             $journeyDetailsHtml .= '<p><strong>Steps:</strong> ' . $j['step_count'] . '</p>';
             
             // Dynamic Updates (User asked about this column confusion, let's make it a text summary line instead)
             if ($j['live_count'] > 0 || $j['focus_count'] > 0) {
                 $journeyDetailsHtml .= '<p style="font-size: 0.9em; color: #666;">Interaction Audit: Verified <strong>'.$j['focus_count'].'</strong> focus moves and <strong>'.$j['live_count'].'</strong> dynamic updates.</p>';
             }

             // Sub-sub-heading: Issues
             if ($j['issue_count'] > 0) {
                 $journeyDetailsHtml .= '<h4>Issues Found (' . $j['issue_count'] . ')</h4>';
                 $journeyDetailsHtml .= '<ul class="issue-list">';
                 foreach ($j['issues'] as $iss) {
                     // Issue Item
                     $journeyDetailsHtml .= '<li style="margin-bottom: 1rem;">';
                     // Title with Code
                     $journeyDetailsHtml .= '<div style="font-weight: bold; color: #d63384;">' . $iss['code'] . '</div>';
                     $journeyDetailsHtml .= '<div>' . $iss['message'] . '</div>';
                     if (!empty($iss['context'])) {
                         $journeyDetailsHtml .= '<div style="font-size: 0.85em; background: #f9f9f9; padding: 4px; border-left: 3px solid #ccc; margin-top: 4px;">';
                         $journeyDetailsHtml .= 'Context: ' . $iss['context'];
                         if (!empty($iss['selector'])) $journeyDetailsHtml .= '<br><code>' . $iss['selector'] . '</code>';
                         $journeyDetailsHtml .= '</div>';
                     }
                     $journeyDetailsHtml .= '</li>';
                 }
                 $journeyDetailsHtml .= '</ul>';
             } else {
                 $journeyDetailsHtml .= '<div class="status-pass" style="margin-top: 1rem;"><i class="bi bi-check-circle"></i> No accessibility issues found in this journey.</div>';
             }
             
             $journeyDetailsHtml .= '</div>';
        }
    }


    // Prepare Data
    $data = [
        'site_name' => $site['name'],
        'site_url' => $site['base_url'],
        'compliance_status' => $complianceStatus,
        'date_prepared' => date('j F Y'),
        'date_reviewed' => date('j F Y'),
        'date_tested' => date('j F Y'),
        
        // Pass PRE-RENDERED HTML sections
        'static_overview' => $staticOverviewHtml,
        'static_details' => $staticDetailsHtml,
        'journey_overview' => $journeyOverviewHtml,
        'journey_details' => $journeyDetailsHtml,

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
