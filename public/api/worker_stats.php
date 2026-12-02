<?php
/**
 * @file worker_stats.php
 * @description API for retrieving real-time health and performance metrics for background workers.
 * 
 * @package Site Audit\API\Jobs
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\WorkerRepository;
use App\ReportRepository;

$auth = getAuth();
$auth->requireLogin();

header('Content-Type: application/json');

$db = getDatabase();
$pdo = $db->getPdo();
$repo = new WorkerRepository($pdo);
$reportRepo = new ReportRepository($db);

// 1. Queue Status & Counts
$stats = $repo->getQueueStats();
$queued = $stats['queued'] + $stats['new'];
$processing = $stats['processing'];

// 2. Currently Processing
$activeJobs = $repo->getActiveJobs();

// 2.5 Heartbeat
$lastRun = $repo->getWorkerLastRun();

// 2.6 Worker Limit
$workerLimit = $reportRepo->getGlobalSetting('worker_limit') ?: 10;

// 2.6 Queued List
$qPage = isset($_GET['q_page']) ? (int)$_GET['q_page'] : 1;
$qLimit = isset($_GET['q_limit']) ? (int)$_GET['q_limit'] : 50;
$qOffset = ($qPage - 1) * $qLimit;

$queuedList = $repo->getQueuedJobs($qLimit, $qOffset);

// 3. Recently Finished (from scan_history)
$recentJobs = $repo->getRecentJobs();

// 4. Crawler Status (Manual/Discovery)
$crawlerStatus = $repo->getCrawlerStatus();

// 6. Instance & Host System Stats
$instanceService = new \App\InstanceProcessService($pdo);
$instanceStats = $instanceService->getInstanceStats();
$hostStats = $instanceService->getHostSystemStats();
$activeWorkers = $instanceService->getInstanceWorkers('scanner');
$activeExporters = $instanceService->getInstanceWorkers('exporter');

// Legacy system stats structure for backward compatibility
$systemStats = array_merge($hostStats, [
    'instance_ram_mb' => $instanceStats['total_worker_ram_mb'],
    'instance_chrome_procs' => $instanceStats['total_chrome_procs'],
    'instance_active_workers' => $instanceStats['active_worker_count'],
    'db_size' => $instanceStats['db_size'],
    'cron_interval_minutes' => $instanceStats['cron_interval_minutes'],
    'seconds_to_next_cron' => $instanceStats['seconds_to_next_cron']
]);

// 7. Performance Stats (Last 7 Days)
$performanceStats = $repo->getPerformanceStats(7);

// 8. Maintenance / Locked Window Detection
$lockedHours = $reportRepo->getLockedSchedulerHours();
$currentHour = (int)date('G'); // 0-23
$isMaintenanceActive = in_array($currentHour, $lockedHours, true);
$nextUnlockedHour = $isMaintenanceActive ? $reportRepo->findNextUnlockedHour($currentHour, $lockedHours) : null;
$maintenanceWindow = [
    'is_active' => $isMaintenanceActive,
    'current_hour' => $currentHour,
    'locked_hours' => $lockedHours,
    'next_unlocked_hour' => $nextUnlockedHour,
    'next_unlocked_time' => $nextUnlockedHour !== null ? sprintf('%02d:00', $nextUnlockedHour) : null,
    'message' => $isMaintenanceActive
        ? sprintf("Protected Maintenance Window Active (Hour %02d:00 is locked). Worker queues are intentionally paused to protect system backups.", $currentHour)
        : null
];

// 9. Active Scanner Velocity Telemetry (Strict Active Processing Window)
$activeThroughput = $repo->getActiveScannerThroughput('24h');

echo json_encode([
    'queued' => $queued,
    'processing_count' => $processing,
    'active_jobs' => $activeJobs,
    'recent_jobs' => $recentJobs,
    'worker_last_run' => $lastRun,
    'cron_interval_minutes' => $instanceStats['cron_interval_minutes'],
    'seconds_to_next_cron' => $instanceStats['seconds_to_next_cron'],
    'worker_limit' => (int)$workerLimit,
    'max_workers' => (int)($reportRepo->getGlobalSetting('max_scanner_workers') ?: 3),
    'active_workers' => $activeWorkers,
    'active_exporters' => $activeExporters,
    'instance_stats' => $instanceStats,
    'host_stats' => $hostStats,
    'performance_stats' => $performanceStats,
    'active_throughput' => $activeThroughput,
    'queued_list' => $queuedList,
    'queued_pagination' => [
        'current_page' => $qPage,
        'limit' => $qLimit,
        'total_queued' => $queued 
    ],
    'crawler_status' => $crawlerStatus,
    'system_stats' => $systemStats,
    'maintenance_window' => $maintenanceWindow
]);


