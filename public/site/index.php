<?php
require_once __DIR__ . '/boot.php';

$view = 'overview';
$allStats = $repo->getSiteViolations($site_id, null);
$totalPages = $repo->getSitePageCount($site_id);


// Dashboard data (Static/General)
$currentStats = $staticStats;
$score = $staticStats['score'];
$inScopeUnique = 0;
$inScopeInstances = 0;

$sStatsUnique = json_decode($staticSnapshot['unique_breakdown'] ?? '{}', true);
$sStatsTotal = json_decode($staticSnapshot['issue_breakdown'] ?? '{}', true);

foreach ($sStatsTotal as $tag => $count) {
    if ($repo->scoringService->classifyTag($tag, $targetV, $targetL) === 'IN_SCOPE') {
        $inScopeInstances += $count;
        $inScopeUnique += ($sStatsUnique[$tag] ?? 0);
    }
}

$dashUnique = $inScopeUnique; 
$dashInstances = $inScopeInstances; 
$countValue = $staticSnapshot['total_pages'] ?? 0;
$countLabel = "Static Pages";
$historyData = $repo->getSiteHistory($site_id);

// Chart Data Preparation (Condensed)
$chartLabels = [];
$dataTotal = []; $dataSiteWide = []; $dataA = []; $dataAA = []; $dataAAA = [];
$dataBP = []; $data508 = []; $dataReview = []; $dataScore = []; $dataUnique = []; $dataPages = [];

foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataTotal[] = (int)$h['total_issues'];
    $dataPages[] = $h['total_pages'] ?? 0;
    $dataSiteWide[] = $h['site_wide_issues'] ?? 0;
    
    $histStats = $repo->calculateScore($h);
    $dataScore[] = $histStats['score'];
    $c = $histStats['counts'];
    $dataA[] = $c['A']; $dataAA[] = $c['AA']; $dataAAA[] = $c['AAA'];
    $dataBP[] = $c['BP']; $data508[] = $c['508']; $dataReview[] = $c['Review'];
    
    $bd = json_decode($h['issue_breakdown'] ?? '{}', true);
    $dataUnique[] = is_array($bd) ? count($bd) : 0;
}

$chartPageLabel = 'Total Pages';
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

$breadcrumbs[] = ['label' => 'Overview'];

require_once __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/site_header.php';
?>

<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm bg-purple text-white">
            <div class="card-body p-4">
                <div class="d-flex align-items-center">
                    <div class="bg-white bg-opacity-25 rounded-circle p-3 me-3">
                        <i class="bi bi-speedometer2 fs-1"></i>
                    </div>
                    <div>
                        <h2 class="mb-1">Compliance Overview</h2>
                        <p class="mb-0 opacity-75">A high-level summary of your site's accessibility health and progress over time.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <?php require __DIR__ . '/../views/site_overview.php'; ?>
</div>
<?php require __DIR__ . '/shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
