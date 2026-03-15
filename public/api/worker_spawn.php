<?php
/**
 * @file worker_spawn.php
 * @description API endpoint to manually trigger a new background worker instance.
 * 
 * @package FourCore\API\Jobs
 * @author  FourCore
 */
header('Content-Type: application/json');

require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;
use App\WorkerRepository;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();
$repo = new WorkerRepository($pdo);

try {
    // 1. Check current limits
    $maxScanner = (int)($pdo->query("SELECT value FROM settings WHERE key = 'max_scanner_workers'")->fetchColumn() ?: 3);
    $activeScanners = count($repo->getActiveWorkers('scanner'));

    if ($activeScanners >= $maxScanner) {
        throw new Exception("Maximum worker limit reached ($maxScanner). Cannot spawn more.");
    }

    // 2. Identify Node Path
    $nodePath = $pdo->query("SELECT value FROM settings WHERE key = 'node_binary_path'")->fetchColumn() ?: 'node';
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        if ($nodePath === 'node') $nodePath = 'node.exe';
    }

    // 3. Resolve Script Path
    $workerScript = realpath(__DIR__ . '/../../worker/index.js');
    if (!$workerScript) throw new Exception("Worker script not found.");

    // 4. Spawn Process (Platform Specific)
    $cmd = "";
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        // Windows: use 'start' to run in background without waiting
        // We use /B to hide the window and redirect output to safety log
        $logPath = realpath(__DIR__ . '/../../logs') . '/cron-scanner.log';
        $cmd = "start /B \"\" \"$nodePath\" \"$workerScript\" >> \"$logPath\" 2>&1";
        pclose(popen($cmd, "r"));
    } else {
        // Linux: use '&!' or nohup
        $logPath = __DIR__ . '/../../logs/cron-scanner.log';
        $cmd = "nohup \"$nodePath\" \"$workerScript\" >> \"$logPath\" 2>&1 &";
        exec($cmd);
    }

    echo json_encode([
        'success' => true, 
        'message' => "Spawn signal sent to background. A new worker instance should appear shortly.",
        'active_before' => $activeScanners,
        'limit' => $maxScanner
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
