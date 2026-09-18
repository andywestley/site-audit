<?php
/**
 * Brand Values Dashboard.
 *
 * Controller for the Values Engine view. Lists all NLP-based 
 * value adherence metrics and issues.
 */
require_once __DIR__ . '/../boot.php';

$view = 'values';
$sort = $_GET['sort'] ?? 'total_count';
$dir = $_GET['dir'] ?? 'DESC';

// Check if values engine is enabled for this site
if (!isset($site['values_enabled']) || !$site['values_enabled']) {
    $breadcrumbs[] = ['label' => 'Brand Values'];
    require_once __DIR__ . '/../../includes/header.php';
    require __DIR__ . '/../../views/section_header.php';
    require __DIR__ . '/../../includes/site_header.php';
    echo '<div class="alert alert-warning shadow-sm"><i class="bi bi-exclamation-triangle-fill me-2"></i> Brand Values Analysis is <strong>currently disabled</strong> for this site. Enable it in <a href="/site/' . $site_id . '/settings.php" class="alert-link">Site Settings</a> and run a new scan to see metrics.</div>';
    require_once __DIR__ . '/../../includes/footer.php';
    exit;
}

$dictionary = json_decode($site['values_dictionary'] ?? '{}', true);
if (!is_array($dictionary)) $dictionary = [];

use App\ValuesRepository;

$valuesRepo = new ValuesRepository($db);

// Fetch Values Engine issues directly
$siteIssues = $valuesRepo->getValuesIssues($site_id, $sort, $dir);

// Aggregate metrics natively
$pages = $valuesRepo->getPagesWithValuesMetrics($site_id);

$valueAggregates = [];

// Initialize with all values from dictionary to ensure we show 0-match values
foreach ($dictionary as $valName => $entry) {
    $valueAggregates[$valName] = ['total_score' => 0, 'count' => 0, 'total_matches' => 0, 'total_occurrences' => 0, 'total_occurrences_core' => 0, 'total_occurrences_expanded' => 0];
}

$totalScannedPages = count($pages);
$totalResonatingPages = 0;

foreach ($pages as $p) {
    if (!$p['values_metrics']) continue;
    $metrics = json_decode($p['values_metrics'], true);
    if (!is_array($metrics)) continue;
    
    $hasResonance = false;
    foreach ($metrics as $valName => $metric) {
        if (!isset($valueAggregates[$valName])) {
            $valueAggregates[$valName] = ['total_score' => 0, 'count' => 0, 'total_matches' => 0, 'total_occurrences' => 0, 'total_occurrences_core' => 0, 'total_occurrences_expanded' => 0];
        }
        
        // Handle both old flat format (0) and new object format ({"score": 0, ...})
        $mScore = is_array($metric) ? ($metric['score'] ?? 0) : (is_numeric($metric) ? $metric : 0);
        $mMatches = is_array($metric) ? ($metric['matches'] ?? 0) : 0;
        $mOccurrences = is_array($metric) ? ($metric['occurrences'] ?? 0) : 0;
        $mOccurrencesCore = is_array($metric) ? ($metric['occurrences_core'] ?? 0) : 0;
        $mOccurrencesExpanded = is_array($metric) ? ($metric['occurrences_expanded'] ?? 0) : 0;

        $valueAggregates[$valName]['total_score'] += $mScore;
        if ($mScore > 0) {
            $valueAggregates[$valName]['count']++;
            $hasResonance = true;
        }
        $valueAggregates[$valName]['total_matches'] += $mMatches;
        $valueAggregates[$valName]['total_occurrences'] += $mOccurrences;
        $valueAggregates[$valName]['total_occurrences_core'] += $mOccurrencesCore;
        $valueAggregates[$valName]['total_occurrences_expanded'] += $mOccurrencesExpanded;
    }
    if ($hasResonance) $totalResonatingPages++;
}

foreach ($valueAggregates as $valName => &$agg) {
    $agg['avg_score'] = $agg['count'] > 0 ? round($agg['total_score'] / $agg['count'], 1) : 0;
}
unset($agg);

$dashUnique = count($siteIssues);
$dashInstances = array_sum(array_column($siteIssues, 'total_count'));

$historyData = $repo->getSiteHistory($site_id, 'values');
$chartLabels = [];
$recordedDates = [];
foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $recordedDates[] = $h['recorded_at'];
}

// Fetch all issue stats history for brand values on this site
$stmt = $db->getPdo()->prepare("
    SELECT issue_code, instance_count, recorded_at 
    FROM issue_stats_history 
    WHERE site_id = ? AND issue_code LIKE 'brand-value-%'
");
$stmt->execute([$site_id]);
$issueHistory = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Map issueHistory to lookup array: [recorded_at][issue_code] = instance_count
$historyLookup = [];
foreach ($issueHistory as $row) {
    $date = $row['recorded_at'];
    $code = $row['issue_code'];
    $historyLookup[$date][$code] = (int)$row['instance_count'];
}

// Initialize datasets for all known dictionary values
$datasetsByValue = [];
foreach ($dictionary as $valName => $entry) {
    $datasetsByValue[$valName] = [];
}

// Populate historical data
foreach ($recordedDates as $date) {
    foreach ($datasetsByValue as $valName => &$dataArr) {
        $fallbackCode = 'brand-value-' . preg_replace('/\s+/', '-', strtolower(trim((string)$valName)));
        $dataArr[] = $historyLookup[$date][$fallbackCode] ?? 0;
    }
    unset($dataArr);
}

// Live injection
$chartLabels[] = 'Live';
foreach ($datasetsByValue as $valName => &$dataArr) {
    $dataArr[] = $valueAggregates[$valName]['total_occurrences'] ?? 0;
}
unset($dataArr);

$chartDatasets = [];
$colors = ['#20c997', '#0dcaf0', '#fd7e14', '#dc3545', '#6f42c1', '#d63384', '#198754', '#0d6efd'];
$cIdx = 0;
foreach ($datasetsByValue as $valName => $dataArr) {
    $color = $colors[$cIdx % count($colors)];
    $chartDatasets[] = [
        'label' => $valName,
        'data' => $dataArr,
        'borderColor' => $color,
        'backgroundColor' => 'transparent',
        'tension' => 0.4,
        'borderWidth' => 2,
        'pointRadius' => 3
    ];
    $cIdx++;
}

$breadcrumbs[] = ['label' => 'Brand Values'];

require_once __DIR__ . '/../../includes/header.php';
?>

<?php 
require __DIR__ . '/../../views/section_header.php'; 
?>

<?php require __DIR__ . '/../../includes/site_header.php'; ?>

<!-- Aggregate metrics -->
<div class="row mb-4">
    <div class="col-md-4">
        <div class="card shadow-sm border-0 text-center p-3 h-100">
            <div class="small text-muted mb-1">Total Scanned Pages</div>
            <div class="h3 mb-0 text-dark"><?= number_format($totalScannedPages) ?></div>
            <div class="mt-2 small d-flex justify-content-center gap-3">
                <span class="text-success" title="Pages with at least one Resonance match"><i class="bi bi-check-circle-fill"></i> <?= number_format($totalResonatingPages) ?> Resonating</span>
                <?php $globalGaps = $totalScannedPages - $totalResonatingPages; ?>
                <a href="gaps.php" class="text-danger text-decoration-none" title="Pages with zero Resonance across all values"><i class="bi bi-exclamation-circle-fill"></i> <?= number_format($globalGaps) ?> Gaps</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card shadow-sm border-0 text-center p-3 h-100">
             <div class="small text-muted mb-1">Total Values Tracked</div>
             <div class="h3 mb-0"><?= count($valueAggregates) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card shadow-sm border-0 text-center p-3 h-100">
             <div class="small text-muted mb-1">Language Flagged Issues</div>
             <div class="h3 mb-0 text-danger"><?= number_format($dashInstances) ?></div>
        </div>
    </div>
</div>

<h5 class="mb-3 text-secondary">Site-Wide Brand Values Adherence</h5>

<style>
.hover-lift {
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.hover-lift:hover {
    transform: translateY(-3px);
    box-shadow: 0 .5rem 1rem rgba(0,0,0,.15)!important;
}
</style>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white py-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="mb-0">Brand Values Summary</h5>
            <div class="d-flex align-items-center gap-2">
                <span class="text-muted small" id="valuesRowCountLabel"><?= count($valueAggregates) ?> values</span>
                <div class="input-group input-group-sm" style="width: 250px;">
                    <span class="input-group-text bg-light"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="valuesTableFilterInput" class="form-control" placeholder="Filter values... (regex supported)">
                    <button class="btn btn-outline-secondary d-none" type="button" id="valuesTableFilterClear"><i class="bi bi-x"></i></button>
                </div>
            </div>
        </div>
    </div>
    <div class="card-body p-0">
        <!-- Desktop Table View -->
        <div class="table-responsive d-none d-md-block">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4">Brand Value</th>
                        <th class="text-center">
                            <span data-bs-toggle="tooltip" title="Average Page Resonance: The mean percentage of unique keywords matched across all scanned pages for this specific brand value.">
                                Resonance <i class="bi bi-info-circle small ms-1"></i>
                            </span>
                        </th>
                        <th class="text-center">Pages Matched</th>
                        <th class="text-center">Resonance occurrences</th>
                        <th class="text-center">Resonance opportunity</th>
                        <th class="text-end pe-4">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    // Sort valueAggregates by score (desc) then name
                    uksort($valueAggregates, function($a, $b) use ($valueAggregates) {
                        $diff = $valueAggregates[$b]['avg_score'] <=> $valueAggregates[$a]['avg_score'];
                        return $diff !== 0 ? $diff : strcasecmp($a, $b);
                    });

                    foreach ($valueAggregates as $valName => $agg): 
                        $score = $agg['avg_score'];
                        $vClass = $score > 75 ? 'text-success' : ($score > 40 ? 'text-warning text-dark' : 'text-danger');
                        $vBg = $score > 75 ? 'bg-success' : ($score > 40 ? 'bg-warning' : 'bg-danger');
                        $valEntry = $dictionary[$valName] ?? null;
                        $notes = is_array($valEntry) ? ($valEntry['notes'] ?? '') : '';
                        $keywords = is_array($valEntry) ? ($valEntry['keywords'] ?? []) : [];
                        $safeId = 'val-' . preg_replace('/[^a-z0-9]/', '-', strtolower($valName));
                    ?>
                    <tr>
                        <td class="ps-4">
                            <div class="d-flex align-items-center">
                                <a href="/site/<?= $site_id ?>/values/<?= rawurlencode($valName) ?>/" class="text-decoration-none fw-bold text-dark me-2">
                                    <?= htmlspecialchars($valName) ?>
                                </a>
                                <button class="btn btn-link btn-sm p-0 border-0 text-muted" type="button" data-bs-toggle="collapse" data-bs-target="#<?= $safeId ?>" aria-expanded="false" title="View Definition">
                                    <i class="bi bi-info-circle"></i>
                                </button>
                            </div>
                            <div class="collapse mt-2" id="<?= $safeId ?>">
                                <div class="card card-body bg-light border-0 py-2 px-3 small">
                                    <?php if ($notes): ?>
                                        <div class="mb-1"><strong>Notes:</strong> <?= htmlspecialchars($notes) ?></div>
                                    <?php endif; ?>
                                    <div>
                                        <strong>Dictionary Keywords:</strong> 
                                        <span class="text-muted">
                                            <?= !empty($keywords) ? htmlspecialchars(implode(', ', $keywords)) : 'None defined' ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="text-center" style="width: 200px;">
                            <div class="d-flex align-items-center justify-content-center">
                                <span class="fw-bold <?= $vClass ?> me-2" style="min-width: 45px;"><?= $score ?>%</span>
                                <div class="progress flex-grow-1" style="height: 6px; max-width: 100px;">
                                    <div class="progress-bar <?= $vBg ?>" style="width: <?= min($score, 100) ?>%"></div>
                                </div>
                            </div>
                        </td>
                        <td class="text-center"><?= number_format($agg['count']) ?></td>
                        <td class="text-center">
                            <?= number_format($agg['total_occurrences_core']) ?>
                        </td>
                        <td class="text-center">
                            <?= number_format($agg['total_occurrences_expanded']) ?>
                            <?php if ($score > 0 && $agg['total_matches'] == 0): ?>
                                <div class="small text-info mt-1" data-bs-toggle="tooltip" title="Contextual match from related terms (Thesaurus expansion).">
                                    <i class="bi bi-magic me-1"></i> Contextual
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end pe-4">
                            <a href="/site/<?= $site_id ?>/values/<?= rawurlencode($valName) ?>/" class="btn btn-sm btn-outline-primary">
                                View Detail
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Mobile Stacked Card View -->
        <div class="d-md-none">
            <div class="list-group list-group-flush">
                <?php foreach ($valueAggregates as $valName => $agg): 
                    $score = $agg['avg_score'];
                    $vClass = $score > 75 ? 'text-success' : ($score > 40 ? 'text-warning text-dark' : 'text-danger');
                    $vBg = $score > 75 ? 'bg-success' : ($score > 40 ? 'bg-warning' : 'bg-danger');
                    $valEntry = $dictionary[$valName] ?? null;
                    $notes = is_array($valEntry) ? ($valEntry['notes'] ?? '') : '';
                    $keywords = is_array($valEntry) ? ($valEntry['keywords'] ?? []) : [];
                    $safeId = 'val-mobile-' . preg_replace('/[^a-z0-9]/', '-', strtolower($valName));
                ?>
                <div class="list-group-item p-3">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div>
                            <div class="d-flex align-items-center">
                                <a href="/site/<?= $site_id ?>/values/<?= rawurlencode($valName) ?>/" class="text-decoration-none fw-bold text-dark me-2 h6 mb-0">
                                    <?= htmlspecialchars($valName) ?>
                                </a>
                                <button class="btn btn-link btn-sm p-0 border-0 text-muted" type="button" data-bs-toggle="collapse" data-bs-target="#<?= $safeId ?>" aria-expanded="false" title="View Definition">
                                    <i class="bi bi-info-circle"></i>
                                </button>
                            </div>
                            <div class="collapse mt-2" id="<?= $safeId ?>">
                                <div class="card card-body bg-light border-0 py-2 px-3 small">
                                    <?php if ($notes): ?>
                                        <div class="mb-1"><strong>Notes:</strong> <?= htmlspecialchars($notes) ?></div>
                                    <?php endif; ?>
                                    <div>
                                        <strong>Dictionary Keywords:</strong> 
                                        <span class="text-muted">
                                            <?= !empty($keywords) ? htmlspecialchars(implode(', ', $keywords)) : 'None defined' ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <a href="/site/<?= $site_id ?>/values/<?= rawurlencode($valName) ?>/" class="btn btn-sm btn-outline-primary">
                            View Detail
                        </a>
                    </div>

                    <div class="d-flex align-items-center mb-3">
                        <span class="fw-bold <?= $vClass ?> me-2" style="font-size: 0.9rem; min-width: 45px;"><?= $score ?>%</span>
                        <div class="progress flex-grow-1" style="height: 6px;">
                            <div class="progress-bar <?= $vBg ?>" style="width: <?= min($score, 100) ?>%"></div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center small text-muted pt-2 border-top">
                        <div>
                            <span class="fw-bold text-dark"><?= number_format($agg['count']) ?></span> pages matched
                        </div>
                        <div>
                            Core: <span class="fw-bold text-dark me-2"><?= number_format($agg['total_occurrences_core']) ?></span>
                            Exp: <span class="fw-bold text-info"><?= number_format($agg['total_occurrences_expanded']) ?></span>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="row mb-4">
    <div class="col-12">
        <?php 
        $chartTitle = 'Brand Values Resonance Trend';
        $chartDescription = 'This chart tracks the overall historical resonance occurrences of brand values across scanned pages on this site over time.';
        $isScoreChart = false;
        require __DIR__ . '/../../includes/compliance_history_chart.php'; 
        ?>
    </div>
</div>

<?php require __DIR__ . '/../shared_scripts.php'; ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof initTableIssueFilter === 'function') {
        initTableIssueFilter({
            input: '#valuesTableFilterInput',
            tbody: '.table tbody',
            colIndex: 0,
            counter: '#valuesRowCountLabel',
            clearBtn: '#valuesTableFilterClear'
        });
    }
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
