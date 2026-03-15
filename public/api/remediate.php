<?php
/**
 * @file remediate.php
 * @description API endpoint for marking issues as remediated.
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\ViolationRepository;

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
    exit;
}

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$repo = new ViolationRepository($db->getPdo());

$action = $_POST['action'] ?? 'add';
$siteId = (int)($_POST['site_id'] ?? 0);
$pageId = (int)($_POST['page_id'] ?? 0);
$hash = $_POST['hash'] ?? '';
$scope = $_POST['scope'] ?? 'site'; // site, page, instance
$pageUrl = $_POST['page_url'] ?? null;
$issueCode = $_POST['issue_code'] ?? null;
$status = $_POST['status'] ?? 'remediated';
$justification = $_POST['justification'] ?? '';
$userId = $_SESSION['user_id'] ?? null;

if (!$siteId || !$hash) {
    error_log("Remediate API Error: Missing siteId ($siteId) or hash ($hash)");
    echo json_encode(['success' => false, 'error' => 'Missing required fields']);
    exit;
}

error_log("Remediate API Call RAW POST: " . var_export($_POST, true));
error_log("Remediate API Call: siteId=$siteId, action=$action, hash=$hash, scope=$scope, url=$pageUrl");

try {
    if ($action === 'add') {
        $success = $repo->addRemediationRule([
            'site_id' => $siteId,
            'page_id' => $pageId,
            'scope' => $scope,
            'match_hash' => $hash,
            'page_url' => $pageUrl,
            'issue_code' => $issueCode,
            'new_status' => $status,
            'justification' => $justification,
            'user_id' => $userId
        ]);
        error_log("Remediate API: addRemediationRule result: " . ($success ? 'true' : 'false'));
    } else {
        $success = $repo->removeRemediationRule($siteId, $hash, $scope, $pageUrl);
        error_log("Remediate API: removeRemediationRule result: " . ($success ? 'true' : 'false'));
    }

    echo json_encode(['success' => $success]);
} catch (\Exception $e) {
    error_log("Remediate API Exception: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
