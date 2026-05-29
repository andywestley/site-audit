<?php
/**
 * @file schedules.php
 * @description API for retrieving a list of automated scan schedules across all sites.
 * 
 * @package Site Audit\API\Schedules
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;

use App\ReportRepository;

header('Content-Type: application/json');

try {
    // Database class is autoloaded by init.php -> vendor/autoload.php
    $db = new Database(__DIR__ . '/../../db/database.sqlite');
    $reportRepo = new ReportRepository($db);

    // POST actions for updating schedules
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_GET['action'] ?? '';
        
        if ($action === 'update') {
            // Support both JSON and URL-encoded POST data
            $input = json_decode(file_get_contents('php://input'), true);
            if (!$input) {
                $input = $_POST;
            }

            $id = $input['id'] ?? null;
            $day = isset($input['day']) ? (int)$input['day'] : null;
            $time = $input['time'] ?? null;

            if (!$id || $day === null || !$time) {
                throw new Exception("Missing required parameters for update: id, day, time");
            }

            $reportRepo->updateSiteSchedule((int)$id, $day, $time);

            echo json_encode(['success' => true, 'message' => 'Schedule updated successfully']);
            exit;
        }
    }

    $sites = $reportRepo->getScheduledSites();
    
    // Normalize data for frontend
    $schedules = array_map(function($site) {
        return [
            'id' => $site['id'],
            'name' => $site['name'],
            'frequency' => $site['frequency'],
            'time' => $site['scan_time'] ?? '00:00', // "HH:MM"
            'day' => (int)($site['scan_day'] ?? 1), // Default Monday
            'mode' => $site['discovery_mode']
        ];
    }, $sites);

    echo json_encode(['success' => true, 'schedules' => $schedules]);

} catch (Throwable $e) {
    error_log("API Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
