<?php
/**
 * @file export_notifications.php
 * @description API endpoint to fetch and manage export notification states.
 */
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\ExportRepository;

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();
$repo = new ExportRepository($db->getPdo());

$siteId = $_GET['id'] ?? null;
$action = $_GET['action'] ?? 'count';

if (!$siteId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Site ID required']);
    exit;
}

try {
    if ($action === 'mark_seen') {
        $repo->markAllAsSeen((int)$siteId);
        echo json_encode(['success' => true]);
    } else {
        $unseen = $repo->getUnseenCount((int)$siteId);
        echo json_encode(['success' => true, 'unseen_count' => $unseen]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
