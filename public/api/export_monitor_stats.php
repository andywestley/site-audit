<?php
/**
 * @file export_monitor_stats.php
 * @description API for retrieving detailed export monitoring, worker telemetry, and host metrics.
 * 
 * @package Site Audit\API\Exports
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\WorkerRepository;
use App\ReportRepository;
use App\InstanceProcessService;

$auth = getAuth();
$auth->requireLogin();

header('Content-Type: application/json');

$db = getDatabase();
$pdo = $db->getPdo();
$repo = new WorkerRepository($pdo);
$reportRepo = new ReportRepository($db);
$instanceService = new InstanceProcessService($pdo);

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

// 6. Max Workers & Concurrency
$maxWorkers = (int)($reportRepo->getGlobalSetting('max_exporter_workers') ?: 1);

// 7. System & Host Metrics
$instanceStats = $instanceService->getInstanceStats();
$hostStats = $instanceService->getHostSystemStats();
$activeExporters = $instanceService->getInstanceWorkers('exporter');

// Calculate exports directory disk usage
$exportsDir = __DIR__ . '/../exports';
$exportsDirSizeMb = 0;
if (is_dir($exportsDir)) {
    $size = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($exportsDir, FilesystemIterator::SKIP_DOTS)) as $file) {
        $size += $file->getSize();
    }
    $exportsDirSizeMb = round($size / (1024 * 1024), 1);
}

$exporterRamMb = 0;
foreach ($activeExporters as $w) {
    $exporterRamMb += (float)($w['ram_mb'] ?? 0);
}

// Maintenance / Locked Window Detection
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
        ? sprintf("Protected Maintenance Window Active (Hour %02d:00 is locked). Export queue is intentionally paused to protect system backups.", $currentHour)
        : null
];

echo json_encode([
    'success' => true,
    'status' => [
        'worker_online' => $isOnline,
        'worker_count' => count($workers),
        'max_workers' => $maxWorkers,
        'workers' => $workers,
        'queue_count' => $queueCount,
        'last_heartbeat' => $lastHeartbeat,
        'success_rate' => $successRate,
        'exporter_ram_mb' => round($exporterRamMb, 1),
        'exports_disk_mb' => $exportsDirSizeMb
    ],
    'instance_stats' => $instanceStats,
    'host_stats' => $hostStats,
    'active_exporters' => $activeExporters,
    'pending' => $pending,
    'history' => $history,
    'maintenance_window' => $maintenanceWindow
]);

