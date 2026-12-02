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
        ['label' => 'Compliance Rate', 'data' => $dataNeuroPassRate, 'borderColor' => '#17a2b8', 'backgroundColor' => 'rgba(23, 162, 184, 0.1)', 'tension' => 0.4, 'yAxisID' => 'y1', 'borderWidth' => 3, 'pointRadius' => 0],
        ['label' => 'Total Instances', 'data' => $dataNeuroInstances, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(220, 53, 69, 0.05)', 'tension' => 0.4, 'yAxisID' => 'y', 'fill' => true]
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

<?php
// Overview Cards Data
$cardPagesAffected = $neuroOverview['pages_affected'] ?? (count($siteIssues) > 0 ? max(array_column($siteIssues, 'page_count')) : 0);
$cardTotalPages = $countValue ?? 0;
$cardTotalInstances = $totalInstances;
$cardUniqueIssues = $failedNeurodivergence;
$cardUniqueSubtitle = 'Unique Criteria Failed';
$cardScore = $passRate . '%';
$cardScoreLabel = 'Compliance Rate';
$cardScoreSubtext = ($neuroOverview['passed_count'] ?? 0) . ' of ' . ($neuroOverview['total_count'] ?? 0) . ' Criteria Passed';
$cardScoreClass = ($passRate >= 80) ? 'text-success' : (($passRate >= 50) ? 'text-warning' : 'text-danger');
$cardScoreModal = '#neuroScoreModal';
require __DIR__ . '/../../includes/engine_overview_cards.php';
?>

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
