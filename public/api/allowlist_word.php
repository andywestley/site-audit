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

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();
$pdo = $db->getPdo();

// Support raw JSON body if POST is empty
$rawInput = file_get_contents('php://input');
if (!empty($rawInput) && empty($_POST['words']) && empty($_POST['word'])) {
    $jsonBody = json_decode($rawInput, true);
    if (is_array($jsonBody)) {
        if (!isset($_POST['site_id']) && isset($jsonBody['site_id'])) $_POST['site_id'] = $jsonBody['site_id'];
        if (!isset($_POST['action']) && isset($jsonBody['action'])) $_POST['action'] = $jsonBody['action'];
        if (!isset($_POST['words']) && isset($jsonBody['words'])) $_POST['words'] = $jsonBody['words'];
        if (!isset($_POST['word']) && isset($jsonBody['word'])) $_POST['word'] = $jsonBody['word'];
        if (!isset($_POST['scope']) && isset($jsonBody['scope'])) $_POST['scope'] = $jsonBody['scope'];
    }
}

$siteId = (int)($_POST['site_id'] ?? 0);
$action = strtolower(trim($_POST['action'] ?? 'allow'));
if (in_array($action, ['disallow', 'fix', 'unapprove'])) {
    $action = 'remove';
}

// Support single word or bulk words (JSON string, array, or comma-separated list)
$itemsToProcess = [];
if (!empty($_POST['words'])) {
    $rawWords = $_POST['words'];
    if (is_string($rawWords)) {
        $decodedWords = json_decode($rawWords, true);
        if ($decodedWords === null && (str_contains($rawWords, '\"') || str_contains($rawWords, "\\'"))) {
            $decodedWords = json_decode(stripslashes($rawWords), true);
        }
        if (is_array($decodedWords)) {
            $rawWords = $decodedWords;
        } else {
            $rawWords = array_filter(array_map('trim', explode(',', $rawWords)));
        }
    }
    if (is_array($rawWords)) {
        foreach ($rawWords as $item) {
            if (is_string($item) && trim($item) !== '') {
                $itemsToProcess[] = ['word' => trim($item), 'scope' => trim($_POST['scope'] ?? 'all') ?: 'all'];
            } elseif (is_array($item) && !empty($item['word'])) {
                $itemsToProcess[] = [
                    'word' => trim($item['word']),
                    'scope' => !empty($item['scope']) ? trim($item['scope']) : 'all'
                ];
            }
        }
    }
}

if (empty($itemsToProcess)) {
    $singleWord = trim($_POST['word'] ?? '');
    $singleScope = trim($_POST['scope'] ?? 'all') ?: 'all';
    if ($singleWord !== '') {
        $itemsToProcess[] = ['word' => $singleWord, 'scope' => $singleScope];
    }
}

if (!$siteId || empty($itemsToProcess)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'site_id and at least one word parameter are required']);
    exit;
}

try {
    // 1. Fetch existing site allowed terms
    $stmt = $pdo->prepare("SELECT content_whitelist FROM sites WHERE id = ?");
    $stmt->execute([$siteId]);
    $existingRaw = $stmt->fetchColumn();

    if ($existingRaw === false) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Site not found']);
        exit;
    }

    $contentService = new \App\ContentInsightService();
    $matrix = $contentService->parseWhitelist($existingRaw ?: '');

    if ($action === 'remove') {
        // Remove word(s) from allowlist
        $targetWordsLower = array_map(fn($it) => strtolower($it['word']), $itemsToProcess);
        $originalCount = count($matrix);
        $matrix = array_values(array_filter($matrix, function($entry) use ($targetWordsLower) {
            return !in_array(strtolower($entry['word']), $targetWordsLower);
        }));
        $removedCount = $originalCount - count($matrix);

        $newWhitelistJson = json_encode($matrix, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $upd = $pdo->prepare("UPDATE sites SET content_whitelist = ? WHERE id = ?");
        $upd->execute([$newWhitelistJson, $siteId]);

        echo json_encode([
            'success' => true,
            'action' => 'remove',
            'site_id' => $siteId,
            'processed_count' => count($itemsToProcess),
            'matrix_removed_count' => $removedCount,
            'message' => count($itemsToProcess) === 1 
                ? "Term '{$itemsToProcess[0]['word']}' removed from allowlist and left to be fixed."
                : count($itemsToProcess) . " terms removed from allowlist and left to be fixed."
        ]);
        exit;
    }

    // Add or update the term's scopes
    foreach ($itemsToProcess as $item) {
        $word = $item['word'];
        $scope = $item['scope'] ?: 'all';

        $found = false;
        foreach ($matrix as &$entry) {
            if (strcasecmp($entry['word'], $word) === 0) {
                $found = true;
                if ($scope === 'all') {
                    $entry['scopes'] = ['all'];
                } elseif (!in_array('all', $entry['scopes']) && !in_array($scope, $entry['scopes'])) {
                    $entry['scopes'][] = $scope;
                }
                break;
            }
        }
        unset($entry);

        if (!$found) {
            $matrix[] = [
                'word' => $word,
                'scopes' => [$scope]
            ];
        }
    }

    $newWhitelistJson = json_encode($matrix, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    $upd = $pdo->prepare("UPDATE sites SET content_whitelist = ? WHERE id = ?");
    $upd->execute([$newWhitelistJson, $siteId]);

    // 2. Map scope to specific issue codes for targeted deletion
    $allTargetCodes = [];
    foreach ($itemsToProcess as $item) {
        $scope = $item['scope'] ?: 'all';
        if ($scope === 'all') {
            $codes = ['coga-profane', 'coga-equality', 'coga-simplify', 'coga-cliches', 'coga-overuse', 'coga-intensify'];
        } elseif ($scope === 'overuse') {
            $codes = ['coga-overuse'];
        } elseif ($scope === 'equality') {
            $codes = ['coga-equality'];
        } elseif ($scope === 'profane') {
            $codes = ['coga-profane'];
        } elseif ($scope === 'simplify') {
            $codes = ['coga-simplify'];
        } elseif ($scope === 'cliches') {
            $codes = ['coga-cliches'];
        } elseif ($scope === 'intensify') {
            $codes = ['coga-intensify'];
        } else {
            $codes = ['coga-profane', 'coga-equality', 'coga-simplify', 'coga-cliches', 'coga-overuse', 'coga-intensify'];
        }
        $allTargetCodes = array_merge($allTargetCodes, $codes);
    }
    $allTargetCodes = array_values(array_unique($allTargetCodes));

    $inCodes = implode(',', array_fill(0, count($allTargetCodes), '?'));
    $querySql = "
        SELECT id, context, message, code FROM issues 
        WHERE page_id IN (SELECT id FROM pages WHERE site_id = ?)
        AND code IN ($inCodes)
    ";
    $stmt = $pdo->prepare($querySql);
    $stmt->execute(array_merge([$siteId], $allTargetCodes));
    $candidateIssues = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $toDeleteIds = [];
    $targetWordsLower = array_map(fn($it) => strtolower($it['word']), $itemsToProcess);

    foreach ($candidateIssues as $iss) {
        $extracted = $contentService->extractFlaggedTerm($iss['context'] ?? '', $iss['message'] ?? '');
        $wExtracted = strtolower($extracted['word']);

        $matched = false;
        if ($wExtracted && in_array($wExtracted, $targetWordsLower)) {
            $matched = true;
        }

        if (!$matched) {
            foreach ($targetWordsLower as $twl) {
                if (preg_match('/\b' . preg_quote($twl, '/') . '\b/i', $iss['context'] ?? '')) {
                    $matched = true;
                    break;
                }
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

    $firstWord = $itemsToProcess[0]['word'];
    $firstScope = $itemsToProcess[0]['scope'];
    $firstScopeLabel = $firstScope === 'all' ? 'site-wide' : "for {$firstScope}";

    echo json_encode([
        'success' => true,
        'action' => 'approve',
        'site_id' => $siteId,
        'word' => $firstWord,
        'scope' => $firstScope,
        'processed_count' => count($itemsToProcess),
        'deleted_count' => $deletedCount,
        'message' => count($itemsToProcess) === 1
            ? "Term '{$firstWord}' allowed ({$firstScopeLabel}) and {$deletedCount} matching issue(s) removed."
            : count($itemsToProcess) . " terms allowed site-wide and {$deletedCount} matching issue(s) removed."
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
