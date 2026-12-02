<?php
/**
 * @file job_latest.php
 * @description Redirector service that locates and forwards the user to the most recent scan report for a specific page.
 * 
 * @package Site Audit\Monitor
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\StatsRepository;

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();
$statsRepo = new StatsRepository($db);

$page_id = $_GET['page_id'] ?? null;
if (!$page_id) {
    abort404("Page ID is required.", "Page Not Specified", "bi-file-earmark-x");
}

// Find the latest scan for this page
$jobId = $statsRepo->getLatestJobIdForPage((int)$page_id);

if ($jobId) {
    header("Location: /monitor/job/index.php?id=" . $jobId);
    exit;
} else {
    abort404("No previous scan history or logs could be found for page #{$page_id}.", "Scan History Not Found", "bi-clock-history");
}
