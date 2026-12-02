<?php
/**
 * @file scanner_throughput.php
 * @description API endpoint for active scanner processing velocity, duty cycle metrics, and batch/schedule optimization.
 * 
 * @package Site Audit\API\Worker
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
$workerRepo = new WorkerRepository($pdo);
$reportRepo = new ReportRepository($db);

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'POST') {
    // Process JSON body or POST form data
    $rawInput = file_get_contents('php://input');
    $inputData = $_POST;
    if (!empty($rawInput)) {
        $json = json_decode($rawInput, true);
        if (is_array($json)) {
            $inputData = array_merge($inputData, $json);
        }
    }

    $updatedKeys = [];

    // 1. Update Batch Size (worker_limit)
    if (isset($inputData['worker_limit'])) {
        $newBatch = (int)$inputData['worker_limit'];
        if ($newBatch < 1 || $newBatch > 200) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Batch size must be between 1 and 200 jobs.']);
            exit;
        }
        $reportRepo->setGlobalSetting('worker_limit', (string)$newBatch);
        $updatedKeys['worker_limit'] = $newBatch;
    }

    // 2. Optionally update Cron Interval (cron_interval_minutes)
    if (isset($inputData['cron_interval_minutes'])) {
        $newCron = (int)$inputData['cron_interval_minutes'];
        if ($newCron >= 1 && $newCron <= 60) {
            $reportRepo->setGlobalSetting('cron_interval_minutes', (string)$newCron);
            $updatedKeys['cron_interval_minutes'] = $newCron;
        }
    }

    // 3. Optionally update Max Concurrency (max_scanner_workers)
    if (isset($inputData['max_scanner_workers'])) {
        $newWorkers = (int)$inputData['max_scanner_workers'];
        if ($newWorkers >= 1 && $newWorkers <= 10) {
            $reportRepo->setGlobalSetting('max_scanner_workers', (string)$newWorkers);
            $updatedKeys['max_scanner_workers'] = $newWorkers;
        }
    }

    if (empty($updatedKeys)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'No valid settings provided to update.']);
        exit;
    }

    // Return updated throughput metrics
    $range = trim($_GET['range'] ?? '24h');
    $metrics = $workerRepo->getActiveScannerThroughput($range);

    echo json_encode([
        'success' => true,
        'message' => 'Scanner batch settings updated successfully. Next scheduled run will apply these limits.',
        'updated' => $updatedKeys,
        'metrics' => $metrics
    ]);
    exit;
}

// GET: Return active throughput telemetry
$range = trim($_GET['range'] ?? '24h');
$metrics = $workerRepo->getActiveScannerThroughput($range);

echo json_encode([
    'success' => true,
    'metrics' => $metrics
]);

