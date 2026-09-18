<?php
/**
 * Neurodivergence Accessibility Dashboard.
 *
 * Controller for the Neurodivergence Engine view. Lists all identified 
 * neurodivergent accessibility violations for the site.
 * 
 * @package Site Audit\UI\Site
 * @author  Site Audit
 */
require_once __DIR__ . '/../boot.php';

$view = 'neurodivergence';
$siteIssues = $repo->getNeurodivergenceViolations($site_id, $wcagFilter);

// Define Neurodivergence Master List for calculation
$neurodivergenceMaster = require __DIR__ . '/../../includes/neurodivergence_config.php';

// Calculate Metrics
$totalNeurodivergence = 0;
foreach ($neurodivergenceMaster as $cat => $items) $totalNeurodivergence += count($items);

$failedNeurodivergence = count(array_unique(array_column($siteIssues, 'code')));
$passedNeurodivergence = $totalNeurodivergence - $failedNeurodivergence;
$passRate = $totalNeurodivergence > 0 ? round(($passedNeurodivergence / $totalNeurodivergence) * 100) : 100;

$totalAffectedPages = 0;
$totalInstances = 0;
foreach ($siteIssues as $issue) {
    $totalAffectedPages += $issue['page_count'];
    $totalInstances += $issue['total_count'];
}

$neuroOverview = [
    'pages_affected' => $totalAffectedPages,
    'total_instances' => $totalInstances,
    'passed_count' => $passedNeurodivergence,
    'total_count' => $totalNeurodivergence,
    'pass_rate' => $passRate
];

$hideChart = true; // We'll show it below the table

// Dashboard data
$currentStats = $neurodivergenceStats;
$score = $neurodivergenceStats['score'] ?? 'N/A';
$scoreLabel = "Neurodivergent Accessibility Analysis";
$scoreTooltip = "neuroScoreModal";
$snapshot = $neurodivergenceSnapshot;
$ubd = json_decode($snapshot['unique_breakdown'] ?? '{}', true);
$dashUnique = is_array($ubd) ? array_sum($ubd) : 0;
$dashInstances = $snapshot['total_issues'] ?? 0;
$countValue = $snapshot['total_pages'] ?? 0;
$countLabel = "Total Pages";
$historyData = $repo->getSiteHistory($site_id, 'neurodivergence');

// Chart Data
$chartLabels = []; $dataTotal = []; $dataSiteWide = []; $dataA = []; $dataAA = []; $dataAAA = [];
$dataBP = []; $data508 = []; $dataReview = []; $dataScore = []; $dataUnique = []; $dataPages = [];
$dataNeuroPassRate = []; $dataNeuroInstances = [];

// Extract all neuro codes for historical lookup
$neuroCodes = [];
foreach ($neurodivergenceMaster as $cat => $items) {
    foreach ($items as $code => $info) $neuroCodes[] = $code;
}
$totalPossibleNeuro = count($neuroCodes);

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
    
    // Calculate Pass Rate for this snapshot
    $bd = json_decode($h['issue_breakdown'] ?? '{}', true);
    $failedCount = 0;
    if (is_array($bd)) {
        foreach ($neuroCodes as $code) {
             if (isset($bd[$code])) $failedCount++;
        }
    }
    $passedCount = $totalPossibleNeuro - $failedCount;
    $dataNeuroPassRate[] = $totalPossibleNeuro > 0 ? round(($passedCount / $totalPossibleNeuro) * 100) : 100;
    $dataNeuroInstances[] = (int)$h['total_issues'];
}

// Live Injection
if (!empty($historyData)) {
    $lastH = end($historyData);
    $lastInstances = (int)$lastH['total_issues'];
    $lastUnique = (int)($lastH['total_unique_issues'] ?? 0);
    $lastPassRate = !empty($dataNeuroPassRate) ? end($dataNeuroPassRate) : 100;

    if ($totalInstances !== $lastInstances || $dashUnique !== $lastUnique || $passRate !== $lastPassRate) {
        $chartLabels[] = 'Live';
        $dataNeuroPassRate[] = (int)$passRate;
        $dataNeuroInstances[] = (int)$totalInstances;
    }
}

$chartPageLabel = 'Total Pages';
if (!empty($historyData)) {
    $chartDatasets = [
        ['label' => 'Neurodivergent Pass Rate %', 'data' => $dataNeuroPassRate, 'borderColor' => '#17a2b8', 'backgroundColor' => 'rgba(23, 162, 184, 0.1)', 'tension' => 0.4, 'yAxisID' => 'y1', 'borderWidth' => 4, 'pointRadius' => 4, 'fill' => true],
        ['label' => 'Total Instances', 'data' => $dataNeuroInstances, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(220, 53, 69, 0.05)', 'tension' => 0.4, 'yAxisID' => 'y', 'fill' => true, 'borderWidth' => 2]
    ];
}

$breadcrumbs[] = ['label' => 'Neurodivergent accessibility'];

require_once __DIR__ . '/../../includes/header.php';
?>
<?php 
$view = 'neurodivergence';
require __DIR__ . '/../../views/section_header.php'; 
?>

<?php require __DIR__ . '/../../includes/site_header.php'; ?>

<!-- Neurodivergence Overview Cards -->
<div class="row g-3 mb-4">
    <!-- 1. PAGES AFFECTED -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0 border-start border-4 border-info">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h3 class="card-title text-muted text-uppercase small h6">Pages Affected</h3>
                <div class="display-4 fw-bold text-dark my-2"><?= number_format($neuroOverview['pages_affected'] ?? 0) ?></div>
                <small class="text-muted">
                    <?= (!empty($countValue) && $countValue > 0) ? (number_format($neuroOverview['pages_affected'] ?? 0) . ' of ' . number_format($countValue) . ' scanned pages') : 'Pages with Cognitive Obstacles' ?>
                </small>
            </div>
        </div>
    </div>

    <!-- 2. TOTAL INSTANCES -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0 border-start border-4 border-danger">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h3 class="card-title text-muted text-uppercase small h6">Total Instances</h3>
                <div class="display-4 fw-bold text-dark my-2"><?= number_format($neuroOverview['total_instances'] ?? 0) ?></div>
                <small class="text-muted">Total Barriers Found</small>
            </div>
        </div>
    </div>

    <!-- 3. HEURISTICS PASSED -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0 border-start border-4 border-success">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h3 class="card-title text-muted text-uppercase small h6">Criteria Passed</h3>
                <div class="display-4 fw-bold text-dark my-2">
                    <?= $neuroOverview['passed_count'] ?? 0 ?> <span class="fs-4 text-muted">of <?= $neuroOverview['total_count'] ?? 0 ?></span>
                </div>
                <small class="text-muted">Standard Checks Meeting Target</small>
            </div>
        </div>
    </div>

    <!-- 4. COMPLIANCE RATE -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0 border-start border-4 border-primary">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h3 class="card-title text-muted text-uppercase small h6">Compliance Rate</h3>
                <div class="display-4 fw-bold text-dark my-2"><?= $neuroOverview['pass_rate'] ?? 0 ?>%</div>
                <small class="text-muted">Overall Heuristic Success</small>
            </div>
        </div>
    </div>
</div>

<div class="mb-4">
    <p class="lead-sm text-muted">
        <strong>Neurodivergent Accessibility</strong> scans for obstacles that impact users with cognitive, sensory, reading, and learning impairments (e.g. dyslexia, ADHD, autism). 
        This engine evaluates elements that hinder cognitive flow, readability, visual comfort, and interaction predictability.
    </p>
</div>

<div class="card shadow-sm mb-4">
    <?php require __DIR__ . '/../../views/site_neurodivergence.php'; ?>
</div>

<div class="row">
    <div class="col-12">
        <?php 
        $chartTitle = 'Neurodivergent Compliance Trend';
        $chartDescription = 'This chart tracks the site-wide neurodivergent heuristic pass rate and the overall historical volume of active interactive issues over time.';
        require __DIR__ . '/../../includes/compliance_history_chart.php'; 
        ?>
    </div>
</div>

<?php require __DIR__ . '/../shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
