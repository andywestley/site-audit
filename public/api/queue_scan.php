<?php
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;

header('Content-Type: application/json');

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

$data = json_decode(file_get_contents('php://input'), true);
$site_id = $data['site_id'] ?? null;

if (!$site_id) {
    http_response_code(400);
    echo json_encode(['error' => 'Site ID required']);
    exit;
}

try {
    // Reset all pages to 'queued'
    $stmt = $pdo->prepare("UPDATE pages SET status = 'queued' WHERE site_id = ?");
    $stmt->execute([$site_id]);

    echo json_encode(['success' => true, 'message' => 'All pages queued for background scanning.']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
