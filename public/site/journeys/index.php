<?php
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
$chartPageLabel = 'Total Journeys';
if (!empty($historyData)) {
    $chartDatasets = [
        ['label' => 'Accessibility Score', 'data' => $dataScore, 'borderColor' => '#20c997', 'backgroundColor' => 'rgba(32, 201, 151, 0.1)', 'tension' => 0.4, 'yAxisID' => 'y1', 'borderWidth' => 3, 'pointRadius' => 0, 'pointHoverRadius' => 6],
        ['label' => $chartPageLabel, 'data' => $dataPages, 'borderColor' => '#212529', 'backgroundColor' => '#212529', 'borderWidth' => 2, 'tension' => 0.1, 'yAxisID' => 'y1', 'pointStyle' => 'circle'],
        ['label' => 'Total Issues', 'data' => $dataTotal, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(33, 37, 41, 0.05)', 'tension' => 0.4, 'yAxisID' => 'y', 'fill' => true],
        ['label' => 'Level A', 'data' => $dataA, 'borderColor' => '#dc3545', 'tension' => 0.4, 'yAxisID' => 'y'],
        ['label' => 'Level AA', 'data' => $dataAA, 'borderColor' => '#ffc107', 'tension' => 0.4, 'yAxisID' => 'y'],
        ['label' => 'Unique Issues', 'data' => $dataUnique, 'borderColor' => '#fd7e14', 'borderDash' => [5, 5], 'tension' => 0.1, 'yAxisID' => 'y1', 'pointStyle' => 'rectRot']
    ];
}

$breadcrumbs[] = ['label' => 'Journey Accessibility'];

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm bg-info text-dark">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center">
                        <div class="bg-white bg-opacity-25 rounded-circle p-2 me-3">
                            <i class="bi bi-diagram-3-fill fs-3"></i>
                        </div>
                        <div>
                            <h1 class="h3 mb-0"><?= htmlspecialchars($site['name']) ?></h1>
                            <div class="small opacity-75 mb-1"><?= htmlspecialchars(preg_replace('/^https?:\/\//', '', rtrim($site['base_url'], '/'))) ?></div>
                            <span class="badge bg-white bg-opacity-25 fw-normal text-dark">
                                Target: WCAG <?= htmlspecialchars($site['target_version'] ?? '2.2') ?> <?= htmlspecialchars($site['target_level'] ?? 'AA') ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="d-flex gap-2">
                        <!-- Actions Dropdown -->
                        <div class="btn-group">
                            <button type="button" class="btn btn-light dropdown-toggle" data-bs-toggle="dropdown">
                                Actions
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                <li><a class="dropdown-item" href="/site/<?= $site_id ?>/settings.php"><i class="bi bi-gear me-2"></i>Settings</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><button class="dropdown-item text-warning" id="queueScan"><i class="bi bi-arrow-clockwise me-2"></i>Request Manual Scan</button></li>
                            </ul>
                        </div>

                        <!-- Export Dropdown -->
                        <div class="btn-group">
                            <button type="button" class="btn btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown">
                                Export
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                <li><h6 class="dropdown-header">Reports</h6></li>
                                <li><a class="dropdown-item" href="/api/export_report.php?id=<?= $site_id ?>&format=html" target="_blank">Executive Summary</a></li>
                                <li><a class="dropdown-item" href="/api/export_report.php?id=<?= $site_id ?>&format=md">Criteria Report</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><h6 class="dropdown-header">Statement</h6></li>
                                <li><a class="dropdown-item" href="/api/export_statement.php?id=<?= $site_id ?>" target="_blank">Web Statement</a></li>
                                <li><a class="dropdown-item" href="/api/export_statement.php?id=<?= $site_id ?>&format=pdf" target="_blank">PDF Export</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><h6 class="dropdown-header">Data</h6></li>
                                <li><a class="dropdown-item" href="/api/export_report.php?id=<?= $site_id ?>&format=csv">Developer CSV</a></li>
                            </ul>
                        </div>
                    </div>
                </div>
                
                <div class="mt-2">
                    <h5 class="mb-1">Journey Accessibility</h5>
                    <p class="mb-0 opacity-75">Interactive flow analysis ensuring complex user tasks remain accessible.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/site_header.php'; ?>

<div class="card shadow-sm mb-4">
    <?php require __DIR__ . '/../../views/site_journeys.php'; ?>
</div>

<div class="row">
    <div class="col-12">
        <?php 
        $chartTitle = 'Journey Compliance Trend';
        require __DIR__ . '/../../includes/compliance_history_chart.php'; 
        ?>
    </div>
</div>

<?php require __DIR__ . '/../shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
