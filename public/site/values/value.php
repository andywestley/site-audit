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
        'coverage_pct' => $coveragePct,
        'potential_lift' => max(0, 100 - (int)$score)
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
$rescan_page_ids = !empty($pageScores) ? array_column($pageScores, 'id') : [];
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

            <div class="p-2 bg-light border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2 ps-3">
                    <div class="input-group input-group-sm position-relative" style="width: 260px;">
                        <span class="input-group-text bg-white text-muted border-end-0">
                            <i class="bi bi-search"></i>
                        </span>
                        <input type="text" id="valueUrlFilter" class="form-control form-control-sm border-start-0 pe-4" placeholder="Filter URL (plain or /regex/)..." aria-label="Filter pages by URL">
                        <button type="button" id="btnClearValueUrlFilter" class="btn btn-link text-muted position-absolute end-0 top-50 translate-middle-y me-1 p-0 text-decoration-none d-none" style="z-index: 5;" aria-label="Clear filter">
                            <i class="bi bi-x-circle-fill"></i>
                        </button>
                    </div>
                    <div class="vr mx-1"></div>
                    <span class="small text-muted text-nowrap">Rows:</span>
                    <select class="form-select form-select-sm" style="width: auto;" id="js-rows-limit" onchange="changeLimit(this.value)">
                        <?php foreach ([10, 25, 50, 100, 250] as $l): ?>
                            <option value="<?= $l ?>" <?= $limit == $l ? 'selected' : '' ?>><?= $l ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="d-flex align-items-center gap-2 pe-3">
                    <nav aria-label="Page navigation" id="js-pagination-top">
                        <!-- Dynamic -->
                    </nav>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4" id="th-url" onclick="sortBy('url')" style="cursor: pointer;">Page Path <i class="bi bi-arrow-down-up text-muted opacity-50 small align-middle"></i></th>
                            <th class="text-center" id="th-core" onclick="sortBy('occurrences_core')" style="cursor: pointer;">Resonance occurrence <i class="bi bi-arrow-down-up text-muted opacity-50 small align-middle"></i></th>
                            <th class="text-center" id="th-expanded" onclick="sortBy('occurrences_expanded')" style="cursor: pointer;">Resonance opportunity <i class="bi bi-arrow-down-up text-muted opacity-50 small align-middle"></i></th>
                            <th class="text-center" id="th-coverage" onclick="sortBy('coverage')" style="cursor: pointer;">Coverage <i class="bi bi-info-circle small ms-1"></i> <i class="bi bi-arrow-down-up text-muted opacity-50 small align-middle"></i></th>
                            <th class="text-center" id="th-total" onclick="sortBy('occurrences')" style="cursor: pointer;">Total Occurrences <i class="bi bi-arrow-down-up text-muted opacity-50 small align-middle"></i></th>
                            <th class="text-center" id="th-score" onclick="sortBy('score')" style="cursor: pointer;">Resonance Score <i class="bi bi-info-circle small ms-1"></i> <i class="bi bi-arrow-down-up text-muted opacity-50 small align-middle"></i></th>
                            <th class="text-center" id="th-lift" onclick="sortBy('potential_lift')" style="cursor: pointer;">Potential Lift <i class="bi bi-info-circle text-muted ms-1 small" data-bs-toggle="tooltip" data-bs-placement="top" title="Maximum resonance score improvement available for this page by aligning with all core and expanded target keywords."></i> <i class="bi bi-arrow-down-up text-muted opacity-50 small align-middle"></i></th>
                        </tr>
                    </thead>
                    <tbody id="js-table-body">
                        <!-- Dynamic Rows -->
                    </tbody>
                </table>
            </div>

            <div class="p-3 border-top d-flex justify-content-end" id="js-pagination-bottom">
                <!-- Dynamic -->
            </div>

            <script>
            (function() {
                const pageScores = <?= json_encode($pageScores) ?>;
                const siteId = <?= json_encode($site_id) ?>;
                const valueTarget = <?= json_encode($valueTarget) ?>;
                const totalPossible = <?= json_encode($totalPossible) ?>;
                const filter = <?= json_encode($filter) ?>;

                let currentSort = 'score';
                let currentDir = 'desc';
                let currentPage = 1;
                let currentLimit = <?= $limit ?>;
                let searchQuery = '';

                function getUrlPath(url) {
                    if (url.startsWith('JOURNEY:')) return url;
                    try {
                        return new URL(url).pathname || '/';
                    } catch(e) {
                        return url;
                    }
                }

                function getFilteredData() {
                    if (!searchQuery) return pageScores;
                    return pageScores.filter(ps => {
                        const path = getUrlPath(ps.url);
                        return (typeof matchUrlFilter === 'function')
                            ? (matchUrlFilter(path, searchQuery) || matchUrlFilter(ps.url, searchQuery))
                            : (path.toLowerCase().includes(searchQuery.toLowerCase()) || ps.url.toLowerCase().includes(searchQuery.toLowerCase()));
                    });
                }

                function renderTable() {
                    const activeRecords = getFilteredData();

                    // Sort filtered recordset
                    activeRecords.sort((a, b) => {
                        let valA, valB;
                        if (currentSort === 'url') {
                            valA = getUrlPath(a.url);
                            valB = getUrlPath(b.url);
                        } else {
                            valA = a[currentSort] !== undefined ? a[currentSort] : 0;
                            valB = b[currentSort] !== undefined ? b[currentSort] : 0;
                        }

                        if (valA === valB) {
                            return getUrlPath(a.url).localeCompare(getUrlPath(b.url));
                        }

                        if (currentDir === 'asc') {
                            return valA > valB ? 1 : -1;
                        } else {
                            return valA < valB ? 1 : -1;
                        }
                    });

                    // Slice for pagination
                    const totalCount = activeRecords.length;
                    const totalPages = Math.ceil(totalCount / currentLimit);
                    if (currentPage > totalPages && totalPages > 0) currentPage = totalPages;
                    if (currentPage < 1) currentPage = 1;
                    const offset = (currentPage - 1) * currentLimit;
                    const pagedData = activeRecords.slice(offset, offset + currentLimit);

                    // Render rows
                    const tbody = document.getElementById('js-table-body');
                    tbody.innerHTML = '';

                    if (pagedData.length === 0) {
                        const tr = document.createElement('tr');
                        tr.innerHTML = `<td colspan="7" class="text-center py-4 text-muted bg-light"><i class="bi bi-funnel me-2"></i>No pages match the filter "${escapeHtml(searchQuery)}"</td>`;
                        tbody.appendChild(tr);
                    } else {
                        pagedData.forEach(ps => {
                            const vScore = ps.score;
                            const vClass = vScore > 75 ? 'text-success' : (vScore > 40 ? 'text-warning text-dark' : 'text-danger');
                            const vBg = vScore > 75 ? 'bg-success' : (vScore > 40 ? 'bg-warning' : 'bg-danger');

                            const cMatches = ps.matches_core || 0;
                            const eMatches = ps.matches_expanded || 0;
                            const tooltipTxt = `Coverage formula: (${cMatches} Keywords + (${eMatches} Synonyms * 0.5)) / ${totalPossible} Dictionary Words`;

                            const isJourney = ps.url.startsWith('JOURNEY:');
                            const displayPath = getUrlPath(ps.url);

                            const tr = document.createElement('tr');
                            tr.innerHTML = `
                                <td class="ps-4">
                                    <a href="/site/${siteId}/values/${encodeURIComponent(valueTarget)}/${ps.id}/" class="text-decoration-none fw-bold text-dark">
                                        ${escapeHtml(displayPath)}
                                    </a>
                                    ${isJourney ? '<span class="badge bg-teal ms-2 pb-1">Journey</span>' : ''}
                                </td>
                                <td class="text-center">
                                    ${ps.occurrences_core.toLocaleString()}
                                </td>
                                <td class="text-center">
                                    <span class="text-info">${ps.occurrences_expanded.toLocaleString()}</span>
                                </td>
                                <td class="text-center">
                                    <span data-bs-toggle="tooltip" title="${escapeHtml(tooltipTxt)}">
                                        ${ps.coverage_pct.toFixed(1)}%
                                    </span>
                                </td>
                                <td class="text-center">${ps.occurrences.toLocaleString()}</td>
                                <td class="text-center" style="width: 180px;">
                                    <div class="d-flex align-items-center justify-content-center">
                                        <span class="fw-bold ${vClass} me-2" style="min-width: 45px;">${vScore}%</span>
                                        <div class="progress flex-grow-1" style="height: 6px;">
                                            <div class="progress-bar ${vBg}" style="width: ${Math.min(vScore, 100)}%"></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-center">
                                    ${ps.potential_lift > 0 ? `<span class="text-success fw-bold">+${ps.potential_lift}%</span>` : '<span class="text-muted small">-</span>'}
                                </td>
                            `;
                            tbody.appendChild(tr);
                        });
                    }
                        const vBg = vScore > 75 ? 'bg-success' : (vScore > 40 ? 'bg-warning' : 'bg-danger');

                        const cMatches = ps.matches_core || 0;
                        const eMatches = ps.matches_expanded || 0;
                        const tooltipTxt = `Coverage formula: (${cMatches} Keywords + (${eMatches} Synonyms * 0.5)) / ${totalPossible} Dictionary Words`;

                        const isJourney = ps.url.startsWith('JOURNEY:');
                        const displayPath = getUrlPath(ps.url);

                        const tr = document.createElement('tr');
                        tr.innerHTML = `
                            <td class="ps-4">
                                <a href="/site/${siteId}/values/${encodeURIComponent(valueTarget)}/${ps.id}/" class="text-decoration-none fw-bold text-dark">
                                    ${escapeHtml(displayPath)}
                                </a>
                                ${isJourney ? '<span class="badge bg-teal ms-2 pb-1">Journey</span>' : ''}
                            </td>
                            <td class="text-center">
                                ${ps.occurrences_core.toLocaleString()}
                            </td>
                            <td class="text-center">
                                <span class="text-info">${ps.occurrences_expanded.toLocaleString()}</span>
                            </td>
                            <td class="text-center">
                                <span data-bs-toggle="tooltip" title="${escapeHtml(tooltipTxt)}">
                                    ${ps.coverage_pct.toFixed(1)}%
                                </span>
                            </td>
                            <td class="text-center">${ps.occurrences.toLocaleString()}</td>
                            <td class="text-center" style="width: 180px;">
                                <div class="d-flex align-items-center justify-content-center">
                                    <span class="fw-bold ${vClass} me-2" style="min-width: 45px;">${vScore}%</span>
                                    <div class="progress flex-grow-1" style="height: 6px;">
                                        <div class="progress-bar ${vBg}" style="width: ${Math.min(vScore, 100)}%"></div>
                                    </div>
                                </div>
                            </td>
                            <td class="text-center">
                                ${ps.potential_lift > 0 ? `<span class="text-success fw-bold">+${ps.potential_lift}%</span>` : '<span class="text-muted small">-</span>'}
                            </td>
                        `;
                        tbody.appendChild(tr);
                    });

                    // Reinitialize tooltips
                    if (typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
                        const tooltipTriggerList = [].slice.call(tbody.querySelectorAll('[data-bs-toggle="tooltip"]'));
                        tooltipTriggerList.map(function (tooltipTriggerEl) {
                            return new bootstrap.Tooltip(tooltipTriggerEl);
                        });
                    }

                    // Render showing text
                    const showingText = document.querySelector('.btn-group.btn-group-sm').parentElement.nextElementSibling;
                    if (showingText) {
                        showingText.textContent = `Showing ${totalCount} ${filter === 'gaps' ? 'non-matching' : 'matching'} pages.`;
                    }

                    // Render paginations
                    renderPagination('js-pagination-top', totalPages);
                    renderPagination('js-pagination-bottom', totalPages);
                }

                function escapeHtml(text) {
                    const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
                    return String(text).replace(/[&<>"']/g, m => map[m]);
                }

                function renderPagination(containerId, totalPages) {
                    const container = document.getElementById(containerId);
                    if (!container) return;
                    container.innerHTML = '';

                    if (totalPages <= 1) return;

                    const ul = document.createElement('ul');
                    ul.className = 'pagination pagination-sm mb-0';

                    // First & Prev
                    ul.innerHTML += `
                        <li class="page-item ${currentPage <= 1 ? 'disabled' : ''}">
                            <a class="page-link" href="#" aria-label="First" data-page="1">
                                <span aria-hidden="true">&laquo;&laquo;</span>
                            </a>
                        </li>
                        <li class="page-item ${currentPage <= 1 ? 'disabled' : ''}">
                            <a class="page-link" href="#" aria-label="Previous" data-page="${currentPage - 1}">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
                    `;

                    // Pages
                    const startPage = Math.max(1, currentPage - 2);
                    const endPage = Math.min(totalPages, currentPage + 2);
                    for (let i = startPage; i <= endPage; i++) {
                        ul.innerHTML += `
                            <li class="page-item ${i === currentPage ? 'active' : ''}">
                                <a class="page-link" href="#" data-page="${i}">${i}</a>
                            </li>
                        `;
                    }

                    // Next & Last
                    ul.innerHTML += `
                        <li class="page-item ${currentPage >= totalPages ? 'disabled' : ''}">
                            <a class="page-link" href="#" aria-label="Next" data-page="${currentPage + 1}">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                        <li class="page-item ${currentPage >= totalPages ? 'disabled' : ''}">
                            <a class="page-link" href="#" aria-label="Last" data-page="${totalPages}">
                                <span aria-hidden="true">&raquo;&raquo;</span>
                            </a>
                        </li>
                    `;

                    // Wire up events
                    ul.querySelectorAll('.page-link').forEach(link => {
                        link.addEventListener('click', function(e) {
                            e.preventDefault();
                            const targetPage = parseInt(this.getAttribute('data-page'));
                            if (!isNaN(targetPage) && targetPage > 0 && targetPage <= totalPages) {
                                currentPage = targetPage;
                                renderTable();
                            }
                        });
                    });

                    container.appendChild(ul);
                }

                window.changeLimit = function(limit) {
                    currentLimit = parseInt(limit) || 25;
                    currentPage = 1;
                    renderTable();
                };

                window.sortBy = function(field) {
                    if (currentSort === field) {
                        currentDir = currentDir === 'desc' ? 'asc' : 'desc';
                    } else {
                        currentSort = field;
                        currentDir = 'desc';
                    }
                    currentPage = 1;
                    updateHeaderIcons();
                    renderTable();
                };

                function updateHeaderIcons() {
                    const headers = {
                        url: document.getElementById('th-url'),
                        occurrences_core: document.getElementById('th-core'),
                        occurrences_expanded: document.getElementById('th-expanded'),
                        coverage: document.getElementById('th-coverage'),
                        occurrences: document.getElementById('th-total'),
                        score: document.getElementById('th-score')
                    };

                    for (const [key, el] of Object.entries(headers)) {
                        if (!el) continue;
                        const iconEl = el.querySelector('i');
                        if (!iconEl) continue;
                        
                        if (key === currentSort) {
                            iconEl.className = currentDir === 'desc' ? 'bi bi-arrow-down-short text-pink fs-5 align-middle' : 'bi bi-arrow-up-short text-pink fs-5 align-middle';
                            iconEl.style.opacity = '1';
                        } else {
                            iconEl.className = 'bi bi-arrow-down-up text-muted opacity-50 small align-middle';
                            iconEl.style.opacity = '0.5';
                        }
                    }
                }

                // Wire up URL search & regex filter
                const urlFilterInput = document.getElementById('valueUrlFilter');
                const clearFilterBtn = document.getElementById('btnClearValueUrlFilter');

                if (urlFilterInput) {
                    urlFilterInput.addEventListener('input', function(e) {
                        searchQuery = e.target.value.trim();
                        currentPage = 1;
                        if (clearFilterBtn) {
                            clearFilterBtn.classList.toggle('d-none', !searchQuery);
                        }
                        renderTable();
                    });
                }

                if (clearFilterBtn) {
                    clearFilterBtn.addEventListener('click', function() {
                        if (urlFilterInput) {
                            urlFilterInput.value = '';
                            urlFilterInput.focus();
                        }
                        searchQuery = '';
                        currentPage = 1;
                        clearFilterBtn.classList.add('d-none');
                        renderTable();
                    });
                }

                // Initial render
                updateHeaderIcons();
                renderTable();
            })();
            </script>
        <?php endif; ?>
    </div>
</div>

<div class="row mt-4 mb-4">
    <div class="col-12">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white py-3">
                <span class="fw-bold text-muted d-block mb-1">Historical Resonance Trend: <?= htmlspecialchars($valueTarget) ?></span>
                <small class="text-muted d-block fw-normal" style="font-size: 0.85rem; line-height: 1.4;">This chart tracks the site-wide average resonance score and core/opportunity occurrence count for this specific brand value across all pages over time.</small>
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
    // Historical resonance and opportunity split were not tracked in DB previously, map total to core
    $occurrencesCoreData[] = (int)$h['instance_count'];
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
