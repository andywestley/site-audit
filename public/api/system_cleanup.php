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
    $service = new \App\InstanceProcessService($db->getPdo());
    $result = $service->pruneInstanceChrome();
    
    $message = "Instance Chrome prune completed. Pruned " . ($result['pruned_chrome_count'] ?? 0) . " child browser processes attached to this instance.";
    echo json_encode(['success' => true, 'message' => $message, 'data' => $result]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
