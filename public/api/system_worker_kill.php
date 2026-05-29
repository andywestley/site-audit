<?php
/**
 * @file system_worker_kill.php
 * @description Administrative API for emergency termination of Node.js and Chrome processes. Resets worker table and stuck jobs.
 * 
 * @package Site Audit\API\Admin
 * @author  Site Audit
 */
header('Content-Type: application/json');

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../includes/env_loader.php';
use App\Database;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

try {
    $role = $_GET['role'] ?? 'scanner';
    $message = "Cleanup executed for $role workers.";
    
    // 1. Kill Node and Chrome Processes
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        // Windows: Kill Node processes related to the role
        // For simplicity on Windows, we might kill all node.exe, 
        // but we can try to filter if we knew the script name.
        // Actually, let's keep it safe and kill all Node and Chrome for now on Windows,
        // unless we want to be more specific.
        $nodeOutput = shell_exec('taskkill /F /IM node.exe /T 2>&1');
        $chromeOutput = shell_exec('taskkill /F /IM chrome.exe /T 2>&1');
        $message .= " Windows taskkill (Node): " . trim($nodeOutput);
    } else {
        // Linux: Target specific script
        $script = ($role === 'exporter') ? 'export_worker.js' : 'worker/index.js';
        $nodeOutput = shell_exec("pkill -9 -f \"$script\" 2>&1");
        $chromeOutput = shell_exec('pkill -9 -f "chrome" 2>&1');
        $message .= " Linux pkill (Node): " . trim($nodeOutput);
    }

    // 2. Clear Workers Table for the role
    $pdo->prepare("DELETE FROM workers WHERE role = :role")->execute([':role' => $role]);
    
    // 3. Reset Stuck Jobs
    if ($role === 'exporter') {
        $pdo->exec("UPDATE export_jobs SET status = 'queued' WHERE status = 'processing'");
    } else {
        $pdo->exec("UPDATE pages SET status = 'queued' WHERE status = 'processing'");
    }

    echo json_encode([
        'success' => true,
        'message' => $message
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
