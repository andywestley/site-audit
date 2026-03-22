<?php
/**
 * Site Overview Dashboard.
 *
 * Main site-specific dashboard view. Displays compliance scores, 
 * historical trends, and summary metrics for the selected site.
 * 
 * @package FourCore\UI\Site
 * @namespace FourCore\UI\Site
 * @author  FourCore
 */
require_once __DIR__ . '/boot.php';

$view = 'overview';
$allStats = $repo->getSiteViolations($site_id, null);
$totalPages = $repo->getSitePageCount($site_id);


// 1. Fetch History for all engines
$limit = 30;
$hStatic = $repo->getSiteHistory($site_id, 'static', $limit);
$hHeuristic = $repo->getSiteHistory($site_id, 'heuristic', $limit);
$hInsights = $repo->getSiteHistory($site_id, 'insights', $limit);
$hMetadata = $repo->getSiteHistory($site_id, 'metadata', $limit);
$hContent = $repo->getSiteHistory($site_id, 'content', $limit);
$hJourney = $repo->getJourneyHistory($site_id, $limit);

// 1b. Fetch Brand Values Data
$valuesSnapshot = $repo->getLiveValuesSnapshot($site_id);
$valuesStats = $repo->scoringService->calculateValuesScore($valuesSnapshot);

// 1c. Fetch WCAG 3.0 Preview Data
$staticSnapshot = $repo->getLiveSnapshot($site_id, 'static');
$wcag3Data = $repo->scoringService->calculateWcag3Preview($staticSnapshot);
// We'll use the Static history as the baseline for the timeline (X-axis)
$chartLabels = [];
$dataPages = [];
$dataJourneys = [];

// Engine Datasets
$engines = [
    'static'    => ['label' => 'Static accessibility',    'color' => '#dc3545', 'history' => $hStatic],
    'heuristic' => ['label' => 'Heuristic accessibility', 'color' => '#ffc107', 'history' => $hHeuristic],
    'insights'  => ['label' => 'Lighthouse insights',      'color' => '#212529', 'history' => $hInsights],
    'metadata'  => ['label' => 'Metadata and social insights',  'color' => '#6610f2', 'history' => $hMetadata],
    'content'   => ['label' => 'Content insights',         'color' => '#6f42c1', 'history' => $hContent],
    'journey'   => ['label' => 'Journey accessibility',   'color' => '#20c997', 'history' => $hJourney]
];

$datasetMap = [];
foreach ($engines as $key => $conf) {
    $datasetMap[$key . '_instances'] = [];
    $datasetMap[$key . '_unique'] = [];
}

foreach ($hStatic as $h) {
    $date = date('M d', strtotime($h['recorded_at']));
    $chartLabels[] = $date;
    $dataPages[] = $h['total_pages'] ?? 0;
    
    $day = date('Y-m-d', strtotime($h['recorded_at']));

    foreach ($engines as $key => $conf) {
        $valInstances = 0;
        $valUnique = 0;
        
        foreach ($conf['history'] as $record) {
            if (date('Y-m-d', strtotime($record['recorded_at'])) === $day) {
                $valInstances = (int)$record['total_issues'];
                $valUnique = (int)($record['total_unique_issues'] ?? 0);
                if ($key === 'journey') {
                    $journeyCount = $record['total_journeys'] ?? 0;
                    $dataJourneys[] = $journeyCount;
                }
                break;
            }
        }
        $datasetMap[$key . '_instances'][] = $valInstances;
        $datasetMap[$key . '_unique'][] = $valUnique;
    }
    
    if (count($dataJourneys) < count($chartLabels)) {
        $dataJourneys[] = end($dataJourneys) ?: 0;
    }
}

$chartDatasets = [];

// Add Page/Journey lines
$chartDatasets[] = [
    'label' => 'Total Pages',
    'data' => $dataPages,
    'borderColor' => '#adb5bd',
    'backgroundColor' => 'rgba(173, 181, 189, 0.1)',
    'borderWidth' => 2,
    'fill' => false,
    'yAxisID' => 'y1',
    'pointRadius' => 0
];
$chartDatasets[] = [
    'label' => 'Total Journeys',
    'data' => $dataJourneys,
    'borderColor' => '#6c757d',
    'borderDash' => [2, 2],
    'borderWidth' => 2,
    'fill' => false,
    'yAxisID' => 'y1',
    'pointRadius' => 0
];

foreach ($engines as $key => $conf) {
    $chartDatasets[] = [
        'label' => $conf['label'] . ' Unique',
        'data' => $datasetMap[$key . '_unique'],
        'borderColor' => $conf['color'],
        'borderWidth' => 3,
        'tension' => 0.4,
        'yAxisID' => 'y'
    ];
    $chartDatasets[] = [
        'label' => $conf['label'] . ' Instances',
        'data' => $datasetMap[$key . '_instances'],
        'borderColor' => $conf['color'],
        'borderDash' => [5, 5],
        'borderWidth' => 1,
        'tension' => 0.4,
        'yAxisID' => 'y'
    ];
}

$breadcrumbs[] = ['label' => 'Overview'];

require_once __DIR__ . '/../includes/header.php';
?>
<?php 
$view = 'overview';
require __DIR__ . '/../views/section_header.php'; 
?>

<?php require __DIR__ . '/../includes/site_header.php'; ?>
<div class="card shadow-sm">
    <?php require __DIR__ . '/../views/site_overview.php'; ?>
</div>
<?php require __DIR__ . '/shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
