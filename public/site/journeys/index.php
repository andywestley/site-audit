<?php
/**
 * User Journeys Dashboard.
 *
 * Controller for the User Journeys section. Lists all defined 
 * journeys and their compliance status.
 * 
 * @package Site Audit\UI\Site
 * @author  Site Audit
 */
require_once __DIR__ . '/../boot.php';

// POST Actions for Journeys
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['delete_journey_id'])) {
        $journeyRepo->delete((int)$_POST['delete_journey_id'], (int)$site_id);
        header("Location: index.php?msg=deleted"); exit;
    }
    if (isset($_POST['queue_journey_id'])) {
        $repo->queueJourneyScan($site_id, (int)$_POST['queue_journey_id']);
        header("Location: index.php?msg=queued"); exit;
    }
    if (isset($_POST['bulk_journey_action'])) {
        $jIds = $_POST['journey_ids'] ?? [];
        if (!empty($jIds)) {
            if ($_POST['bulk_journey_action'] === 'queue_journeys') {
                foreach ($jIds as $jid) $repo->queueJourneyScan($site_id, (int)$jid);
                header("Location: index.php?msg=bulk_queued"); exit;
            } elseif ($_POST['bulk_journey_action'] === 'delete_journeys') {
                $journeyRepo->deleteMultiple($jIds, (int)$site_id);
                header("Location: index.php?msg=bulk_deleted"); exit;
            }
        }
    }
}

$view = 'journeys';
$journeys = $journeyRepo->getAllForSite($site_id);
$siteScanHistory = $repo->getSiteScanDurationHistory((int)$site_id, 'journeys');

// Dashboard data (Journey)
$currentStats = $journeyStats;
$score = $journeyStats['score'];
$scoreLabel = "Interactive Journey Analysis";
$scoreTooltip = "journeyScoreModal";
$scoreTooltip = "journeyScoreModal";

// Fix: Use live data instead of static snapshot
$journeyViolations = $repo->getJourneyViolations($site_id);
$dashUnique = count($journeyViolations);
$dashInstances = array_sum(array_column($journeyViolations, 'total_count'));

$countValue = $snapshot['total_pages'] ?? 0;
$countValue = $snapshot['total_pages'] ?? 0;
$countLabel = "Journeys";
$historyData = $repo->getJourneyHistory($site_id);

// Chart Data (Journey)
$chartLabels = []; $dataTotal = []; $dataSiteWide = []; $dataA = []; $dataAA = []; $dataAAA = [];
$dataBP = []; $data508 = []; $dataReview = []; $dataScore = []; $dataUnique = []; $dataPages = [];
foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataTotal[] = (int)$h['total_issues']; $dataPages[] = $h['total_journeys'] ?? 0; $dataSiteWide[] = 0;
    $histStats = $repo->calculateScore($h);
    $dataScore[] = $histStats['score']; $c = $histStats['counts'];
    $dataA[] = $c['A']; $dataAA[] = $c['AA']; $dataAAA[] = $c['AAA'];
    $dataBP[] = $c['BP']; $data508[] = $c['508']; $dataReview[] = $c['Review'];
    $bd = json_decode($h['issue_breakdown'] ?? '{}', true);
    $dataUnique[] = is_array($bd) ? count($bd) : 0;
}
if (!empty($historyData)) {
    $chartDatasets = [
        ['label' => 'Compliance Score', 'data' => $dataScore, 'borderColor' => '#198754', 'backgroundColor' => 'rgba(25, 135, 84, 0.1)', 'tension' => 0.4, 'yAxisID' => 'y1', 'borderWidth' => 3, 'pointRadius' => 0],
        ['label' => 'Total Instances', 'data' => $dataTotal, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(220, 53, 69, 0.05)', 'tension' => 0.4, 'yAxisID' => 'y', 'fill' => true],
        ['label' => 'Unique Issues', 'data' => $dataUnique, 'borderColor' => '#fd7e14', 'borderDash' => [5, 5], 'tension' => 0.1, 'yAxisID' => 'y1']
    ];
}

$breadcrumbs[] = ['label' => 'Journey Accessibility'];

require_once __DIR__ . '/../../includes/header.php';
?>
<?php 
$view = 'journeys';
require __DIR__ . '/../../views/section_header.php'; 
?>

<?php require __DIR__ . '/../../includes/site_header.php'; ?>

<?php
// Overview Cards Data
$cardPagesAffected = count(array_filter($journeys, function($j) use ($repo, $site_id) {
    $st = $repo->getJourneyRunStats($site_id, $j['id']);
    return !empty($st) && ($st['score'] < 100 || ($st['counts']['Total'] ?? 0) > 0);
}));
$cardTotalPages = count($journeys);
$cardPagesAffectedLabel = 'Journeys Affected';
$cardPagesAffectedSubtext = count($journeys) > 0 ? (number_format($cardPagesAffected) . ' of ' . number_format($cardTotalPages) . ' journeys') : '0 total journeys';
$cardTotalInstances = $dashInstances;
$cardUniqueIssues = $dashUnique;
$cardUniqueSubtitle = 'Unique Interactive Violations';
$cardScore = $score ?? '--';
$cardScoreLabel = 'Journey Compliance Score';
$cardScoreSubtext = 'WCAG ' . htmlspecialchars($targetV) . ' ' . htmlspecialchars($targetL) . ' Target';
$cardScoreClass = ($cardScore !== '--' && (int)$cardScore >= 80) ? 'text-success' : (($cardScore !== '--' && (int)$cardScore >= 50) ? 'text-warning' : 'text-danger');
$cardScoreModal = '#journeyScoreModal';
require __DIR__ . '/../../includes/engine_overview_cards.php';
?>

<div class="card shadow-sm mb-4">
    <?php require __DIR__ . '/../../views/site_journeys.php'; ?>
</div>

<div class="row">
    <div class="col-12">
        <?php 
        $chartTitle = 'Journey Compliance Trend';
        $chartDescription = 'This chart tracks the overall journey accessibility compliance score, the number of scanned journeys, total issue occurrences, and unique violations over time.';
        require __DIR__ . '/../../includes/compliance_history_chart.php'; 
        ?>
    </div>
</div>

<?php require __DIR__ . '/../shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
