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
$fallbackCode = 'brand-value-' . preg_replace('/\s+/', '-', strtolower(trim((string)$valueTarget)));
$code = $_GET['code'] ?? $fallbackCode;

if (!$page_id || (!$valueTarget && !$code)) die("Page ID and Issue Code required");

$page = $repo->getPage($page_id);
if (!$page) die("Page not found");

// 1. Resolve Issues (Modern Hyphenated -> Legacy Generic -> Any Values)
$issues = [];
if (isset($_GET['code'])) {
    $issues = $repo->getIssueInstances($page_id, $_GET['code']);
} else {
    // Stage A: Try exact hyphenated match (modern format)
    $formattedValue = preg_replace('/\s+/', '-', strtolower(trim((string)$valueTarget)));
    $stmt = $db->getPdo()->prepare("SELECT * FROM issues WHERE page_id = ? AND source_type = 'values' AND (code LIKE ? OR code = ?)");
    $stmt->execute([$page_id, 'brand-value-' . $formattedValue . '%', $fallbackCode]);
    $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Stage B: Fallback to matching generic 'brand-value-value' if migration missed it
    if (empty($issues)) {
        $stmt = $db->getPdo()->prepare("SELECT * FROM issues WHERE page_id = ? AND source_type = 'values' AND (code = 'brand-value-value' OR message LIKE ?)");
        $stmt->execute([$page_id, '%(' . trim((string)$valueTarget) . ')%']);
        $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Stage C: Last Resort - Any brand-value issue on this page
    if (empty($issues)) {
        $stmt = $db->getPdo()->prepare("SELECT * FROM issues WHERE page_id = ? AND source_type = 'values' LIMIT 50");
        $stmt->execute([$page_id]);
        $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Get page metrics to check if this is "contextual only"
$stmt = $db->getPdo()->prepare("SELECT values_metrics FROM pages WHERE id = ?");
$stmt->execute([$page_id]);
$pageData = $stmt->fetch(PDO::FETCH_ASSOC);
$metrics = json_decode($pageData['values_metrics'] ?? '{}', true);
$valMetrics = $metrics[$valueTarget] ?? null;

$isContextualOnly = false;
if (empty($issues) && is_array($valMetrics) && ($valMetrics['score'] ?? 0) > 0) {
    $isContextualOnly = true;
}

// We no longer redirect to avoid "black hole" navigation.
if (empty($issues)) {
    $issues = [];
} else {
    $code = (string)$issues[0]['code'];
}

$historyData = [];
$chartDatasets = [];
$chartLabels = [];
$dataInstances = [];

if (!empty($issues)) {
    $historyData = $repo->getIssueHistory((int)$page['site_id'], $issues[0]['code']);
    foreach ($historyData as $h) {
        if (!$h['recorded_at']) continue;
        $chartLabels[] = date('M d', strtotime($h['recorded_at']));
        $dataInstances[] = (int)$h['instance_count'];
    }

    if (!empty($historyData)) {
        $chartDatasets = [['label' => 'Total Instances (Site Wide)', 'data' => $dataInstances, 'borderColor' => '#e83e8c', 'backgroundColor' => 'rgba(232, 62, 140, 0.05)', 'tension' => 0.4, 'fill' => true]];
    }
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
// Custom header for what we are looking at
?>
<?php if ($isContextualOnly): ?>
    <div class="alert alert-info border-0 shadow-sm mt-3 d-flex align-items-center">
        <i class="bi bi-magic fs-4 me-3"></i>
        <div>
            <strong>Contextual Resonance Highlights</strong><br>
            This page aligns with your brand value via related terms and synonyms. While specific keywords weren't highlighted, the overall language contributes to the resonance score.
        </div>
    </div>
<?php else: ?>
    <div class="alert alert-info border-0 shadow-sm mt-3"><i class="bi bi-info-circle me-2"></i> Viewing all language hints and sentiment resonance occurrences for the Brand Value target.</div>
<?php endif; ?>
<?php

require __DIR__ . '/../../views/issue_occurrence_view.php';
require_once __DIR__ . '/../../includes/remediation_modal.php';
require_once __DIR__ . '/../../includes/footer.php';
