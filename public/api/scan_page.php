<?php
/**
 * @file scan_page.php
 * @description API for triggering an immediate, synchronous scan of a single specified URL.
 * 
 * @package Site Audit\API\Queue
 * @author  Site Audit
 */
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;
use App\Logger;

header('Content-Type: application/json');

$db = new Database(__DIR__ . '/../../db/database.sqlite');
try {
    // Check if page exists
    $stmt = $db->getPdo()->prepare("SELECT id FROM pages WHERE id = ?");
    $stmt->execute([$page_id]);
    if (!$stmt->fetch()) {
        throw new Exception("Page not found");
    }

    // Queue for Node Worker
    $stmt = $db->getPdo()->prepare("UPDATE pages SET status = 'queued' WHERE id = ?");
    $stmt->execute([$page_id]);

    echo json_encode([
        'status' => 'queued', 
        'message' => 'Page queued for background analysis.'
    ]);

} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
