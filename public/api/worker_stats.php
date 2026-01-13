<?php
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;

header('Content-Type: application/json');

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

// 1. Queue Status & Counts
$stmt = $pdo->query("SELECT status, COUNT(*) as count FROM pages GROUP BY status");
$stats = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$queued = $stats['queued'] ?? 0;
$processing = $stats['processing'] ?? 0;

// 2. Currently Processing
$currentJob = null;
if ($processing > 0) {
    $stmt = $pdo->query("SELECT p.id, p.url, s.name as site_name FROM pages p JOIN sites s ON p.site_id = s.id WHERE p.status = 'processing' LIMIT 1");
    $currentJob = $stmt->fetch(PDO::FETCH_ASSOC);
}

// 2.5 Heartbeat
$stmt = $pdo->query("SELECT value FROM settings WHERE key = 'worker_last_run'");
$lastRun = $stmt->fetchColumn();

// 2.6 Queued List
$queuedList = $pdo->query("
    SELECT p.id, p.url, s.name as site_name 
    FROM pages p 
    JOIN sites s ON p.site_id = s.id 
    WHERE p.status = 'queued' 
    ORDER BY p.id ASC 
    LIMIT 50
")->fetchAll(PDO::FETCH_ASSOC);



// 3. Recently Finished (from scan_history)
$recentJobs = $pdo->query("
    SELECT sh.status_code, sh.success, sh.duration_ms, sh.created_at, sh.message, p.id as page_id, p.url, s.name as site_name 
    FROM scan_history sh 
    JOIN pages p ON sh.page_id = p.id 
    JOIN sites s ON p.site_id = s.id 
    ORDER BY sh.created_at DESC 
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

echo json_encode([
    'queued' => $queued,
    'processing_count' => $processing,
    'current_job' => $currentJob,
    'recent_jobs' => $recentJobs,
    'worker_last_run' => $lastRun,
    'queued_list' => $queuedList
]);
