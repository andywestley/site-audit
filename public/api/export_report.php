<?php
/**
 * @file export_report.php
 * @description API for exporting detailed accessibility audit reports in various formats (HTML, Markdown, CSV).
 * 
 * @package Site Audit\API\Export
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\TemplateRenderer;
use App\ReportRepository;

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();
$pdo = $db->getPdo();
$repo = new ReportRepository($db);

try {
    $site_id = $_GET['id'] ?? null;
    if (!$site_id) throw new Exception("Site ID required");
    $format = $_GET['format'] ?? 'md'; 

    // Fetch Site
    $site = $repo->getSite($site_id);
    if (!$site) throw new Exception("Site not found");

    // --- FORMAT: HTML (EXECUTIVE SUMMARY) ---
    if ($format === 'html') {
        $snapshot = $repo->getLiveSnapshot($site_id);
        if (!$snapshot) throw new Exception("Could not generate snapshot for site $site_id");
        
        $stats = $repo->calculateScore($snapshot);
        
        // Determine Score Color/Grade
        $score = $stats['score'];
        $scoreColor = $score >= 80 ? '#198754' : ($score >= 50 ? '#ffc107' : '#dc3545');
        $scoreGrade = $score >= 90 ? 'Excellent' : ($score >= 80 ? 'Good' : ($score >= 50 ? 'Needs Work' : 'Critical'));

        // Top Issues
        $topIssues = $repo->getPriorityIssues($site_id, 5);

        // Enrich Top Issues with Level Badge logic
        foreach ($topIssues as &$i) {
            $rawMsg = $i['message'] . ' ' . $i['code'];
            $i['message'] = htmlspecialchars($i['message']);
            $i['code'] = htmlspecialchars($i['code']);
            
            $msg = strtolower($rawMsg);
            $i['level'] = 'Level A';
            $i['level_class'] = 'A'; // Default
            
            if (strpos($msg, 'aaa') !== false) { $i['level'] = 'Level AAA'; $i['level_class'] = 'AAA'; }
            elseif (strpos($msg, 'aa') !== false) { $i['level'] = 'Level AA'; $i['level_class'] = 'AA'; }
        }

        // Counts for Complexity Grid (Approximate based on tags/code)
        $counts = $stats['counts'] ?? [];
        
        $data = [
            'site_name' => $site['name'],
            'site_url' => $site['base_url'],
            'date' => date('j F Y'),
            'score' => $score,
            'score_color' => $scoreColor,
            'score_grade' => $scoreGrade,
            'total_pages' => $snapshot['total_pages'] ?? 0,
            'total_issues' => $snapshot['total_issues'] ?? 0,
            'critical_issues' => $counts['A'] ?? 0,
            'serious_issues' => $counts['AA'] ?? 0,
            'top_issues' => $topIssues,
            'no_issues' => empty($topIssues),
            'count_minor' => ($counts['BP'] ?? 0) + ($counts['Review'] ?? 0),
            'count_moderate' => $counts['AA'] ?? 0,
            'count_complex' => ($counts['A'] ?? 0) + ($counts['AAA'] ?? 0) 
        ];

        // Enrich with Brand Values
        if ($site['values_enabled']) {
            $valuesSnapshot = $repo->getLiveValuesSnapshot($site_id);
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
            $data['values_enabled'] = true;
        }

        $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
        echo $renderer->render('executive_summary.html', $data);
        exit;
    }

    // --- FORMAT: CSV (DEVELOPER DATA) ---
    if ($format === 'csv') {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="accessibility-data-' . md5($site['name']) . '.csv"');

        $out = fopen('php://output', 'w');
        // Header
        fputcsv($out, ['URL', 'Type', 'Code', 'Message', 'Selector', 'Context', 'WCAG Tags']);

        // Stream Rows
        $stmt = $repo->getAllIssuesIterator($site_id);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($out, $row);
        }
        
        fclose($out);
        exit;
    }

    // --- FORMAT: MARKDOWN (LEGACY CRITERIA REPORT) ---
    $rows = $repo->getAggregatedIssues($site_id);

    $data = [
        'site_name' => $site['name'],
        'site_url' => $site['base_url'],
        'date' => date('Y-m-d'),
        'rows' => $rows
    ];

    // Enrich with Brand Values for Markdown
    if ($site['values_enabled']) {
        $valuesSnapshot = $repo->getLiveValuesSnapshot($site_id);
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
        $data['values_enabled'] = true;
    }

    $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
    $content = $renderer->render('compliance_report.md', $data);

    header('Content-Type: text/markdown');
    header('Content-Disposition: attachment; filename="compliance-report-' . md5($site['name']) . '.md"');
    echo $content;

} catch (Throwable $e) {
    http_response_code(500);
    echo "<h1>Export Failed</h1>";
    echo "<div style='background:#f8d7da;color:#721c24;padding:15px;border:1px solid #f5c6cb;border-radius:5px;'>";
    echo "<strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "<br>";
    echo "<small>File: " . htmlspecialchars($e->getFile()) . " (Line " . $e->getLine() . ")</small>";
    echo "</div>";
    
    // Optional: Log to server log just in case
    error_log("Export Error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
}
