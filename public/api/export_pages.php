<?php
/**
 * @file export_pages.php
 * @description API for exporting the full list of discovered/scanned pages for a site as a CSV file.
 * 
 * @package Site Audit\API\Export
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\ReportRepository;
use App\PageRepository;

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();
$pdo = $db->getPdo();
$pageRepo = new PageRepository($pdo);
$reportRepo = new ReportRepository($db);

try {
    $site_id = $_GET['site_id'] ?? null;
    if (!$site_id) throw new Exception("Site ID required");

    $site = $reportRepo->getSite($site_id);
    if (!$site) throw new Exception("Site not found");

    $filter = $_GET['filter'] ?? 'scannable';
    $search = $_GET['search'] ?? null;
    $sort = $_GET['sort'] ?? 'url';
    $dir = $_GET['dir'] ?? 'ASC';

    // Get all pages matching the criteria (no limit/offset for export)
    $pages = $pageRepo->getSitePages($site_id, $filter, null, null, $sort, $dir, $search);

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="site-pages-' . md5($site['name']) . '.csv"');

    $out = fopen('php://output', 'w');
    
    // Header
    fputcsv($out, [
        'URL', 
        'Type', 
        'Status', 
        'Issues (Unique)', 
        'Instances (Total)', 
        'Static (U)', 'Static (I)',
        'Journey (U)', 'Journey (I)',
        'Heuristic (U)', 'Heuristic (I)',
        'Insights (U)', 'Insights (I)',
        'Metadata (U)', 'Metadata (I)',
        'Content (U)', 'Content (I)',
        'Neurodivergent (U)', 'Neurodivergent (I)',
        'Score', 
        'Last Checked'
    ]);

    foreach ($pages as $p) {
        $isJourney = str_starts_with($p['url'], 'JOURNEY:');
        $type = $isJourney ? 'Interactive Journey' : 'Static Page';
        
        fputcsv($out, [
            $p['url'],
            $type,
            $p['status'],
            $p['distinct_issue_count'] ?? 0,
            $p['issue_count'] ?? 0,
            $p['count_static_unique'] ?? 0, $p['count_static_instances'] ?? 0,
            $p['count_journey_unique'] ?? 0, $p['count_journey_instances'] ?? 0,
            $p['count_heuristic_unique'] ?? 0, $p['count_heuristic_instances'] ?? 0,
            $p['count_insights_unique'] ?? 0, $p['count_insights_instances'] ?? 0,
            $p['count_metadata_unique'] ?? 0, $p['count_metadata_instances'] ?? 0,
            $p['count_content_unique'] ?? 0, $p['count_content_instances'] ?? 0,
            $p['count_neurodivergence_unique'] ?? 0, $p['count_neurodivergence_instances'] ?? 0,
            $p['interactivity_score'] ?? '-',
            $p['last_checked'] ? date('Y-m-d H:i:s', strtotime($p['last_checked'])) : 'Never'
        ]);
    }
    
    fclose($out);
    exit;

} catch (Throwable $e) {
    http_response_code(500);
    echo "Export Failed: " . htmlspecialchars($e->getMessage());
}
