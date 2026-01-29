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
    
    // --- Helper for HTML Stats Grid ---
    $fnRenderOverviewStats = function($counts) {
        $html = '<div class="stat-grid">';
        
        $items = [
            'A' => 'Level A Issues',
            'AA' => 'Level AA Issues',
            'AAA' => 'Level AAA Issues',
            'BP' => 'Best Practice',
            'Review' => 'Needs Review',
            '508' => 'Section 508'
        ];

        foreach ($items as $k => $label) {
            $c = $counts[$k] ?? 0;
            $html .= '<div class="stat-block">';
            $html .= '<span class="stat-label">'.htmlspecialchars($label).'</span>';
            $html .= '<span class="stat-value">'.number_format($c).'</span>';
            $html .= '</div>';
        }
        $html .= '</div>';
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
    $snap = $repo->getLiveSnapshot($site_id);
    $scoreStats = $repo->calculateScore($snap); 
    $staticOverviewHtml = $fnRenderOverviewStats($scoreStats['counts']);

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

    $journeyOverviewHtml = '<div class="stat-grid">';
    
    // Total Journeys
    $journeyOverviewHtml .= '<div class="stat-block">';
    $journeyOverviewHtml .= '<span class="stat-label">Total Journeys</span>';
    $journeyOverviewHtml .= '<span class="stat-value">'.$totalJ.'</span>';
    $journeyOverviewHtml .= '</div>';

    // Total Steps
    $journeyOverviewHtml .= '<div class="stat-block">';
    $journeyOverviewHtml .= '<span class="stat-label">Total Steps</span>';
    $journeyOverviewHtml .= '<span class="stat-value">'.$totalSteps.'</span>';
    $journeyOverviewHtml .= '</div>';
    
    // Passed
    $journeyOverviewHtml .= '<div class="stat-block">';
    $journeyOverviewHtml .= '<span class="stat-label">Passed</span>';
    $journeyOverviewHtml .= '<span class="stat-value" style="color:var(--muted-color)">'.$passedJ.'</span>';
    $journeyOverviewHtml .= '</div>';
    
    // Failed
    $journeyOverviewHtml .= '<div class="stat-block">';
    $journeyOverviewHtml .= '<span class="stat-label">Failed</span>';
    $journeyOverviewHtml .= '<span class="stat-value status-fail">'.$failedJ.'</span>';
    $journeyOverviewHtml .= '</div>';

    // Total Issues
    $journeyOverviewHtml .= '<div class="stat-block">';
    $journeyOverviewHtml .= '<span class="stat-label">Total Issues</span>';
    $journeyOverviewHtml .= '<span class="stat-value status-fail">'.$totalJIssues.'</span>';
    $journeyOverviewHtml .= '</div>';
    
    $journeyOverviewHtml .= '</div>';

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
                     $journeyDetailsHtml .= '<span style="color:var(--muted-color); font-size: 0.9em; margin-left: 0.5rem;">(' . $count . ' instances)</span>';
                     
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
    
    // Render Content
    $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
    $content = $renderer->render('statement.html', $data);

    // --- Format Handling ---
    $format = $_GET['format'] ?? 'html';

    // Helper to find Node executable
    $nodePath = 'node'; // Default fallback
    $detectionLog = [];
    
    // 0. Check Database Setting (Highest Priority)
    $stmtSet = $pdo->query("SELECT value FROM settings WHERE key='node_binary_path'");
    $dbNodePath = $stmtSet->fetchColumn();
    
    // Check if 'node' is in path via 'which' (Fallback 1)
    $whichNode = shell_exec('which node'); // Often empty in restricted env

    if ($dbNodePath && !empty(trim($dbNodePath))) {
        // TRUST THE SETTING: open_basedir often blocks file_exists() on /opt/plesk, so we cannot validate it.
        $nodePath = trim($dbNodePath);
        $detectionLog[] = "Using Configured Path (Validation skipped due to open_basedir): $nodePath";
        
    } elseif ($whichNode) {
        // Use 'which' result
        $found = trim($whichNode);
        $detectionLog[] = "'which node' found: $found";
        if (!empty($found)) $nodePath = $found;
        
    } else {
        $detectionLog[] = "'which node' returned empty";
        
        // Auto-Detection Loop (Only works if paths are readable/within open_basedir)
        $possiblePaths = [
            '/usr/bin/node',
            '/usr/local/bin/node',
            '/bin/node',
            '/var/www/.nvm/versions/node/v18.0.0/bin/node',
            '/opt/cpanel/ea-nodejs16/bin/node',
            '/opt/cpanel/ea-nodejs18/bin/node',
            '/opt/cpanel/ea-nodejs20/bin/node'
        ];
        // Plesk Glob (Likely fails due to open_basedir, but try anyway)
        $pleskPaths = @glob('/opt/plesk/node/*/bin/node'); 
        if ($pleskPaths) {
            rsort($pleskPaths);
            $possiblePaths = array_merge($pleskPaths, $possiblePaths);
        }

        $foundExplicit = false;
        foreach ($possiblePaths as $p) {
            if (file_exists($p) && is_executable($p)) {
                $nodePath = $p;
                $detectionLog[] = "Found executable at: $p";
                $foundExplicit = true;
                break;
            }
        }
        if (!$foundExplicit) {
            $detectionLog[] = "No executable found in explicit paths (checked via file_exists).";
            
            // SECURITY FALLBACK: 
            // If open_basedir is active, we couldn't check /opt/plesk/...
            // If we are on Plesk (common paths), maybe just TRY one?
            // But guessing is risky. We rely on the user setting it in DB for now.
        }
    }
    
    $detectionLog[] = "open_basedir: " . ini_get('open_basedir');
    $detectionLog[] = "Final resolved nodePath: $nodePath";

    // Helper for Error Rendering
    $fnRenderError = function($log, $cmd, $out) use ($renderer) {
        $debugLog = implode("\n", $log);
        $output = implode("\n", $out);
        
        // Load Error Template manually or via renderer if simple
        // Since renderer expects data array, let's load file content and replace
        $tpl = file_get_contents(__DIR__ . '/../../templates/error_export_node.html');
        $tpl = str_replace('{{debug_log}}', htmlspecialchars($debugLog), $tpl);
        $tpl = str_replace('{{cmd}}', htmlspecialchars($cmd), $tpl);
        $tpl = str_replace('{{output}}', htmlspecialchars($output), $tpl);
        echo $tpl;
        exit;
    };

    if ($format === 'pdf') {
        // PDF Export via Puppeteer
        $tempPdf = tempnam(sys_get_temp_dir(), 'acc_stmt_') . '.pdf';
        $tempHtml = tempnam(sys_get_temp_dir(), 'acc_stmt_') . '.html';
        file_put_contents($tempHtml, $content);
        
        $scriptPath = __DIR__ . '/../../worker/export_pdf.js';
        $fileUrl = 'file:///' . str_replace('\\', '/', $tempHtml); 
        
        // Execute
        $cmd = escapeshellcmd($nodePath) . " " . escapeshellarg($scriptPath) . " " . escapeshellarg($fileUrl) . " " . escapeshellarg($tempPdf) . " 2>&1";
        exec($cmd, $output, $returnVar);

        if ($returnVar === 0 && file_exists($tempPdf)) {
            header('Content-Type: application/pdf'); // ... headers ...
            header('Content-Disposition: attachment; filename="Accessibility-Statement-' . date('Y-m-d') . '.pdf"');
            readfile($tempPdf);
            @unlink($tempHtml); @unlink($tempPdf);
            exit;
        } else {
             $fnRenderError($detectionLog, $cmd, $output);
        }

    } elseif ($format === 'word') {
        // MS Word Export
        $tempDocx = tempnam(sys_get_temp_dir(), 'acc_stmt_') . '.docx';
        $tempHtml = tempnam(sys_get_temp_dir(), 'acc_stmt_') . '.html';
        
        // Sanitize for html-to-docx:
        // 1. Remove percentage widths from table headers (likely cause regarding @w error)
        $wordContent = preg_replace('/style="width:\s*\d+%"/', '', $content);
        // 2. Remove CSS variables usage (switch simple colors if needed, or just let it default)
        // Actually, let's just strip the style block if it causes issues, but try stripping widths first.
        // Also remove @media print blocks which might confuse it?
        
        file_put_contents($tempHtml, $wordContent);

        $scriptPath = __DIR__ . '/../../worker/export_word.js';
        
        // Execute
        $cmd = escapeshellcmd($nodePath) . " " . escapeshellarg($scriptPath) . " " . escapeshellarg($tempHtml) . " " . escapeshellarg($tempDocx) . " 2>&1";
        exec($cmd, $output, $returnVar);

        if ($returnVar === 0 && file_exists($tempDocx)) {
            header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document'); // ... headers ...
            header('Content-Disposition: attachment; filename="Accessibility-Statement-' . date('Y-m-d') . '.docx"');
            header('Content-Length: ' . filesize($tempDocx));
            readfile($tempDocx);
            @unlink($tempHtml); @unlink($tempDocx);
            exit;
        } else {
             $fnRenderError($detectionLog, $cmd, $output);
        }
    } else {
        // Default HTML View
        header('Content-Type: text/html; charset=utf-8');
        echo $content;
    }

} catch (Throwable $e) {
    $err = "FATAL ERROR: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine();
    debugLog($err);
    http_response_code(500);
    echo "<h1>500 Internal Server Error</h1>";
    echo "<p>Error logged to db/debug_export.log</p>";
    echo "<pre>" . htmlspecialchars($e->getMessage()) . "</pre>";
}
