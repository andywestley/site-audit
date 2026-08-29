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
$scope = trim($_POST['scope'] ?? 'all');
if (!$scope) $scope = 'all';

if (!$siteId || $word === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'site_id and word parameters are required']);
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

    // Parse existing whitelist (JSON or legacy CSV string)
    $matrix = [];
    if (!empty($existingRaw)) {
        $decoded = json_decode($existingRaw, true);
        if (is_array($decoded)) {
            foreach ($decoded as $item) {
                if (is_string($item) && trim($item) !== '') {
                    $matrix[] = ['word' => trim($item), 'scopes' => ['all']];
                } elseif (is_array($item) && !empty($item['word'])) {
                    $matrix[] = [
                        'word' => trim($item['word']),
                        'scopes' => !empty($item['scopes']) && is_array($item['scopes']) ? array_values(array_unique($item['scopes'])) : ['all']
                    ];
                }
            }
        } else {
            // Legacy comma-separated text
            $words = array_filter(array_map('trim', preg_split('/[,\r\n]+/', $existingRaw)));
            foreach ($words as $w) {
                $matrix[] = ['word' => $w, 'scopes' => ['all']];
            }
        }
    }

    // Add or update the term's scopes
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

    $newWhitelistJson = json_encode($matrix, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    $upd = $pdo->prepare("UPDATE sites SET content_whitelist = ? WHERE id = ?");
    $upd->execute([$newWhitelistJson, $siteId]);

    // 2. Map scope to specific issue codes for targeted deletion
    $targetCodes = [];
    if ($scope === 'all') {
        $targetCodes = ['coga-profane', 'coga-equality', 'coga-simplify', 'coga-cliches', 'coga-overuse', 'coga-intensify'];
    } elseif ($scope === 'overuse') {
        $targetCodes = ['coga-overuse'];
    } elseif ($scope === 'equality') {
        $targetCodes = ['coga-equality'];
    } elseif ($scope === 'profane') {
        $targetCodes = ['coga-profane'];
    } elseif ($scope === 'simplify') {
        $targetCodes = ['coga-simplify'];
    } elseif ($scope === 'cliches') {
        $targetCodes = ['coga-cliches'];
    } elseif ($scope === 'intensify') {
        $targetCodes = ['coga-intensify'];
    } else {
        $targetCodes = ['coga-profane', 'coga-equality', 'coga-simplify', 'coga-cliches', 'coga-overuse', 'coga-intensify'];
    }

    $inCodes = implode(',', array_fill(0, count($targetCodes), '?'));
    $querySql = "
        SELECT id, context, message, code FROM issues 
        WHERE page_id IN (SELECT id FROM pages WHERE site_id = ?)
        AND code IN ($inCodes)
    ";
    $stmt = $pdo->prepare($querySql);
    $stmt->execute(array_merge([$siteId], $targetCodes));
    $candidateIssues = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $toDeleteIds = [];
    $targetWordLower = strtolower($word);

    foreach ($candidateIssues as $iss) {
        $matched = false;
        $rawContext = $iss['context'] ?? '';
        $ctxParts = explode('|||', $rawContext);

        // 1. Check structured metadata JSON chunk (e.g. {"actual": "poster", ...})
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

    $scopeLabel = $scope === 'all' ? 'site-wide' : "for {$scope}";
    echo json_encode([
        'success' => true,
        'site_id' => $siteId,
        'word' => $word,
        'scope' => $scope,
        'deleted_count' => $deletedCount,
        'message' => "Term '{$word}' allowed ({$scopeLabel}) and {$deletedCount} matching issue(s) removed."
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
