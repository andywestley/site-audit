<?php
/**
 * @file worker_stats.php
 * @description API for retrieving real-time health and performance metrics for background workers.
 * 
 * @package Site Audit\API\Jobs
 * @author  Site Audit
 */
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../includes/env_loader.php';
use App\Database;
use App\WorkerRepository;

header('Content-Type: application/json');

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();
$repo = new WorkerRepository($pdo);

// 1. Queue Status & Counts
$stats = $repo->getQueueStats();
$queued = $stats['queued'];
$processing = $stats['processing'];

// 2. Currently Processing
$activeJobs = $repo->getActiveJobs();

// 2.5 Heartbeat
$lastRun = $repo->getWorkerLastRun();

// 2.6 Worker Limit
$workerLimit = $pdo->query("SELECT value FROM settings WHERE `key` = 'worker_limit'")->fetchColumn() ?: 10;

// 2.6 Queued List
$qPage = isset($_GET['q_page']) ? (int)$_GET['q_page'] : 1;
$qLimit = isset($_GET['q_limit']) ? (int)$_GET['q_limit'] : 50;
$qOffset = ($qPage - 1) * $qLimit;

$queuedList = $repo->getQueuedJobs($qLimit, $qOffset);

// 3. Recently Finished (from scan_history)
$recentJobs = $repo->getRecentJobs();

// 4. Crawler Status (Manual/Discovery)
$crawlerStatus = $repo->getCrawlerStatus();

// 6. System Stats
$systemStats = $repo->getSystemStats();

// 7. Performance Stats (Last 7 Days)
$performanceStats = $repo->getPerformanceStats(7);

echo json_encode([
    'queued' => $queued,
    'processing_count' => $processing,
    'active_jobs' => $activeJobs,
    'recent_jobs' => $recentJobs,
    'worker_last_run' => $lastRun,
    'worker_limit' => (int)$workerLimit,
    'max_workers' => (int)($pdo->query("SELECT value FROM settings WHERE `key` = 'max_scanner_workers'")->fetchColumn() ?: 3),
    'active_workers' => $repo->getActiveWorkers('scanner'),
    'performance_stats' => $performanceStats,
    'queued_list' => $queuedList,
    'queued_pagination' => [
        'current_page' => $qPage,
        'limit' => $qLimit,
        'total_queued' => $queued + $stats['new'] 
    ],
    'crawler_status' => $crawlerStatus,
    'system_stats' => $systemStats
]);

