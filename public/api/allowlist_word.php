<?php
/**
 * @file allowlist_word.php
 * @description API endpoint to add a word/phrase to a site's allowed terms and suppress matching issues site-wide.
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
    // 1. Fetch existing site allowed terms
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

    // Check if word already exists in allowed terms (case-insensitive)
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

    // 2. Remove all matching issues across this site by precisely checking structured metadata or exact word snippets
    $stmt = $pdo->prepare("
        SELECT id, context, message, code FROM issues 
        WHERE page_id IN (SELECT id FROM pages WHERE site_id = ?)
        AND (
            code IN ('coga-profane', 'coga-equality', 'coga-simplify', 'coga-cliches', 'coga-overuse', 'coga-intensify')
            OR type = 'content'
        )
    ");
    $stmt->execute([$siteId]);
    $candidateIssues = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $toDeleteIds = [];
    $targetWordLower = strtolower($word);

    foreach ($candidateIssues as $iss) {
        $matched = false;
        $rawContext = $iss['context'] ?? '';
        $ctxParts = explode('|||', $rawContext);

        // 1. Check structured metadata JSON chunk (e.g. {"actual": "she", ...})
        if (!empty($ctxParts[2])) {
            $meta = json_decode($ctxParts[2], true);
            if (!empty($meta['actual']) && strtolower(trim($meta['actual'])) === $targetWordLower) {
                $matched = true;
            }
        }

        // 2. Check exact snippet if no structured meta
        if (!$matched && !empty($ctxParts[0])) {
            $cleanedSnippet = trim(strip_tags($ctxParts[0]));
            if (strtolower($cleanedSnippet) === $targetWordLower) {
                $matched = true;
            }
        }

        // 3. Fallback: Check word boundary in context / reason message
        if (!$matched) {
            $reason = $ctxParts[1] ?? ($iss['message'] ?? '');
            if (preg_match('/\b' . preg_quote($targetWordLower, '/') . '\b/i', $reason)) {
                $matched = true;
            }
        }

        if ($matched) {
            $toDeleteIds[] = (int)$iss['id'];
        }
    }

    $deletedCount = 0;
    if (!empty($toDeleteIds)) {
        $chunks = array_chunk($toDeleteIds, 500);
        foreach ($chunks as $chunk) {
            $inClause = implode(',', array_fill(0, count($chunk), '?'));
            $delStmt = $pdo->prepare("DELETE FROM issues WHERE id IN ($inClause)");
            $delStmt->execute($chunk);
            $deletedCount += $delStmt->rowCount();
        }
    }

    echo json_encode([
        'success' => true,
        'site_id' => $siteId,
        'word' => $word,
        'deleted_count' => $deletedCount,
        'message' => "Term '{$word}' added to allowed terms and {$deletedCount} matching issue(s) removed."
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
