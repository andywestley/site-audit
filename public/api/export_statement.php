<?php
require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\TemplateRenderer;
use App\ReportRepository;
use App\JourneyRepository;

debugLog("Starting Export Statement Script...");

// try block removed for global handler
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

    // --- 0. Fetch Settings for Thresholds ---
    $stmtSettings = $pdo->query("SELECT key, value FROM settings WHERE key IN ('template_threshold', 'content_threshold')");
    $settingsMap = $stmtSettings->fetchAll(PDO::FETCH_KEY_PAIR);
    $tmplThresh = (int)($settingsMap['template_threshold'] ?? 80);
    $contThresh = (int)($settingsMap['content_threshold'] ?? 10);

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
    

    // --- Helper for V2 "Summary Box" ---
    // This replaces the old Grid/Word-Table switch with a single consistent structure
    // --- Helper for V2 "Summary Box" (Table-Based for Word Safety) ---
    // Generic generator for the 3-column Summary Box style
    $fnRenderSummaryBox = function($columns) {
        // use border-collapse to ensure clean lines
        $html = '<table width="100%" cellpadding="15" cellspacing="0" style="border: 1px solid #000; background-color: #fafafa; margin: 2rem 0; font-family: sans-serif; border-collapse: collapse;">';
        $html .= '<tr>';
        
        $count = count($columns);
        $i = 0;
        foreach ($columns as $col) {
            $isLast = (++$i === $count);
            $borderStyle = $isLast ? '' : 'border-right: 1px solid #e0e0e0;';
            
            $html .= '<td width="33%" valign="top" style="'.$borderStyle.'">';
            $html .= '<div style="font-size: 0.85rem; text-transform: uppercase; color: #666; margin-bottom: 5px;">'. htmlspecialchars($col['label']) .'</div>';
            
            // Value styling: Bold for main stats, lighter for secondary
            $weight = $col['bold'] ? 'bold' : '300';
            $html .= '<div style="font-size: 1.4rem; font-weight: '.$weight.'; color: #222;">'. $col['value'] .'</div>';
            
            if (!empty($col['sub'])) {
                 $html .= '<div style="font-size: 0.85rem; color: #666; margin-top: 5px;">'. $col['sub'] .'</div>';
            }
            $html .= '</td>';
        }
        
        $html .= '</tr>';
        $html .= '</table>';
        return $html;
    };

    // --- 1. Global Compliance Summary ---
    // PREPARE STATIC DATA (Missing in previous step)
    // Group static issues by Criterion for the table
    $groupedIssues = [];
    foreach ($staticIssues as $i) {
        $crit = $i['criterion'] ?: 'Best Practice';
        $key = $crit . '_' . md5($i['message']); // Unique key per message+criterion
        
        if (!isset($groupedIssues[$key])) {
            $groupedIssues[$key] = [
                'criterion' => $crit,
                'description' => $i['message'],
                'pages' => $i['urls'] ?? []
            ];
        } else {
             $groupedIssues[$key]['pages'] = array_unique(array_merge($groupedIssues[$key]['pages'], $i['urls'] ?? []));
        }
    }
    ksort($groupedIssues, SORT_NATURAL);

    $snap = $repo->getLiveSnapshot($site_id);
    $scoreStats = $repo->calculateScore($snap); 
    $totalAllIssues = array_sum($scoreStats['counts']);

    $staticOverviewHtml = $fnRenderSummaryBox([
        ['label' => 'Compliance Status', 'value' => $complianceStatus, 'bold' => true, 'sub' => ''],
        ['label' => 'WCAG Standard', 'value' => 'Level AA (2.2)', 'bold' => false, 'sub' => ''],
        ['label' => 'Issues Found', 'value' => $totalAllIssues, 'bold' => false, 'sub' => 'Across all pages']
    ]);

    // --- 2. Static Analysis Stats ---
    $stmtPages = $pdo->prepare("SELECT COUNT(*) FROM pages WHERE site_id = ? AND url NOT LIKE 'JOURNEY:%'");
    $stmtPages->execute([$site_id]);
    $totalPages = $stmtPages->fetchColumn();
    
    $uniqueCriteria = count($groupedIssues);

    $staticStatsHtml = $fnRenderSummaryBox([
        ['label' => 'Total Violations', 'value' => $totalAllIssues, 'bold' => true, 'sub' => 'Across '.$totalPages.' pages'],
        ['label' => 'Unique Issues', 'value' => $uniqueCriteria, 'bold' => true, 'sub' => 'Distinct violation types'],
        ['label' => 'Failed Criteria', 'value' => count($failingStats), 'bold' => false, 'sub' => 'WCAG Success Criteria']
    ]);

        ['label' => 'Failed Criteria', 'value' => $uniqueCriteria, 'bold' => true, 'sub' => 'Unique WCAG criteria']
    ]);
    
    // --- Helper: Badge Generator (Shared) ---
    $fnGetImpactBadge = function($count, $total, $tThresh, $cThresh) {
        if ($total <= 0) return '';
        $pct = ($count / $total) * 100;
        if ($pct >= $tThresh) return '<span class="badge" style="background:#6f42c1;color:#fff;padding:2px 6px;border-radius:4px;font-size:0.8em;vertical-align:middle;margin-left:5px;">Template</span>';
        if ($pct <= $cThresh) return '<span class="badge" style="background:#0dcaf0;color:#000;padding:2px 6px;border-radius:4px;font-size:0.8em;vertical-align:middle;margin-left:5px;">Content</span>';
        return '';
    };

    // 2b. Details (Grouped by Criteria -> Subheadings)
    // Refactored to use the grouped array for details, but we need page counts for badges.
    // The groupedIssues array keys were 'criterion_md5'.
    // Let's iterate groupedIssues and calculate page counts.
    $staticDetailsHtml = '';
    if (empty($groupedIssues)) {
        $staticDetailsHtml = '<p>No static analysis issues were found.</p>';
    } else {
        // V2 Clean Table "Issues arising from static analysis"
        $staticDetailsHtml = '<table class="data-table"><thead><tr><th style="width: 60%">Description of Issue</th><th style="width: 40%">Affected Pages</th></tr></thead><tbody>';
        
        foreach ($groupedIssues as $g) {
            $desc = htmlspecialchars(htmlspecialchars_decode($g['description']));
            $pages = $g['pages'];
            $pCount = count($pages);
            
            // Add Badge
            $badge = $fnGetImpactBadge($pCount, $totalPages, $tmplThresh, $contThresh);
            
            // Bullet list of pages (Limit to 5 for statement readability, or show all?)
            // Statements usually lists detailed evidence. Let's limit to 10.
            $pageLinks = '<ul style="margin: 0; padding-left: 1.2rem;">';
            $shown = 0;
            foreach($pages as $p) {
                if ($shown++ >= 10) {
                    $pageLinks .= '<li><em>... and ' . (count($pages) - 10) . ' more</em></li>';
                    break;
                }
                $disp = parse_url($p, PHP_URL_PATH) ?: $p; 
                $pageLinks .= '<li><a href="'.htmlspecialchars($p).'">'.htmlspecialchars($disp).'</a></li>';
            }
            $pageLinks .= '</ul>';
            
            $staticDetailsHtml .= '<tr>';
            $staticDetailsHtml .= '<td>'.($desc) . $badge . '</td>';
            $staticDetailsHtml .= '<td>'.$pageLinks.'</td>';
            $staticDetailsHtml .= '</tr>';
        }
        $staticDetailsHtml .= '</tbody></table>';
    }
    
    // --- Journey Section ---
    
    // 1. Overview
    // Calculate Stats for Journey Table
    $totalJ = count($journeys);
    $totalSteps = $interactionStats['total_interactions'];
    $failedJ = 0;
    
    foreach($journeys as $j) {
        if($j['issue_count'] > 0) { $failedJ++; }
    }
    
    $journeyStatus = ($failedJ > 0) 
        ? '<span style="color: #b00;">'.$failedJ.' Failed</span>'
        : '<span style="color: #666;">All Passed</span>';

    $journeyOverviewHtml = $fnRenderSummaryBox([
        ['label' => 'Journeys Tested', 'value' => $totalJ, 'bold' => true, 'sub' => 'User Flows'],
        ['label' => 'Interactive Steps', 'value' => $totalSteps, 'bold' => true, 'sub' => 'Clicks, inputs, navigations'],
        ['label' => 'Outcome', 'value' => $journeyStatus, 'bold' => true, 'sub' => '']
    ]);

    // 2. Journey Details (V2 Table - Restored)
    $journeyDetailsHtml = '';
    if (!empty($journeys)) {
        $journeyDetailsHtml .= '<table class="data-table"><thead><tr><th style="width: 30%">Journey</th><th style="width: 20%">Steps</th><th style="width: 50%">Outcome</th></tr></thead><tbody>';
    
        foreach($journeys as $j) {
            $status = ($j['issue_count'] > 0) 
                ? '<span class="status-fail">Failed</span><br><small>'.$j['issue_count'].' Issues Found</small>' 
                : '<span class="status-pass">Passed</span>';
                
            $journeyDetailsHtml .= '<tr>';
            $journeyDetailsHtml .= '<td><strong>'.$j['name'].'</strong><br><small>'.$j['description'].'</small></td>';
            $journeyDetailsHtml .= '<td>'.$j['step_count'].' Steps</td>';
            $journeyDetailsHtml .= '<td>'.$status.'</td>';
            $journeyDetailsHtml .= '</tr>';
        }
        $journeyDetailsHtml .= '</tbody></table>';
    } else {
        $journeyDetailsHtml = '<p>No user journeys have been defined.</p>';
    }
    
    // 3. Journey Interactive Issues (Aggregated)
    $journeyViolations = $repo->getJourneyViolations($site_id);
    if (!empty($journeyViolations)) {
        $journeyDetailsHtml .= '<h4 style="margin-top:2rem;">Common Interactive Issues</h4>';
        $journeyDetailsHtml .= '<p>Issues identified across multiple journeys, classified by impact.</p>';
        $journeyDetailsHtml .= '<table class="data-table"><thead><tr><th style="width: 60%">Issue Description</th><th style="width: 20%">Journeys Affected</th><th style="width: 20%">Impact</th></tr></thead><tbody>';
        
        foreach ($journeyViolations as $jv) {
            $jDesc = htmlspecialchars($jv['message']);
            $jCount = $jv['journey_count'];
            
            // Badge
            $jBadge = $fnGetImpactBadge($jCount, $totalJ, $tmplThresh, $contThresh);
            $pct = round(($jCount / max(1, $totalJ)) * 100);
            
            $journeyDetailsHtml .= '<tr>';
            $journeyDetailsHtml .= '<td>'.$jDesc . $jBadge . '</td>';
            $journeyDetailsHtml .= '<td>'.$jCount.' / '.$totalJ.'</td>';
            $journeyDetailsHtml .= '<td>'.$pct.'%</td>';
            $journeyDetailsHtml .= '</tr>';
        }
        $journeyDetailsHtml .= '</tbody></table>';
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
        'static_stats' => $staticStatsHtml,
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

// catch block removed to use global 500 handler
