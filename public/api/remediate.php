<?php
/**
 * @file remediate.php
 * @description API endpoint for marking issues as remediated.
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;
use App\ViolationRepository;

$auth = getAuth();
$auth->requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
    exit;
}

$db = getDatabase();
$repo = new ViolationRepository($db);

$action = $_POST['action'] ?? 'add';
$siteId = (int)($_POST['site_id'] ?? 0);
$pageId = (int)($_POST['page_id'] ?? 0);
$hash = $_POST['hash'] ?? '';
$scope = $_POST['scope'] ?? 'site'; // site, page, instance
$pageUrl = $_POST['page_url'] ?? null;
$issueCode = $_POST['issue_code'] ?? null;
$status = $_POST['status'] ?? 'remediated';
$justification = $_POST['justification'] ?? '';
$vendorName = trim($_POST['vendor_name'] ?? '');
if ($status === 'third_party' && $vendorName !== '' && !str_starts_with($justification, "[$vendorName]")) {
    $justification = "[$vendorName] " . $justification;
}
$userId = $_SESSION['user_id'] ?? null;
$cssSelector = $_POST['css_selector'] ?? null;

if (!$siteId || !$hash) {
    error_log("Remediate API Error: Missing siteId ($siteId) or hash ($hash)");
    echo json_encode(['success' => false, 'error' => 'Missing required fields']);
    exit;
}

if ($action === 'add' && $cssSelector !== null && $cssSelector !== '') {
    $trimmed = trim($cssSelector);
    if ($trimmed === '') {
        echo json_encode(['success' => false, 'error' => 'CSS selector path is empty']);
        exit;
    }
    
    // Verify that the selector matches at least one issue for this site
    $checkStmt = $db->getPdo()->prepare("
        SELECT DISTINCT i.selector 
        FROM issues i
        JOIN pages p ON i.page_id = p.id
        WHERE p.site_id = ? AND i.selector IS NOT NULL AND i.selector != ''
    ");
    $checkStmt->execute([$siteId]);
    $matched = false;
    while ($storedSelector = $checkStmt->fetchColumn()) {
        if (ViolationRepository::matchSelector($storedSelector, $trimmed)) {
            $matched = true;
            break;
        }
    }
    if (!$matched) {
        echo json_encode(['success' => false, 'error' => 'CSS selector path not found on any issues for this site']);
        exit;
    }
}

// Rule processed

try {
    if ($action === 'preview') {
        $counts = $repo->countAffectedIssues([
            'site_id' => $siteId,
            'page_id' => $pageId,
            'scope' => $scope,
            'match_hash' => $hash,
            'page_url' => $pageUrl,
            'issue_code' => $issueCode,
            'new_status' => $status,
            'justification' => $justification,
            'user_id' => $userId,
            'css_selector' => $cssSelector
        ]);
        $impact = 0;
        if ($pageId && $issueCode) {
            $impact = $repo->calculatePageIssueImpact((int)$pageId, (string)$issueCode);
        }
        $counts['score_impact'] = $impact;
        echo json_encode(array_merge(['success' => true], $counts));
    } elseif ($action === 'add') {
        $success = $repo->addRemediationRule([
            'site_id' => $siteId,
            'page_id' => $pageId,
            'scope' => $scope,
            'match_hash' => $hash,
            'page_url' => $pageUrl,
            'issue_code' => $issueCode,
            'new_status' => $status,
            'justification' => $justification,
            'user_id' => $userId,
            'css_selector' => $cssSelector
        ]);
        $updatedVendors = [];
        if ($success && $status === 'third_party' && $vendorName !== '') {
            try {
                $reportRepo = new \App\ReportRepository($db);
                $updatedVendors = $reportRepo->addThirdPartySystem($siteId, $vendorName);
            } catch (\Throwable $vendorErr) {
                error_log("Failed to store custom vendor: " . $vendorErr->getMessage());
            }
        }
        echo json_encode(['success' => $success, 'vendors' => $updatedVendors]);
    } else {
        $success = $repo->removeRemediationRule($siteId, $hash, $scope, $pageUrl);
        echo json_encode(['success' => $success]);
    }
} catch (\Throwable $e) {
    error_log("Remediate API Exception: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
