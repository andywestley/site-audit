<?php
/**
 * Journey Step Issue Occurrence.
 *
 * View for a specific instance of an accessibility issue within a 
 * journey step, including visual context.
 * 
 * @package Site Audit\UI\Site
 * @author  Site Audit
 */
require_once __DIR__ . '/../boot.php';

$journey_id = $_GET['journey_id'] ?? null;
$step = isset($_GET['step']) ? (int)$_GET['step'] : null;
$code = $_GET['code'] ?? null;

if (!$journey_id || $step === null || !$code) {
    abort404("Journey ID, Step number, and Issue Code are required.", "Step Occurrence Not Specified", "bi-signpost-split");
}

$backUrl = "/site/" . $site['id'] . "/journeys/" . $journey_id . "/step/" . $step . "/";

// Logic from step.php to find the page record
$pageRepo = new \App\PageRepository($db);
$pageId = $pageRepo->getPageIdByUrl((int)$site_id, "JOURNEY:$journey_id");
$pageRow = $pageId ? ['id' => $pageId, 'site_id' => $site_id] : null;

if (!$pageRow) {
    abort404("The database record for this journey page could not be found.", "Journey Page Not Found", "bi-file-earmark-x");
}

$page = $repo->getPage($pageRow['id']);
if (!$page) {
    abort404("The page record for journey step #{$step} could not be found.", "Page Not Found", "bi-file-earmark-x");
}

$allIssues = $repo->getIssueInstances($page['id'], $code);

// Filter issues for THIS step
$issues = [];
foreach ($allIssues as $iss) {
    if (preg_match('/^\[Step (\d+)[:\]]/', $iss['context'] ?? '', $m)) {
        if ((int)$m[1] === $step) {
            $issues[] = $iss;
        }
    } else {
        if ($step === 0) {
            $issues[] = $iss;
        }
    }
}

if (count($issues) === 0) {
    header("Location: $backUrl");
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
    $chartDatasets = [['label' => 'Total Instances (Page-Level)', 'data' => $dataInstances, 'borderColor' => '#20c997', 'backgroundColor' => 'rgba(32, 201, 151, 0.05)', 'tension' => 0.4, 'fill' => true]];
}

$view = 'journeys';
$lensLabel = 'Journey Step';

$breadcrumbs[] = ['label' => 'Journeys', 'url' => "/site/" . $site['id'] . "/journeys/"];
$breadcrumbs[] = ['label' => 'Journey Steps', 'url' => "/site/" . $site['id'] . "/journeys/" . $journey_id . "/"];
$breadcrumbs[] = ['label' => 'Step ' . $step, 'url' => $backUrl];
$breadcrumbs[] = ['label' => 'Issue Detail'];

$isJourney = true;
$journeyId = (int)$journey_id;

$issueName = $repo->getIssueTitle($code, 'journey');
$title = $issueName ?: $code;

$subtitleParts = [];
$subtitleParts[] = "Journey Step " . $step;
$subtitleParts[] = "Rule: " . $code;
$firstWcag = $issues[0]['wcag_criteria'] ?? '';
if (!empty($firstWcag)) {
    $wcagRefs = $repo->mapIssueToCriteria($firstWcag);
    if (!empty($wcagRefs)) {
        $subtitleParts[] = "WCAG " . implode(', ', $wcagRefs);
    }
}
$subtitle = implode('  •  ', $subtitleParts);
$view = 'journeys';

require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../views/section_header.php';

// Prepare variables for the shared header component
$themeColorClass = 'text-teal';
$iconClass = 'bi-diagram-3-fill';
$targetLabel = 'Journey Step';
$targetHtml = '<a href="/site/' . htmlspecialchars($site_id) . '/journeys/' . htmlspecialchars($journeyId) . '/" class="text-decoration-none fw-bold">Journey ID: ' . htmlspecialchars($journeyId) . ' (Step ' . htmlspecialchars($step) . ')</a>';

require __DIR__ . '/../../views/issue_occurrence_header.php';

$hideTitle = true;
require __DIR__ . '/../../views/issue_occurrence_view.php';
require_once __DIR__ . '/../../includes/remediation_modal.php';
require_once __DIR__ . '/../../includes/footer.php';
