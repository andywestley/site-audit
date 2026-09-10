<?php
/**
 * Heuristics Dashboard.
 *
 * Controller for the Heuristic Engine view. Lists all identified 
 * heuristic violations for the site.
 * 
 * @package Site Audit\UI\Site
 * @author  Site Audit
 */
require_once __DIR__ . '/../boot.php';

$view = 'heuristics';
$siteIssues = $repo->getHeuristicViolations($site_id, $wcagFilter);

// Define Heuristic Master List for calculation
$heuristicMaster = require __DIR__ . '/../../includes/heuristics_config.php';

// Calculate Metrics
$totalHeuristics = 0;
foreach ($heuristicMaster as $cat => $items) $totalHeuristics += count($items);

$failedHeuristics = count(array_unique(array_column($siteIssues, 'code')));
$passedHeuristics = $totalHeuristics - $failedHeuristics;
$passRate = $totalHeuristics > 0 ? round(($passedHeuristics / $totalHeuristics) * 100) : 100;

$totalAffectedPages = 0;
$totalInstances = 0;
foreach ($siteIssues as $issue) {
    $totalAffectedPages += $issue['page_count'];
    $totalInstances += $issue['total_count'];
}

$heuristicOverview = [
    'pages_affected' => $totalAffectedPages,
    'total_instances' => $totalInstances,
    'passed_count' => $passedHeuristics,
    'total_count' => $totalHeuristics,
    'pass_rate' => $passRate
];

$hideChart = true; // We'll show it below the table

// Dashboard data (Heuristic)
$currentStats = $heuristicStats;
$score = $heuristicStats['score'] ?? 'N/A';
$scoreLabel = "Interactive Heuristic Analysis";
$scoreTooltip = "heuristicScoreModal";
$snapshot = $heuristicSnapshot;
$ubd = json_decode($snapshot['unique_breakdown'] ?? '{}', true);
$dashUnique = is_array($ubd) ? array_sum($ubd) : 0;
$dashInstances = $snapshot['total_issues'] ?? 0;
$countValue = $snapshot['total_pages'] ?? 0;
$countLabel = "Total Pages";
$historyData = $repo->getSiteHistory($site_id, 'heuristic');

// Chart Data (Heuristic)
$chartLabels = []; $dataTotal = []; $dataSiteWide = []; $dataA = []; $dataAA = []; $dataAAA = [];
$dataBP = []; $data508 = []; $dataReview = []; $dataScore = []; $dataUnique = []; $dataPages = [];
$dataHeuristicPassRate = []; $dataHeuristicInstances = [];

// Extract all heuristic codes for historical lookup
$heuristicCodes = [];
foreach ($heuristicMaster as $cat => $items) {
    foreach ($items as $code => $info) $heuristicCodes[] = $code;
}
$totalPossibleHeuristics = count($heuristicCodes);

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
    
    $dataUnique[] = (int)($h['total_unique_issues'] ?? 0);
    
    // Calculate Heuristic Pass Rate for this snapshot
    $bd = json_decode($h['issue_breakdown'] ?? '{}', true);
    $failedCount = 0;
    if (is_array($bd)) {
        foreach ($heuristicCodes as $code) {
             if (isset($bd[$code])) $failedCount++;
        }
    }
    $passedCount = $totalPossibleHeuristics - $failedCount;
    $dataHeuristicPassRate[] = $totalPossibleHeuristics > 0 ? round(($passedCount / $totalPossibleHeuristics) * 100) : 100;
    $dataHeuristicInstances[] = (int)$h['total_issues'];
}

// Live Injection: Only if there is a discrepancy with the last snapshot
if (!empty($historyData)) {
    $lastH = end($historyData);
    $lastInstances = (int)$lastH['total_issues'];
    $lastUnique = (int)($lastH['total_unique_issues'] ?? 0);
    $lastPassRate = !empty($dataHeuristicPassRate) ? end($dataHeuristicPassRate) : 100;

    if ($totalInstances !== $lastInstances || $dashUnique !== $lastUnique || $passRate !== $lastPassRate) {
        $chartLabels[] = 'Live';
        $dataHeuristicPassRate[] = (int)$passRate;
        $dataHeuristicInstances[] = (int)$totalInstances;
    }
}

$chartPageLabel = 'Total Pages';
if (!empty($historyData)) {
    $chartDatasets = [
        ['label' => 'Heuristic Pass Rate %', 'data' => $dataHeuristicPassRate, 'borderColor' => '#0d6efd', 'backgroundColor' => 'rgba(13, 110, 253, 0.1)', 'tension' => 0.4, 'yAxisID' => 'y1', 'borderWidth' => 4, 'pointRadius' => 4, 'fill' => true],
        ['label' => 'Total Instances', 'data' => $dataHeuristicInstances, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(220, 53, 69, 0.05)', 'tension' => 0.4, 'yAxisID' => 'y', 'fill' => true, 'borderWidth' => 2]
    ];
}


$breadcrumbs[] = ['label' => 'Heuristic accessibility'];

require_once __DIR__ . '/../../includes/header.php';
?>
<?php 
$view = 'heuristics';
require __DIR__ . '/../../views/section_header.php'; 
?>

<?php require __DIR__ . '/../../includes/site_header.php'; ?>

<!-- Heuristics Overview Cards -->
<div class="row g-3 mb-4">
    <!-- 1. PAGES AFFECTED -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0 border-start border-4 border-info">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h6 class="card-title text-muted text-uppercase small">Pages Affected</h6>
                <div class="display-4 fw-bold text-dark my-2"><?= number_format($heuristicOverview['pages_affected'] ?? 0) ?></div>
                <small class="text-muted">Pages with Interaction Friction</small>
            </div>
        </div>
    </div>

    <!-- 2. TOTAL INSTANCES -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0 border-start border-4 border-danger">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h6 class="card-title text-muted text-uppercase small">Total Instances</h6>
                <div class="display-4 fw-bold text-dark my-2"><?= number_format($heuristicOverview['total_instances'] ?? 0) ?></div>
                <small class="text-muted">Total Occurrences Found</small>
            </div>
        </div>
    </div>

    <!-- 3. HEURISTICS PASSED -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0 border-start border-4 border-success">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h6 class="card-title text-muted text-uppercase small">Criteria Passed</h6>
                <div class="display-4 fw-bold text-dark my-2">
                    <?= $heuristicOverview['passed_count'] ?? 0 ?> <span class="fs-4 text-muted">of <?= $heuristicOverview['total_count'] ?? 0 ?></span>
                </div>
                <small class="text-muted">Heuristics Meeting Target</small>
            </div>
        </div>
    </div>

    <!-- 4. COMPLIANCE RATE -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0 border-start border-4 border-primary">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h6 class="card-title text-muted text-uppercase small">Compliance Rate</h6>
                <div class="display-4 fw-bold text-dark my-2"><?= $heuristicOverview['pass_rate'] ?? 0 ?>%</div>
                <small class="text-muted">Overall Heuristic Success</small>
            </div>
        </div>
    </div>
</div>

<div class="mb-4">
    <p class="lead-sm text-muted">
        <strong>Observable Heuristics</strong> measure interaction stability and follow-through. 
        Unlike static rules (e.g., "alt text exists"), heuristics look for failures in <strong>interaction flow</strong> and <strong>pattern stability</strong>. 
        They represent the "negative space" of accessibility—things that only break when a user tries to use the interface. 
    </p>
</div>

<div class="card shadow-sm mb-4">
    <?php require __DIR__ . '/../../views/site_heuristics.php'; ?>
</div>

<div class="row">
    <div class="col-12">
        <?php 
        $chartTitle = 'Heuristic Compliance Trend';
        $chartDescription = 'This chart tracks the site-wide heuristic pass rate and the overall historical volume of active interactive issues over time.';
        require __DIR__ . '/../../includes/compliance_history_chart.php'; 
        ?>
    </div>
</div>

<?php require __DIR__ . '/../shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>

