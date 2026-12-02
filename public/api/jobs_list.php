<?php
/**
 * @file jobs_list.php
 * @description API for retrieving a paginated list of background worker jobs and their current statuses.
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

$db = getDatabase();
$pdo = $db->getPdo();
$repo = new WorkerRepository($pdo);

$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
$sortField = isset($_GET['sort']) ? $_GET['sort'] : 'created_at';
$sortDir = isset($_GET['dir']) ? $_GET['dir'] : 'DESC';

$filters = [];
if (isset($_GET['success']) && $_GET['success'] !== '') {
    $filters['success'] = $_GET['success'];
}
if (!empty($_GET['site_ids'])) {
    $filters['site_ids'] = is_array($_GET['site_ids']) ? $_GET['site_ids'] : explode(',', $_GET['site_ids']);
} elseif (isset($_GET['site_id']) && $_GET['site_id'] !== '') {
    if (strpos((string)$_GET['site_id'], ',') !== false) {
        $filters['site_ids'] = explode(',', $_GET['site_id']);
    } else {
        $filters['site_id'] = $_GET['site_id'];
    }
}

$offset = ($page - 1) * $limit;

try {
    $result = $repo->getPaginatedJobs($limit, $offset, $sortField, $sortDir, $filters);
    
    echo json_encode([
        'success' => true,
        'data' => $result['data'],
        'pagination' => [
            'current_page' => $page,
            'limit' => $limit,
            'total_items' => $result['total'],
            'total_pages' => ceil($result['total'] / $limit)
        ]
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
