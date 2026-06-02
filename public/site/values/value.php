<?php
/**
 * Brand Value Drilldown Dashboard.
 *
 * Shows the adherence score of all pages for a specific brand value.
 */
require_once __DIR__ . '/../boot.php';

$valueTarget = $_GET['v'] ?? null;
if (!$valueTarget) {
    header("Location: /site/$site_id/values/");
    exit;
}

$view = 'values';

// Pre-fetch dictionary stats for coverage calculations and sorting
$dictionary = json_decode($site['values_dictionary'] ?? '{}', true);
$valEntry = is_array($dictionary) ? ($dictionary[$valueTarget] ?? null) : null;
$valNotes = is_array($valEntry) ? ($valEntry['notes'] ?? '') : '';
$totalPossible = is_array($valEntry) ? count($valEntry['keywords'] ?? []) : 0;

$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 25;
$currentPage = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$filter = $_GET['filter'] ?? 'matches'; // 'matches' or 'gaps'

// Helper function to build server-side sortable column links
function getSortLink($field, $label) {
    global $valueTarget, $limit, $filter, $currentPage;
    $currentSort = $_GET['sort'] ?? 'score';
    $currentDir = $_GET['dir'] ?? 'desc';
    
    $newDir = ($currentSort === $field && $currentDir === 'desc') ? 'asc' : 'desc';
    
    $params = [
        'v' => $valueTarget,
        'filter' => $filter,
        'limit' => $limit,
        'page' => $currentPage,
        'sort' => $field,
        'dir' => $newDir
    ];
    
    $url = '?' . http_build_query($params);
    $icon = '';
    if ($currentSort === $field) {
        $icon = $currentDir === 'desc' ? ' <i class="bi bi-arrow-down-short text-pink"></i>' : ' <i class="bi bi-arrow-up-short text-pink"></i>';
    } else {
        $icon = ' <i class="bi bi-arrow-down-up text-muted opacity-50 small"></i>';
    }
    
    return '<a href="' . htmlspecialchars($url) . '" class="text-decoration-none text-dark">' . htmlspecialchars($label) . $icon . '</a>';
}

use App\ValuesRepository;

$valuesRepo = new ValuesRepository($db);
$pages = $valuesRepo->getSitePages($site_id);

$fallbackCode = 'brand-value-' . preg_replace('/\s+/', '-', strtolower(trim((string)$valueTarget)));
$liveCounts = $valuesRepo->getLiveOccurrenceCounts($site_id, $valueTarget, $fallbackCode);

$pageScores = [];
$totalScore = 0;
$totalMatches = 0;
$totalOccurrences = 0;
$totalOccurrencesCore = 0;
$totalOccurrencesExpanded = 0;
$matchingPageCount = 0;
$gapCount = 0;

foreach ($pages as $p) {
    $metrics = $p['values_metrics'] ? json_decode($p['values_metrics'], true) : [];
    if (!is_array($metrics)) $metrics = [];
    
    $m = $metrics[$valueTarget] ?? null;
    
    // Handle both old flat format (numeric) and new object format
    $score = is_array($m) ? ($m['score'] ?? 0) : (is_numeric($m) ? $m : 0);
    
    // Fetch live active counts from the issues database
    $occurrencesCore = $liveCounts[$p['id']]['core'] ?? 0;
    $occurrencesExpanded = $liveCounts[$p['id']]['expanded'] ?? 0;
    $occurrences = $occurrencesCore + $occurrencesExpanded;

    // Dynamically scale distinct keyword matches based on active occurrences
    $matchesCore = $occurrencesCore > 0 ? (is_array($m) ? ($m['matches_core'] ?? 0) : 0) : 0;
    $matchesExpanded = $occurrencesExpanded > 0 ? (is_array($m) ? ($m['matches_expanded'] ?? 0) : 0) : 0;
    $matches = $matchesCore + $matchesExpanded;

    // If all occurrences are gone, the active score is 0
    if ($occurrences === 0) {
        $score = 0;
    }

    // Calculate coverage for sorting
    $cMatches = $matchesCore;
    $eMatches = $matchesExpanded;
    $weighted = $cMatches + ($eMatches * 0.5);
    $coveragePct = $totalPossible > 0 ? min(100, ($weighted / $totalPossible) * 100) : 0;

    $pData = [
        'id' => $p['id'],
        'url' => $p['url'],
        'score' => $score,
        'matches' => $matches,
        'matches_core' => $matchesCore,
        'matches_expanded' => $matchesExpanded,
        'occurrences_core' => $occurrencesCore,
        'occurrences_expanded' => $occurrencesExpanded,
        'occurrences' => $occurrences,
        'coverage_pct' => $coveragePct
    ];

    if ($score == 0) {
        $gapCount++;
        if ($filter === 'gaps') {
            $pageScores[] = $pData;
        }
    } else {
        if ($filter !== 'gaps') {
            $pageScores[] = $pData;
        }
    }

    if ($score > 0) {
        $matchingPageCount++;
        $totalScore += $score;
        $totalMatches += $matches;
        $totalOccurrences += $occurrences;
        $totalOccurrencesCore += $pData['occurrences_core'] ?? 0;
        $totalOccurrencesExpanded += $pData['occurrences_expanded'] ?? 0;
    }
}

// Server-side sort options of the complete recordset
$sort = $_GET['sort'] ?? 'score';
$dir = $_GET['dir'] ?? 'desc';

usort($pageScores, function($a, $b) use ($sort, $dir) {
    if ($sort === 'url') {
        $valA = parse_url($a['url'], PHP_URL_PATH) ?: '/';
        $valB = parse_url($b['url'], PHP_URL_PATH) ?: '/';
    } elseif ($sort === 'occurrences_core') {
        $valA = $a['occurrences_core'];
        $valB = $b['occurrences_core'];
    } elseif ($sort === 'occurrences_expanded') {
        $valA = $a['occurrences_expanded'];
        $valB = $b['occurrences_expanded'];
    } elseif ($sort === 'coverage') {
        $valA = $a['coverage_pct'];
        $valB = $b['coverage_pct'];
    } elseif ($sort === 'occurrences') {
        $valA = $a['occurrences'];
        $valB = $b['occurrences'];
    } else {
        $valA = $a['score'];
        $valB = $b['score'];
    }
    
    if ($valA == $valB) {
        // Fallback secondary sort by URL path
        return strcmp(parse_url($a['url'], PHP_URL_PATH) ?: '/', parse_url($b['url'], PHP_URL_PATH) ?: '/');
    }
    
    if (strtolower($dir) === 'asc') {
        return $valA <=> $valB;
    } else {
        return $valB <=> $valA;
    }
});

$avgScore = $matchingPageCount > 0 ? round($totalScore / $matchingPageCount, 1) : 0;

// Pagination
$totalFilteredPagesCount = count($pageScores);
$totalPagesCount = ceil($totalFilteredPagesCount / $limit);
$offset = ($currentPage - 1) * $limit;
$pageScoresPaged = array_slice($pageScores, $offset, $limit);

$breadcrumbs[] = ['label' => 'Brand Values', 'url' => "/site/$site_id/values/"];
$breadcrumbs[] = ['label' => $valueTarget];

require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../views/section_header.php'; 
require __DIR__ . '/../../includes/site_header.php'; 
?>

<div class="row mb-4">
    <div class="col-md-9">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <h5 class="card-title mb-0 fw-bold text-dark">
                        Value Definition: <span class="text-pink"><?= htmlspecialchars($valueTarget) ?></span>
                    </h5>
                    <a href="/site/<?= $site_id ?>/values/" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Back to Values</a>
                </div>
                
                <?php if ($valNotes): ?>
                    <p class="text-muted small mb-3"><?= htmlspecialchars($valNotes) ?></p>
                <?php endif; ?>

                <div class="bg-light rounded p-3">
                    <h6 class="text-uppercase text-muted small fw-bold mb-2">Dictionary Keywords</h6>
                    <div class="d-flex flex-wrap gap-2">
                        <?php if (!empty($dictionary[$valueTarget]['keywords'])): ?>
                            <?php foreach ($dictionary[$valueTarget]['keywords'] as $kw): ?>
                                <span class="badge bg-white text-dark border fw-normal"><?= htmlspecialchars($kw) ?></span>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span class="text-muted small italic">No explicit keywords defined.</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm border-0 text-center p-3 h-100 border-start border-4 border-pink" data-bs-toggle="tooltip" title="Average Page Resonance: The mean adherence score for this specific brand value across all pages where it was detected.">
            <div class="small text-muted mb-1">Average Resonance</div>
            <div class="display-5 fw-bold mb-0 text-pink"><?= $avgScore ?>%</div>
            <div class="progress mt-2" style="height: 4px;">
                <div class="progress-bar bg-pink" style="width: <?= min($avgScore, 100) ?>%"></div>
            </div>
        </div>
    </div>
</div>

<div class="row mb-4">
    <div class="col-md-6">
        <div class="card shadow-sm border-0 text-center p-3 h-100">
             <div class="small text-muted mb-1">Total Occurrences Tracked</div>
             <div class="h3 fw-bold mb-0 text-dark"><?= number_format($totalOccurrences) ?></div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm border-0 text-center p-3 h-100">
             <div class="small text-muted mb-1">Resonating Pages</div>
             <div class="h3 fw-bold mb-0 text-dark"><?= number_format($matchingPageCount) ?></div>
        </div>
    </div>
</div>



<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="p-3 border-bottom d-flex align-items-center justify-content-between bg-light">
            <div class="btn-group btn-group-sm">
                <?php
                $gapsUrl = '?' . http_build_query(array_merge($_GET, ['filter' => 'gaps', 'page' => 1]));
                $matchesUrl = '?' . http_build_query(array_merge($_GET, ['filter' => 'matches', 'page' => 1]));
                
                $totalPagesWithMetrics = $gapCount + $matchingPageCount;
                $gapPercentage = $totalPagesWithMetrics > 0 ? round(($gapCount / $totalPagesWithMetrics) * 100) : 0;
                ?>
                <a href="<?= htmlspecialchars($matchesUrl) ?>" class="btn btn-outline-primary <?= $filter === 'matches' ? 'active' : '' ?>">
                    Resonating Pages
                </a>
                <a href="<?= htmlspecialchars($gapsUrl) ?>" class="btn btn-outline-danger <?= $filter === 'gaps' ? 'active' : '' ?>">
                    Gap Analysis (<?= $gapPercentage ?>%)
                </a>
            </div>
            <div class="small text-muted">
                Showing <?= count($pageScores) ?> <?= $filter === 'gaps' ? 'non-matching' : 'matching' ?> pages.
            </div>
        </div>

        <?php if (empty($pageScores)): ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-info-circle fs-2 mb-3 d-block"></i>
                No pages found for the current filter.
            </div>
        <?php else: ?>
            <?php if ($filter === 'gaps' && !empty($dictionary[$valueTarget]['keywords'])): ?>
                <div class="alert alert-info m-3 mb-0 shadow-sm border-info d-flex align-items-start">
                    <i class="bi bi-lightbulb-fill text-info fs-4 me-3 mt-1"></i>
                    <div>
                        <h6 class="alert-heading fw-bold">Optimization Opportunity</h6>
                        <p class="mb-1">To instantly improve resonance on these pages, try weaving some of these keywords into the content naturally:</p>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <?php 
                            $injections = array_slice($dictionary[$valueTarget]['keywords'], 0, 5);
                            foreach ($injections as $kw): ?>
                                <span class="badge bg-white text-dark border"><?= htmlspecialchars($kw) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="p-2 bg-light border-bottom d-flex align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2 ps-3">
                    <span class="small text-muted text-nowrap">Rows:</span>
                    <select class="form-select form-select-sm" style="width: auto;" onchange="window.location.href='?limit='+this.value">
                        <?php foreach ([10, 25, 50, 100, 250] as $l): ?>
                            <option value="<?= $l ?>" <?= $limit == $l ? 'selected' : '' ?>><?= $l ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($totalPagesCount > 1): ?>
                <nav aria-label="Page navigation" class="pe-3">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=1&limit=<?= $limit ?>" aria-label="First">
                                <span aria-hidden="true">&laquo;&laquo;</span>
                            </a>
                        </li>
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $currentPage - 1 ?>&limit=<?= $limit ?>" aria-label="Previous">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
                        
                        <?php 
                        $startPage = max(1, $currentPage - 2);
                        $endPage = min($totalPagesCount, $currentPage + 2);
                        for ($i = $startPage; $i <= $endPage; $i++): 
                        ?>
                            <li class="page-item <?= $i == $currentPage ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?>&limit=<?= $limit ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>

                        <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $currentPage + 1 ?>&limit=<?= $limit ?>&filter=<?= $filter ?>" aria-label="Next">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                        <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $totalPagesCount ?>&limit=<?= $limit ?>&filter=<?= $filter ?>" aria-label="Last">
                                <span aria-hidden="true">&raquo;&raquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4"><?= getSortLink('url', 'Page Path') ?></th>
                            <th class="text-center" data-bs-toggle="tooltip" title="Direct matches against your explicit dictionary definitions."><?= getSortLink('occurrences_core', 'Resonance occurrence') ?></th>
                            <th class="text-center" data-bs-toggle="tooltip" title="Matches found via Thesaurus expansions."><?= getSortLink('occurrences_expanded', 'Resonance opportunity') ?></th>
                            <th class="text-center" data-bs-toggle="tooltip" title="Keyword Coverage: (Keyword Matches + 0.5 * Unique Synonym/Upgrade Matches) / Dictionary Size">
                                <?= getSortLink('coverage', 'Coverage') ?> <i class="bi bi-info-circle small ms-1"></i>
                            </th>
                            <th class="text-center"><?= getSortLink('occurrences', 'Total Occurrences') ?></th>
                            <th class="text-center" data-bs-toggle="tooltip" title="Resonance Score: Weighted keyword coverage (70%) + occurrence density (30%). Core matches weighed 1.0, Expanded matches weighted 0.5.">
                                <?= getSortLink('score', 'Resonance Score') ?> <i class="bi bi-info-circle small ms-1"></i>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pageScoresPaged as $ps): 
                            $vScore = $ps['score'];
                            $vClass = $vScore > 75 ? 'text-success' : ($vScore > 40 ? 'text-warning text-dark' : 'text-danger');
                            $vBg = $vScore > 75 ? 'bg-success' : ($vScore > 40 ? 'bg-warning' : 'bg-danger');
                        ?>
                        <tr>
                            <td class="ps-4">
                                <a href="/site/<?= $site_id ?>/values/<?= rawurlencode($valueTarget) ?>/<?= $ps['id'] ?>/" class="text-decoration-none fw-bold text-dark">
                                    <?= htmlspecialchars(parse_url($ps['url'], PHP_URL_PATH) ?: '/') ?>
                                </a>
                                <?php if (str_starts_with($ps['url'], 'JOURNEY:')): ?>
                                    <span class="badge bg-teal ms-2 pb-1">Journey</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($ps['occurrences_core'] !== null): ?>
                                    <?= number_format($ps['occurrences_core']) ?>
                                <?php else: ?>
                                    <span class="text-muted small" title="Re-scan required for breakdown">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($ps['occurrences_expanded'] !== null): ?>
                                    <span class="text-info"><?= number_format($ps['occurrences_expanded']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted small" title="Re-scan required for breakdown">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php
                                $cMatches = $ps['matches_core'] ?? 0;
                                $eMatches = $ps['matches_expanded'] ?? 0;
                                $weighted = $cMatches + ($eMatches * 0.5);
                                $coveragePct = $totalPossible > 0 ? min(100, ($weighted / $totalPossible) * 100) : 0;
                                $tooltipTxt = "Coverage formula: ($cMatches Keywords + ($eMatches Synonyms * 0.5)) / $totalPossible Dictionary Words";
                                ?>
                                <span data-bs-toggle="tooltip" title="<?= $tooltipTxt ?>">
                                    <?= round($coveragePct, 1) ?>%
                                </span>
                                <?php if ($vScore > 0 && $ps['matches'] == 0): ?>
                                    <div class="small text-info mt-1" data-bs-toggle="tooltip" title="Resonance derived from related terms and context (Thesaurus expansion).">
                                        <i class="bi bi-magic me-1"></i> Contextual
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center"><?= number_format($ps['occurrences']) ?></td>
                            <td class="text-center" style="width: 200px;">
                                <div class="d-flex align-items-center justify-content-center">
                                    <span class="fw-bold <?= $vClass ?> me-2" style="min-width: 45px;"><?= $vScore ?>%</span>
                                    <div class="progress flex-grow-1" style="height: 6px;">
                                        <div class="progress-bar <?= $vBg ?>" style="width: <?= min($vScore, 100) ?>%"></div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPagesCount > 1): ?>
            <div class="p-3 border-top d-flex justify-content-end">
                <nav aria-label="Page navigation bottom">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=1&limit=<?= $limit ?>" aria-label="First">
                                <span aria-hidden="true">&laquo;&laquo;</span>
                            </a>
                        </li>
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $currentPage - 1 ?>&limit=<?= $limit ?>" aria-label="Previous">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
                        
                        <?php 
                        $startPage = max(1, $currentPage - 2);
                        $endPage = min($totalPagesCount, $currentPage + 2);
                        for ($i = $startPage; $i <= $endPage; $i++): 
                        ?>
                            <li class="page-item <?= $i == $currentPage ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?>&limit=<?= $limit ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>

                        <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $currentPage + 1 ?>&limit=<?= $limit ?>&filter=<?= $filter ?>" aria-label="Next">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                        <li class="page-item <?= $currentPage >= $totalPagesCount ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $totalPagesCount ?>&limit=<?= $limit ?>&filter=<?= $filter ?>" aria-label="Last">
                                <span aria-hidden="true">&raquo;&raquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<div class="row mt-4 mb-4">
    <div class="col-12">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bold">Trend Analysis</h5>
                <small class="text-muted"><i class="bi bi-info-circle me-1"></i> Historical resonance and opportunity splits are only available from today onward.</small>
            </div>
            <div class="card-body">
                <canvas id="trendChart" height="80"></canvas>
            </div>
        </div>
    </div>
</div>

<?php
// Prepare Trend Chart Data
$chartLabels = [];
$occurrencesCoreData = [];
$occurrencesExpData = [];
$resonanceData = [];

$fallbackCode = 'brand-value-' . preg_replace('/\s+/', '-', strtolower(trim((string)$valueTarget)));
$historyData = $repo->getIssueHistory((int)$site_id, $fallbackCode);

foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    // Historical resonance and opportunity split were not tracked in DB previously
    $occurrencesCoreData[] = null;
    $occurrencesExpData[] = null;
    $resonanceData[] = null;
}

// Add Live Data
$chartLabels[] = 'Live';
$occurrencesCoreData[] = $totalOccurrencesCore;
$occurrencesExpData[] = $totalOccurrencesExpanded;
$resonanceData[] = $avgScore;

$chartDatasets = [
    [
        'label' => 'Average Resonance (%)',
        'data' => $resonanceData,
        'borderColor' => '#e83e8c', // Pink
        'backgroundColor' => 'rgba(232, 62, 140, 0.1)',
        'yAxisID' => 'y',
        'tension' => 0.4,
        'spanGaps' => true,
        'borderWidth' => 3,
        'pointRadius' => 4,
        'fill' => true
    ],
    [
        'label' => 'Resonance occurrence',
        'data' => $occurrencesCoreData,
        'borderColor' => '#0dcaf0', // Cyan
        'backgroundColor' => 'transparent',
        'yAxisID' => 'y1',
        'tension' => 0.4,
        'spanGaps' => true,
        'borderWidth' => 2,
        'borderDash' => [5, 5]
    ],
    [
        'label' => 'Resonance opportunity',
        'data' => $occurrencesExpData,
        'borderColor' => '#fd7e14', // Orange
        'backgroundColor' => 'transparent',
        'yAxisID' => 'y1',
        'tension' => 0.4,
        'spanGaps' => true,
        'borderWidth' => 2,
        'borderDash' => [5, 5]
    ]
];
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('trendChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: <?= json_encode($chartDatasets) ?>
        },
        options: {
            responsive: true,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            scales: {
                y: {
                    type: 'linear',
                    display: true,
                    position: 'left',
                    title: { display: true, text: 'Resonance Score (%)' },
                    min: 0,
                    max: 100
                },
                y1: {
                    type: 'linear',
                    display: true,
                    position: 'right',
                    title: { display: true, text: 'Occurrences' },
                    grid: { drawOnChartArea: false },
                    min: 0
                }
            }
        }
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
