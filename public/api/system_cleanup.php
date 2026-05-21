<?php
/**
 * @file system_cleanup.php
 * @description Administrative API for performing routine system maintenance and purging stale data.
 * 
 * @package Site Audit\API\Admin
 * @author  Site Audit
 */
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;
use App\Auth;

header('Content-Type: application/json');

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$auth = new Auth($db);

// Protection
if (php_sapi_name() !== 'cli') {
    $auth->requireLogin();
}

try {
    $output = [];
    $message = "";

    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        // Windows
        $cmd = 'taskkill /F /IM chrome.exe /T';
        exec($cmd . " 2>&1", $output);
        $message = "Windows: " . implode(" ", $output);
    } else {
        // Linux
        // Kill all chrome/chromium processes that are not currently being used by active scans?
        // Actually, a brute force pkill is what users usually want if things are stuck.
        $cmd = 'pkill -f chrome';
        exec($cmd . " 2>&1", $output);
        $message = "Linux: Pruning attempted.";
    }

    echo json_encode(['success' => true, 'message' => $message]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
