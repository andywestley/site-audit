<?php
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
$score = $heuristicStats['score'];
$scoreLabel = "Interactive Heuristic Analysis";
$scoreTooltip = "heuristicScoreModal";
$snapshot = $heuristicSnapshot;
$ubd = json_decode($snapshot['unique_breakdown'] ?? '{}', true);
$dashUnique = array_sum($ubd);
$dashInstances = $snapshot['total_issues'];
$countValue = $snapshot['total_pages'] ?? 0;
$countLabel = "Total Pages";
$historyData = $repo->getSiteHistory($site_id);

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
    
    $bd = json_decode($h['issue_breakdown'] ?? '{}', true);
    $dataUnique[] = is_array($bd) ? count($bd) : 0;
    
    // Calculate Heuristic Pass Rate for this snapshot
    $failedCount = 0;
    if (is_array($bd)) {
        foreach ($heuristicCodes as $code) {
            // Check if the code itself is tracked (new logic) or if it's the latest record (fallback to live data for chart parity)
            if (isset($bd[$code])) $failedCount++;
        }
    }

    // FALLBACK: If this is the latest history record AND we have live results, 
    // use the live values to ensure the chart is up-to-date.
    if ($h === end($historyData)) {
        if (isset($passRate)) $dataHeuristicPassRate[] = $passRate;
        if (isset($totalInstances)) $dataHeuristicInstances[] = $totalInstances;
    } else {
        $passedCount = $totalPossibleHeuristics - $failedCount;
        $dataHeuristicPassRate[] = $totalPossibleHeuristics > 0 ? round(($passedCount / $totalPossibleHeuristics) * 100) : 100;
        
        // Only plot instances if we think this is a heuristic snapshot (failedCount exists in breakdown)
        $dataHeuristicInstances[] = ($failedCount > 0) ? (int)$h['total_issues'] : null;
    }
}

$chartPageLabel = 'Total Pages';
if (!empty($historyData)) {
    $chartDatasets = [
        ['label' => 'Heuristic Pass Rate %', 'data' => $dataHeuristicPassRate, 'borderColor' => '#0d6efd', 'backgroundColor' => 'rgba(13, 110, 253, 0.1)', 'tension' => 0.4, 'yAxisID' => 'y1', 'borderWidth' => 4, 'pointRadius' => 4, 'fill' => true],
        ['label' => 'Total Instances', 'data' => $dataHeuristicInstances, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(220, 53, 69, 0.05)', 'tension' => 0.4, 'yAxisID' => 'y', 'fill' => true, 'borderWidth' => 2]
    ];
}


$breadcrumbs[] = ['label' => 'Heuristic Accessibility'];

require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../includes/site_header.php';
require __DIR__ . '/../../includes/site_dashboard.php';
?>

<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm bg-primary text-white">
            <div class="card-body p-4">
                <div class="d-flex align-items-center">
                    <div class="bg-white bg-opacity-25 rounded-circle p-3 me-3">
                        <i class="bi bi-robot fs-1"></i>
                    </div>
                    <div>
                        <h2 class="mb-1">Heuristic Analysis</h2>
                        <p class="mb-0 opacity-75">Advanced interaction testing that identifies user experience friction and pattern failures.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="mb-4">
    <p class="lead-sm text-muted">
        <strong>Observable Heuristics</strong> measure interaction stability and follow-through. 
        Unlike static rules (e.g., "alt text exists"), heuristics look for failures in <strong>interaction flow</strong> and <strong>pattern stability</strong>. 
        They represent the "negative space" of accessibility—things that only break when a user tries to use the interface. 
        Issues are discovered via <strong>Static Analysis</strong>, <strong>Journey Analysis</strong>, and <strong>Heuristic Analysis</strong>.
    </p>
</div>

<div class="card shadow-sm mb-4">
    <?php require __DIR__ . '/../../views/site_heuristics.php'; ?>
</div>

<div class="mb-4">
    <?php 
    $chartTitle = 'Compliance history';
    require __DIR__ . '/../../includes/compliance_history_chart.php'; 
    ?>
</div>

<?php require __DIR__ . '/../shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>

