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

if (!$journey_id || $step === null || !$code) die("Journey ID, Step, and Issue Code required");

$backUrl = "/site/" . $site['id'] . "/journeys/" . $journey_id . "/step/" . $step . "/";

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

$historyData = $repo->getIssueHistory((int)$page['site_id'], $code);
$chartLabels = []; $dataInstances = [];
foreach ($historyData as $h) {
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataInstances[] = (int)$h['instance_count'];
}

if (!empty($historyData)) {
    $chartDatasets = [['label' => 'Total Instances (Site Wide)', 'data' => $dataInstances, 'borderColor' => '#20c997', 'backgroundColor' => 'rgba(32, 201, 151, 0.05)', 'tension' => 0.4, 'fill' => true]];
}

$view = 'journeys';
$lensLabel = 'Journey Step';

$breadcrumbs[] = ['label' => 'Journeys', 'url' => "/site/" . $site['id'] . "/journeys/"];
$breadcrumbs[] = ['label' => 'Journey Steps', 'url' => "/site/" . $site['id'] . "/journeys/" . $journey_id . "/"];
$breadcrumbs[] = ['label' => 'Step ' . $step, 'url' => $backUrl];
$breadcrumbs[] = ['label' => 'Issue Detail'];

$isJourney = true;
$journeyId = (int)$journey_id;

require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../views/section_header.php';
?>
<div class="card shadow-sm border-0 mb-4 overflow-hidden">
    <div class="card-header bg-white py-3">
        <div class="d-flex align-items-center justify-content-between">
            <h5 class="mb-0 fw-bold">Issue occurrence context</h5>
            <span class="badge bg-light text-dark border fw-normal"><?= htmlspecialchars($code) ?></span>
        </div>
    </div>
    <div class="card-body bg-light bg-opacity-50">
        <div class="row align-items-center">
            <div class="col-md-1 text-center d-none d-md-block">
                <i class="bi bi-geo-alt fs-2 text-teal"></i>
            </div>
            <div class="col-md-11">
                <div class="text-muted small text-uppercase fw-bold mb-1">Journey Source</div>
                <div class="h6 mb-3 text-break">
                    <a href="/site/<?= $site_id ?>/journeys/<?= $journeyId ?>/" class="text-decoration-none fw-bold">
                        Journey ID: <?= htmlspecialchars($journeyId) ?> (Step <?= htmlspecialchars($step) ?>)
                    </a>
                </div>
                
                <div class="text-muted small text-uppercase fw-bold mb-1">Journey Match</div>
                <div class="h6 mb-0">
                    <i class="bi bi-diagram-3-fill text-teal me-2"></i>
                    Identified in Journey Step: <span class="text-teal fw-bold">Step <?= htmlspecialchars($step) ?> (<?= htmlspecialchars($code) ?>)</span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$hideTitle = true;
require __DIR__ . '/../../views/issue_occurrence_view.php';
require_once __DIR__ . '/../../includes/remediation_modal.php';
require_once __DIR__ . '/../../includes/footer.php';
