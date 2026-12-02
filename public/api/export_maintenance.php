<?php
/**
 * @file export_maintenance.php
 * @description API for managing export jobs (delete, retry, clear).
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\ExportRepository;

$auth = getAuth();
$auth->requireLogin();

header('Content-Type: application/json');

try {
    $db = getDatabase();
    $pdo = $db->getPdo();
    $exportRepo = new ExportRepository($pdo);

    $action = $_GET['action'] ?? null;
    $jobId = $_GET['job_id'] ?? null;
    $siteId = $_GET['site_id'] ?? null;

    if (!$action) throw new Exception("Action required");

    switch ($action) {
        case 'delete':
            if (!$jobId) throw new Exception("Job ID required for delete");
            $deleteFiles = ($_GET['delete_files'] ?? '0') === '1';
            
            // 1. Optional Cleanup
            if ($deleteFiles) {
                $job = $exportRepo->getJob($jobId);
                if ($job && !empty($job['output_file'])) {
                    $filePath = __DIR__ . '/../' . $job['output_file'];
                    if (file_exists($filePath)) @unlink($filePath);
                }
            }

            // 2. Delete from DB
            $exportRepo->deleteJob($jobId);
            
            echo json_encode(['success' => true, 'message' => "Job $jobId deleted"]);
            break;

        case 'retry':
            if (!$jobId) throw new Exception("Job ID required for retry");
            
            // Reset status to queued and clear error/start info
            $exportRepo->retryJob($jobId);
            
            echo json_encode(['success' => true, 'message' => "Job $jobId reset to queued"]);
            break;

        case 'clear':
            if (!$siteId) throw new Exception("Site ID required for clear");
            $deleteFiles = ($_GET['delete_files'] ?? '0') === '1';
            
            // 1. Optional Cleanup files for all completed jobs of this site
            if ($deleteFiles) {
                $files = $exportRepo->getOutputFilesForSite($siteId);
                foreach ($files as $file) {
                    if (!empty($file)) {
                        $filePath = __DIR__ . '/../' . $file;
                        if (file_exists($filePath)) @unlink($filePath);
                    }
                }
            }

            // 2. Delete all records for site
            $exportRepo->clearJobsForSite($siteId);
            
            echo json_encode(['success' => true, 'message' => "Cleared export history for site $siteId"]);
            break;

        case 'clear_all':
            $deleteFiles = ($_GET['delete_files'] ?? '0') === '1';
            
            if ($deleteFiles) {
                $files = $exportRepo->getAllCompletedOutputFiles();
                foreach ($files as $file) {
                    if (!empty($file)) {
                        $filePath = __DIR__ . '/../' . $file;
                        if (file_exists($filePath)) @unlink($filePath);
                    }
                }
            }

            $exportRepo->clearAllJobs();
            echo json_encode(['success' => true, 'message' => "Cleared all export history"]);
            break;

        default:
            throw new Exception("Unknown action: $action");
    }

} catch (Exception $e) {
    header('HTTP/1.1 500 Internal Server Error');
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
