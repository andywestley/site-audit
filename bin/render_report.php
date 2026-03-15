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
    throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
});

use App\Database;
use App\ReportRepository;
use App\TemplateRenderer;

$options = getopt("", ["job_id:"]);
$jobId = $options['job_id'] ?? null;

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
    $content = "";

    if ($job['job_type'] === 'audit') {
        // --- LOGIC FROM export_audit.php ---
        $selectedEngines = $job['engines'] ?? [];
        if (!is_array($selectedEngines)) {
            $selectedEngines = [$selectedEngines];
        }
        $orientation = $job['orientation'];
        $audience = $job['audience'];
        
        $targetV = $site['target_version'] ?? '2.2';
        $targetL = $site['target_level'] ?? 'AA';

        $allIssues = [];
        // (Simplified data gathering for brevity, in a real scenario we'd refactor 
        // export_audit.php into a service or include it carefully)
        
        // Let's use the code from export_audit.php but adapted for CLI
        // We'll require the core logic or just copy it here for now to ensure portability.
        // Better: Let's extract the core aggregation into a service later.
        // For now, I'll implement the aggregation logic here.

        // [Static]
        if (in_array('static', $selectedEngines)) {
            foreach ($repo->getSiteViolations($siteId) as $r) {
                $allIssues[] = [
                    'engine' => 'Static Accessibility', 'engine_id' => 'static', 'code' => $r['code'], 'message' => $r['message'],
                    'type' => $r['type'], 'wcag' => $r['wcag_criteria'], 'severity' => ($r['type'] === 'error' ? 2 : 1),
                    'total_count' => $r['total_count'], 'page_count' => $r['page_count']
                ];
            }
        }
        // [Heuristic]
        if (in_array('heuristic', $selectedEngines)) {
            foreach ($repo->getHeuristicViolations($siteId) as $r) {
                $allIssues[] = [
                    'engine' => 'Heuristic Interaction', 'engine_id' => 'heuristic', 'code' => $r['code'], 'message' => $r['message'],
                    'type' => 'warning', 'wcag' => $r['wcag_criteria'], 'severity' => 2,
                    'total_count' => $r['total_count'], 'page_count' => $r['page_count']
                ];
            }
        }
        // [Journey]
        if (in_array('journey', $selectedEngines)) {
             foreach ($repo->getJourneyViolations($siteId) as $r) {
                $allIssues[] = [
                    'engine' => 'Journey Accessibility', 'engine_id' => 'journey', 'code' => $r['code'], 'message' => $r['message'],
                    'type' => $r['type'], 'wcag' => $r['wcag_criteria'], 'severity' => ($r['type'] === 'error' ? 2 : 1),
                    'total_count' => $r['total_count'], 'page_count' => $r['page_count']
                ];
            }
        }
        // [Insights]
        if (in_array('insights', $selectedEngines)) {
            foreach ($repo->getInsightsViolations($siteId) as $r) {
                $allIssues[] = [
                    'engine' => 'Lighthouse Insights', 'engine_id' => 'insights', 'code' => $r['code'], 'message' => $r['message'],
                    'type' => $r['type'], 'wcag' => $r['wcag_criteria'], 'severity' => 1,
                    'total_count' => $r['total_count'], 'page_count' => $r['page_count']
                ];
            }
        }
        // [Metadata]
        if (in_array('metadata', $selectedEngines)) {
            foreach ($repo->getMetadataViolations($siteId) as $r) {
                $allIssues[] = [
                    'engine' => 'Metadata & Social', 'engine_id' => 'metadata', 'code' => $r['code'], 'message' => $r['message'],
                    'type' => $r['type'], 'wcag' => $r['wcag_criteria'], 'severity' => 1,
                    'total_count' => $r['total_count'], 'page_count' => $r['page_count']
                ];
            }
        }
        // [Content]
        if (in_array('content', $selectedEngines)) {
            foreach ($repo->getContentViolations($siteId) as $r) {
                $allIssues[] = [
                    'engine' => 'Content Complexity', 'engine_id' => 'content', 'code' => $r['code'], 'message' => $r['message'],
                    'type' => $r['type'], 'wcag' => $r['wcag_criteria'], 'severity' => 1,
                    'total_count' => $r['total_count'], 'page_count' => $r['page_count']
                ];
            }
        }

        // --- CAP ---
        $cap = [];
        foreach ($allIssues as $i) {
            $boost = $i['severity'] ?? 1.0;
            if ($i['engine_id'] === 'metadata' && strpos($i['code'], 'pii') !== false) $boost *= 5;
            $i['cap_score'] = $i['total_count'] * $boost;
            $cap[] = $i;
        }
        usort($cap, function($a, $b) { return $b['cap_score'] <=> $a['cap_score']; });
        $top10 = array_slice($cap, 0, 10);
        foreach ($top10 as $idx => &$item) { $item['index'] = $idx + 1; $item['is_critical'] = $item['cap_score'] > 50 ? 1 : 0; }
        unset($item);

        // --- Sections ---
        $templateSections = [];
        if ($orientation === 'engine' || $orientation === 'pillar') {
            $grouped = [];
            foreach ($allIssues as $i) { $grouped[$i['engine']][] = $i; }
            foreach ($grouped as $name => $issues) {
                $itemIssues = [];
                foreach ($issues as $iss) {
                    $pages = $repo->getPagesWithViolation($siteId, $iss['code']);
                    $urlList = "";
                    foreach(array_slice($pages, 0, 5) as $p) { $urlList .= "&bull; " . ($p['display_url'] ?? $p['url']) . "<br>"; }
                    if (count($pages) > 5) $urlList .= "&bull; ... and " . (count($pages)-5) . " more.";
                    $iss['page_list_html'] = $urlList;
                    $iss['is_error'] = (($iss['type'] ?? '') === 'error' ? 1 : 0);

                    // Add Remediation Support
                    $rem = $repo->getRemediationData($name, $iss['code']);
                    if ($rem) {
                        $iss['has_remediation'] = 1;
                        $iss['rem_description'] = $rem['description'];
                        $iss['rem_impact'] = $rem['impact'];
                        $iss['rem_fix'] = $rem['remediation'];
                    }

                    $itemIssues[] = $iss;
                }
                $templateSections[] = ['section_title' => $name, 'issues' => $itemIssues];
            }
        } else {
            $pageIssues = [];
            foreach ($allIssues as $i) {
                $pages = $repo->getPagesWithViolation($siteId, $i['code']);
                foreach (array_slice($pages, 0, 50) as $p) {
                    $url = $p['display_url'] ?? $p['url'];
                    $i['is_error'] = (($i['type'] ?? '') === 'error' ? 1 : 0);
                    $pageIssues[$url][] = $i;
                }
            }
            ksort($pageIssues);
            foreach ($pageIssues as $url => $issues) {
                $templateSections[] = ['section_title' => $url, 'issues' => $issues];
            }
        }

        $snap = $repo->getLiveSnapshot($siteId);
        $data = [
            'site_name' => $site['name'],
            'site_url' => $site['base_url'],
            'health_score' => $snap['score'] ?? 0,
            'total_issues' => $snap['total_issues'] ?? 0,
            'pages_scanned' => $snap['total_pages'] ?? 0,
            'active_engines' => count($selectedEngines),
            'compliance_status' => ($snap['total_issues'] == 0) ? 'Fully' : 'Partially',
            'audit_target' => "WCAG $targetV $targetL",
            'orientation_label' => strtoupper($orientation),
            'audience_label' => strtoupper($audience),
            'is_technical' => ($audience === 'technical' ? 1 : 0),
            'is_management' => ($audience === 'management' ? 1 : 0),
            'date' => date('j F Y'),
            'cap' => $top10,
            'sections' => $templateSections
        ];

        $tpl = ($job['format'] === 'md') ? 'audit.md' : 'audit.html';
        $content = $renderer->render($tpl, $data);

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

    echo $content;

} catch (Exception $e) {
    fwrite(STDERR, "Error: " . $e->getMessage() . "\n");
    exit(1);
}
