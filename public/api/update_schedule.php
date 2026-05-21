<?php
/**
 * @file update_schedule.php
 * @description API for modifying or creating scan schedules for specific sites.
 * 
 * @package Site Audit\API\Schedules
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

try {
    $db = new Database(__DIR__ . '/../../db/database.sqlite');
    $pdo = $db->getPdo();

    $input = json_decode(file_get_contents('php://input'), true);
    
    $id = $input['id'] ?? null;
    $day = isset($input['day']) ? (int)$input['day'] : null;
    $time = $input['time'] ?? null;
    $frequency = $input['frequency'] ?? null;

    if (!$id || $day === null || !$time || !$frequency) {
        throw new Exception("Missing required parameters: id, day, time, frequency");
    }

    $stmt = $pdo->prepare("UPDATE sites SET scan_day = ?, scan_time = ?, frequency = ? WHERE id = ?");
    $stmt->execute([$day, $time, $frequency, $id]);

    echo json_encode(['success' => true]);

} catch (Throwable $e) {
    error_log("API Error (update_schedule): " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
