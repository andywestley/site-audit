<?php
/**
 * @file job_latest.php
 * @description Redirector service that locates and forwards the user to the most recent scan report for a specific page.
 * 
 * @package Site Audit\Monitor
 * @author  Site Audit
 */
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

$page_id = $_GET['page_id'] ?? null;
if (!$page_id) {
    die("Error: page_id is required.");
}

// Find the latest scan for this page
$stmt = $pdo->prepare("SELECT id FROM scan_history WHERE page_id = ? ORDER BY id DESC LIMIT 1");
$stmt->execute([$page_id]);
$jobId = $stmt->fetchColumn();

if ($jobId) {
    header("Location: /monitor/job/index.php?id=" . $jobId);
    exit;
} else {
    // Basic fallback if no history exists somehow
    echo "<div style='font-family: sans-serif; text-align: center; margin-top: 50px;'>";
    echo "<h3>No scan history found</h3>";
    echo "<p>We couldn't locate any logs for this page.</p>";
    echo "<a href='javascript:history.back()'>Go Back</a>";
    echo "</div>";
    exit;
}
