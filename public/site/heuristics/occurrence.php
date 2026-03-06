<?php
/**
 * Heuristic Occurrence Detailed View.
 *
 * View for a specific instance of a heuristic violation, providing 
 * detailed technical context and remediation guidance.
 * 
 * @package FourCore\UI\Site
 * @author  FourCore
 */
require_once __DIR__ . '/../boot.php';

$page_id = $_GET['page_id'] ?? null;
$code = $_GET['code'] ?? null;

if (!$page_id || !$code) die("Page ID and Heuristic Code required");

$page = $repo->getPage($page_id);
if (!$page) die("Page not found");

$issues = $repo->getIssueInstances($page_id, $code);
if (count($issues) === 0) die("No issues found for this code.");

$historyData = $repo->getIssueHistory((int)$page['site_id'], $code);
$chartLabels = []; $dataInstances = [];
foreach ($historyData as $h) {
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataInstances[] = (int)$h['instance_count'];
}

if (!empty($historyData)) {
    $chartDatasets = [['label' => 'Total Instances (Site Wide)', 'data' => $dataInstances, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(220, 53, 69, 0.05)', 'tension' => 0.4, 'fill' => true]];
}

$view = 'heuristics';
$lensLabel = 'Heuristics';
$backUrl = "/site/" . $site['id'] . "/heuristics/" . urlencode($code) . "/";

$breadcrumbs[] = ['label' => 'Heuristics', 'url' => "/site/" . $site['id'] . "/heuristics/"];
$breadcrumbs[] = ['label' => 'Heuristic Detail', 'url' => $backUrl];
$breadcrumbs[] = ['label' => 'Occurrence'];

$isJourney = false;
$journeyId = null;

require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../views/section_header.php';
require __DIR__ . '/../../views/issue_occurrence_view.php';
require_once __DIR__ . '/../../includes/footer.php';
