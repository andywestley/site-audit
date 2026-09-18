<?php
require_once __DIR__ . '/../boot.php';

$view = 'static';
$sort = $_GET['sort'] ?? 'total_count';
$dir = $_GET['dir'] ?? 'DESC';

// Fetch Static Engine issues
// We need a method in ViolationRepository for this.
// For now, let's use getAllViolations with a filter or a new method.
$siteIssues = $repo->getStaticViolations($site_id, $wcagFilter, $sort, $dir);

// Dashboard data
$currentStats = $staticStats;
$dashUnique = count($siteIssues);
$dashInstances = array_sum(array_column($siteIssues, 'total_count'));

$historyData = $repo->getSiteHistory($site_id, 'static');

// Chart Data Preparation
$chartLabels = [];
$dataTotal = []; $dataScore = []; $dataUnique = []; $dataPages = [];
$dataA = []; $dataAA = []; $dataAAA = [];

foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataTotal[] = (int)$h['total_issues'];
    $dataPages[] = $h['total_pages'] ?? 0;
    
    $histStats = $repo->calculateScore($h);
    $dataScore[] = $histStats['score'];
    $c = $histStats['counts'];
    $dataA[] = $c['A']; $dataAA[] = $c['AA']; $dataAAA[] = $c['AAA'];
    
    $dataUnique[] = (int)($h['total_unique_issues'] ?? 0);
}

// Live Injection: Only if there is a discrepancy with the last snapshot
if (!empty($historyData)) {
    $lastH = end($historyData);
    $lastInstances = (int)$lastH['total_issues'];
    $lastUnique = (int)($lastH['total_unique_issues'] ?? 0);
    $lastScore = $repo->calculateScore($lastH)['score'];

    if ($dashInstances !== $lastInstances || $dashUnique !== $lastUnique || $currentStats['score'] !== $lastScore) {
        $chartLabels[] = 'Live';
        $dataTotal[] = (int)$dashInstances;
        $dataUnique[] = (int)$dashUnique;
        $dataScore[] = (int)$currentStats['score'];
    }
}

if (!empty($historyData)) {
    $chartDatasets = [
        ['label' => 'Compliance Score', 'data' => $dataScore, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(220, 53, 69, 0.1)', 'tension' => 0.4, 'yAxisID' => 'y1', 'borderWidth' => 3, 'pointRadius' => 0],
        ['label' => 'Total Instances', 'data' => $dataTotal, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(220, 53, 69, 0.05)', 'tension' => 0.4, 'yAxisID' => 'y', 'fill' => true],
        ['label' => 'Unique Issues', 'data' => $dataUnique, 'borderColor' => '#fd7e14', 'borderDash' => [5, 5], 'tension' => 0.1, 'yAxisID' => 'y1']
    ];
}

$breadcrumbs[] = ['label' => 'Static accessibility'];

require_once __DIR__ . '/../../includes/header.php';
?>
<?php 
$view = 'static';
require __DIR__ . '/../../views/section_header.php'; 
?>

<?php require __DIR__ . '/../../includes/site_header.php'; ?>

<?php
// Overview Cards Data
$cardPagesAffected = $staticSnapshot['pages_affected'] ?? (count($siteIssues) > 0 ? max(array_column($siteIssues, 'page_count')) : 0);
$cardTotalPages = $staticSnapshot['total_pages'] ?? 0;
$cardTotalInstances = $dashInstances;
$cardUniqueIssues = $dashUnique;
$cardUniqueSubtitle = 'Unique WCAG Rules Failed';
$cardScore = $currentStats['score'] ?? '--';
$cardScoreLabel = 'Static Compliance Score';
$cardScoreSubtext = 'WCAG ' . htmlspecialchars($targetV) . ' ' . htmlspecialchars($targetL) . ' Target';
$cardScoreClass = ($cardScore !== '--' && (int)$cardScore >= 80) ? 'text-success' : (($cardScore !== '--' && (int)$cardScore >= 50) ? 'text-warning' : 'text-danger');
$cardScoreModal = '#staticScoreModal';
require __DIR__ . '/../../includes/engine_overview_cards.php';
?>

<div class="card shadow-sm mb-4">
    <?php 
    $hideEngine = true;
    require __DIR__ . '/../../views/site_issues.php'; 
    ?>
</div>

<div class="row">
    <div class="col-12">
        <?php 
        $chartTitle = 'Static Compliance Trend';
        $chartDescription = 'This chart tracks the overall static accessibility compliance score, total issue occurrences, and unique violations across all scanned pages on the site over time.';
        require __DIR__ . '/../../includes/compliance_history_chart.php'; 
        ?>
    </div>
</div>

<?php require __DIR__ . '/../shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
