<?php
/**
 * @file queue_manage.php
 * @description API for managing the page scan queue, including bulk prioritization and removal.
 * 
 * @package Site Audit\API\Queue
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;

$auth = getAuth();
$auth->requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';
$ids = $input['ids'] ?? [];

if (empty($ids) || !is_array($ids)) {
    http_response_code(400);
    echo json_encode(['error' => 'No IDs provided']);
    exit;
}

use App\PageRepository;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pageRepo = new PageRepository($db);

if ($action === 'remove') {
    try {
        $updated = $pageRepo->removePagesFromQueue($ids);
        echo json_encode(['success' => true, 'updated' => $updated]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
} elseif ($action === 'move_to_front') {
    try {
        $updated = $pageRepo->prioritizePagesInQueue($ids);
        echo json_encode(['success' => true, 'updated' => $updated]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid action']);
}
