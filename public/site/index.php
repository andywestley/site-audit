<?php
/**
 * Site Overview Dashboard.
 *
 * Main site-specific dashboard view. Displays compliance scores, 
 * historical trends, and summary metrics for the selected site.
 * 
 * @package Site Audit\UI\Site
 * @namespace Site Audit\UI\Site
 * @author  Site Audit
 */
require_once __DIR__ . '/boot.php';

$view = 'overview';
$allStats = $repo->getSiteViolations($site_id, null);
$totalPages = $repo->getSitePageCount($site_id);
$totalAffectedPages = $repo->getSiteAffectedPageCount($site_id);


// 1. Fetch History for all engines
$limit = 30;
$hStatic = $repo->getSiteHistory($site_id, 'static', $limit);
$hHeuristic = $repo->getSiteHistory($site_id, 'heuristic', $limit);
$hInsights = $repo->getSiteHistory($site_id, 'insights', $limit);
$hMetadata = $repo->getSiteHistory($site_id, 'metadata', $limit);
$hContent = $repo->getSiteHistory($site_id, 'content', $limit);
$hJourney = $repo->getJourneyHistory($site_id, $limit);
$hValues = $repo->getSiteHistory($site_id, 'values', $limit);
$hNeuro = $repo->getSiteHistory($site_id, 'neurodivergence', $limit);
$hCoga = $repo->getSiteHistory($site_id, 'coga', $limit);


// 1c. Fetch WCAG 3.0 Preview Data
$staticSnapshot = $repo->getLiveSnapshot($site_id, 'static');
$wcag3Data = $repo->scoringService->calculateWcag3Preview($staticSnapshot);

// Collect all unique dates chronologically across all histories
$allDates = [];
$historiesList = [
    'static'          => $hStatic,
    'heuristic'       => $hHeuristic,
    'insights'        => $hInsights,
    'metadata'        => $hMetadata,
    'content'         => $hContent,
    'journey'         => $hJourney,
    'values'          => $hValues,
    'neurodivergence' => $hNeuro,
    'coga'            => $hCoga
];

foreach ($historiesList as $hArr) {
    foreach ($hArr as $record) {
        if (!empty($record['recorded_at'])) {
            $d = date('Y-m-d', strtotime($record['recorded_at']));
            $allDates[$d] = true;
        }
    }
}
ksort($allDates);
$uniqueDates = array_keys($allDates);
if (count($uniqueDates) > $limit) {
    $uniqueDates = array_slice($uniqueDates, -$limit);
}

if (!function_exists('getRecordForDate')) {
    function getRecordForDate(array $history, string $day) {
        $latest = null;
        foreach ($history as $record) {
            $recDay = date('Y-m-d', strtotime($record['recorded_at']));
            if ($recDay <= $day) {
                $latest = $record;
            } else {
                break;
            }
        }
        return $latest;
    }
}

$chartLabels = [];
$dataPages = [];
$dataJourneys = [];

$scoreDatasets = [
    'omni'            => [],
    'static'          => [],
    'heuristic'       => [],
    'insights'        => [],
    'metadata'        => [],
    'content'         => [],
    'journey'         => [],
    'values'          => [],
    'neurodivergence' => [],
    'coga'            => []
];

// Engine Datasets Configuration
$engines = [];
if (($site['engines_static'] ?? 1) == 1) {
    $engines['static'] = ['label' => 'Static accessibility', 'color' => '#dc3545', 'history' => $hStatic];
}
if (($site['engines_heuristics'] ?? 1) == 1) {
    $engines['heuristic'] = ['label' => 'Heuristic accessibility', 'color' => '#ffc107', 'history' => $hHeuristic];
}
if (($site['engines_lighthouse'] ?? 1) == 1) {
    $engines['insights'] = ['label' => 'Lighthouse insights', 'color' => '#212529', 'history' => $hInsights];
}
if (($site['engines_metadata'] ?? 1) == 1) {
    $engines['metadata'] = ['label' => 'Metadata and social', 'color' => '#6610f2', 'history' => $hMetadata];
}
if (($site['engines_content'] ?? 1) == 1) {
    $engines['content'] = ['label' => 'Content quality', 'color' => '#6f42c1', 'history' => $hContent];
}
if (($site['engines_journey'] ?? 1) == 1) {
    $engines['journey'] = ['label' => 'Journey accessibility', 'color' => '#20c997', 'history' => $hJourney];
}
if (($site['values_enabled'] ?? 1) == 1) {
    $engines['values'] = ['label' => 'Brand values resonance', 'color' => '#fd7e14', 'history' => $hValues];
}
$includeNeuroGlobal = $repo->getGlobalSetting('include_neurodivergence_checks') ?? 1;
if ($includeNeuroGlobal == 1 && (!isset($site['engines_neurodivergence']) || $site['engines_neurodivergence'] == 1)) {
    $engines['neurodivergence'] = ['label' => 'Neurodivergent accessibility', 'color' => '#17a2b8', 'history' => $hNeuro];
}
if (($site['engines_coga'] ?? 1) == 1) {
    $engines['coga'] = ['label' => 'Cognitive accessibility', 'color' => '#0dcaf0', 'history' => $hCoga];
}

$datasetMap = [];
foreach ($engines as $key => $conf) {
    $datasetMap[$key . '_instances'] = [];
    $datasetMap[$key . '_unique'] = [];
}

foreach ($uniqueDates as $day) {
    $chartLabels[] = date('M d', strtotime($day));
    
    // Find active records for each engine using look-back
    $staticRec = getRecordForDate($hStatic, $day);
    $heuristicRec = getRecordForDate($hHeuristic, $day);
    $journeyRec = getRecordForDate($hJourney, $day);
    $metadataRec = getRecordForDate($hMetadata, $day);
    $contentRec = getRecordForDate($hContent, $day);
    $insightsRec = getRecordForDate($hInsights, $day);
    $valuesRec = getRecordForDate($hValues, $day);
    $neuroRec = getRecordForDate($hNeuro, $day);
    $cogaRec = getRecordForDate($hCoga, $day);

    $dataPages[] = $staticRec ? ($staticRec['total_pages'] ?? 0) : 0;
    $dataJourneys[] = $journeyRec ? ($journeyRec['total_journeys'] ?? 0) : 0;

    // Calculate dynamic scores
    $sStats = $staticRec ? $repo->scoringService->calculateScore($staticRec, $targetV, $targetL, 'static') : ['score' => 0, 'total_pages' => 0];
    $hStats = $heuristicRec ? $repo->scoringService->calculateScore($heuristicRec, $targetV, $targetL, 'heuristic') : ['score' => null, 'total_pages' => 0];
    
    $jStats = ['score' => null, 'total_pages' => 0];
    if ($journeyRec) {
        $journeyRecMapped = $journeyRec;
        $journeyRecMapped['total_pages'] = $journeyRecMapped['total_journeys'] ?? 0;
        $jStats = $repo->scoringService->calculateScore($journeyRecMapped, $targetV, $targetL, 'journey');
    }

    $mStats = $metadataRec ? $repo->scoringService->calculateScore($metadataRec, $targetV, $targetL, 'metadata') : ['score' => null, 'total_pages' => 0];
    $cStats = $contentRec ? $repo->scoringService->calculateScore($contentRec, $targetV, $targetL, 'content') : ['score' => null, 'total_pages' => 0];
    $iStats = $insightsRec ? $repo->scoringService->calculateScore($insightsRec, $targetV, $targetL, 'insights') : ['score' => null, 'total_pages' => 0];
    $vStats = $valuesRec ? $repo->scoringService->calculateScore($valuesRec, $targetV, $targetL, 'values') : ['score' => null, 'total_pages' => 0];
    $nStats = $neuroRec ? $repo->scoringService->calculateScore($neuroRec, $targetV, $targetL, 'neurodivergence') : ['score' => null, 'total_pages' => 0];
    $cogaStats = $cogaRec ? $repo->scoringService->calculateScore($cogaRec, $targetV, $targetL, 'coga') : ['score' => null, 'total_pages' => 0];

    // Compute Omni-Score
    $unified = $repo->calculateUnifiedScore($sStats, $hStats, $jStats, $mStats, $cStats, $iStats, $vStats, $nStats, $cogaStats);
    
    $scoreDatasets['omni'][] = $unified['score'];
    $scoreDatasets['static'][] = $sStats['score'] ?? 0;
    $scoreDatasets['heuristic'][] = $hStats['score'];
    $scoreDatasets['insights'][] = $iStats['score'];
    $scoreDatasets['metadata'][] = $mStats['score'];
    $scoreDatasets['content'][] = $cStats['score'];
    $scoreDatasets['journey'][] = $jStats['score'];
    $scoreDatasets['values'][] = $vStats['score'];
    $scoreDatasets['neurodivergence'][] = $nStats['score'];
    $scoreDatasets['coga'][] = $cogaStats['score'];

    // Populate issue count charts
    foreach ($engines as $key => $conf) {
        $rec = getRecordForDate($conf['history'], $day);
        $datasetMap[$key . '_instances'][] = $rec ? (int)$rec['total_issues'] : 0;
        $datasetMap[$key . '_unique'][] = $rec ? (int)($rec['total_unique_issues'] ?? 0) : 0;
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

// Build premium 0-100 Score Datasets
$scoreChartDatasets = [];
$scoreChartDatasets[] = [
    'label' => 'Omni-Score',
    'data' => $scoreDatasets['omni'],
    'borderColor' => '#4f46e5',
    'backgroundColor' => 'rgba(79, 70, 229, 0.08)',
    'borderWidth' => 4,
    'tension' => 0.35,
    'fill' => true,
    'yAxisID' => 'y'
];

foreach ($engines as $key => $conf) {
    $scoreChartDatasets[] = [
        'label' => $conf['label'] . ' Score',
        'data' => $scoreDatasets[$key],
        'borderColor' => $conf['color'],
        'borderWidth' => 2,
        'tension' => 0.35,
        'fill' => false,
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
