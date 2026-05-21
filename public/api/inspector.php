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

$action = $_GET['action'] ?? '';

try {
    if ($action === 'schema') {
        $stmt = $pdo->query("PRAGMA table_info(issues)");
        echo json_encode(['columns' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    } elseif ($action === 'issues') {
        $pageId = $_GET['page_id'] ?? 0;
        $stmt = $pdo->prepare("SELECT id, code, type, wcag_criteria, message FROM issues WHERE page_id = ?");
        $stmt->execute([$pageId]);
        echo json_encode(['issues' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    } elseif ($action === 'sql') {
        // DANGEROUS: For debugging only. Remove immediately after use.
        $sql = $_GET['query'] ?? '';
        if (stripos($sql, 'SELECT') === 0) {
            $stmt = $pdo->query($sql);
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
