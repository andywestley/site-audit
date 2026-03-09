<?php
/**
 * @file export_audit.php
 * @description Comprehensive API for generating a Website Audit Report in HTML, PDF, or Word formats. 
 * Aggregates data from Accessibility, Heuristics, Lighthouse, and Metadata engines.
 * 
 * @package FourCore\API\Export
 * @author  FourCore
 */
require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\TemplateRenderer;
use App\ReportRepository;
use App\JourneyRepository;

debugLog("Starting Export Audit Script...");

try {
    $db = new Database(__DIR__ . '/../../db/database.sqlite');
    $pdo = $db->getPdo();
    $repo = new ReportRepository($db);
    $journeyRepo = new JourneyRepository($pdo);

    $site_id = $_GET['id'] ?? null;
    if (!$site_id) throw new Exception("Site ID required");

    // Fetch Site
    $site = $repo->getSite($site_id);
    if (!$site) throw new Exception("Site not found for ID: $site_id");

    $snap = $repo->getLiveSnapshot($site_id);
    $targetV = $site['target_version'] ?? '2.2';
    if ((float)$targetV < 2.2) $targetV = '2.2'; // Floor at 2.2
    $targetL = $site['target_level'] ?? 'AA';

    // --- Data Aggregation ---
    
    // 1. Static Accessibility
    $staticIssues = $repo->getIssuesWithLocations($site_id);
    $scoreStats = $repo->calculateScore($snap); 
    $totalInScopeA11y = $scoreStats['counts']['A'] + $scoreStats['counts']['AA'];
    if ($targetL === 'AAA') $totalInScopeA11y += $scoreStats['counts']['AAA'];

    // Group for static table
    $groupedA11y = [];
    $allFailingA11yCodes = []; // For CAP
    foreach ($staticIssues as &$i) {
        $i['message'] = htmlspecialchars($i['message']);
        $crit = $i['criterion'] ?: 'Best Practice';
        $key = $crit . '_' . md5($i['message']);
        $allFailingA11yCodes[$i['code']] = ($allFailingA11yCodes[$i['code']] ?? 0) + $i['total_instances'];

        if (!isset($groupedA11y[$key])) {
            $groupedA11y[$key] = [
                'criterion' => $crit,
                'description' => $i['message'],
                'pages' => $i['urls'] ?? []
            ];
        } else {
             $groupedA11y[$key]['pages'] = array_unique(array_merge($groupedA11y[$key]['pages'], $i['urls'] ?? []));
        }
    }
    unset($i);
    uasort($groupedA11y, function($a, $b) { return strnatcasecmp($a['description'], $b['description']); });

    $reqA11y = [];
    $recA11y = [];
    foreach ($groupedA11y as $g) {
        if ($repo->isIssueInScope($g['criterion'], $targetV, $targetL)) {
            $reqA11y[] = $g;
        } else {
            $recA11y[] = $g;
        }
    }

    // 2. Journeys
    $journeys = $journeyRepo->getAllForSite($site_id);
    $failedJ = 0;
    foreach($journeys as &$j) {
        $steps = json_decode($j['steps'] ?? '[]', true);
        $j['step_count'] = is_array($steps) ? count($steps) : 0;
        
        $stmtPg = $pdo->prepare("SELECT id FROM pages WHERE site_id = ? AND url = ?");
        $stmtPg->execute([$site_id, "JOURNEY:" . $j['id']]);
        $pageId = $stmtPg->fetchColumn();

        $j['issues'] = [];
        $j['issue_count'] = 0;
        if ($pageId) {
            $stmtIss = $pdo->prepare("SELECT * FROM issues WHERE page_id = ? AND type = 'error'");
            $stmtIss->execute([$pageId]);
            $rawIssues = $stmtIss->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rawIssues as $ri) {
                 $j['issues'][] = $ri;
                 $j['issue_count']++;
            }
        }
        if($j['issue_count'] > 0) $failedJ++;
    }
    unset($j);

    // 3. Heuristics
    $heuristicIssues = $repo->getHeuristicViolations($site_id);
    $allFailingHeuristics = []; // For CAP
    foreach ($heuristicIssues as $hi) {
        $allFailingHeuristics[$hi['code']] = $hi['total_count'];
    }

    // 4. Lighthouse
    $lighthouseSnapshot = $repo->getLiveSnapshot($site_id); 
    $bdLk = json_decode($lighthouseSnapshot['issue_breakdown'] ?? '{}', true);
    $averageLhScore = isset($bdLk['lighthouse_score']) ? (int)$bdLk['lighthouse_score'] : 0;
    
    // Check if we have pages scanned by lighthouse
    $stmtLhPages = $pdo->prepare("SELECT COUNT(*) FROM pages WHERE site_id = ? AND lighthouse_score IS NOT NULL");
    $stmtLhPages->execute([$site_id]);
    $lhPagesCount = $stmtLhPages->fetchColumn();

    $lhIssues = $repo->getInsightsViolations($site_id);
    $allFailingLh = []; // For CAP
    foreach ($lhIssues as $li) {
        $allFailingLh[$li['code']] = $li['total_count'];
    }

    // 5. Metadata
    $metadataIssues = $repo->getMetadataViolations($site_id);
    $allFailingMeta = []; // For CAP
    $totalMetaIssues = 0;
    foreach ($metadataIssues as $mi) {
        $allFailingMeta[$mi['code']] = $mi['total_count'];
        $totalMetaIssues += $mi['total_count'];
    }


    // --- CONSOLIDATED ACTION PLAN (CAP) ---
    // Rank issues across all pillars. We'll prioritize:
    // 1. PII/Security (from Metadata)
    // 2. High-volume WCAG Level A static issues
    // 3. High-volume Heuristics (broken interactions)
    // 4. High-impact Lighthouse errors
    
    $capIssues = [];
    
    // A. Add A11y
    $staticRaw = $repo->getSiteViolations($site_id);
    foreach($staticRaw as $r) {
        if ($r['type'] !== 'error') continue; // only errors
        $score = $r['total_count'] * 1; // Base weight
        // Boost if it's Level A
        if (strpos(strtoupper($r['wcag_criteria'] ?? ''), 'WCAG2A') !== false && strpos(strtoupper($r['wcag_criteria'] ?? ''), 'WCAG2AA') === false) {
            $score *= 1.5;
        }
        $capIssues[] = [
            'pillar' => 'Accessibility (Static)',
            'code' => $r['code'],
            'message' => htmlspecialchars($r['message']),
            'count' => $r['total_count'],
            'pages' => $r['page_count'],
            'score' => $score
        ];
    }
    
    // B. Add Heuristics
    foreach($heuristicIssues as $hi) {
        $capIssues[] = [
            'pillar' => 'Accessibility (Interaction)',
            'code' => $hi['code'],
            'message' => htmlspecialchars($hi['message']),
            'count' => $hi['total_count'],
            'pages' => $hi['page_count'],
            'score' => $hi['total_count'] * 1.8 // Interactions are heavily weighted due to functional impact
        ];
    }

    // C. Add Lighthouse
    foreach($lhIssues as $li) {
        if ($li['type'] !== 'error') continue;
        $boost = 1.0;
        if (strpos(strtolower($li['code']), 'blocking') !== false || strpos(strtolower($li['code']), 'time-to-interactive') !== false) {
            $boost = 2.0; // Core web vitals boost
        }
        $capIssues[] = [
            'pillar' => 'Performance (Lighthouse)',
            'code' => $li['code'],
            'message' => htmlspecialchars($li['message']),
            'count' => $li['total_count'],
            'pages' => $li['page_count'],
            'score' => $li['total_count'] * $boost
        ];
    }

    // D. Add Metadata
    $metaConfig = require __DIR__ . '/../../config/metadata.json';
    foreach($metadataIssues as $mi) {
        $info = $metaConfig[$mi['category']][$mi['code']] ?? null;
        $boost = 1.0;
        if ($mi['category'] === 'pii') $boost = 10.0; // PII is critical
        if ($mi['type'] === 'error') $boost *= 1.5;

        $msg = $info ? $info['label'] : $mi['code'];
        $capIssues[] = [
            'pillar' => 'Metadata & Security',
            'code' => $mi['code'],
            'message' => htmlspecialchars($msg),
            'count' => $mi['total_count'],
            'pages' => $mi['page_count'],
            'score' => $mi['total_count'] * $boost
        ];
    }

    // Sort CAP by our weighted score descending
    usort($capIssues, function($a, $b) {
        return $b['score'] <=> $a['score'];
    });
    
    $topCapIssues = array_slice($capIssues, 0, 10); // Top 10

    // --- HTML Rendering Helpers ---
    $fnRenderSummaryBox = function($columns) {
        $html = '<table width="100%" cellpadding="15" cellspacing="0" style="border: 1px solid #000; background-color: #fafafa; margin: 2rem 0; font-family: sans-serif; border-collapse: collapse;"><tr>';
        $count = count($columns);
        $i = 0;
        foreach ($columns as $col) {
            $isLast = (++$i === $count);
            $borderStyle = $isLast ? '' : 'border-right: 1px solid #e0e0e0;';
            $html .= '<td width="'.(100/$count).'%" valign="top" style="'.$borderStyle.'">';
            $html .= '<div style="font-size: 0.85rem; text-transform: uppercase; color: #666; margin-bottom: 5px;">'. htmlspecialchars($col['label']) .'</div>';
            $weight = $col['bold'] ? 'bold' : '300';
            $html .= '<div style="font-size: 1.4rem; font-weight: '.$weight.'; color: #222;">'. $col['value'] .'</div>';
            if (!empty($col['sub'])) {
                 $html .= '<div style="font-size: 0.85rem; color: #666; margin-top: 5px;">'. htmlspecialchars($col['sub']) .'</div>';
            }
            $html .= '</td>';
        }
        $html .= '</tr></table>';
        return $html;
    };

    $fnRenderIssueTable = function($issues, $showPages = true) {
        if (empty($issues)) return '<p class="text-muted">No issues identified.</p>';
        $html = '<table class="data-table"><thead><tr><th style="width: 60%">Issue description</th>';
        if ($showPages) {
            $html .= '<th style="width: 40%">Affected Pages</th>';
        } else {
            $html .= '<th style="width: 20%">Pages affected</th><th style="width: 20%">Instances</th>';
        }
        $html .= '</tr></thead><tbody>';

        foreach ($issues as $g) {
            $desc = htmlspecialchars_decode($g['message'] ?? $g['description']);
            $html .= '<tr><td><strong>' . htmlspecialchars($g['code'] ?? '') . '</strong><br>' . htmlspecialchars($desc) . '</td>';
            if ($showPages) {
                $pages = $g['pages'] ?? [];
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
                $html .= '<td>'.$pageLinks.'</td>';
            } else {
                 $html .= '<td>' . ($g['page_count'] ?? $g['pages']) . '</td>';
                 $html .= '<td>' . ($g['total_count'] ?? $g['count']) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        return $html;
    };

    // --- Build Sections ---
    $complianceStatus = count($reqA11y) === 0 ? "Compliant" : "Partially Compliant";
    
    $stmtPages = $pdo->prepare("SELECT COUNT(*) FROM pages WHERE site_id = ? AND url NOT LIKE 'JOURNEY:%'");
    $stmtPages->execute([$site_id]);
    $totalPages = $stmtPages->fetchColumn();

    $execSummaryHtml = $fnRenderSummaryBox([
        ['label' => 'Accessibility', 'value' => count($reqA11y) === 0 ? 'Pass' : 'Fail', 'bold' => true, 'sub' => "WCAG $targetV $targetL"],
        ['label' => 'Performance', 'value' => $lhPagesCount > 0 ? "$averageLhScore/100" : "N/A", 'bold' => true, 'sub' => 'Avg. Lighthouse'],
        ['label' => 'Total Pages Scanned', 'value' => $totalPages, 'bold' => false, 'sub' => 'Discovered via crawler']
    ]);

    // CAP Render
    $capHtml = '';
    if (!empty($topCapIssues)) {
        $capHtml .= '<table class="data-table"><thead><tr><th style="width: 20%">Pillar</th><th style="width: 50%">Priority Issue</th><th style="width: 15%">Pages Affected</th><th style="width: 15%">Instances</th></tr></thead><tbody>';
        foreach ($topCapIssues as $ci) {
            $capHtml .= '<tr>';
            $capHtml .= '<td><span style="font-size: 0.85em; text-transform: uppercase;">' . $ci['pillar'] . '</span></td>';
            $capHtml .= '<td><strong>' . $ci['code'] . '</strong><br>' . $ci['message'] . '</td>';
            $capHtml .= '<td>' . $ci['pages'] . '</td>';
            $capHtml .= '<td>' . $ci['count'] . '</td>';
            $capHtml .= '</tr>';
        }
        $capHtml .= '</tbody></table>';
    } else {
        $capHtml = '<p>No critical issues detected across the scanned pillars.</p>';
    }

    $a11yStaticHtml = $fnRenderIssueTable($reqA11y, true);
    if (!empty($recA11y)) {
        $a11yStaticHtml .= '<h4 style="margin-top:2rem;">Recommended Enhancements</h4>';
        $a11yStaticHtml .= $fnRenderIssueTable($recA11y, true);
    }

    $a11yHeuristicsHtml = $fnRenderIssueTable($heuristicIssues, false);
    
    // Journey Render
    $journeyDetailsHtml = '';
    if (!empty($journeys)) {
        $journeyDetailsHtml .= '<table class="data-table"><thead><tr><th style="width: 30%">Journey</th><th style="width: 20%">Steps</th><th style="width: 50%">Outcome</th></tr></thead><tbody>';
        foreach($journeys as $j) {
            $status = ($j['issue_count'] > 0) ? '<span class="status-fail">Failed</span><br><small>'.$j['issue_count'].' Issues Found</small>' : '<span class="status-pass">Passed</span>';
            $journeyDetailsHtml .= '<tr><td><strong>'.$j['name'].'</strong><br><small>'.$j['description'].'</small></td><td>'.$j['step_count'].' Steps</td><td>'.$status.'</td></tr>';
        }
        $journeyDetailsHtml .= '</tbody></table>';
    }

    // Lighthouse Render
    $lighthouseHtml = $fnRenderIssueTable($lhIssues, false);

    // Metadata Render
    $metadataHtml = $fnRenderIssueTable($capIssues, false); // Temp pass cap array to reuse structure? Let's rebuild properly
    
    $metadataHtml = '';
    if (!empty($metadataIssues)) {
        $metadataHtml .= '<table class="data-table"><thead><tr><th style="width: 20%">Category</th><th style="width: 50%">Issue</th><th style="width: 15%">Pages Affected</th><th style="width: 15%">Instances</th></tr></thead><tbody>';
        foreach ($metadataIssues as $mi) {
            $info = $metaConfig[$mi['category']][$mi['code']] ?? null;
            $msg = $info ? $info['label'] : $mi['code'];
            $metadataHtml .= '<tr><td><span style="text-transform: capitalize;">' . $mi['category'] . '</span></td><td><strong>' . $mi['code'] . '</strong><br>' . htmlspecialchars($msg) . '</td><td>' . $mi['page_count'] . '</td><td>' . $mi['total_count'] . '</td></tr>';
        }
        $metadataHtml .= '</tbody></table>';
    } else {
        $metadataHtml = '<p>No metadata or social sharing issues detected.</p>';
    }


    // Prepare Data Payload
    $data = [
        'site_name' => $site['name'],
        'site_url' => $site['base_url'],
        'date_prepared' => date('j F Y'),
        
        'exec_summary' => $execSummaryHtml,
        'cap_table' => $capHtml,

        'a11y_static' => $a11yStaticHtml,
        'a11y_heuristics' => $a11yHeuristicsHtml,
        
        'has_journeys' => !empty($journeys),
        'journey_details' => $journeyDetailsHtml,

        'has_lighthouse' => $lhPagesCount > 0,
        'lighthouse_average' => $averageLhScore,
        'lighthouse_details' => $lighthouseHtml,

        'metadata_details' => $metadataHtml
    ];

    // Render Content
    $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
    $content = $renderer->render('audit.html', $data);

    // --- Format Handling ---
    $format = $_GET['format'] ?? 'html';
    
    // (Re-using node detection logic)
    $stmtSet = $pdo->query("SELECT value FROM settings WHERE key='node_binary_path'");
    $dbNodePath = $stmtSet->fetchColumn();
    $whichNode = shell_exec('which node');
    $nodePath = 'node';
    if ($dbNodePath && !empty(trim($dbNodePath))) $nodePath = trim($dbNodePath);
    elseif ($whichNode) $nodePath = trim($whichNode);

    if ($format === 'pdf') {
        $tempPdf = tempnam(sys_get_temp_dir(), 'acc_audit_') . '.pdf';
        $tempHtml = tempnam(sys_get_temp_dir(), 'acc_audit_') . '.html';
        file_put_contents($tempHtml, $content);
        $scriptPath = __DIR__ . '/../../worker/export_pdf.js';
        $fileUrl = 'file:///' . str_replace('\\', '/', $tempHtml); 
        $cmd = escapeshellcmd($nodePath) . " " . escapeshellarg($scriptPath) . " " . escapeshellarg($fileUrl) . " " . escapeshellarg($tempPdf) . " 2>&1";
        exec($cmd, $output, $returnVar);

        if ($returnVar === 0 && file_exists($tempPdf)) {
            header('Content-Type: application/pdf'); 
            header('Content-Disposition: attachment; filename="Website-Audit-' . date('Y-m-d') . '.pdf"');
            readfile($tempPdf);
            @unlink($tempHtml); @unlink($tempPdf);
            exit;
        } else {
            echo implode("\n", $output); exit;
        }

    } elseif ($format === 'word') {
        $tempDocx = tempnam(sys_get_temp_dir(), 'acc_audit_') . '.docx';
        $tempHtml = tempnam(sys_get_temp_dir(), 'acc_audit_') . '.html';
        $wordContent = preg_replace('/style="width:\s*\d+%"/', '', $content);
        file_put_contents($tempHtml, $wordContent);
        $scriptPath = __DIR__ . '/../../worker/export_word.js';
        
        $cmd = escapeshellcmd($nodePath) . " " . escapeshellarg($scriptPath) . " " . escapeshellarg($tempHtml) . " " . escapeshellarg($tempDocx) . " 2>&1";
        exec($cmd, $output, $returnVar);

        if ($returnVar === 0 && file_exists($tempDocx)) {
            header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document'); 
            header('Content-Disposition: attachment; filename="Website-Audit-' . date('Y-m-d') . '.docx"');
            header('Content-Length: ' . filesize($tempDocx));
            readfile($tempDocx);
            @unlink($tempHtml); @unlink($tempDocx);
            exit;
        } else {
            echo implode("\n", $output); exit;
        }
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo $content;
    }

} catch (Throwable $e) {
    http_response_code(500);
    echo "<h1>Audit Export Failed</h1>";
    echo "<p>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}
