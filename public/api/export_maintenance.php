<?php
/**
 * @file export_maintenance.php
 * @description API for managing export jobs (delete, retry, clear).
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;

header('Content-Type: application/json');

try {
    $db = new Database(__DIR__ . '/../../db/database.sqlite');
    $pdo = $db->getPdo();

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
                $stmt = $pdo->prepare("SELECT output_file FROM export_jobs WHERE id = ?");
                $stmt->execute([$jobId]);
                $job = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($job && !empty($job['output_file'])) {
                    $filePath = __DIR__ . '/../' . $job['output_file'];
                    if (file_exists($filePath)) @unlink($filePath);
                }
            }

            // 2. Delete from DB
            $stmt = $pdo->prepare("DELETE FROM export_jobs WHERE id = ?");
            $stmt->execute([$jobId]);
            
            echo json_encode(['success' => true, 'message' => "Job $jobId deleted"]);
            break;

        case 'retry':
            if (!$jobId) throw new Exception("Job ID required for retry");
            
            // Reset status to queued and clear error/start info
            $stmt = $pdo->prepare("UPDATE export_jobs SET status = 'queued', error_message = NULL, started_at = NULL, completed_at = NULL, worker_id = NULL, progress = 'Retrying...' WHERE id = ?");
            $stmt->execute([$jobId]);
            
            echo json_encode(['success' => true, 'message' => "Job $jobId reset to queued"]);
            break;

        case 'clear':
            if (!$siteId) throw new Exception("Site ID required for clear");
            $deleteFiles = ($_GET['delete_files'] ?? '0') === '1';
            
            // 1. Optional Cleanup files for all completed jobs of this site
            if ($deleteFiles) {
                $stmt = $pdo->prepare("SELECT output_file FROM export_jobs WHERE site_id = ? AND status = 'completed'");
                $stmt->execute([$siteId]);
                $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($jobs as $j) {
                    if (!empty($j['output_file'])) {
                        $filePath = __DIR__ . '/../' . $j['output_file'];
                        if (file_exists($filePath)) @unlink($filePath);
                    }
                }
            }

            // 2. Delete all records for site
            $stmt = $pdo->prepare("DELETE FROM export_jobs WHERE site_id = ?");
            $stmt->execute([$siteId]);
            
            echo json_encode(['success' => true, 'message' => "Cleared export history for site $siteId"]);
            break;

        case 'clear_all':
            $deleteFiles = ($_GET['delete_files'] ?? '0') === '1';
            
            if ($deleteFiles) {
                $stmt = $pdo->query("SELECT output_file FROM export_jobs WHERE status = 'completed'");
                $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
                foreach ($jobs as $j) {
                    if (!empty($j['output_file'])) {
                        $filePath = __DIR__ . '/../' . $j['output_file'];
                        if (file_exists($filePath)) @unlink($filePath);
                    }
                }
            }

            $pdo->exec("DELETE FROM export_jobs");
            echo json_encode(['success' => true, 'message' => "Cleared all export history"]);
            break;

        default:
            throw new Exception("Unknown action: $action");
    }

} catch (Exception $e) {
    header('HTTP/1.1 500 Internal Server Error');
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
