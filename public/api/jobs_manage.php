<?php
/**
 * @file jobs_manage.php
 * @description API for administrative actions on background jobs, such as pausing, resuming, or clearing worker slots.
 * 
 * @package Site Audit\API\Jobs
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\WorkerRepository;

$auth = getAuth();
$auth->requireLogin();

header('Content-Type: application/json');

// Get POST data
$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['action'])) {
    echo json_encode(['success' => false, 'error' => 'Invalid action']);
    exit;
}

$db = getDatabase();
$pdo = $db->getPdo();
$repo = new WorkerRepository($pdo);

try {
    if ($input['action'] === 'delete') {
        if (!isset($input['ids']) || !is_array($input['ids'])) {
            throw new Exception("Missing or invalid 'ids' parameter");
        }
        $count = $repo->deleteJobs($input['ids']);
        echo json_encode(['success' => true, 'message' => "Deleted $count rows"]);
    } 
    elseif ($input['action'] === 'prune') {
        if (!isset($input['date'])) {
            throw new Exception("Missing 'date' parameter");
        }
        $count = $repo->pruneJobsBefore($input['date']);
        echo json_encode(['success' => true, 'message' => "Pruned $count rows from before {$input['date']}"]);
    } 
    else {
        throw new Exception("Unknown action: " . $input['action']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
