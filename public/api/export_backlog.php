<?php
/**
 * @file export_backlog.php
 * @description API endpoint for exporting Developer Remediation Backlogs in CSV, Excel-compatible CSV, or JSON.
 * 
 * @package Site Audit\API\Export
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\DeveloperBacklogDataBuilder;

$auth = getAuth();
$auth->requireLogin();

try {
    $db = getDatabase();
    $siteId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if (!$siteId) {
        throw new Exception("Site ID is required");
    }

    $format = strtolower($_GET['format'] ?? 'csv');
    $statusFilter = $_GET['status'] ?? '';
    $engineFilter = $_GET['engine'] ?? '';

    $filters = [];
    if (!empty($statusFilter)) $filters['status'] = $statusFilter;
    if (!empty($engineFilter)) $filters['engine'] = $engineFilter;

    $builder = new DeveloperBacklogDataBuilder($db);
    $data = $builder->build($siteId, $filters);

    $safeSiteName = preg_replace('/[^a-zA-Z0-9_\-]/', '-', strtolower($data['site_name']));
    $dateStamp = date('Y-m-d');

    if ($format === 'json') {
        $filename = "remediation-backlog-{$safeSiteName}-{$dateStamp}.json";
        header('Content-Type: application/json; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        echo $builder->toJson($data);
        exit;
    }

    if ($format === 'excel' || $format === 'xlsx') {
        $filename = "remediation-backlog-{$safeSiteName}-{$dateStamp}.csv";
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        echo $builder->toCsv($data);
        exit;
    }

    // Default CSV
    $filename = "remediation-backlog-{$safeSiteName}-{$dateStamp}.csv";
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"{$filename}\"");
    echo $builder->toCsv($data);
    exit;

} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => $e->getMessage()]);
    error_log("Backlog Export Error: " . $e->getMessage());
}
