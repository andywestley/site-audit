<?php
/**
 * @file whitelist_word.php
 * @description API endpoint to add a word/phrase to a site's content whitelist and suppress matching issues site-wide.
 * 
 * @package Site Audit\API
 * @author  Site Audit
 */

require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\Auth;

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
    exit;
}

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

$auth = new Auth($db);
if (!$auth->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Authentication required']);
    exit;
}

$siteId = (int)($_POST['site_id'] ?? 0);
$word = trim($_POST['word'] ?? '');

if (!$siteId || $word === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'site_id and word parameters are required']);
    exit;
}

try {
    // 1. Fetch existing site whitelist
    $stmt = $pdo->prepare("SELECT content_whitelist FROM sites WHERE id = ?");
    $stmt->execute([$siteId]);
    $existing = $stmt->fetchColumn();

    if ($existing === false) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Site not found']);
        exit;
    }

    $words = [];
    if (!empty($existing)) {
        $words = array_map('trim', preg_split('/[,\r\n]+/', $existing));
        $words = array_filter($words, fn($w) => $w !== '');
    }

    // Check if word already exists in whitelist (case-insensitive)
    $alreadyExists = false;
    foreach ($words as $w) {
        if (strcasecmp($w, $word) === 0) {
            $alreadyExists = true;
            break;
        }
    }

    if (!$alreadyExists) {
        $words[] = $word;
        $newWhitelist = implode(', ', array_unique($words));
        $upd = $pdo->prepare("UPDATE sites SET content_whitelist = ? WHERE id = ?");
        $upd->execute([$newWhitelist, $siteId]);
    }

    // 2. Remove all matching issues across this site
    $delStmt = $pdo->prepare("
        DELETE FROM issues 
        WHERE page_id IN (SELECT id FROM pages WHERE site_id = ?)
        AND (
            code IN ('coga-profane', 'coga-equality', 'coga-simplify', 'coga-cliches', 'coga-overuse', 'coga-intensify')
            OR source_type = 'content'
        )
        AND (
            context LIKE ? 
            OR message LIKE ?
        )
    ");
    $delStmt->execute([$siteId, '%' . $word . '%', '%' . $word . '%']);
    $deletedCount = $delStmt->rowCount();

    echo json_encode([
        'success' => true,
        'word' => $word,
        'site_id' => $siteId,
        'deleted_count' => $deletedCount,
        'message' => "Word '{$word}' added to site whitelist. {$deletedCount} matching issue(s) removed site-wide."
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
