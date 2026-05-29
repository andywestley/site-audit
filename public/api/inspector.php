<?php
/**
 * @file inspector.php
 * @description API for retrieving raw issue data and contextual source code for the frontend inspector tool.
 * 
 * @package Site Audit\API
 * @author  Site Audit
 */
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;

header('Content-Type: application/json');

// Simple key to prevent accidental public access
$key = $_GET['key'] ?? '';
if ($key !== 'temp_debug_access') {
    http_response_code(403);
    die(json_encode(['error' => 'Unauthorized']));
}

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

use App\ViolationRepository;

$violationRepo = new ViolationRepository($db);

$action = $_GET['action'] ?? '';

try {
    if ($action === 'schema') {
        echo json_encode(['columns' => $violationRepo->getIssuesSchemaInfo()]);
    } elseif ($action === 'issues') {
        $pageId = $_GET['page_id'] ?? 0;
        echo json_encode(['issues' => $violationRepo->getIssuesForPageAdmin((int)$pageId)]);
    } elseif ($action === 'sql') {
        // DANGEROUS: For debugging only. Remove immediately after use.
        $sql = $_GET['query'] ?? '';
        if (stripos($sql, 'SELECT') === 0) {
            $stmt = $db->getPdo()->query($sql);
            echo json_encode(['results' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } else {
            echo json_encode(['error' => 'Only SELECT queries allowed']);
        }
    } else {
        echo json_encode(['error' => 'Invalid action']);
    }
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
