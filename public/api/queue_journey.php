<?php
header('Content-Type: application/json');
// Fix Path: public/api -> public/includes
require_once __DIR__ . '/../includes/init.php';

// Register Shutdown Handler for JSON errors
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && ($error['type'] === E_ERROR || $error['type'] === E_PARSE || $error['type'] === E_CORE_ERROR)) {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode(['error' => "Fatal Error: {$error['message']} in {$error['file']}:{$error['line']}"]);
        exit;
    }
});

use App\Database;
use App\Auth;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$auth = new Auth($db);

// Verify Login (API should be protected)
if (!$auth->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$pdo = $db->getPdo();
$data = json_decode(file_get_contents('php://input'), true);
$journey_id = $data['journey_id'] ?? null;

if (!$journey_id) {
    http_response_code(400);
    echo json_encode(['error' => 'Journey ID required']);
    exit;
}

try {
    // Verify Journey exists and get Site ID
    $stmt = $pdo->prepare("SELECT id, site_id FROM user_journeys WHERE id = ?");
    $stmt->execute([$journey_id]);
    $journey = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$journey) {
        http_response_code(404);
        echo json_encode(['error' => 'Journey not found']);
        exit;
    }

    $site_id = $journey['site_id'];
    $pseudoUrl = 'JOURNEY:' . $journey_id;

    // Insert or Update the "Page" record for this journey
    // This hooks into the existing worker queue system
    $checkStmt = $pdo->prepare("SELECT id FROM pages WHERE url = ? AND site_id = ?");
    $checkStmt->execute([$pseudoUrl, $site_id]);
    $page = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if ($page) {
        // Update existing
        $update = $pdo->prepare("UPDATE pages SET status = 'queued' WHERE id = ?");
        $update->execute([$page['id']]);
    } else {
        // Create new wrapped page
        $insert = $pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, 'queued')");
        $insert->execute([$site_id, $pseudoUrl]);
    }

    echo json_encode(['success' => true, 'message' => "Journey queued for scanning."]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
