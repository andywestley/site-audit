<?php
/**
 * @file occurrence.php
 * @description View for a specific instance of a content insight (NLP) on a page.
 * 
 * @package FourCore\Site\Content
 * @author  FourCore
 */
require_once __DIR__ . '/../boot.php';

$page_id = $_GET['page_id'] ?? null;
$code = $_GET['code'] ?? null;

if (!$page_id || !$code) die("Page ID and Issue Code required");

$page = $repo->getPage($page_id);
if (!$page) die("Page not found");

$issues = $repo->getIssueInstances($page_id, $code);
if (count($issues) === 0) {
    $redirect = "/site/" . $site['id'] . "/content/" . urlencode($code) . "/";
    header("Location: $redirect");
    exit;
}

$historyData = $repo->getIssueHistory((int)$page['site_id'], $code);
$chartLabels = []; $dataInstances = [];
foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataInstances[] = (int)$h['instance_count'];
}

if (!empty($historyData)) {
    $chartDatasets = [['label' => 'Total Instances (Site Wide)', 'data' => $dataInstances, 'borderColor' => '#0d6efd', 'backgroundColor' => 'rgba(13, 110, 253, 0.05)', 'tension' => 0.4, 'fill' => true]];
}

$view = 'content';
$lensLabel = 'Content Insights';
$backUrl = "/site/" . $site['id'] . "/content/" . urlencode($code) . "/";

$breadcrumbs[] = ['label' => 'Content Insights', 'url' => "/site/" . $site['id'] . "/content/"];
$breadcrumbs[] = ['label' => 'Issue Detail', 'url' => $backUrl];
$breadcrumbs[] = ['label' => 'Occurrence'];

$isJourney = false;
$journeyId = null;

require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../views/section_header.php';
require __DIR__ . '/../../views/issue_occurrence_view.php';
require_once __DIR__ . '/../../includes/remediation_modal.php';
require_once __DIR__ . '/../../includes/footer.php';
