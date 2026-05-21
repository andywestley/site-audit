<?php
/**
 * @file queue_manage.php
 * @description API for managing the page scan queue, including bulk prioritization and removal.
 * 
 * @package Site Audit\API\Queue
 * @author  Site Audit
 */
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;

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

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

if ($action === 'remove') {
    // We set status to 'excluded' to remove from queue and prevent auto-requeue
    // Or we could set it to 'discovered' if we just want to defer it. 
    // Given "remove from queue", 'excluded' is safer to ensure it stops. 
    // If the user wants to scan it later, they can manually queue it.
    
    // Create placeholders
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    
    // We only update if status is 'queued' to avoid messing up running jobs
    $sql = "UPDATE pages SET status = 'excluded' WHERE id IN ($placeholders) AND status IN ('queued', 'new')";
    $stmt = $pdo->prepare($sql);
    try {
        $stmt->execute($ids);
        echo json_encode(['success' => true, 'updated' => $stmt->rowCount()]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
} elseif ($action === 'move_to_front') {
    // Set priority to 1 for selected jobs to move them to the front
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $sql = "UPDATE pages SET priority = 1 WHERE id IN ($placeholders) AND status IN ('queued', 'new')";
    $stmt = $pdo->prepare($sql);
    try {
        $stmt->execute($ids);
        echo json_encode(['success' => true, 'updated' => $stmt->rowCount()]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid action']);
}
