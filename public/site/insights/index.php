<?php
/**
 * Insights Dashboard.
 *
 * Controller for the Insights Engine view. Lists all automated 
 * insights and suggestions for the site.
 * 
 * @package Site Audit\UI\Site
 * @author  Site Audit
 */
require_once __DIR__ . '/../boot.php';

$view = 'insights';
$sort = $_GET['sort'] ?? 'total_count';
$dir = $_GET['dir'] ?? 'DESC';

// Fetch Insights Engine issues
$siteIssues = $repo->getInsightsViolations($site_id, $wcagFilter, $sort, $dir);

// Dashboard data
$currentStats = $insightStats;
$dashUnique = count($siteIssues);
$dashInstances = array_sum(array_column($siteIssues, 'total_count'));

$historyData = $repo->getSiteHistory($site_id, 'insights');

// Chart Data Preparation
$chartLabels = [];
$dataTotal = []; $dataScore = []; $dataUnique = []; $dataPages = [];

foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataTotal[] = (int)$h['total_issues'];
    $dataPages[] = $h['total_pages'] ?? 0;
    
    $histStats = $repo->calculateScore($h);
    $dataScore[] = $histStats['score'];
    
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
        ['label' => 'Quality Score', 'data' => $dataScore, 'borderColor' => '#212529', 'backgroundColor' => 'rgba(33, 37, 41, 0.1)', 'tension' => 0.4, 'yAxisID' => 'y1', 'borderWidth' => 3, 'pointRadius' => 0],
        ['label' => 'Total Instances', 'data' => $dataTotal, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(220, 53, 69, 0.05)', 'tension' => 0.4, 'yAxisID' => 'y', 'fill' => true],
        ['label' => 'Unique Issues', 'data' => $dataUnique, 'borderColor' => '#fd7e14', 'borderDash' => [5, 5], 'tension' => 0.1, 'yAxisID' => 'y1']
    ];
}

$breadcrumbs[] = ['label' => 'Lighthouse insights'];

require_once __DIR__ . '/../../includes/header.php';
?>
<?php 
$view = 'insights';
require __DIR__ . '/../../views/section_header.php'; 
?>

<?php require __DIR__ . '/../../includes/site_header.php'; ?>

<?php
// Overview Cards Data
$cardPagesAffected = $insightSnapshot['pages_affected'] ?? (count($siteIssues) > 0 ? max(array_column($siteIssues, 'page_count')) : 0);
$cardTotalPages = $insightSnapshot['total_pages'] ?? 0;
$cardTotalInstances = $dashInstances;
$cardUniqueIssues = $dashUnique;
$cardUniqueSubtitle = 'Unique Insights Flagged';
$cardScore = $currentStats['score'] ?? '--';
$cardScoreLabel = 'Insights Quality Score';
$cardScoreSubtext = 'Lighthouse Best Practice Metric';
$cardScoreClass = ($cardScore !== '--' && (int)$cardScore >= 80) ? 'text-success' : (($cardScore !== '--' && (int)$cardScore >= 50) ? 'text-warning' : 'text-danger');
$cardScoreModal = '#insightsScoreModal';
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
        $chartTitle = 'Best Practice Trend';
        $chartDescription = 'This chart tracks the overall Lighthouse best practice compliance score, total issue occurrences, and unique performance/SEO warnings across all scanned pages on the site over time.';
        require __DIR__ . '/../../includes/compliance_history_chart.php'; 
        ?>
    </div>
</div>

<?php require __DIR__ . '/../shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
