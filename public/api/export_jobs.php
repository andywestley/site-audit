<?php
/**
 * @file export_jobs.php
 * @description API to list recent export jobs for a site.
 */
require_once __DIR__ . '/../includes/init.php';

use App\Database;

$auth = getAuth();
$auth->requireLogin();

try {
    $db = getDatabase();
    $pdo = $db->getPdo();
    $exportRepo = new \App\ExportRepository($pdo);

    $site_id = $_GET['id'] ?? null;
    if (!$site_id) throw new Exception("Site ID required");

    // We'll add a method to ExportRepository or just query here for now
    // List of columns to fetch
    $stmt = $pdo->prepare("SELECT id, job_type, format, status, progress, created_at, started_at, completed_at, output_file, engines, orientation, audience
                           FROM export_jobs 
                           WHERE site_id = ? 
                           ORDER BY created_at DESC 
                           LIMIT 10");
    $stmt->execute([$site_id]);
    $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Decode engines for JS convenience
    foreach ($jobs as &$job) {
        $job['engines'] = json_decode($job['engines'] ?? '[]', true);
    }

    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'jobs' => $jobs]);

} catch (Exception $e) {
    header('Content-Type: application/json', true, 500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
