<?php
/**
 * @file occurrence.php
 * @description View for a specific instance of an accessibility issue on a page, including visual overlays and remediation code.
 * 
 * @package FourCore\Site\Issues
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
    header("Location: $backUrl");
    exit;
}

$historyData = $repo->getIssueHistory((int)$page['site_id'], $code);
$chartLabels = []; $dataInstances = [];
foreach ($historyData as $h) {
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataInstances[] = (int)$h['instance_count'];
}

if (!empty($historyData)) {
    $chartDatasets = [['label' => 'Total Instances (Site Wide)', 'data' => $dataInstances, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(220, 53, 69, 0.05)', 'tension' => 0.4, 'fill' => true]];
}

$view = $_GET['lens'] ?? 'issues';
$lensLabel = 'Issues';
if ($view === 'static') $lensLabel = 'Static accessibility';
elseif ($view === 'metadata') $lensLabel = 'Metadata and social insights';
elseif ($view === 'insights') $lensLabel = 'Lighthouse insights';
elseif ($view === 'heuristics') $lensLabel = 'Heuristic accessibility';
elseif ($view === 'content') $lensLabel = 'Content insights';

$backUrl = "/site/" . $site['id'] . "/" . $view . "/" . urlencode($code) . "/";

$breadcrumbs[] = ['label' => $lensLabel, 'url' => "/site/" . $site['id'] . "/" . $view . "/"];
$breadcrumbs[] = ['label' => 'Issue Detail', 'url' => $backUrl];
$breadcrumbs[] = ['label' => 'Occurrence'];

$isJourney = false;
$journeyId = null;

require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../views/section_header.php';
require __DIR__ . '/../../views/issue_occurrence_view.php';
require_once __DIR__ . '/../../includes/remediation_modal.php';
require_once __DIR__ . '/../../includes/footer.php';
