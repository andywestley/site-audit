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
use App\ReportRepository;

$auth = getAuth();
$auth->requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

try {
    $db = getDatabase();
    $reportRepo = new ReportRepository($db);

    $input = json_decode(file_get_contents('php://input'), true);
    
    $id = $input['id'] ?? null;
    $day = isset($input['day']) ? (int)$input['day'] : null;
    $time = $input['time'] ?? null;
    $frequency = $input['frequency'] ?? null;

    if (!$id || $day === null || !$time || !$frequency) {
        throw new Exception("Missing required parameters: id, day, time, frequency");
    }

    $reportRepo->updateSiteScheduleWithFrequency((int)$id, $day, $time, $frequency);

    echo json_encode(['success' => true]);

} catch (Throwable $e) {
    error_log("API Error (update_schedule): " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
