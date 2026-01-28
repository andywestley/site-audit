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
    // Sanitize and Pre-render Logic for Template
    // Sanitize and Pre-render Logic for Template (Static)
    foreach ($staticIssues as &$i) {
        $i['message'] = htmlspecialchars($i['message']);
        
        // Removed criteria badge HTML generation
        $i['criteria_badge'] = '';
        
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
                // Parse prefix using Repostiroy logic to match system consistency
                // Use wcag_criteria to find prefix
                $criteriaRef = $repo->mapIssueToCriteria($ri['wcag_criteria'] ?? '');
                $prefix = '';
                if (!empty($criteriaRef)) {
                     $id = reset($criteriaRef);
                     if (is_numeric($id[0])) $prefix = "WCAG $id";
                     else $prefix = $id;
                }
                
                // If it's an interaction log, parse stats but don't list as "Issue" unless we want to?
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
                     
                     // ADD PREFIX if missing
                     if ($prefix && !str_starts_with($cleanMessage, $prefix)) {
                         $cleanMessage = "$prefix: $cleanMessage";
                     }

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
    // --- Helper for HTML Tables ---
    $fnRenderOverviewTable = function($counts) {
        $html = '<table class="appendix-table" style="margin-bottom: 2rem; width: 100%; border: 1px solid #000;">';
        $html .= '<thead><tr style="background:#f0f0f0;">
            <th style="width: 16%; padding: 10px; border: 1px solid #000;">Level A</th>
            <th style="width: 16%; padding: 10px; border: 1px solid #000;">Level AA</th>
            <th style="width: 16%; padding: 10px; border: 1px solid #000;">Level AAA</th>
            <th style="width: 16%; padding: 10px; border: 1px solid #000;">Best Practice</th>
            <th style="width: 16%; padding: 10px; border: 1px solid #000;">Needs Review</th>
            <th style="width: 16%; padding: 10px; border: 1px solid #000;">Section 508</th>
        </tr></thead><tbody><tr>';
        
        foreach (['A', 'AA', 'AAA', 'BP', 'Review', '508'] as $k) {
            $c = $counts[$k] ?? 0;
            $html .= '<td style="text-align: center; border: 1px solid #000; padding: 10px;">';
            $html .= '<div style="font-size: 1.25em; font-weight: bold;">' . number_format($c) . '</div>';
            $html .= '<div style="font-size: 0.85em; color: #444;">Issues</div>';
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
    // Simple Journey Overview (Aligned with Static Header Style)
    $totalJ = count($journeys);
    $totalSteps = $interactionStats['total_interactions'];
    $failedJ = 0;
    $totalJIssues = 0;
    foreach($journeys as $j) {
        if($j['issue_count'] > 0) { $failedJ++; $totalJIssues += $j['issue_count']; }
    }
    $passedJ = $totalJ - $failedJ;

    $journeyOverviewHtml = '<table class="appendix-table" style="margin-bottom: 2rem; width: 100%; text-align: center; border: 1px solid #000;">
        <thead><tr style="background:#f0f0f0;">
            <th style="width: 20%; padding: 10px; border: 1px solid #000;">Total Journeys</th>
            <th style="width: 20%; padding: 10px; border: 1px solid #000;">Total Steps</th>
            <th style="width: 20%; padding: 10px; border: 1px solid #000;">Passed</th>
            <th style="width: 20%; padding: 10px; border: 1px solid #000;">Failed</th>
            <th style="width: 20%; padding: 10px; border: 1px solid #000;">Total Issues</th>
        </tr></thead>
        <tbody><tr>
            <td style="border: 1px solid #000; padding: 10px;"><span style="font-weight:bold; font-size:1.2em;">' . $totalJ . '</span></td>
            <td style="border: 1px solid #000; padding: 10px;"><span style="font-weight:bold; font-size:1.2em;">' . $totalSteps . '</span></td>
            <td style="border: 1px solid #000; padding: 10px;"><span class="status-pass" style="font-weight:bold; font-size:1.2em;">' . $passedJ . '</span></td>
            <td style="border: 1px solid #000; padding: 10px;"><span class="status-fail" style="font-weight:bold; font-size:1.2em;">' . $failedJ . '</span></td>
            <td style="border: 1px solid #000; padding: 10px;"><span class="status-fail" style="font-weight:bold; font-size:1.2em;">' . $totalJIssues . '</span></td>
        </tr></tbody>
    </table>';

    // 2. Details (Deduped)
    $journeyDetailsHtml = '';
    if (empty($journeys)) {
        $journeyDetailsHtml = '<p>No user journeys have been defined or tested.</p>';
    } else {
        foreach ($journeys as $j) {
             $journeyDetailsHtml .= '<div class="journey-block" style="margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 1px solid #eee;">';
             // Heading: Journey Name
             $journeyDetailsHtml .= '<h3>Journey: ' . $j['name'] . '</h3>';
             
             // Description
             if (!empty($j['description'])) {
                 $journeyDetailsHtml .= '<p>' . $j['description'] . '</p>';
             }
             
             // Sub-sub-heading: Issues
             if ($j['issue_count'] > 0) {
                 // Group Issues by Message+Code to Dedupe
                 $groupedIssues = [];
                 foreach ($j['issues'] as $iss) {
                     $key = $iss['code'] . '|' . $iss['message'];
                     if (!isset($groupedIssues[$key])) {
                         $groupedIssues[$key] = [
                             'code' => $iss['code'],
                             'message' => $iss['message'],
                             'contexts' => []
                         ];
                     }
                     // Add context (e.g. "Step 1", "Step 5")
                     // Use selector if context is empty?
                     // Context usually has "Step X: Title"
                     $ctx = $iss['context'] ?: 'Unknown Step';
                     if (!in_array($ctx, $groupedIssues[$key]['contexts'])) {
                         $groupedIssues[$key]['contexts'][] = $ctx;
                     }
                 }

                 $journeyDetailsHtml .= '<h4>Issues Found (' . $j['issue_count'] . ')</h4>';
                 $journeyDetailsHtml .= '<ul class="issue-list">';
                 
                 foreach ($groupedIssues as $gIss) {
                     $count = count($gIss['contexts']);
                     
                     // Issue Item Style (Matches Static)
                     $journeyDetailsHtml .= '<li class="issue-item">';
                     $journeyDetailsHtml .= '<strong>' . $gIss['message'] . '</strong> ';
                     
                     // Plain text count
                     $journeyDetailsHtml .= '<span style="font-weight:bold; font-size: 0.9em; margin-left: 0.5rem;">(' . $count . ' instances)</span>';
                     
                     $journeyDetailsHtml .= '</li>';
                 }
                 $journeyDetailsHtml .= '</ul>';
             } else {
                 $journeyDetailsHtml .= '<div class="status-pass" style="margin-top: 1rem;">Pass (No issues found)</div>';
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
