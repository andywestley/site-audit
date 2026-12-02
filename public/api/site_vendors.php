<?php
/**
 * @file site_vendors.php
 * @description API endpoint to retrieve third-party systems / vendor suggestions for a site.
 */
require_once __DIR__ . '/../includes/init.php';
use App\ReportRepository;

$auth = getAuth();
$auth->requireLogin();

header('Content-Type: application/json');

$siteId = (int)($_GET['site_id'] ?? 0);
if ($siteId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Valid site_id is required']);
    exit;
}

try {
    $db = getDatabase();
    $reportRepo = new ReportRepository($db);
    $vendors = $reportRepo->getThirdPartySystems($siteId);
    echo json_encode(['success' => true, 'vendors' => $vendors]);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
