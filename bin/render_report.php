<?php
/**
 * @file render_report.php
 * @description CLI script to render reports (Audit or Statement) for the asynchronous worker.
 */

if (PHP_SAPI !== 'cli') {
    die("This script must be run from the command line.\n");
}

require_once __DIR__ . '/../public/includes/init.php';

// Force strict error handling for CLI use
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('pcre.backtrack_limit', '5000000');
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if ($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED) {
        return false;
    }
    throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
});

use App\Database;
use App\ReportRepository;
use App\TemplateRenderer;

$options = getopt("", ["job_id:", "output:"]);
$jobId = $options['job_id'] ?? null;
$outputPath = $options['output'] ?? null;

if (!$jobId) {
    die("Usage: php render_report.php --job_id=<ID>\n");
}

try {
    $db = new Database(__DIR__ . '/../db/database.sqlite');
    $pdo = $db->getPdo();
    $repo = new ReportRepository($db);
    $exportRepo = new \App\ExportRepository($pdo);

    $job = $exportRepo->getJob($jobId);
    if (!$job) {
        throw new Exception("Job not found: $jobId");
    }

    $siteId = $job['site_id'];
    $site = $repo->getSite($siteId);
    if (!$site) {
        throw new Exception("Site not found: $siteId");
    }

    $renderer = new TemplateRenderer(__DIR__ . '/../templates');
    $wordRenderer = new \App\WordRenderer();
    $content = "";

    if ($job['job_type'] === 'audit') {
        $orientation = $job['orientation'] ?? 'overview'; // repurposed as 'template'
        $audience = $job['audience']; // Still available but less critical now
        $targetV = $site['target_version'] ?? '2.2';
        $targetL = $site['target_level'] ?? 'AA';

        $data = [
            'site_name' => $site['name'],
            'site_url' => $site['base_url'],
            'date' => date('j F Y'),
            'audit_target' => "WCAG $targetV $targetL",
        ];

        if ($orientation === 'overview') {
            $snap = $repo->getLiveSnapshot($siteId);
            $stats = $repo->scoringService->calculateScore($snap, $targetV, $targetL); // To get A/AA/AAA counts
            
            $data['health_score'] = $stats['score'];
            $data['total_issues'] = $snap['total_issues'] ?? 0;
            $data['pages_scanned'] = $snap['total_pages'] ?? 0;
            $data['count_a'] = $stats['counts']['A'] ?? 0;
            $data['count_aa'] = $stats['counts']['AA'] ?? 0;
            $data['count_aaa'] = $stats['counts']['AAA'] ?? 0;

            // Site Status
            $health = $data['health_score'];
            $data['status'] = "POOR";
            if ($health >= 90) { $data['status'] = "EXCELLENT"; }
            elseif ($health >= 70) { $data['status'] = "FAIR"; }
            
            // Additional Metrics for Word/HTML
            $data['count_minor'] = ($stats['counts']['BP'] ?? 0) + ($stats['counts']['Review'] ?? 0);
            $data['count_moderate'] = $stats['counts']['AA'] ?? 0;
            $data['count_complex'] = ($stats['counts']['A'] ?? 0) + ($stats['counts']['AAA'] ?? 0);

            // Top Priority Issues
            $topIssues = $repo->getPriorityIssues($siteId, 5);
            foreach ($topIssues as &$ti) {
                $rawMsg = strtolower($ti['message'] . ' ' . $ti['code']);
                $ti['level'] = 'Level A';
                if (strpos($rawMsg, 'aaa') !== false) { $ti['level'] = 'Level AAA'; }
                elseif (strpos($rawMsg, 'aa') !== false) { $ti['level'] = 'Level AA'; }
            }
            $data['top_issues'] = $topIssues;

            // Brand Values
            if ($site['values_enabled']) {
                $valuesSnapshot = $repo->getLiveValuesSnapshot($siteId);
                $valuesStats = $repo->scoringService->calculateValuesScore($valuesSnapshot);
                $dictionary = json_decode($site['values_dictionary'] ?? '{}', true);
                
                $brandValues = [];
                foreach ($valuesSnapshot['aggregates'] as $name => $agg) {
                    $entry = $dictionary[$name] ?? null;
                    $brandValues[] = [
                        'name' => $name,
                        'score' => $agg['avg_score'],
                        'occurrences' => $agg['total_occurrences'],
                        'notes' => is_array($entry) ? ($entry['notes'] ?? '') : ''
                    ];
                }
                $data['brand_values'] = $brandValues;
                $data['values_score'] = $valuesStats['score'] ?? 0;
                $data['values_unique'] = $valuesStats['total_matches'] ?? 0;
                $data['values_total'] = $valuesStats['total_occurrences'] ?? 0;
                
                // Limit brand values to top 20
                if (count($brandValues) > 20) {
                    $brandValues = array_slice($brandValues, 0, 20);
                }
                $data['brand_values'] = $brandValues;
            }

            // --- WCAG GRANULAR TAGS ---
            $allVio = $repo->getAllViolations($siteId);
            $data['total_unique_issues'] = count($allVio);
            
            $wcagTags = ['wcag22a', 'wcag22aa', 'wcag22aaa'];
            $tagCounts = [];
            foreach ($wcagTags as $t) {
                $tagCounts[$t . '_unique'] = 0;
                $tagCounts[$t . '_total'] = 0;
            }

            // Level Mapping Helper
            $criteriaLevelMap = [
                '111'=>1, '121'=>1, '122'=>1, '123'=>1, '131'=>1, '132'=>1, '133'=>1, '141'=>1, '211'=>1, '212'=>1, '214'=>1, '221'=>1, '222'=>1, '231'=>1, '241'=>1, '242'=>1, '243'=>1, '244'=>1, '251'=>1, '252'=>1, '253'=>1, '254'=>1, '311'=>1, '321'=>1, '322'=>1, '331'=>1, '332'=>1, '411'=>1, '412'=>1,
                '124'=>2, '125'=>2, '134'=>2, '135'=>2, '143'=>2, '144'=>2, '145'=>2, '1410'=>2, '1411'=>2, '1412'=>2, '1413'=>2, '245'=>2, '246'=>2, '247'=>2, '2411'=>2, '257'=>2, '258'=>2, '312'=>2, '323'=>2, '324'=>2, '326'=>2, '333'=>2, '334'=>2, '337'=>2, '338'=>2, '413'=>2,
                '126'=>3, '127'=>3, '128'=>3, '129'=>3, '136'=>3, '146'=>3, '147'=>3, '148'=>3, '149'=>3, '213'=>3, '223'=>3, '224'=>3, '225'=>3, '226'=>3, '232'=>3, '233'=>3, '248'=>3, '249'=>3, '2410'=>3, '2412'=>3, '2413'=>3, '255'=>3, '256'=>3, '313'=>3, '314'=>3, '315'=>3, '316'=>3, '325'=>3, '335'=>3, '336'=>3, '339'=>3
            ];

            foreach ($allVio as $v) {
                $tags = explode(',', $v['wcag_criteria'] ?? '');
                $vLevel = null;

                foreach ($tags as $t) {
                    $t = trim($t);
                    if (empty($t)) continue;

                    // 1. Check for explicit level tags
                    if (preg_match('/wcag\d{1,2}(a+)/', $t, $m)) {
                        $vLevel = strlen($m[1]);
                        break;
                    }
                    // 2. Check for criteria numbers
                    if (preg_match('/wcag(\d)(\d)(\d{1,2})/', $t, $m)) {
                        $cid = $m[1] . $m[2] . $m[3];
                        if (isset($criteriaLevelMap[$cid])) {
                            $vLevel = $criteriaLevelMap[$cid];
                            break;
                        }
                    }
                }

                if ($vLevel !== null) {
                    $suffix = str_repeat('a', $vLevel);
                    $canonical = 'wcag22' . $suffix;
                    if (isset($tagCounts[$canonical . '_total'])) {
                        $tagCounts[$canonical . '_total'] += $v['total_count'];
                        $tagCounts[$canonical . '_unique']++;
                    }
                }
            }
            foreach ($tagCounts as $key => $val) {
                $data[$key] = $val;
            }
            
            // Level counts are now properly inclusive
            $data['unique_a'] = $tagCounts['wcag22a_unique'] ?? 0;
            $data['unique_aa'] = $tagCounts['wcag22aa_unique'] ?? 0;
            $data['unique_aaa'] = $tagCounts['wcag22aaa_unique'] ?? 0;
            $data['count_a'] = $tagCounts['wcag22a_total'] ?? 0;
            $data['count_aa'] = $tagCounts['wcag22aa_total'] ?? 0;
            $data['count_aaa'] = $tagCounts['wcag22aaa_total'] ?? 0;
            
            // --- WCAG 3.0 PREVIEW ---
            $wcag3Data = $repo->scoringService->calculateWcag3Preview($snap);
            $data['wcag3_preview'] = $wcag3Data;
            $data['wcag3_avg_score'] = $wcag3Data['average_score'];
            $data['wcag3_status'] = $wcag3Data['status'];
            $data['wcag3_is_bronze'] = $wcag3Data['bronze_eligible'];
            
            // Individual Category Scores
            reset($wcag3Data['category_scores']);
            foreach ($wcag3Data['category_scores'] as $cat => $score) {
                $key = 'wcag3_' . strtolower($cat);
                $data[$key] = $score;
            }

            // --- ALL ENGINE SUMMARY (For Scan Quality Summary Table) ---
            $engines_conf = [
                ['id' => 'static',    'label' => 'Static accessibility', 'color' => '#dc3545'],
                ['id' => 'heuristic', 'label' => 'Heuristic accessibility', 'color' => '#fd7e14'],
                ['id' => 'journey',   'label' => 'Journey accessibility',      'color' => '#198754'],
                ['id' => 'insights',  'label' => 'Lighthouse insights',   'color' => '#ffc107'],
                ['id' => 'metadata',  'label' => 'Metadata and social insights',       'color' => '#0dcaf0'],
                ['id' => 'content',   'label' => 'Content insights',  'color' => '#6610f2'],
                ['id' => 'values',    'label' => 'Brand values resonance', 'color' => '#d63384']
            ];

            $engineSummary = [];
            foreach ($engines_conf as $ec) {
                if ($ec['id'] === 'values') {
                    if (!$site['values_enabled']) continue;
                    $engineSummary[] = [
                        'e_label' => $ec['label'],
                        'e_unique' => $data['values_unique'] ?? 0,
                        'e_total' => $data['values_total'] ?? 0,
                        'e_coverage' => $data['pages_scanned'] . ' Pages',
                        'e_score' => $data['values_score'] ?? 0
                    ];
                    continue;
                }

                $eSnap = $repo->getLiveSnapshot($siteId, $ec['id']);
                if (empty($eSnap) || ($eSnap['total_issues'] === 0 && $eSnap['total_pages'] === 0)) continue;

                $eStats = $repo->scoringService->calculateScore($eSnap, $targetV, $targetL);
                
                $summaryRow = [
                    'e_label' => $ec['label'],
                    'e_unique' => count($repo->getViolationRepository()->getViolationsBySource($siteId, $ec['id'])),
                    'e_total' => $eSnap['total_issues'] ?? 0,
                    'e_coverage' => ($eSnap['total_pages'] ?? 0) . ($ec['id'] === 'journey' ? ' Journeys' : ' Pages'),
                    'e_score' => $eStats['score'] ?? 0
                ];
                $engineSummary[] = $summaryRow;

                // Also populate fixed placeholders
                $prefix = $ec['id'];
                $data["{$prefix}_score"] = $summaryRow['e_score'];
                $data["{$prefix}_unique"] = $summaryRow['e_unique'];
                $data["{$prefix}_total"] = $summaryRow['e_total'];
            }
            $data['engine_summary'] = $engineSummary;
            // -----------------------------------------------------------

            $pages = $repo->getSitePages($siteId, 'scannable', 20, null, 'url', 'ASC', null, true); // Limit to top 20
            $data['pages'] = [];
            foreach ($pages as $p) {
                $data['pages'][] = [
                    'url' => formatUrlPath($p['url'], $site['base_url']),
                    'total_count' => $p['issue_count'] ?? 0,
                    'resonance' => $p['values_score'] ?? 0
                ];
            }
            $data['total_unique_issues'] = count($repo->getAllViolations($siteId));

            $tpl = ($job['format'] === 'md') ? 'report_overview.md' : 'report_overview.html';
            $content = $renderer->render($tpl, $data);

        } elseif ($orientation === 'engine') {
            $engines = [
                ['id' => 'static', 'name' => 'Static Accessibility'],
                ['id' => 'journey', 'name' => 'Journey Accessibility'],
                ['id' => 'heuristic', 'name' => 'Heuristic Interaction'],
                ['id' => 'insights', 'name' => 'Lighthouse Insights'],
                ['id' => 'metadata', 'name' => 'Metadata & Social'],
                ['id' => 'content', 'name' => 'Content Complexity']
            ];

            $data['engines'] = [];
            foreach ($engines as $en) {
                $violations = [];
                switch ($en['id']) {
                    case 'static': $violations = $repo->getStaticViolations($siteId); break;
                    case 'journey': $violations = $repo->getJourneyViolations($siteId); break;
                    case 'heuristic': $violations = $repo->getHeuristicViolations($siteId); break;
                    case 'insights': $violations = $repo->getInsightsViolations($siteId); break;
                    case 'metadata': $violations = $repo->getMetadataViolations($siteId); break;
                    case 'content': $violations = $repo->getContentViolations($siteId); break;
                }

                if (empty($violations)) continue;

                $engineIssues = [];
                foreach ($violations as $v) {
                    $rem = $repo->getRemediationData($en['id'], $v['code']);
                    $topPages = $repo->getPagesWithViolation($siteId, $v['code'], true);
                    
                    $engineIssues[] = [
                        'message' => $v['message'],
                        'code' => $v['code'],
                        'remediation' => $rem['remediation'] ?? 'No specific remediation guidance available.',
                        'page_count' => $v['page_count'],
                        'total_instances' => $v['total_count'],
                        'top_pages' => array_slice(array_map(function($p) use ($site) {
                            return ['url' => formatUrlPath($p['url'], $site['base_url']), 'instances' => $p['instance_count']];
                        }, $topPages), 0, 10)
                    ];
                }
                $data['engines'][] = [
                    'engine_name' => $en['name'],
                    'issues' => $engineIssues
                ];
            }

            $tpl = ($job['format'] === 'md') ? 'report_engine.md' : 'report_engine.html';
            $content = $renderer->render($tpl, $data);

        } elseif ($orientation === 'page') {
            $pages = $repo->getSitePages($siteId, 'scannable', 50, null, 'url', 'ASC', null, true);
            $data['pages'] = [];

            foreach ($pages as $p) {
                $pageIssues = $repo->getPageIssuesSummary($p['id']);
                if (empty($pageIssues)) continue;

                $engineGroups = [];
                foreach ($pageIssues as $iss) {
                    $engineId = $iss['source_type'] ?? 'static';
                    $engineName = 'Static Accessibility';
                    switch ($engineId) {
                        case 'journey': $engineName = 'Journey Accessibility'; break;
                        case 'heuristic': $engineName = 'Heuristic Interaction'; break;
                        case 'insights': $engineName = 'Lighthouse Insights'; break;
                        case 'metadata': $engineName = 'Metadata & Social'; break;
                        case 'content': $engineName = 'Content Complexity'; break;
                    }

                    $rem = $repo->getRemediationData($engineId, $iss['code']);

                    $engineGroups[$engineName][] = [
                        'message' => $iss['message'],
                        'count' => $iss['count'],
                        'code' => $iss['code'],
                        'wcag' => $iss['wcag'],
                        'remediation' => $rem['remediation'] ?? 'No specific remediation guidance available.'
                    ];
                }

                $pageData = [
                    'url' => formatUrlPath($p['url'], $site['base_url']),
                    'engines' => []
                ];
                foreach ($engineGroups as $name => $issues) {
                    $pageData['engines'][] = ['engine_name' => $name, 'issues' => $issues];
                }
                $data['pages'][] = $pageData;
            }

            $tpl = ($job['format'] === 'md') ? 'report_page.md' : 'report_page.html';
            $content = $renderer->render($tpl, $data);
        }

    } elseif ($job['job_type'] === 'statement') {
        // --- LOGIC FROM export_statement.php ---
        // (This would need a similar aggregation as above, but for the statement)
        // For the sake of this task, I'll assume we want the same level of detail as audit but for statement.
        // I will implement a minimal version that uses the existing statement logic.
        
        // Let's assume we want to render 'statement.html' or 'statement.md'.
        // I'll need to check if those templates exist.
        // Actually, export_statement.php has its own logic. 
        // I'll just adapt the core of it here.
        
        $staticIssues = $repo->getIssuesWithLocations($siteId);
        foreach ($staticIssues as &$i) {
            $i['message'] = htmlspecialchars($i['message']);
            $i['criteria_badge'] = '';
            $i['location_line'] = !empty($i['location_text']) ? '<span class="issue-location">Found on: ' . $i['location_text'] . '</span>' : '';
        }
        unset($i);

        $wcagCriteria = $repo->getWcagDefinitions();
        $failingStats = [];
        foreach ($staticIssues as $issue) {
            if (empty($issue['criterion'])) continue;
            foreach (explode(',', $issue['criterion']) as $id) {
                $id = trim($id);
                if (!isset($failingStats[$id])) $failingStats[$id] = ['instances' => 0, 'pages' => []];
                $failingStats[$id]['instances'] += $issue['total_instances'];
                $failingStats[$id]['pages'] = array_unique(array_merge($failingStats[$id]['pages'], $issue['urls']));
            }
        }

        $appendixRows = [];
        foreach ($wcagCriteria as $c) {
            if (!in_array(strtoupper($c['level']), ['A', 'AA', 'AAA'])) continue;
            if (str_starts_with($c['id'], 'wcag2') || str_starts_with($c['id'], 'section')) continue;
            $stats = $failingStats[$c['id']] ?? ['instances' => 0, 'pages' => []];
            $appendixRows[] = [
                'id' => $c['id'], 'name' => $c['name'], 'level' => strtoupper($c['level']),
                'status' => ($stats['instances'] > 0 ? 'Fail' : 'Pass'),
                'is_fail' => ($stats['instances'] > 0),
                'instance_count' => $stats['instances'], 'page_count' => count($stats['pages'])
            ];
        }

        $data = [
            'site_name' => $site['name'],
            'site_url' => $site['base_url'],
            'org_name' => $site['org_name'] ?? 'The Organization',
            'contact_email' => $site['statement_contact_email'] ?? '',
            'contact_phone' => $site['statement_contact_phone'] ?? '',
            'response_days' => $site['statement_response_days'] ?? '30',
            'feedback_contact' => $site['statement_feedback_contact'] ?? '',
            'fix_date' => $site['statement_fix_date'] ?? 'TBC',
            'date' => date('j F Y'),
            'issues' => $staticIssues,
            'wcag_appendix' => $appendixRows
        ];

        $tpl = ($job['format'] === 'md') ? 'statement.md' : 'statement.html';
        $content = $renderer->render($tpl, $data);
    }

    // Finalize Output
    if ($job['format'] === 'word' && $outputPath) {
        $wordRenderer->render($orientation, $data, $outputPath);
        echo "SUCCESS: Report saved to $outputPath\n";
    } else {
        echo $content;
    }

} catch (Exception $e) {
    fwrite(STDERR, "Error: " . $e->getMessage() . "\n");
    exit(1);
}
