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

$auth = getAuth();
$auth->requireLogin();

header('Content-Type: application/json');

try {
    $db = getDatabase();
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

            $hour = (int)explode(':', $time)[0];
            $lockedHours = $reportRepo->getLockedSchedulerHours();
            if ($reportRepo->isHourLocked($hour, $lockedHours)) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'error' => sprintf("Hour %02d:00 is a protected maintenance window and cannot be selected.", $hour),
                    'locked_hours' => $lockedHours
                ]);
                exit;
            }

            $reportRepo->updateSiteSchedule((int)$id, $day, $time);

            echo json_encode(['success' => true, 'message' => 'Schedule updated successfully']);
            exit;
        }

        if ($action === 'migrate_conflicts') {
            $migrated = $reportRepo->migrateConflictingSchedules();
            echo json_encode([
                'success' => true,
                'migrated_count' => $migrated,
                'message' => $migrated > 0
                    ? sprintf("Successfully moved %d site schedule%s to the next available unlocked hour.", $migrated, $migrated === 1 ? '' : 's')
                    : "No conflicting site schedules found to migrate."
            ]);
            exit;
        }
    }

    $sites = $reportRepo->getScheduledSites();
    $lockedHours = $reportRepo->getLockedSchedulerHours();
    $conflicts = $reportRepo->getConflictingSchedules($lockedHours);
    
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

    echo json_encode([
        'success' => true,
        'schedules' => $schedules,
        'locked_hours' => $lockedHours,
        'conflicts' => $conflicts,
        'conflicting_count' => count($conflicts)
    ]);

} catch (Throwable $e) {
    error_log("API Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

