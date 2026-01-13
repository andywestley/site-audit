<?php
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;
use App\Scanner;
use App\Logger;

header('Content-Type: application/json');

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$logger = new Logger('app.log');
$scanner = new Scanner($db, $logger);

$page_id = $_GET['id'] ?? null;
if (!$page_id) {
    echo json_encode(['error' => 'No ID']);
    exit;
}

try {
    // Get URL
    $stmt = $db->getPdo()->prepare("SELECT url FROM pages WHERE id = ?");
    $stmt->execute([$page_id]);
    $page = $stmt->fetch();

    if (!$page) {
        throw new Exception("Page not found");
    }

    $scanner->scanPage($page_id, $page['url']);

    // Get issue count
    $stmt = $db->getPdo()->prepare("SELECT count(*) FROM issues WHERE page_id = ?");
    $stmt->execute([$page_id]);
    $count = $stmt->fetchColumn();

    echo json_encode(['status' => 'scanned', 'issue_count' => $count]);

} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
