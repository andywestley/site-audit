<?php
/**
 * @file export_status.php
 * @description API for retrieving export worker health and queue depth.
 * 
 * @package Site Audit\API\Exports
 * @author  Site Audit
 */
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;
use App\WorkerRepository;

header('Content-Type: application/json');

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();
$repo = new WorkerRepository($pdo);

// 1. Get Active Workers (filtered by 'exporter' role)
$workers = $repo->getActiveWorkers('exporter');
$isOnline = !empty($workers);

// 2. Get Export Queue Depth
$stats = $repo->getExportQueueStats();
$queueCount = ($stats['queued'] ?? 0) + ($stats['processing'] ?? 0);

// 3. Get Last Heartbeat (from any 'exporter' worker)
$lastHeartbeat = null;
if ($isOnline) {
    $lastHeartbeat = $workers[0]['last_heartbeat'];
} else {
    // If no 'exporter' workers are online, get the last heartbeat from any worker
    $stmt = $pdo->query("SELECT MAX(last_heartbeat) FROM workers");
    $lastHeartbeat = $stmt->fetchColumn();
}

echo json_encode([
    'success' => true,
    'worker_online' => $isOnline,
    'queue_count' => $queueCount,
    'last_heartbeat' => $lastHeartbeat,
    'worker_count' => count($workers)
]);
