<?php
/**
 * @file occurrence.php
 * @description View for a specific instance of a Cognitive Accessibility insight on a page.
 * 
 * @package Site Audit\Site\COGA
 * @author  Site Audit
 */
require_once __DIR__ . '/../boot.php';

$page_id = $_GET['page_id'] ?? null;
$code = $_GET['code'] ?? null;

if (!$page_id || !$code) die("Page ID and Issue Code required");

$page = $repo->getPage($page_id);
if (!$page) die("Page not found");

$issues = $repo->getIssueInstances($page_id, $code);
if (count($issues) === 0) {
    $redirect = "/site/" . $site['id'] . "/coga/" . urlencode($code) . "/";
    header("Location: $redirect");
    exit;
}

$historyData = $repo->getPageIssueHistory((int)$page['id'], $code);
$chartLabels = []; $dataInstances = [];
foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataInstances[] = (int)$h['instance_count'];
}

$currentInstanceCount = count($issues);
if (!empty($historyData)) {
    $lastH = end($historyData);
    $lastCount = (int)$lastH['instance_count'];
    if ($currentInstanceCount !== $lastCount) {
        $chartLabels[] = 'Live';
        $dataInstances[] = (int)$currentInstanceCount;
    }
} elseif ($currentInstanceCount > 0) {
    $chartLabels[] = 'Live';
    $dataInstances[] = (int)$currentInstanceCount;
}

if (!empty($chartLabels)) {
    $chartDatasets = [['label' => 'Total Instances (Page-Level)', 'data' => $dataInstances, 'borderColor' => '#0d6efd', 'backgroundColor' => 'rgba(13, 110, 253, 0.05)', 'tension' => 0.4, 'fill' => true]];
}

$view = 'coga';
$lensLabel = 'Cognitive & COGA';
$backUrl = "/site/" . $site['id'] . "/coga/" . urlencode($code) . "/";

$breadcrumbs[] = ['label' => 'Cognitive & COGA', 'url' => "/site/" . $site['id'] . "/coga/"];
$breadcrumbs[] = ['label' => 'Issue Detail', 'url' => $backUrl];
$breadcrumbs[] = ['label' => 'Occurrence'];

$isJourney = false;
$journeyId = null;

$issueName = $repo->getIssueMessage($code);
$title = $issueName ?: $code;

$subtitleParts = [];
$subtitleParts[] = "Engine: " . $lensLabel;
$subtitleParts[] = "Rule: " . $code;
$firstWcag = $issues[0]['wcag_criteria'] ?? '';
if (!empty($firstWcag)) {
    $wcagRefs = $repo->mapIssueToCriteria($firstWcag);
    if (!empty($wcagRefs)) {
        $subtitleParts[] = "WCAG " . implode(', ', $wcagRefs);
    }
}
$subtitle = implode('  •  ', $subtitleParts);

require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../views/section_header.php';

// Prepare variables for the shared header component
$themeColorClass = 'text-info';
$iconClass = 'bi-link-45deg';
$targetLabel = 'Target Page';
$targetHtml = '<a href="' . htmlspecialchars($page['url']) . '" target="_blank" class="text-decoration-none fw-semibold">' . htmlspecialchars($page['url']) . ' <i class="bi bi-box-arrow-up-right small ms-1" style="font-size: 0.75rem;"></i></a>';

require __DIR__ . '/../../views/issue_occurrence_header.php';

$hideTitle = true;
require __DIR__ . '/../../views/issue_occurrence_view.php';
require_once __DIR__ . '/../../includes/remediation_modal.php';
require_once __DIR__ . '/../../includes/footer.php';
