<?php
/**
 * @file system_worker_kill.php
 * @description Administrative API for emergency termination of Node.js and Chrome processes. Resets worker table and stuck jobs.
 * 
 * @package Site Audit\API\Admin
 * @author  Site Audit
 */
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\WorkerRepository;
use App\InstanceProcessService;

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();
$pdo = $db->getPdo();
$processService = new InstanceProcessService($pdo, dirname(__DIR__, 2));

try {
    $role = $_GET['role'] ?? 'scanner';
    $result = $processService->killInstanceWorkers($role);
    
    $termCount = $result['count'];
    $message = "Instance cleanup complete. Terminated $termCount active $role worker process(es) and reset pending queue jobs.";

    echo json_encode([
        'success' => true,
        'message' => $message,
        'terminated_count' => $termCount,
        'terminated_pids' => $result['terminated_pids']
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
