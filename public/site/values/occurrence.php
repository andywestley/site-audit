<?php
/**
 * @file occurrence.php
 * @description View for a specific instance of a Brand Value insight on a page.
 * 
 * @package FourCore\Site\Values
 */
require_once __DIR__ . '/../boot.php';

$page_id = $_GET['page_id'] ?? null;
$valueTarget = $_GET['v'] ?? null;
$code = $_GET['code'] ?? ('brand-value-' . urlencode(strtolower((string)$valueTarget)));

if (!$page_id || (!$valueTarget && !$code)) die("Page ID and Issue Code required");

$page = $repo->getPage($page_id);
if (!$page) die("Page not found");

// If $code is provided exactly, use it. Otherwise, fallback to the generic `source_type = 'values'` fallback
if ($_GET['code']) {
    $issues = $repo->getIssueInstances($page_id, $code);
} else {
    // We fetch all values on this page which have 'brand-value'
    $formattedValue = preg_replace('/\s+/', '-', strtolower((string)$valueTarget));
    $stmt = $db->getPdo()->prepare("SELECT * FROM issues WHERE page_id = ? AND source_type = 'values' AND code LIKE ?");
    $stmt->execute([$page_id, 'brand-value-' . $formattedValue . '%']);
    $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($issues)) {
        // Fallback to all values issues for this page to at least show something
        $stmt = $db->getPdo()->prepare("SELECT * FROM issues WHERE page_id = ? AND source_type = 'values'");
        $stmt->execute([$page_id]);
        $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (count($issues) === 0) {
    $redirect = "/site/" . $site['id'] . "/values/";
    if ($valueTarget) {
        $redirect .= urlencode($valueTarget) . "/";
    }
    header("Location: $redirect");
    exit;
}

$historyData = $repo->getIssueHistory((int)$page['site_id'], $issues[0]['code']);
$chartLabels = []; $dataInstances = [];
foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataInstances[] = (int)$h['instance_count'];
}

if (!empty($historyData)) {
    $chartDatasets = [['label' => 'Total Instances (Site Wide)', 'data' => $dataInstances, 'borderColor' => '#e83e8c', 'backgroundColor' => 'rgba(232, 62, 140, 0.05)', 'tension' => 0.4, 'fill' => true]];
}

$view = 'values';
$lensLabel = 'Brand Values';
$backUrl = "/site/" . $site['id'] . "/values/";
if ($valueTarget) {
    $backUrl .= urlencode($valueTarget) . "/";
}

$breadcrumbs[] = ['label' => 'Brand Values', 'url' => "/site/" . $site['id'] . "/values/"];
if ($valueTarget) {
    $breadcrumbs[] = ['label' => "Value: " . htmlspecialchars($valueTarget), 'url' => $backUrl];
}
$breadcrumbs[] = ['label' => 'Occurrence Detail'];

$isJourney = false;
$journeyId = null;

require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../views/section_header.php';

// Custom header for what we are looking at
echo '<div class="alert alert-info border-0 shadow-sm mt-3"><i class="bi bi-info-circle me-2"></i> Viewing all language hints and sentiment resonance occurrences for the Brand Value target.</div>';

require __DIR__ . '/../../views/issue_occurrence_view.php';
require_once __DIR__ . '/../../includes/remediation_modal.php';
require_once __DIR__ . '/../../includes/footer.php';
