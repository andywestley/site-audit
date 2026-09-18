<?php
/**
 * Content Insights Dashboard.
 *
 * Controller for the Content Engine view. Lists all NLP-based 
 * readability, sentiment, and language insights.
 */
require_once __DIR__ . '/../boot.php';

$view = 'content';
$sort = $_GET['sort'] ?? 'total_count';
$dir = $_GET['dir'] ?? 'DESC';

// Content-specific snapshots
$contentSnapshot = $repo->getLiveContentSnapshot($site_id);
$contentStats = $repo->calculateScore($contentSnapshot);

// Fetch Content Engine issues
$siteIssues = $repo->getContentViolations($site_id, $wcagFilter, $sort, $dir);

// Dashboard data
$currentStats = $contentStats;
$dashUnique = count($siteIssues);
$dashInstances = array_sum(array_column($siteIssues, 'total_count'));

$historyData = $repo->getSiteHistory($site_id, 'content');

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
        ['label' => 'Quality Score', 'data' => $dataScore, 'borderColor' => '#6610f2', 'backgroundColor' => 'rgba(102, 16, 242, 0.1)', 'tension' => 0.4, 'yAxisID' => 'y1', 'borderWidth' => 3, 'pointRadius' => 0],
        ['label' => 'Total Instances', 'data' => $dataTotal, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(220, 53, 69, 0.05)', 'tension' => 0.4, 'yAxisID' => 'y', 'fill' => true],
        ['label' => 'Unique Issues', 'data' => $dataUnique, 'borderColor' => '#fd7e14', 'borderDash' => [5, 5], 'tension' => 0.1, 'yAxisID' => 'y1']
    ];
}

$breadcrumbs[] = ['label' => 'Content insights'];

require_once __DIR__ . '/../../includes/header.php';
?>

<?php 
require __DIR__ . '/../../views/section_header.php'; 
?>

<?php require __DIR__ . '/../../includes/site_header.php'; ?>

<?php
// Overview Cards Data
$cardPagesAffected = $contentSnapshot['pages_affected'] ?? (count($siteIssues) > 0 ? max(array_column($siteIssues, 'page_count')) : 0);
$cardTotalPages = $contentSnapshot['total_pages'] ?? 0;
$cardTotalInstances = $dashInstances;
$cardUniqueIssues = $dashUnique;
$cardUniqueSubtitle = 'Unique Content Issues';
$cardScore = $currentStats['score'] ?? '--';
$cardScoreLabel = 'Content Quality Score';
$cardScoreSubtext = 'Readability & Grammar Target';
$cardScoreClass = ($cardScore !== '--' && (int)$cardScore >= 80) ? 'text-success' : (($cardScore !== '--' && (int)$cardScore >= 50) ? 'text-warning' : 'text-danger');
$cardScoreModal = '#contentScoreModal';
require __DIR__ . '/../../includes/engine_overview_cards.php';
?>

<!-- NLP aggregate metrics -->
<div class="row mb-4">
    <div class="col-md-3">
        <div class="card shadow-sm border-0 text-center p-3 h-100">
            <div class="small text-muted mb-1">Avg Word Count</div>
            <div class="h3 mb-0"><?= number_format($contentSnapshot['metrics']['avg_word_count'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm border-0 text-center p-3 h-100">
            <div class="small text-muted mb-1">Avg Reading Time</div>
            <div class="h3 mb-0"><?= round(($contentSnapshot['metrics']['avg_reading_time'] ?? 0) / 1000) ?>s</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm border-0 text-center p-3 h-100">
            <div class="small text-muted mb-1">Readability (FK Grade)</div>
            <div class="h3 mb-0"><?= number_format($contentSnapshot['metrics']['avg_flesch_kincaid'] ?? 0, 1) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm border-0 text-center p-3 h-100">
            <div class="small text-muted mb-1">Avg Sentiment</div>
            <?php 
            $sent = $contentSnapshot['metrics']['avg_sentiment'] ?? 0;
            $sentColor = $sent > 0 ? 'text-success' : ($sent < 0 ? 'text-danger' : 'text-muted');
            $sentLabel = $sent > 10 ? 'Positive' : ($sent < -10 ? 'Negative' : 'Neutral');
            ?>
            <div class="h3 mb-0 <?= $sentColor ?>"><?= $sentLabel ?> <small class="fs-6">(<?= $sent ?>)</small></div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <?php 
    $hideEngine = true;
    require __DIR__ . '/../../views/site_issues.php'; 
    ?>
</div>

<div class="row">
    <div class="col-12">
        <?php 
        $chartTitle = 'Content Quality Trend';
        $chartDescription = 'This chart tracks the overall content quality score, total issue occurrences, and unique writing hints across all scanned pages on the site over time.';
        require __DIR__ . '/../../includes/compliance_history_chart.php'; 
        ?>
    </div>
</div>

<?php require __DIR__ . '/../shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
