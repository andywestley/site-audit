<?php
/**
 * Journey Step Issue Occurrence.
 *
 * View for a specific instance of an accessibility issue within a 
 * journey step, including visual context.
 * 
 * @package FourCore\UI\Site
 * @author  FourCore
 */
require_once __DIR__ . '/../boot.php';

$journey_id = $_GET['journey_id'] ?? null;
$step = isset($_GET['step']) ? (int)$_GET['step'] : null;
$code = $_GET['code'] ?? null;

if (!$journey_id || $step === null || !$code) die("Journey ID, Step, and Issue Code required");

// Logic from step.php to find the page record
$pdo = $db->getPdo();
$stmt = $pdo->prepare("SELECT id, site_id FROM pages WHERE url = ? AND site_id = ?");
$stmt->execute(["JOURNEY:$journey_id", $site_id]);
$pageRow = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$pageRow) die("Journey Page record not found");

$page = $repo->getPage($pageRow['id']);
if (!$page) die("Page not found");

$allIssues = $repo->getIssueInstances($page['id'], $code);

// Filter issues for THIS step
$issues = [];
foreach ($allIssues as $iss) {
    if (preg_match('/^\[Step '.preg_quote($step).'[:\]]/', $iss['context'] ?? '')) {
        $issues[] = $iss;
    }
}

if (count($issues) === 0) die("No issues found for this code in this step.");

$view = 'journeys';
$lensLabel = 'Journey Step';
$backUrl = "/site/" . $site['id'] . "/journeys/" . $journey_id . "/step/" . $step . "/";

$breadcrumbs[] = ['label' => 'Journeys', 'url' => "/site/" . $site['id'] . "/journeys/"];
$breadcrumbs[] = ['label' => 'Journey Steps', 'url' => "/site/" . $site['id'] . "/journeys/" . $journey_id . "/"];
$breadcrumbs[] = ['label' => 'Step ' . $step, 'url' => $backUrl];
$breadcrumbs[] = ['label' => 'Issue Detail'];

$isJourney = true;
$journeyId = (int)$journey_id;

require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../views/section_header.php';
require __DIR__ . '/../../views/issue_occurrence_view.php';
require_once __DIR__ . '/../../includes/remediation_modal.php';
require_once __DIR__ . '/../../includes/footer.php';
