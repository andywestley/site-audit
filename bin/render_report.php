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

            foreach ($allVio as $v) {
                $tags = explode(',', $v['wcag_criteria'] ?? '');
                foreach ($tags as $t) {
                    $t = trim($t);
                    // Canonicalize older tags to 2.2 for summary reporting (since 2.2 is a superset)
                    $canonical = $t;
                    if (preg_match('/^wcag2[01](a+)$/', $t, $m)) {
                        $canonical = 'wcag22' . $m[1];
                    }
                    
                    if (isset($tagCounts[$canonical . '_total'])) {
                        $tagCounts[$canonical . '_total'] += $v['instance_count'];
                        $tagCounts[$canonical . '_unique']++;
                    }
                }
            }
            foreach ($tagCounts as $key => $val) {
                $data[$key] = $val;
            }
            
            // Level counts are now purely 2.2 based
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
