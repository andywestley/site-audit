<?php
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;
use App\TemplateRenderer;
use App\ReportRepository;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();
$repo = new ReportRepository($db);

$site_id = $_GET['id'] ?? null;
if (!$site_id) die("Site ID required");
$format = $_GET['format'] ?? 'md'; // Default to markdown if missing (legacy)

// Fetch Site
$site = $repo->getSite($site_id);
if (!$site) die("Site not found");

// --- FORMAT: HTML (EXECUTIVE SUMMARY) ---
if ($format === 'html') {
    $snapshot = $repo->getLiveSnapshot($site_id);
    $stats = $repo->calculateScore($snapshot);
    
    // Determine Score Color/Grade
    $score = $stats['score'];
    $scoreColor = $score >= 80 ? '#198754' : ($score >= 50 ? '#ffc107' : '#dc3545');
    $scoreGrade = $score >= 90 ? 'Excellent' : ($score >= 80 ? 'Good' : ($score >= 50 ? 'Needs Work' : 'Critical'));

    // Top Issues (Simplistic logic: most pages affected, then most occurrences)
    $sql = "SELECT message, code, count(distinct page_id) as page_count, count(*) as total_count 
            FROM issues i 
            JOIN pages p ON i.page_id = p.id 
            WHERE p.site_id = ? AND i.type = 'error' 
            GROUP BY message, code 
            ORDER BY page_count DESC, total_count DESC 
            LIMIT 5";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$site_id]);
    $topIssues = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
        // Grouping for the "Difficulty" grid - mocking for now or mapping levels
        'count_minor' => ($counts['BP'] ?? 0) + ($counts['Review'] ?? 0),
        'count_moderate' => $counts['AA'] ?? 0,
        'count_complex' => ($counts['A'] ?? 0) + ($counts['AAA'] ?? 0) // Treat A and AAA as complex/critical
    ];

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
    $sql = "SELECT p.url, i.type, i.code, i.message, i.selector, i.context, i.wcag_criteria
            FROM issues i
            JOIN pages p ON i.page_id = p.id
            WHERE p.site_id = ?
            ORDER BY p.url, i.type, i.code";
            
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$site_id]);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($out, $row);
    }
    
    fclose($out);
    exit;
}

// --- FORMAT: MARKDOWN (LEGACY CRITERIA REPORT) ---
// Fetch Aggregated Issues
$sql = "
    SELECT 
        i.code as wcag_criteria,
        i.message as issue_description,
        count(distinct i.page_id) as affected_pages_count,
        CASE WHEN i.type = 'error' THEN 'Fail' ELSE 'Warning' END as status
    FROM issues i
    JOIN pages p ON i.page_id = p.id
    WHERE p.site_id = ?
    GROUP BY i.code, i.message
    ORDER BY status, i.code
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$site_id]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$data = [
    'site_name' => $site['name'],
    'site_url' => $site['base_url'],
    'date' => date('Y-m-d'),
    'rows' => $rows
];

try {
    $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
    $content = $renderer->render('compliance_report.md', $data);

    header('Content-Type: text/markdown');
    header('Content-Disposition: attachment; filename="compliance-report-' . md5($site['name']) . '.md"');
    echo $content;

} catch (Exception $e) {
    die("Error generating report: " . $e->getMessage());
}
