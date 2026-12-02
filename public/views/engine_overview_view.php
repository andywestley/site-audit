<?php
/**
 * Shared Engine Overview View / Controller.
 * 
 * Provides standardized, consistent rendering of engine dashboards (Static, COGA, Insights, Metadata, Content, etc.).
 * 
 * @package Site Audit\Views
 * @author  Site Audit
 */

if (!isset($view)) {
    $view = 'static';
}

$engineConfigs = [
    'static' => [
        'breadcrumb' => 'Standard accessibility',
        'scoreLabel' => 'Compliance Score',
        'scoreSubtext' => 'Target Version & Level',
        'scoreModal' => '#scoreModal',
        'primaryColor' => '#dc3545',
        'chartTitle' => 'Compliance Trend',
        'chartDescription' => 'This chart tracks the overall compliance score and active issues across your site over time.',
        'uniqueSubtitle' => 'Unique Issue Types'
    ],
    'coga' => [
        'breadcrumb' => 'Cognitive accessibility',
        'scoreLabel' => 'Cognitive Score',
        'scoreSubtext' => 'W3C COGA Success Target',
        'scoreModal' => '#cogaScoreModal',
        'primaryColor' => '#0dcaf0',
        'chartTitle' => 'Cognitive Compliance Trend',
        'chartDescription' => 'This chart tracks cognitive accessibility progress and active issues over time.',
        'uniqueSubtitle' => 'Unique Cognitive Issues'
    ],
    'insights' => [
        'breadcrumb' => 'Lighthouse insights',
        'scoreLabel' => 'Insights Score',
        'scoreSubtext' => 'Lighthouse Quality Target',
        'scoreModal' => '#insightScoreModal',
        'primaryColor' => '#212529',
        'chartTitle' => 'Insights Trend',
        'chartDescription' => 'This chart tracks performance and quality insights over time.',
        'uniqueSubtitle' => 'Unique Insights'
    ],
    'metadata' => [
        'breadcrumb' => 'Metadata and social insights',
        'scoreLabel' => 'Metadata Score',
        'scoreSubtext' => 'SEO & Social Tag Quality Target',
        'scoreModal' => '#metadataScoreModal',
        'primaryColor' => '#6c757d',
        'chartTitle' => 'Metadata Compliance Trend',
        'chartDescription' => 'This chart tracks SEO & metadata adherence over time.',
        'uniqueSubtitle' => 'Unique Metadata Issues'
    ],
    'content' => [
        'breadcrumb' => 'Content insights',
        'scoreLabel' => 'Content Quality Score',
        'scoreSubtext' => 'Readability & Grammar Target',
        'scoreModal' => '#contentScoreModal',
        'primaryColor' => '#198754',
        'chartTitle' => 'Content Quality Trend',
        'chartDescription' => 'This chart tracks overall readability, sentiment, and writing quality metrics over time.',
        'uniqueSubtitle' => 'Unique Content Issues'
    ],
    'heuristics' => [
        'breadcrumb' => 'Heuristic accessibility',
        'scoreLabel' => 'Heuristics Score',
        'scoreSubtext' => 'Interaction Stability Target',
        'scoreModal' => '#heuristicScoreModal',
        'primaryColor' => '#6f42c1',
        'chartTitle' => 'Heuristic Compliance Trend',
        'chartDescription' => 'This chart tracks the site-wide heuristic pass rate and the overall historical volume of active interactive issues over time.',
        'uniqueSubtitle' => 'Unique Heuristic Issues'
    ],
    'neurodivergence' => [
        'breadcrumb' => 'Neurodivergent accessibility',
        'scoreLabel' => 'Neurodivergent Score',
        'scoreSubtext' => 'Cognitive Overload & Sensory Target',
        'scoreModal' => '#neuroScoreModal',
        'primaryColor' => '#20c997',
        'chartTitle' => 'Neurodivergence Compliance Trend',
        'chartDescription' => 'This chart tracks neurodivergent accessibility compliance over time.',
        'uniqueSubtitle' => 'Unique Neurodivergence Issues'
    ],
    'ux' => [
        'breadcrumb' => 'UX Heuristics',
        'scoreLabel' => 'UX Usability Score',
        'scoreSubtext' => 'Form, Wayfinding & Usability Target',
        'scoreModal' => '#uxScoreModal',
        'primaryColor' => '#6c757d',
        'chartTitle' => 'UX Usability Trend',
        'chartDescription' => 'This chart tracks form friction, wayfinding, and usability heuristic compliance over time.',
        'uniqueSubtitle' => 'Unique UX Issues'
    ]
];

$config = $engineConfigs[$view] ?? $engineConfigs['static'];

$sort = $_GET['sort'] ?? 'total_count';
$dir = $_GET['dir'] ?? 'DESC';

// Fetch violations for this engine
$siteIssues = $repo->getEngineViolations($site_id, $view, $wcagFilter, $sort, $dir);

// Snapshot & Stats
$snapshot = $repo->getLiveSnapshot($site_id, $view);
$currentStats = $repo->calculateScore($snapshot);
$dashUnique = count($siteIssues);
$dashInstances = array_sum(array_column($siteIssues, 'total_count'));

// Chart data
$chartData = $repo->getEngineHistoryChartData(
    $site_id,
    $view,
    $currentStats,
    $dashInstances,
    $dashUnique,
    $config['scoreLabel'],
    $config['primaryColor']
);

$historyData = $chartData['historyData'];
$chartLabels = $chartData['chartLabels'];
$chartDatasets = $chartData['chartDatasets'];

$breadcrumbs[] = ['label' => $config['breadcrumb']];

require_once __DIR__ . '/../includes/header.php';
require __DIR__ . '/section_header.php';
require __DIR__ . '/../includes/site_header.php';

// Overview Cards Data
$cardPagesAffected = $snapshot['pages_affected'] ?? (count($siteIssues) > 0 ? max(array_column($siteIssues, 'page_count')) : 0);
$cardTotalPages = $snapshot['total_pages'] ?? ($countValue ?? 0);
$cardTotalInstances = $dashInstances;
$cardUniqueIssues = $dashUnique;
$cardUniqueSubtitle = $config['uniqueSubtitle'];
$cardScore = $currentStats['score'] ?? '--';
$cardScoreLabel = $config['scoreLabel'];
$cardScoreSubtext = $config['scoreSubtext'];
$cardScoreClass = ($cardScore !== '--' && (int)$cardScore >= 80) ? 'text-success' : (($cardScore !== '--' && (int)$cardScore >= 50) ? 'text-warning' : 'text-danger');
$cardScoreModal = $config['scoreModal'];

require __DIR__ . '/../includes/engine_overview_cards.php';

// Engine specific custom content hooks if any
if ($view === 'coga') {
?>
    <div class="mb-4">
        <p class="lead-sm text-muted">
            The <strong>Cognitive Accessibility (COGA) Engine</strong> scans for non-WCAG barriers that disproportionately impact users with ADHD, Autism, Dyslexia, Memory loss, and Executive Function differences.
        </p>
    </div>
<?php
} elseif ($view === 'content' && !empty($snapshot['metrics'])) {
?>
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card shadow-sm border-0 text-center p-3 h-100">
                <div class="small text-muted mb-1">Avg Word Count</div>
                <div class="h3 mb-0"><?= number_format($snapshot['metrics']['avg_word_count'] ?? 0) ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0 text-center p-3 h-100">
                <div class="small text-muted mb-1">Avg Reading Ease</div>
                <div class="h3 mb-0"><?= round($snapshot['metrics']['avg_flesch_score'] ?? 0, 1) ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0 text-center p-3 h-100">
                <div class="small text-muted mb-1">Sentiment Polarity</div>
                <div class="h3 mb-0"><?= round($snapshot['metrics']['avg_sentiment_polarity'] ?? 0, 2) ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0 text-center p-3 h-100">
                <div class="small text-muted mb-1">Cliches / Passive</div>
                <div class="h3 mb-0"><?= number_format(($snapshot['metrics']['total_cliches'] ?? 0) + ($snapshot['metrics']['total_passive'] ?? 0)) ?></div>
            </div>
        </div>
    </div>
<?php
}

// Issues Table
require __DIR__ . '/site_issues.php';

// Compliance History Chart
if (!empty($historyData)) {
?>
    <div class="row mt-4">
        <div class="col-12">
            <?php 
            $chartTitle = $config['chartTitle'];
            $chartDescription = $config['chartDescription'];
            require __DIR__ . '/../includes/compliance_history_chart.php'; 
            ?>
        </div>
    </div>
<?php
}

require __DIR__ . '/../site/shared_scripts.php';
require_once __DIR__ . '/../includes/footer.php';
