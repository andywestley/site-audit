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

// Fetch Site
$site = $repo->getSite($site_id);
if (!$site) die("Site not found");

// --- 1. Fetch Issues with Location Data (Enhanced) ---
$issuesDisplay = $repo->getIssuesWithLocations($site_id);

// Sanitize Logic: Done in Repository or here? 
// Repository builds structure but doesn't htmlspecialchars everything.
foreach ($issuesDisplay as &$i) {
    $i['message'] = htmlspecialchars($i['message']);
    // location_text is simple string (url or "x and y")
    $i['location_text'] = htmlspecialchars($i['location_text']);
}
unset($i);

// --- 2. Build WCAG Appendix Table ---
$wcagCriteria = $repo->getWcagDefinitions();

// Determine Fail Counts based on repository mapping
$failingCriteriaCounts = [];
// We can loop through the DISPLAY issues now since they have 'criterion' = '1.1.1, 1.2.1'
foreach ($issuesDisplay as $issue) {
    if (empty($issue['criterion'])) continue;
    $ids = explode(',', $issue['criterion']);
    foreach ($ids as $id) {
        $id = trim($id);
        $failingCriteriaCounts[$id] = ($failingCriteriaCounts[$id] ?? 0) + $issue['total_instances'];
    }
}

// Build Appendix Rows
$appendixRows = [];
foreach ($wcagCriteria as $c) {
    $id = $c['id'];
    $failCount = $failingCriteriaCounts[$id] ?? 0;
    
    $row = [
        'id' => $id,
        'name' => htmlspecialchars($c['name']),
        'desc' => htmlspecialchars($c['description']), // DB Col is 'description', JSON was 'desc'
        'level' => $c['level'],
        'status' => 'Pass', 
        'status_class' => 'status-pass',
        'issue_count' => 0
    ];
    
    if ($failCount > 0) {
        $row['status'] = 'Fail';
        $row['status_class'] = 'status-fail';
        $row['issue_count'] = $failCount;
    }
    
    $appendixRows[] = $row;
}

$complianceStatus = count($issuesDisplay) === 0 ? "fully compliant" : "partially compliant";

// Prepare Data
$data = [
    'site_name' => $site['name'],
    'site_url' => $site['base_url'],
    'compliance_status' => $complianceStatus,
    'date_prepared' => date('j F Y'),
    'date_reviewed' => date('j F Y'),
    'date_tested' => date('j F Y'),
    'issues' => array_values($issuesDisplay),
    'appendix_rows' => $appendixRows
];

// Render
try {
    $renderer = new TemplateRenderer(__DIR__ . '/../../templates');
    $content = $renderer->render('statement.html', $data);

    header('Content-Type: text/html; charset=utf-8');
    echo $content;

} catch (Exception $e) {
    die("Error generating statement: " . $e->getMessage());
}
