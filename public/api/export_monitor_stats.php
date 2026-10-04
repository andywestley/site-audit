<?php
/**
 * @file export_monitor_stats.php
 * @description API for retrieving detailed export monitoring data.
 * 
 * @package Site Audit\API\Exports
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

// 1. Get Active Workers (filtered by 'exporter' role)
$workers = $repo->getActiveWorkers('exporter');
$isOnline = !empty($workers);

// 2. Get Export Queue Depth
$queueStats = $repo->getExportQueueStats();
$queueCount = ($queueStats['queued'] ?? 0) + ($queueStats['processing'] ?? 0);

// 3. Get Last Heartbeat
$lastHeartbeat = null;
if ($isOnline) {
    $lastHeartbeat = $workers[0]['last_heartbeat'];
} else {
    $lastHeartbeat = $repo->getLastHeartbeatForRole('exporter');
}

// 4. Success Rate
$successRate = $repo->getExportSuccessRate(50);

// 5. Pending & History
$pending = $repo->getPendingExportJobs();
$history = $repo->getExportHistory(50);

// 6. Max Workers
$maxWorkers = (int)($reportRepo->getGlobalSetting('max_exporter_workers') ?: 1);

echo json_encode([
    'success' => true,
    'status' => [
        'worker_online' => $isOnline,
        'worker_count' => count($workers),
        'max_workers' => $maxWorkers,
        'workers' => $workers,
        'queue_count' => $queueCount,
        'last_heartbeat' => $lastHeartbeat,
        'success_rate' => $successRate
    ],
    'pending' => $pending,
    'history' => $history
]);
