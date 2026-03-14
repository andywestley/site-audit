<?php
/**
 * @file export_audit.php
 * @description Refactored SixCore Audit Export API using project-native template syntax.
 */
require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\TemplateRenderer;
use App\ReportRepository;
use App\JourneyRepository;
use App\ExportRepository;

set_time_limit(120);

try {
    $db = new Database(__DIR__ . '/../../db/database.sqlite');
    $pdo = $db->getPdo();
    $repo = new ReportRepository($db);
    $journeyRepo = new JourneyRepository($pdo);
    $exportRepo = new \App\ExportRepository($pdo);

    $site_id = $_GET['id'] ?? null;
    $selectedEngines = $_GET['engines'] ?? ['static', 'journey', 'heuristic', 'insights', 'metadata', 'content'];
    $orientation = $_GET['orientation'] ?? 'engine';
    $audience = $_GET['audience'] ?? 'management';
    $format = $_GET['format'] ?? 'html';

    $action = $_GET['action'] ?? 'run';

    if ($action === 'status') {
        $jobId = $_GET['job_id'] ?? null;
        if (!$jobId) throw new Exception("Job ID required");
        $job = $exportRepo->getJob($jobId);
        if (!$job) throw new Exception("Job not found");
        
        header('Content-Type: application/json');
        echo json_encode([
            'status' => $job['status'],
            'progress' => $job['progress'],
            'output_file' => $job['output_file'],
            'error_message' => $job['error_message'],
            'completed_at' => $job['completed_at']
        ]);
        exit;
    }

    if ($action === 'queue') {
        $jobId = $exportRepo->createJob([
            'site_id' => $site_id,
            'engines' => $selectedEngines,
            'format' => $format,
            'orientation' => $orientation,
            'audience' => $audience,
            'job_type' => 'audit'
        ]);
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'job_id' => $jobId]);
        exit;
    }

    // --- Legacy Synchronous Execution (Optional fallback) ---
    if (!$site_id) throw new Exception("Site ID required");
    $site = $repo->getSite($site_id);
    if (!$site) throw new Exception("Site not found");

    $targetV = $site['target_version'] ?? '2.2';
    $targetL = $site['target_level'] ?? 'AA';

    $allIssues = [];

    // --- Data Gathering ---
    if (in_array('static', $selectedEngines)) {
        foreach ($repo->getSiteViolations($site_id) as $r) {
            $allIssues[] = [
                'engine' => 'Static accessibility', 'engine_id' => 'static', 'code' => $r['code'], 'message' => $r['message'],
                'type' => $r['type'], 'wcag' => $r['wcag_criteria'], 'severity' => ($r['type'] === 'error' ? 2 : 1),
                'total_count' => $r['total_count'], 'page_count' => $r['page_count']
            ];
        }
    }
    if (in_array('heuristic', $selectedEngines)) {
        foreach ($repo->getHeuristicViolations($site_id) as $r) {
            $allIssues[] = [
                'engine' => 'Heuristic accessibility', 'engine_id' => 'heuristic', 'code' => $r['code'], 'message' => $r['message'],
                'type' => 'warning', 'wcag' => $r['wcag_criteria'], 'severity' => 2,
                'total_count' => $r['total_count'], 'page_count' => $r['page_count']
            ];
        }
    }
    if (in_array('journey', $selectedEngines)) {
        foreach ($journeyRepo->getAllForSite($site_id) as $j) {
            $stmtPg = $pdo->prepare("SELECT id FROM pages WHERE site_id = ? AND url = ?");
            $stmtPg->execute([$site_id, "JOURNEY:" . $j['id']]);
            $pageId = $stmtPg->fetchColumn();
            if ($pageId) {
                foreach ($repo->getPageIssuesSummary($pageId) as $pi) {
                    $allIssues[] = [
                        'engine' => 'Journey: ' . $j['name'], 'engine_id' => 'journey', 'code' => $pi['code'], 'message' => $pi['message'],
                        'type' => $pi['type'], 'wcag' => $pi['wcag'], 'severity' => 2,
                        'total_count' => $pi['count'], 'page_count' => 1
                    ];
                }
            }
        }
    }
    if (in_array('insights', $selectedEngines)) {
        foreach ($repo->getInsightsViolations($site_id) as $r) {
            $allIssues[] = [
                'engine' => 'Lighthouse insights', 'engine_id' => 'insights', 'code' => $r['code'], 'message' => $r['message'],
                'type' => $r['type'], 'wcag' => $r['wcag_criteria'], 'severity' => ($r['type'] === 'error' ? 1.5 : 1),
                'total_count' => $r['total_count'], 'page_count' => $r['page_count']
            ];
        }
    }
    if (in_array('metadata', $selectedEngines)) {
        $metaConfig = json_decode(file_get_contents(__DIR__ . '/../../config/metadata.json'), true);
        foreach ($repo->getMetadataViolations($site_id) as $r) {
            $info = null;
            foreach($metaConfig as $cat => $rules) { if (isset($rules[$r['code']])) { $info = $rules[$r['code']]; break; } }
            $allIssues[] = [
                'engine' => 'Metadata and social insights', 'engine_id' => 'metadata', 'code' => $r['code'],
                'message' => $info ? $info['label'] : $r['message'], 'help' => $info ? $info['help'] : '',
                'type' => $r['type'], 'wcag' => $r['wcag_criteria'], 'severity' => ($r['type'] === 'error' ? 2 : 1),
                'total_count' => $r['total_count'], 'page_count' => $r['page_count']
            ];
        }
    }
    if (in_array('content', $selectedEngines)) {
        foreach ($repo->getContentViolations($site_id) as $r) {
            $allIssues[] = [
                'engine' => 'Content insights', 'engine_id' => 'content', 'code' => $r['code'], 'message' => $r['message'],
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
    // Add loop index for simple template
    foreach ($top10 as $idx => &$item) { $item['index'] = $idx + 1; $item['is_critical'] = $item['cap_score'] > 50 ? 1 : 0; }
    unset($item);

    // --- Sections (Orientation) ---
    $templateSections = [];
    if ($orientation === 'engine' || $orientation === 'pillar') {
        $grouped = [];
        foreach ($allIssues as $i) { $grouped[$i['engine']][] = $i; }
        foreach ($grouped as $name => $issues) {
            $itemIssues = [];
            foreach ($issues as $iss) {
                // Fetch pages for this issue - Limit to top 5 for performance
                $pages = $repo->getPagesWithViolation($site_id, $iss['code']);
                $urlList = "";
                foreach(array_slice($pages, 0, 5) as $p) { 
                    $url = $p['display_url'] ?? $p['url'];
                    $urlList .= "• " . $url . "<br>"; 
                }
                if (count($pages) > 5) $urlList .= "• ... and " . (count($pages)-5) . " more.";
                
                $iss['page_list_html'] = $urlList;
                $iss['is_error'] = (($iss['type'] ?? '') === 'error' ? 1 : 0);
                $itemIssues[] = $iss;
            }
            $templateSections[] = ['section_title' => $name, 'issues' => $itemIssues];
        }
    } else {
        // Page Orientation - Optimized to use site data more efficiently
        $pageIssues = [];
        // Instead of N+1, we use the iterator or just map from allIssues if we had page data
        // For now, let's just make sure we don't timeout by limiting the issues we process
        // or by using a broader fetch.
        foreach ($allIssues as $i) {
            $pages = $repo->getPagesWithViolation($site_id, $i['code']);
            foreach (array_slice($pages, 0, 50) as $p) { // Limit pages per issue type
                $url = $p['display_url'] ?? $p['url'];
                $idx = $url;
                if (!isset($pageIssues[$idx])) $pageIssues[$idx] = [];
                $i['is_error'] = (($i['type'] ?? '') === 'error' ? 1 : 0);
                $pageIssues[$idx][] = $i;
            }
        }
        ksort($pageIssues);
        foreach ($pageIssues as $url => $issues) {
            $templateSections[] = ['section_title' => $url, 'issues' => $issues];
        }
    }

    $snap = $repo->getLiveSnapshot($site_id);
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

    $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
    $content = $renderer->render('audit.html', $data);

    if ($format === 'pdf' || $format === 'word') {
        $stmtSet = $pdo->query("SELECT value FROM settings WHERE key='node_binary_path'");
        $nodePath = trim($stmtSet->fetchColumn() ?: 'node');
        
        // If path looks like Linux on Windows, or doesn't exist, fallback to 'node'
        if (str_starts_with($nodePath, '/') && strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $nodePath = 'node';
        }

        $tempHtml = tempnam(sys_get_temp_dir(), 'fc_') . '.html';
        file_put_contents($tempHtml, $content);
        $ext = ($format === 'pdf' ? 'pdf' : 'docx');
        $tempOut = tempnam(sys_get_temp_dir(), 'fc_') . '.' . $ext;
        $script = ($format === 'pdf' ? 'export_pdf.js' : 'export_word.js');
        
        $scriptPath = __DIR__."/../../worker/$script";
        $cmd = escapeshellcmd($nodePath) . " " . escapeshellarg($scriptPath) . " " . escapeshellarg($tempHtml) . " " . escapeshellarg($tempOut) . " 2>&1";
        
        exec($cmd, $output, $returnVar);

        if ($returnVar === 0 && file_exists($tempOut)) {
            $mime = ($format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
            header("Content-Type: $mime");
            header('Content-Disposition: attachment; filename="Audit-Report-'.$site_id.'.'.$ext.'"');
            readfile($tempOut);
            @unlink($tempHtml); @unlink($tempOut);
            exit;
        } else {
            throw new Exception("Document failed: " . implode("\n", $output));
        }
    } elseif ($format === 'md') {
        header('Content-Type: text/markdown'); echo $renderer->render('audit.md', $data);
    } else {
        echo $content;
    }

} catch (Throwable $e) {
    http_response_code(500); echo "<h1>Audit Failed</h1><p>" . htmlspecialchars($e->getMessage()) . "</p>";
}
