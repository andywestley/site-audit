<?php
/**
 * @file scan_page.php
 * @description API for triggering an immediate, synchronous scan of a single specified URL.
 * 
 * @package Site Audit\API\Queue
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\Logger;
use App\PageRepository;

$auth = getAuth();
$auth->requireLogin();

header('Content-Type: application/json');

$page_id = $_GET['page_id'] ?? null;

$db = getDatabase();
$pageRepo = new PageRepository($db);
try {
    if (!$page_id) {
        throw new Exception("Page ID not provided");
    }

    // Check if page exists
    if (!$pageRepo->getPageExists((int)$page_id)) {
        throw new Exception("Page not found");
    }

    // Queue for Node Worker
    $pageRepo->queuePageScan((int)$page_id);

    echo json_encode([
        'status' => 'queued', 
        'message' => 'Page queued for background analysis.'
    ]);

} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
