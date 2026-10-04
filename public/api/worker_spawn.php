<?php
/**
 * @file worker_spawn.php
 * @description API endpoint to manually trigger a new background worker instance.
 * 
 * @package Site Audit\API\Jobs
 * @author  Site Audit
 */
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\WorkerRepository;
use App\ReportRepository;

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();
$pdo = $db->getPdo();
$repo = new WorkerRepository($pdo);
$reportRepo = new ReportRepository($db);

try {
    $role = $_GET['role'] ?? 'scanner';
    
    // 1. Check current limits
    $settingsKey = ($role === 'exporter') ? 'max_exporter_workers' : 'max_scanner_workers';
    $maxWorkers = (int)($reportRepo->getGlobalSetting($settingsKey) ?: ($role === 'exporter' ? 1 : 3));
    $activeWorkers = count($repo->getActiveWorkers($role));

    if ($activeWorkers >= $maxWorkers) {
        throw new Exception("Maximum $role worker limit reached ($maxWorkers). Cannot spawn more.");
    }

    // 2. Identify Node Path
    $nodePath = $reportRepo->getGlobalSetting('node_binary_path') ?: 'node';
    
    // Auto-detect Plesk Node path if $nodePath is just 'node'
    if ($nodePath === 'node' && strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
        $commonPaths = [
            '/opt/plesk/node/24/bin/node',
            '/opt/plesk/node/22/bin/node',
            '/opt/plesk/node/20/bin/node',
            '/opt/plesk/node/18/bin/node',
            '/usr/local/bin/node',
            '/usr/bin/node'
        ];
        foreach ($commonPaths as $p) {
            if (file_exists($p) && is_executable($p)) {
                $nodePath = $p;
                break;
            }
        }
    }

    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        if ($nodePath === 'node') $nodePath = 'node.exe';
    }

    // 3. Resolve Script Path
    $scriptFile = ($role === 'exporter') ? 'export_worker.js' : 'index.js';
    $workerScript = realpath(__DIR__ . "/../../worker/$scriptFile");
    if (!$workerScript) throw new Exception("Worker script not found: $scriptFile");

    // 4. Spawn Process (Platform Specific)
    $logsDir = dirname(__DIR__, 2) . '/logs';
    if (!is_dir($logsDir)) {
        @mkdir($logsDir, 0775, true);
    }
    
    $logFile = ($role === 'exporter') ? 'export_worker.log' : 'worker.log';
    $logPath = $logsDir . '/' . $logFile;
    $projectDir = dirname(__DIR__, 2);
    
    $cmd = "";
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        // Windows: use 'start' to run in background without waiting
        $cmd = "cd /d \"$projectDir\" && start /B \"\" \"$nodePath\" \"$workerScript\" >> \"$logPath\" 2>&1";
        pclose(popen($cmd, "r"));
    } else {
        // Linux: change to project directory and use nohup with detachment and environment paths
        $homeDir = sys_get_temp_dir();
        $cmd = "cd \"$projectDir\" && export HOME=\"$homeDir\" && export PATH=\"/opt/plesk/node/24/bin:/opt/plesk/node/22/bin:/opt/plesk/node/20/bin:/opt/plesk/node/18/bin:/usr/local/bin:/usr/bin:\$PATH\" && nohup \"$nodePath\" \"$workerScript\" >> \"$logPath\" 2>&1 < /dev/null &";
        
        $debugLog = $logsDir . '/spawn_debug.log';
        file_put_contents($debugLog, "[" . date('Y-m-d H:i:s') . "] Attempting to spawn worker.\n", FILE_APPEND);
        file_put_contents($debugLog, "Command: $cmd\n", FILE_APPEND);
        
        exec($cmd, $output, $return_var);
        
        file_put_contents($debugLog, "Return Code: $return_var\n", FILE_APPEND);
        file_put_contents($debugLog, "Output: " . implode("\n", $output) . "\n", FILE_APPEND);
        
        // Also check if the process is running
        exec("pgrep -f \"node.*worker/index.js\"", $pgrepOutput);
        file_put_contents($debugLog, "Active PIDs matching worker: " . implode(", ", $pgrepOutput) . "\n\n", FILE_APPEND);
    }

    echo json_encode([
        'success' => true, 
        'message' => "Spawn signal sent for $role worker. A new instance should appear shortly.",
        'active_before' => $activeWorkers,
        'limit' => $maxWorkers
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
