<?php
header('Content-Type: application/json');
// Fix Path: public/api -> public/includes
require_once __DIR__ . '/../includes/init.php';

// Shutdown handler for fatal errors
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && ($error['type'] === E_ERROR || $error['type'] === E_PARSE || $error['type'] === E_COMPILE_ERROR)) {
        debugLog("Fatal Error in queue_journey.php: " . print_r($error, true));
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Internal Server Error']);
        exit;
    }
});

use App\Database;
use App\Auth;

try {
    $data = json_decode(file_get_contents('php://input'), true);
    $journeyId = $data['journey_id'] ?? null;

    if (!$journeyId) {
         debugLog("queue_journey.php: Missing journey_id");
         http_response_code(400);
         throw new Exception("Missing journey ID");
    }

    debugLog("queue_journey.php: Request received for Journey ID: $journeyId");

    // Login Check
    $db = new Database(__DIR__ . '/../../db/database.sqlite');
    $auth = new Auth($db);
    if (!$auth->isLoggedIn()) {
        debugLog("queue_journey.php: Unauthorized access attempt");
        http_response_code(401);
        throw new Exception("Unauthorized");
    }

    $pdo = $db->getPdo();
    
    // 1. Verify Journey Exists
    $stmt = $pdo->prepare("SELECT * FROM user_journeys WHERE id = ?");
    $stmt->execute([$journeyId]);
    $journey = $stmt->fetch();
    
    if (!$journey) {
        debugLog("queue_journey.php: Journey not found (ID: $journeyId)");
        http_response_code(404);
        throw new Exception("Journey not found");
    }

    // 2. Queue logic - using "JOURNEY:{ID}" as the URL
    // We treat this as a "Page" in the pages table so the existing worker can pick it up.
    // However, the worker needs to know it's a journey. 
    // We already decided on the protocol: URL = "JOURNEY:{ID}"
    
    $pseudoUrl = "JOURNEY:" . $journeyId;
    $siteId = $journey['site_id'];

    // Upsert into pages table
    // Check if exists
    $stmtCheck = $pdo->prepare("SELECT id FROM pages WHERE url = ? AND site_id = ?");
    $stmtCheck->execute([$pseudoUrl, $siteId]);
    $existing = $stmtCheck->fetch();

    if ($existing) {
        $stmtUpdate = $pdo->prepare("UPDATE pages SET status = 'queued', last_checked = NULL WHERE id = ?");
        $stmtUpdate->execute([$existing['id']]);
        debugLog("queue_journey.php: Re-queued existing journey page (Page ID: {$existing['id']})");
    } else {
        $stmtInsert = $pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, 'queued')");
        $stmtInsert->execute([$siteId, $pseudoUrl]);
        debugLog("queue_journey.php: Created and queued new journey page for Journey ID: $journeyId");
    }

    echo json_encode(['success' => true]);

} catch (Exception $e) {
    debugLog("queue_journey.php exception: " . $e->getMessage());
    // If an HTTP response code hasn't been set by a specific error, default to 500
    if (!http_response_code()) {
        http_response_code(500);
    }
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
