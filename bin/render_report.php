<?php
/**
 * @file render_report.php
 * @description CLI script to render reports (Audit or Statement) for the asynchronous worker.
 */

if (PHP_SAPI !== 'cli') {
    die("This script must be run from the command line.\n");
}

require_once __DIR__ . '/../public/includes/init.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('pcre.backtrack_limit', '5000000');
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if ($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED) return false;
    throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
});

use App\Database;
use App\ReportRepository;
use App\TemplateRenderer;

$options = getopt("", ["job_id:", "output:"]);
$jobId = $options['job_id'] ?? null;
$outputPath = $options['output'] ?? null;

if (!$jobId) die("Usage: php render_report.php --job_id=<ID>\n");

try {
    $db = new Database(__DIR__ . '/../db/database.sqlite');
    $pdo = $db->getPdo();
    $repo = new ReportRepository($db);
    $exportRepo = new \App\ExportRepository($pdo);

    $job = $exportRepo->getJob($jobId);
    if (!$job) throw new Exception("Job not found: $jobId");

    $siteId = $job['site_id'];
    $site = $repo->getSite($siteId);
    if (!$site) throw new Exception("Site not found: $siteId");

    $renderer = new TemplateRenderer(__DIR__ . '/../templates');
    $wordRenderer = new \App\WordRenderer();
    $content = "";

    if ($job['job_type'] === 'audit') {
        $orientation = $job['orientation'] ?? 'overview';
        $targetV = $site['target_version'] ?? '2.2';
        $targetL = $site['target_level'] ?? 'AA';

        // --- 1. GLOBAL STATS (Always calculated for all report types) ---
        $snap = $repo->getLiveSnapshot($siteId);
        $scoreStats = $repo->scoringService->calculateScore($snap, $targetV, $targetL);
        $allVio = $repo->getAllViolations($siteId);

        $data = [
            'site_name' => (string)($site['name'] ?? 'N/A'),
            'site_url' => (string)($site['base_url'] ?? 'N/A'),
            'date' => date('j F Y'),
            'audit_target' => "WCAG $targetV $targetL",
            'health_score' => (int)($scoreStats['score'] ?? 0),
            'site_score' => (int)($scoreStats['score'] ?? 0), // Alias
            'score' => (int)($scoreStats['score'] ?? 0), // Alias
            'status' => $repo->scoringService->getHealthStatus($scoreStats['score'] ?? 0),
            'compliance_status' => $repo->scoringService->getHealthStatus($scoreStats['score'] ?? 0), // Alias
            'total_issues' => (int)($snap['total_issues'] ?? 0),
            'issue_count' => (int)($snap['total_issues'] ?? 0), // Alias
            'total_unique_issues' => count($allVio),
            'pages_scanned' => (int)($snap['total_pages'] ?? 0),
            'count_a' => (int)($scoreStats['counts']['A'] ?? 0),
            'count_aa' => (int)($scoreStats['counts']['AA'] ?? 0),
            'count_aaa' => (int)($scoreStats['counts']['AAA'] ?? 0),
        ];

        // WCAG 2.2 Detailed counts
        $tagCounts = [
            'wcag22a_total' => 0, 'wcag22aa_total' => 0, 'wcag22aaa_total' => 0,
            'wcag22a_unique' => 0, 'wcag22aa_unique' => 0, 'wcag22aaa_unique' => 0,
        ];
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
                if (preg_match('/wcag\d{1,2}(a+)/i', $t, $m)) { $vLevel = strlen($m[1]); break; }
                if (preg_match('/wcag(\d)(\d)(\d{1,2})/', $t, $m)) {
                    $cid = $m[1] . $m[2] . $m[3];
                    if (isset($criteriaLevelMap[$cid])) { $vLevel = $criteriaLevelMap[$cid]; break; }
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
        foreach ($tagCounts as $key => $val) { $data[$key] = $val; }
        $data['unique_a'] = $tagCounts['wcag22a_unique'] ?? 0;
        $data['unique_aa'] = $tagCounts['wcag22aa_unique'] ?? 0;
        $data['unique_aaa'] = $tagCounts['wcag22aaa_unique'] ?? 0;

        // WCAG 3.0 (multi-engine outcome aggregation + site assertions)
        $wcag3Data = $repo->scoringService->calculateWcag3Preview([
            'static'          => $snap,
            'heuristic'       => $repo->getLiveSnapshot($siteId, 'heuristic'),
            'journey'         => $repo->getLiveSnapshot($siteId, 'journey'),
            'content'         => $repo->getLiveSnapshot($siteId, 'content'),
            'neurodivergence' => $repo->getLiveSnapshot($siteId, 'neurodivergence'),
            'coga'            => $repo->getLiveSnapshot($siteId, 'coga'),
        ], \App\ScoringService::resolveAssertionsForSite($site ?? []));
        $data['wcag3_avg_score'] = $wcag3Data['average_score'];
        $data['wcag3_status'] = $wcag3Data['status'];
        $data['wcag3_is_bronze'] = $wcag3Data['bronze_eligible'];
        $data['wcag3_critical_count'] = $wcag3Data['critical_error_count'];
        $data['wcag3_critical_errors'] = $wcag3Data['critical_errors'];
        $data['wcag3_foundational_score'] = $wcag3Data['foundational_score'];
        $data['wcag3_supplemental_score'] = $wcag3Data['supplemental_score'];
        foreach ($wcag3Data['category_scores'] as $cat => $score) {
            $data['wcag3_' . strtolower(preg_replace('/[^a-z0-9]+/i', '_', $cat))] = $score;
        }


        // --- 2. ENGINE SUMMARY (Available to all report orientations) ---
        if ($site['values_enabled'] ?? false) {
            $valuesSnapshot = $repo->getLiveValuesSnapshot($siteId);
            $valuesStats = $repo->scoringService->calculateValuesScore($valuesSnapshot);
            $dictionary = json_decode($site['values_dictionary'] ?? '{}', true);
            $brandValues = [];
            foreach ($valuesSnapshot['aggregates'] as $name => $agg) {
                $entry = $dictionary[$name] ?? null;
                $brandValues[] = [
                    'name' => $name, 'score' => $agg['avg_score'], 'occurrences' => $agg['total_occurrences'],
                    'notes' => is_array($entry) ? ($entry['notes'] ?? '') : ''
                ];
            }
            $data['brand_values'] = array_slice($brandValues, 0, 20);
            $data['values_score'] = $valuesStats['score'] ?? 0;
            $data['values_unique'] = $valuesStats['total_matches'] ?? 0;
            $data['values_total'] = $valuesStats['total_occurrences'] ?? 0;
        }

        $engines_conf = [
            ['id' => 'static', 'label' => 'Static accessibility'],
            ['id' => 'heuristic', 'label' => 'Heuristic accessibility'],
            ['id' => 'journey', 'label' => 'Journey accessibility'],
            ['id' => 'insights', 'label' => 'Lighthouse insights'],
            ['id' => 'metadata', 'label' => 'Metadata and social insights'],
            ['id' => 'content', 'label' => 'Content insights'],
            ['id' => 'values', 'label' => 'Brand values resonance']
        ];
        $engineSummary = [];
        foreach ($engines_conf as $ec) {
            if ($ec['id'] === 'values' && !($site['values_enabled'] ?? false)) continue;
            $eSnap = ($ec['id'] === 'values') ? null : $repo->getLiveSnapshot($siteId, $ec['id']);
            
            // Allow 0-issue engines in summary for completeness
            
            // CRITICAL: Pass engine ID to ensure specific scoring rules are applied (e.g. for non-WCAG engines)
            $eStats = ($ec['id'] === 'values') ? null : $repo->scoringService->calculateScore($eSnap, $targetV, $targetL, $ec['id']);
            
            $summaryRow = [
                'e_label' => $ec['label'],
                'e_unique' => ($ec['id'] === 'values') ? ($data['values_unique'] ?? 0) : ($eSnap['total_unique_issues'] ?? 0),
                'e_total' => ($ec['id'] === 'values') ? ($data['values_total'] ?? 0) : ($eSnap['total_issues'] ?? 0),
                'e_score' => ($ec['id'] === 'values') ? ($data['values_score'] ?? 0) : ($eStats['score'] ?? 0),
                'e_coverage' => ($ec['id'] === 'journey' ? (($eSnap['total_pages'] ?? 0) . ' Journeys') : (($eSnap['total_pages'] ?? 0) . ' Pages'))
            ];
            $engineSummary[] = $summaryRow;
            $data["{$ec['id']}_score"] = $summaryRow['e_score'];
            $data["{$ec['id']}_unique"] = $summaryRow['e_unique'];
            $data["{$ec['id']}_total"] = $summaryRow['e_total'];
        }
        $data['engine_summary'] = $engineSummary;

        // --- 3. ORIENTATION SPECIFIC DATA ---
        if ($orientation === 'overview') {
            $topIssues = $repo->getPriorityIssues($siteId, 5);
            $remediationService = new \App\RemediationService();
            foreach ($topIssues as &$ti) {
                $rawMsg = strtolower($ti['message'] . ' ' . $ti['code']);
                $ti['level'] = (strpos($rawMsg, 'aaa') !== false) ? 'Level AAA' : (strpos($rawMsg, 'aa') !== false ? 'Level AA' : 'Level A');
                
                $rem = $remediationService->getRemediation('static', $ti['code']);
                $ti['pi_impact'] = $rem['impact'] ?? 'N/A';
                $ti['pi_remediation'] = $rem['remediation'] ?? 'N/A';
                $ti['pi_references'] = !empty($rem['references']) ? implode("\n", array_map(function($r) { return "{$r['title']} ({$r['url']})"; }, $rem['references'])) : 'None';
            }
            $data['top_issues'] = $topIssues;
            $pages = $repo->getSitePages($siteId, 'scannable', 20, null, 'url', 'ASC', null, true);
            $data['pages'] = [];
            foreach ($pages as $p) {
                $displayUrl = $p['display_url'] ?? $p['url'];
                
                // Robust root-relative stripping
                $parsedBase = parse_url($site['base_url'] ?? '');
                $parsedUrl = parse_url($displayUrl);
                $hostB = strtolower(preg_replace('/^www\./', '', $parsedBase['host'] ?? ''));
                $hostU = strtolower(preg_replace('/^www\./', '', $parsedUrl['host'] ?? ''));
                if (!empty($hostU) && ($hostU === $hostB)) {
                    $displayUrl = ($parsedUrl['path'] ?? '/') . (isset($parsedUrl['query']) ? '?' . $parsedUrl['query'] : '');
                }
                
                // Handle human-readable names for journeys
                $name = $p['title'] ?? ($p['name'] ?? null);
                if (!$name && strpos($displayUrl, 'JOURNEY:') === 0) {
                    $name = "Journey: " . substr($displayUrl, 8);
                } else if (!$name) {
                    $name = $displayUrl;
                }

                // Query and aggregate engine counts for this page to populate inventory columns
                $pageIssues = $repo->getPageIssuesSummary($p['id']);
                $counts = [
                    'static'    => ['unique' => 0, 'instances' => 0],
                    'heuristic' => ['unique' => 0, 'instances' => 0],
                    'journey'   => ['unique' => 0, 'instances' => 0],
                    'insights'  => ['unique' => 0, 'instances' => 0],
                    'metadata'  => ['unique' => 0, 'instances' => 0],
                    'content'   => ['unique' => 0, 'instances' => 0]
                ];
                $distinctTotal = 0;
                $instancesTotal = 0;

                foreach ($pageIssues as $iss) {
                    $eId = $iss['source_type'] ?? 'static';
                    $code = $iss['code'] ?? '';
                    $isJourneyPage = (strpos($p['url'] ?? '', 'JOURNEY:') === 0);

                    // Normalize engine ID to match database classification
                    $normId = 'static';
                    if (in_array($eId, ['static', 'axe'])) {
                        $normId = 'static';
                    } elseif ($eId === 'journey' || ($eId === 'heuristic' && $isJourneyPage)) {
                        $normId = 'journey';
                    } elseif ($eId === 'heuristic' && !$isJourneyPage && strpos($code, 'BP.') !== 0) {
                        $normId = 'heuristic';
                    } elseif (strpos($code, 'BP.') === 0 || in_array($eId, ['insight', 'insights', 'lighthouse'])) {
                        $normId = 'insights';
                    } elseif ($eId === 'metadata') {
                        $normId = 'metadata';
                    } elseif ($eId === 'content') {
                        $normId = 'content';
                    } else {
                        $normId = $eId;
                    }

                    if (isset($counts[$normId])) {
                        $counts[$normId]['unique']++;
                        $counts[$normId]['instances'] += (int)($iss['count'] ?? 1);
                    }
                    if ($normId !== 'values') {
                        $distinctTotal++;
                        $instancesTotal += (int)($iss['count'] ?? 1);
                    }
                }

                $data['pages'][] = [
                    'url' => $displayUrl, 
                    'p_url' => $displayUrl, 
                    'p_name' => $name,
                    'p_issues' => $p['issue_count'] ?? 0, 
                    'p_resonance' => $p['values_score'] ?? 0,
                    'resonance' => $p['values_score'] ?? 0,
                    'distinct_count' => $distinctTotal,
                    'total_count' => $instancesTotal,
                    'static_unique' => $counts['static']['unique'],
                    'static_instances' => $counts['static']['instances'],
                    'journey_unique' => $counts['journey']['unique'],
                    'journey_instances' => $counts['journey']['instances'],
                    'heuristic_unique' => $counts['heuristic']['unique'],
                    'heuristic_instances' => $counts['heuristic']['instances'],
                    'insights_unique' => $counts['insights']['unique'],
                    'insights_instances' => $counts['insights']['instances'],
                    'metadata_unique' => $counts['metadata']['unique'],
                    'metadata_instances' => $counts['metadata']['instances'],
                    'content_unique' => $counts['content']['unique'],
                    'content_instances' => $counts['content']['instances']
                ];
            }

            // Calculate historical trends chronologically
            $limit = 30;
            $hStatic = $repo->getSiteHistory($siteId, 'static', $limit);
            $hHeuristic = $repo->getSiteHistory($siteId, 'heuristic', $limit);
            $hInsights = $repo->getSiteHistory($siteId, 'insights', $limit);
            $hMetadata = $repo->getSiteHistory($siteId, 'metadata', $limit);
            $hContent = $repo->getSiteHistory($siteId, 'content', $limit);
            $hJourney = $repo->getJourneyHistory($siteId, $limit);
            $hValues = $repo->getSiteHistory($siteId, 'values', $limit);

            $allDates = [];
            $historiesList = [
                'static'    => $hStatic,
                'heuristic' => $hHeuristic,
                'insights'  => $hInsights,
                'metadata'  => $hMetadata,
                'content'   => $hContent,
                'journey'   => $hJourney,
                'values'    => $hValues
            ];

            foreach ($historiesList as $hArr) {
                foreach ($hArr as $record) {
                    if (!empty($record['recorded_at'])) {
                        $d = date('Y-m-d', strtotime($record['recorded_at']));
                        $allDates[$d] = true;
                    }
                }
            }
            ksort($allDates);
            $uniqueDates = array_keys($allDates);
            if (count($uniqueDates) > $limit) {
                $uniqueDates = array_slice($uniqueDates, -$limit);
            }

            if (!function_exists('getRecordForDate')) {
                function getRecordForDate(array $history, string $day) {
                    $latest = null;
                    foreach ($history as $record) {
                        $recDay = date('Y-m-d', strtotime($record['recorded_at']));
                        if ($recDay <= $day) {
                            $latest = $record;
                        } else {
                            break;
                        }
                    }
                    return $latest;
                }
            }

            $historicalTrends = [];
            foreach ($uniqueDates as $day) {
                $staticRec = getRecordForDate($hStatic, $day);
                $heuristicRec = getRecordForDate($hHeuristic, $day);
                $journeyRec = getRecordForDate($hJourney, $day);
                $metadataRec = getRecordForDate($hMetadata, $day);
                $contentRec = getRecordForDate($hContent, $day);
                $insightsRec = getRecordForDate($hInsights, $day);
                $valuesRec = getRecordForDate($hValues, $day);

                $sStats = $staticRec ? $repo->scoringService->calculateScore($staticRec, $targetV, $targetL, 'static') : ['score' => 0, 'total_pages' => 0];
                $hStats = $heuristicRec ? $repo->scoringService->calculateScore($heuristicRec, $targetV, $targetL, 'heuristic') : ['score' => null, 'total_pages' => 0];
                
                $jStats = ['score' => null, 'total_pages' => 0];
                if ($journeyRec) {
                    $journeyRecMapped = $journeyRec;
                    $journeyRecMapped['total_pages'] = $journeyRecMapped['total_journeys'] ?? 0;
                    $jStats = $repo->scoringService->calculateScore($journeyRecMapped, $targetV, $targetL, 'journey');
                }

                $mStats = $metadataRec ? $repo->scoringService->calculateScore($metadataRec, $targetV, $targetL, 'metadata') : ['score' => null, 'total_pages' => 0];
                $cStats = $contentRec ? $repo->scoringService->calculateScore($contentRec, $targetV, $targetL, 'content') : ['score' => null, 'total_pages' => 0];
                $iStats = $insightsRec ? $repo->scoringService->calculateScore($insightsRec, $targetV, $targetL, 'insights') : ['score' => null, 'total_pages' => 0];
                $vStats = $valuesRec ? $repo->scoringService->calculateScore($valuesRec, $targetV, $targetL, 'values') : ['score' => null, 'total_pages' => 0];

                $unified = $repo->calculateUnifiedScore($sStats, $hStats, $jStats, $mStats, $cStats, $iStats, $vStats);

                $historicalTrends[] = [
                    'date' => date('M d, Y', strtotime($day)),
                    'omni_score' => $unified['score'],
                    'static_score' => $sStats['score'] ?? 0,
                    'heuristic_score' => $hStats['score'] ?? null,
                    'journey_score' => $jStats['score'] ?? null,
                    'metadata_score' => $mStats['score'] ?? null,
                    'content_score' => $cStats['score'] ?? null,
                    'insights_score' => $iStats['score'] ?? null,
                    'values_score' => $vStats['score'] ?? null
                ];
            }
            $data['historical_trends'] = $historicalTrends;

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
            $remediationService = new \App\RemediationService();
            
            foreach ($engines as $en) {
                $violations = $repo->getViolationRepository()->getViolationsBySource($siteId, $en['id']);
                if (empty($violations)) continue;
                
                $engineIssues = [];
                foreach ($violations as $v) {
                    $code = $v['code'];
                    $rem = $remediationService->getRemediation($en['id'], $code);
                    
                    // Fetch all pages affected by this specific issue with instance counts
                    $pagesWithIssue = $repo->getPagesWithViolation($siteId, $code, true);
                    // Sort descending by instance count
                    usort($pagesWithIssue, function($a, $b) {
                        return ($b['instance_count'] ?? 0) <=> ($a['instance_count'] ?? 0);
                    });
                    
                    $issuePages = [];
                    foreach ($pagesWithIssue as $p) {
                        $displayPath = $p['url'];
                        if (!empty($site['base_url'])) {
                            $base = rtrim($site['base_url'], '/');
                            if (strpos($displayPath, $base) === 0) {
                                $displayPath = substr($displayPath, strlen($base));
                                if (empty($displayPath)) $displayPath = '/';
                            }
                        }
                        $issuePages[] = [
                            'eip_path' => $displayPath,
                            'eip_count' => $p['instance_count'] ?? 1
                        ];
                    }
                    
                    $engineIssues[] = [
                        'ei_label' => $v['message'],
                        'ei_category' => ucfirst($v['type'] ?? 'error'),
                        'ei_description' => $rem['description'] ?? 'No detailed description available.',
                        'ei_impact' => $rem['impact'] ?? 'No impact description available.',
                        'ei_solution' => $rem['remediation'] ?? 'No specific remediation steps available.',
                        'ei_references' => !empty($rem['references']) ? implode("\n", array_map(function($r) { return "{$r['title']} ({$r['url']})"; }, $rem['references'])) : 'None',
                        'ei_pages' => $issuePages
                    ];
                }
                
                $data['engines'][] = [
                    'engine_name' => $en['name'],
                    'engine_id' => $en['id'],
                    'issues' => $engineIssues
                ];
            }
            $tpl = ($job['format'] === 'md') ? 'report_engine.md' : 'report_engine.html';
            $content = $renderer->render($tpl, $data);

        } elseif ($orientation === 'page') {
            $sitePages = $repo->getSitePages($siteId, 'scannable', 100, null, 'url', 'ASC', null, true);
            $data['pages'] = [];
            $data['journeys'] = [];
            foreach ($sitePages as $p) {
                $isJourney = (strpos($p['url'] ?? '', 'JOURNEY:') === 0);
                // Fetch page-specific issues
                $pageIssues = $repo->getPageIssuesSummary($p['id']);
                
                // Group by engine
                $eg = [];
                $tagCounts = [];
                foreach ($pageIssues as $iss) {
                    $eId = $iss['source_type'] ?? 'static';
                    $eName = ucwords($eId) . ' Accessibility';
                    $rem = $repo->getRemediationData($eId, $iss['code']);
                    
                    // Support both names for issues
                    $issueData = [
                        'message' => $iss['message'], 
                        'count' => $iss['count'], 
                        'pi_message' => $iss['message'], 
                        'pe_label' => $eName, 
                        'remediation' => $rem['remediation'] ?? 'N/A',
                        'pi_remediation' => $rem['remediation'] ?? 'N/A',
                        'pi_impact' => $rem['impact'] ?? 'N/A',
                        'pi_references' => !empty($rem['references']) ? implode("\n", array_map(function($r) { return "{$r['title']} ({$r['url']})"; }, $rem['references'])) : 'None',
                        'ji_impact' => $rem['impact'] ?? 'N/A',
                        'ji_references' => !empty($rem['references']) ? implode("\n", array_map(function($r) { return "{$r['title']} ({$r['url']})"; }, $rem['references'])) : 'None'
                    ];
                    $eg[$eName][] = $issueData;
                    
                    // Track tags for score calculation
                    $tags = explode(',', $iss['wcag'] ?? '');
                    foreach ($tags as $t) {
                        $t = trim($t);
                        if ($t) $tagCounts[$t] = ($tagCounts[$t] ?? 0) + $iss['count'];
                    }
                }

                // Calculate Page-Specific Accessibility Score
                $pStats = $repo->scoringService->calculateScore([
                    'total_pages' => 1,
                    'issue_breakdown' => json_encode($tagCounts),
                    'site_wide_issues' => 0,
                    'site_id' => $siteId
                ], $targetV, $targetL);

                // --- NEW: Page-Level Brand Values Extraction ---
                $brandValues = [];
                $vMetrics = json_decode($p['values_metrics'] ?? '{}', true);
                if (!is_array($vMetrics)) $vMetrics = [];
                
                // Group keywords by category/value name
                $coreKws = [];
                $expKws = [];
                foreach ($pageIssues as $iss) {
                    if (($iss['source_type'] ?? '') === 'values') {
                        // Extract "ValueName" from code: brand-value-valuename
                        $valNameRaw = str_replace('brand-value-', '', $iss['code']);
                        // Try to find exact display name from metrics keys if possible, otherwise use raw
                        $valDisplayName = $valNameRaw;
                        foreach (array_keys($vMetrics) as $k) {
                            if (strtolower($k) === strtolower($valNameRaw)) {
                                $valDisplayName = $k;
                                break;
                            }
                        }

                        $msg = $iss['message'] ?? '';
                        // Expanded: ... (Contextual match: "..." related to "keyword")
                        if (preg_match('/related to "(.*?)"\)/', $msg, $mk)) {
                            $expKws[$valDisplayName][] = $mk[1];
                        } 
                        // Core: ... ("keyword")
                        elseif (preg_match('/\("(.*?)"\)/', $msg, $mk)) {
                            $coreKws[$valDisplayName][] = $mk[1];
                        }
                    }
                }

                foreach ($vMetrics as $name => $m) {
                    $brandValues[] = [
                        'pv_name' => $name,
                        'pv_score' => ($m['score'] ?? 0) . '%',
                        'pv_core' => !empty($coreKws[$name]) ? implode(', ', array_unique($coreKws[$name])) : 'None',
                        'pv_expanded' => !empty($expKws[$name]) ? implode(', ', array_unique($expKws[$name])) : 'None'
                    ];
                }
                // --- End Brand Values Extraction ---

                // Robust root-relative stripping
                $displayUrl = $p['display_url'] ?? $p['url'];
                $parsedBase = parse_url($site['base_url'] ?? '');
                $parsedUrl = parse_url($displayUrl);
                $hostB = strtolower(preg_replace('/^www\./', '', $parsedBase['host'] ?? ''));
                $hostU = strtolower(preg_replace('/^www\./', '', $parsedUrl['host'] ?? ''));
                if (!empty($hostU) && ($hostU === $hostB)) {
                    $displayUrl = ($parsedUrl['path'] ?? '/') . (isset($parsedUrl['query']) ? '?' . $parsedUrl['query'] : '');
                }

                $pName = $p['title'] ?? ($p['name'] ?? null);
                if (!$pName && strpos($displayUrl, 'JOURNEY:') === 0) {
                    $pName = "Journey: " . substr($displayUrl, 8);
                } else if (!$pName) {
                    $pName = $displayUrl;
                }

                // Build Page Data with all metrics
                $pgData = array_merge($p, [
                    'url' => $displayUrl,
                    'p_url' => $displayUrl,
                    'p_name' => $pName,
                    'p_score' => $pStats['score'],
                    'p_issues' => $p['issue_count'] ?? 0,
                    'p_resonance' => $p['values_score'] ?? 0,
                    'p_interactivity' => $p['interactivity_score'] ?? 0,
                    'p_metadata' => $p['og_score'] ?? 0,
                    'p_grade' => $p['content_flesch_kincaid'] ?? 0,
                    'p_words' => $p['content_word_count'] ?? 0,
                    'p_reading_time' => $p['content_reading_time'] ?? 0,
                    'engines' => [],
                    'brand_values' => $brandValues
                ]);
                
                foreach ($eg as $name => $issues) { 
                    $pgData['engines'][] = ['engine_name' => $name, 'issues' => $issues]; 
                }
                if ($isJourney) {
                    $pgData['j_name'] = $pName;
                    $pgData['j_url'] = $displayUrl;
                    $data['journeys'][] = $pgData;
                } else {
                    $data['pages'][] = $pgData;
                }
            }
            $tpl = ($job['format'] === 'md') ? 'report_page.md' : 'report_page.html';
            $content = $renderer->render($tpl, $data);
        }

    } elseif ($job['job_type'] === 'statement') {
        $builder = new \App\StatementDataBuilder($db);
        $data = $builder->build($siteId);
        $tpl = ($job['format'] === 'md') ? 'statement.md' : 'statement.html';
        $content = $renderer->render($tpl, $data);
    }

    if ($job['format'] === 'word' && $outputPath) {
        if ($job['job_type'] === 'audit') {
            $wordRenderer->render($orientation, $data, $outputPath);
            echo "SUCCESS: Report saved to $outputPath\n";
        } elseif ($job['job_type'] === 'statement') {
            $tempHtml = tempnam(sys_get_temp_dir(), 'fc_stmt_') . '.html';
            // Sanitize CSS widths for html-to-docx
            $wordContent = preg_replace('/style="[^"]*width:[^"]*"/i', '', $content);
            file_put_contents($tempHtml, $wordContent);
            
            $nodePath = trim($repo->getGlobalSetting('node_binary_path') ?: 'node');
            $scriptPath = __DIR__ . '/../worker/export_word.js';
            $cmd = escapeshellcmd($nodePath) . " " . escapeshellarg($scriptPath) . " " . escapeshellarg($tempHtml) . " " . escapeshellarg($outputPath) . " 2>&1";
            exec($cmd, $nodeOut, $returnVar);
            @unlink($tempHtml);
            
            if ($returnVar === 0 && file_exists($outputPath)) {
                echo "SUCCESS: Statement saved to $outputPath\n";
            } else {
                throw new Exception("Word export for statement failed: " . implode("\n", $nodeOut));
            }
        }
    } else {
        echo $content;
    }

} catch (\Throwable $e) {
    fwrite(STDERR, "FATAL ERROR: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n");
    exit(1);
}
