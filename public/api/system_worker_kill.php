<?php
/**
 * @file system_worker_kill.php
 * @description Administrative API for emergency termination of Node.js and Chrome processes. Resets worker table and stuck jobs.
 * 
 * @package FourCore\API\Admin
 * @author  FourCore
 */
header('Content-Type: application/json');

require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

try {
    // 1. Kill Node and Chrome Processes
    $message = "Cleanup executed.";
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        // Windows: Kill Node and Chrome
        $nodeOutput = shell_exec('taskkill /F /IM node.exe /T 2>&1');
        $chromeOutput = shell_exec('taskkill /F /IM chrome.exe /T 2>&1');
        $message .= " Windows taskkill (Node): " . trim($nodeOutput);
        $message .= " | Windows taskkill (Chrome): " . trim($chromeOutput);
    } else {
        // Linux: Kill Node (worker) and Chrome
        $nodeOutput = shell_exec('pkill -9 -f "worker/index.js" 2>&1');
        $chromeOutput = shell_exec('pkill -9 -f "chrome" 2>&1');
        $message .= " Linux pkill (Node): " . trim($nodeOutput);
        $message .= " | Linux pkill (Chrome): " . trim($chromeOutput);
    }

    // 2. Clear Workers Table
    $pdo->exec("DELETE FROM workers");
    
    // 3. Reset Stuck Jobs
    $pdo->exec("UPDATE pages SET status = 'queued' WHERE status = 'processing'");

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
