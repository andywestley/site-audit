<?php
/**
 * Site Overview Component.
 *
 * Dashboard view providing a high-level summary of a site's 
 * accessibility health using the Trinity scoring model.
 * 
 * @package Site Audit\UI\Views
 * @author  Site Audit
 */
?>
<div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h2 class="h5 mb-0">Site health overview</h2>
    <div class="d-flex align-items-center gap-2">
        <!-- Omni Score Hero Pill -->
        <div class="d-flex align-items-center bg-light border rounded px-3 py-1 shadow-sm" style="cursor: pointer; transition: all 0.2s;" data-bs-toggle="modal" data-bs-target="#compositeScoreModal" title="Click to view Omni-Score composite model">
            <i class="bi bi-cpu text-indigo fs-5 me-2"></i>
            <div>
                <div class="text-muted fw-semibold" style="font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.04em;">Omni Health Score</div>
                <div class="d-flex align-items-baseline gap-1">
                    <span class="h6 mb-0 fw-bold <?= ($dashUnified >= 80) ? 'text-success' : (($dashUnified >= 50) ? 'text-warning' : 'text-danger') ?>">
                        <?= $dashUnified ?? '--' ?>
                    </span>
                    <span class="text-muted small" style="font-size: 0.65rem;">/ 100</span>
                </div>
            </div>
        </div>
        <!-- Accessibility Score Hero Pill -->
        <div class="d-flex align-items-center bg-light border rounded px-3 py-1 shadow-sm" style="cursor: pointer; transition: all 0.2s;" data-bs-toggle="modal" data-bs-target="#accessibilityScoreModal" title="Click to view Accessibility Score formula & weights">
            <i class="bi bi-universal-access text-primary fs-5 me-2"></i>
            <div>
                <div class="d-flex align-items-center gap-1">
                    <span class="text-muted fw-semibold" style="font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.04em;">Accessibility Score</span>
                    <?php if (!empty($wcag3Data['bronze_eligible'])): ?>
                        <span class="badge rounded-pill" style="background-color: #cd7f32; font-size: 0.55rem;"><i class="bi bi-award-fill"></i> Bronze</span>
                    <?php endif; ?>
                </div>
                <div class="d-flex align-items-baseline gap-1">
                    <span class="h6 mb-0 fw-bold <?= ($dashAccessibilityScore >= 80) ? 'text-success' : (($dashAccessibilityScore >= 50) ? 'text-warning' : 'text-danger') ?>">
                        <?= $dashAccessibilityScore ?? '--' ?>
                    </span>
                    <span class="text-muted small" style="font-size: 0.65rem;">/ 100</span>
                </div>
            </div>
        </div>
    </div>
</div>
<div class="card-body p-4">
    <?php if (!empty($activeScanProgress)): ?>
        <div class="alert alert-info border-0 shadow-sm d-flex align-items-center justify-content-between mb-4">
            <div class="d-flex align-items-center">
                <div class="spinner-border spinner-border-sm text-info me-3" role="status"></div>
                <div>
                    <strong>Site Scan in Progress:</strong>
                    <span><?= number_format($activeScanProgress['scanned']) ?> of <?= number_format($activeScanProgress['total']) ?> pages completed (<?= $activeScanProgress['percent'] ?>%).</span>
                    <span class="text-muted small ms-2 d-none d-lg-inline">Live metrics update seamlessly as pages complete.</span>
                </div>
            </div>
            <div style="min-width: 140px;" class="ms-3 d-none d-md-block">
                <div class="progress" style="height: 8px;">
                    <div class="progress-bar progress-bar-striped progress-bar-animated bg-info" style="width: <?= $activeScanProgress['percent'] ?>%"></div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- ROW 1: ENGINE BREAKDOWN SUMMARY -->
    <div class="row g-4 mb-5">
        <div class="col-12">
            <div class="card border-0 shadow-sm bg-light">
                <div class="card-header bg-white border-bottom-0 pt-3">
                    <h2 class="h6 fw-bold mb-0 text-muted small text-uppercase">Scan Quality Summary</h2>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bg-white">
                                <tr>
                                    <th class="ps-4 border-0">Scanning Engine</th>
                                    <th class="text-center border-0">Unique Issues</th>
                                    <th class="text-center border-0">Total Instances</th>
                                    <th class="text-center border-0">Pages Affected</th>
                                    <th class="text-center border-0 pe-4">Score</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                    $engines_ui = [];
                                    if (($site['engines_static'] ?? 1) == 1) {
                                        $engines_ui[] = ['id' => 'static',    'label' => 'Static accessibility', 'color' => '#dc3545', 'snap' => $staticSnapshot,    'stats' => $staticStats, 'url' => "/site/$site_id/static/", 'modal' => '#staticScoreModal'];
                                    }
                                    if (($site['engines_heuristics'] ?? 1) == 1) {
                                        $engines_ui[] = ['id' => 'heuristic', 'label' => 'Heuristic accessibility', 'color' => '#fd7e14', 'snap' => $heuristicSnapshot, 'stats' => $heuristicStats, 'url' => "/site/$site_id/heuristics/", 'modal' => '#heuristicScoreModal'];
                                    }
                                    if (($site['engines_journey'] ?? 1) == 1) {
                                        $engines_ui[] = ['id' => 'journey',   'label' => 'Journey accessibility',      'color' => '#198754', 'snap' => $journeySnapshot,   'stats' => $journeyStats, 'url' => "/site/$site_id/journeys/", 'modal' => '#journeyScoreModal'];
                                    }
                                    
                                    if (($site['engines_lighthouse'] ?? 1) == 1) {
                                        $engines_ui[] = ['id' => 'insights',  'label' => 'Lighthouse insights',   'color' => '#212529', 'snap' => $insightSnapshot,   'stats' => $insightStats, 'url' => "/site/$site_id/insights/", 'modal' => '#insightsScoreModal'];
                                    }
                                    if (($site['engines_metadata'] ?? 1) == 1) {
                                        $engines_ui[] = ['id' => 'metadata',  'label' => 'Metadata and social insights',       'color' => '#0dcaf0', 'snap' => $metadataSnapshot,  'stats' => $metadataStats, 'url' => "/site/$site_id/metadata/", 'modal' => '#metadataScoreModal'];
                                    }
                                    if (($site['engines_content'] ?? 1) == 1) {
                                        $engines_ui[] = ['id' => 'content',   'label' => 'Content insights',  'color' => '#6610f2', 'snap' => $contentSnapshot,   'stats' => $contentStats, 'url' => "/site/$site_id/content/", 'modal' => '#contentScoreModal'];
                                    }
                                    if ($eNeuro) {
                                        $engines_ui[] = ['id' => 'neurodivergence', 'label' => 'Neurodivergent accessibility', 'color' => '#17a2b8', 'snap' => $neurodivergenceSnapshot, 'stats' => $neurodivergenceStats, 'url' => "/site/$site_id/neurodivergence/", 'modal' => '#neuroScoreModal'];
                                    }
                                    if (($site['engines_coga'] ?? 1) == 1) {
                                        $engines_ui[] = ['id' => 'coga', 'label' => 'Cognitive accessibility', 'color' => '#0dcaf0', 'snap' => $cogaSnapshot, 'stats' => $cogaStats, 'url' => "/site/$site_id/coga/", 'modal' => '#cogaScoreModal'];
                                    }
                                    if (($site['engines_ux'] ?? 1) == 1) {
                                        $engines_ui[] = ['id' => 'ux', 'label' => 'UX Heuristics', 'color' => '#6c757d', 'snap' => $uxSnapshot, 'stats' => $uxStats, 'url' => "/site/$site_id/ux/", 'modal' => '#uxScoreModal'];
                                    }
                                    if (($site['values_enabled'] ?? 1) == 1) {
                                        $engines_ui[] = ['id' => 'values',    'label' => 'Brand values resonance', 'color' => '#d63384', 'snap' => $valuesSnapshot ?? [], 'stats' => $valuesStats ?? [], 'url' => "/site/$site_id/values/", 'modal' => '#valuesScoreModal'];
                                    }

                                    $grandTotalUnique = 0;
                                    $grandTotalInstances = 0;

                                    foreach ($engines_ui as $e): 
                                        $snap = $e['snap'];
                                        $stats = $e['stats'];
                                        $uniqueCount = $snap['total_unique_issues'] ?? 0;
                                        $instanceCount = $snap['total_issues'] ?? 0;
                                        $grandTotalUnique += $uniqueCount;
                                        $grandTotalInstances += $instanceCount;
                                        
                                        $score = $stats['score'] ?? null;
                                        $scoreClass = ($score !== null) ? ($score >= 80 ? 'text-success' : ($score >= 50 ? 'text-warning' : 'text-danger')) : 'text-muted opacity-50';
                                ?>
                                <tr>
                                    <td class="ps-4 py-3">
                                        <div class="d-flex align-items-center">
                                            <div class="rounded-circle me-3" aria-hidden="true" style="width: 10px; height: 10px; background-color: <?= $e['color'] ?>;"></div>
                                            <a href="<?= $e['url'] ?>" class="text-decoration-none text-dark fw-medium engine-link">
                                                <?= $e['label'] ?>
                                            </a>
                                        </div>
                                    </td>
                                    <td class="text-center fw-bold h4 mb-0"><?= $e['id'] === 'values' ? ($stats['total_matches'] ?? 0) : $uniqueCount ?></td>
                                    <td class="text-center text-muted"><?= $e['id'] === 'values' ? number_format($stats['total_occurrences'] ?? 0) : number_format($instanceCount) ?></td>
                                    <td class="text-center">
                                        <span class="small text-muted">
                                            <?= ($e['id'] === 'journey' ? number_format($snap['pages_affected'] ?? 0) . ' Journeys' : number_format($e['id'] === 'values' ? ($stats['resonating_pages'] ?? ($snap['pages_affected'] ?? 0)) : ($snap['pages_affected'] ?? 0)) . ' Pages') ?>
                                        </span>
                                    </td>
                                    <td class="text-center pe-4">
                                        <div class="fw-bold h5 mb-0 <?= $scoreClass ?? '' ?>" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="<?= $e['modal'] ?>" title="Analysis Engine Score (<?= $score ?? '--' ?>)">
                                            <?= $score ?? '--' ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot class="bg-white border-top">
                                <tr class="fw-bold">
                                    <td class="ps-4 py-3">SITE TOTALS</td>
                                    <td class="text-center h3 mb-0 py-3"><?= $grandTotalUnique ?></td>
                                    <td class="text-center text-muted py-3"><?= number_format($grandTotalInstances) ?></td>
                                    <td class="text-center py-3">
                                        <?= number_format($totalAffectedPages ?? 0) ?> Pages / <?= number_format($journeySnapshot['pages_affected'] ?? 0) ?> Journeys
                                    </td>
                                    <td class="text-center pe-4 py-3">
                                        <div class="d-flex justify-content-center gap-3">
                                            <div class="d-flex flex-column align-items-center" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#compositeScoreModal" title="Omni Health Score (Click for breakdown)">
                                                <div class="h3 mb-0 fw-bold <?= ($dashUnified >= 80) ? 'text-success' : (($dashUnified >= 50) ? 'text-warning' : 'text-danger') ?>"><?= $dashUnified ?? 0 ?></div>
                                                <span class="badge bg-secondary mt-1"><i class="bi bi-cpu me-1"></i>Omni-Score</span>
                                            </div>
                                            <div class="border-start ps-3 d-flex flex-column align-items-center" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#accessibilityScoreModal" title="Dedicated Accessibility Score (Click for breakdown)">
                                                <div class="h3 mb-0 fw-bold <?= ($dashAccessibilityScore >= 80) ? 'text-success' : (($dashAccessibilityScore >= 50) ? 'text-warning' : 'text-danger') ?>">
                                                    <?= $dashAccessibilityScore ?? 0 ?>
                                                </div>
                                                <div class="d-flex align-items-center gap-1 mt-1">
                                                    <span class="badge bg-primary"><i class="bi bi-universal-access me-1"></i>Accessibility</span>
                                                    <?php if (!empty($wcag3Data['bronze_eligible'])): ?>
                                                        <span class="badge rounded-pill" style="background-color: #cd7f32; font-size: 0.65rem;" title="WCAG 3 Bronze Eligible"><i class="bi bi-award-fill"></i> Bronze</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- WCAG 3.0 DRAFT READINESS -->
    <div class="row g-4 mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm" style="background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);">
                <div class="card-header bg-transparent border-0 pt-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h2 class="h6 fw-bold mb-0 text-muted small text-uppercase">WCAG 3.0 (Working Draft) Readiness</h2>
                        <div class="text-muted" style="font-size: 0.72rem;">
                            Multi-engine outcome preview (<?= !empty($wcag3Data['engines_included']) ? htmlspecialchars(implode(', ', $wcag3Data['engines_included'])) : 'static' ?>) &bull; Coexists with WCAG 2.2 AA
                        </div>
                    </div>
                    <span class="badge bg-secondary-soft text-secondary border small">WORKING DRAFT</span>
                </div>
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-md-3 text-center border-end">
                            <div class="display-4 fw-bold text-primary mb-0"><?= $wcag3Data['average_score'] ?></div>
                            <div class="text-muted small text-uppercase fw-bold">Avg Outcome Score</div>
                            <div class="text-muted mt-1" style="font-size: 0.7rem;">
                                Foundational: <strong><?= $wcag3Data['foundational_score'] ?? $wcag3Data['average_score'] ?></strong> |
                                Supplemental: <strong><?= $wcag3Data['supplemental_score'] ?? $wcag3Data['average_score'] ?></strong> |
                                Assertions: <strong><?= (int)($wcag3Data['assertions_verified'] ?? 0) ?>/<?= (int)($wcag3Data['assertions_total'] ?? 5) ?></strong>
                            </div>
                            <div class="mt-2">
                                <?php if (!empty($wcag3Data['critical_error_count'])): ?>
                                    <span class="badge bg-danger text-white">BLOCKED (<?= (int)$wcag3Data['critical_error_count'] ?> CRITICAL)</span>
                                <?php elseif (!empty($wcag3Data['gold_eligible'])): ?>
                                    <span class="badge text-dark" style="background-color: #ffd700;">GOLD ELIGIBLE</span>
                                <?php elseif (!empty($wcag3Data['silver_eligible'])): ?>
                                    <span class="badge text-dark" style="background-color: #c0c0c0;">SILVER ELIGIBLE</span>
                                <?php elseif ($wcag3Data['bronze_eligible']): ?>
                                    <span class="badge bg-bronze text-white" style="background-color: #8c4f10;">BRONZE ELIGIBLE</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-muted border">BELOW BRONZE</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-9">
                            <?php if (!empty($wcag3Data['critical_errors'])): ?>
                                <div class="alert alert-danger py-2 px-3 mb-2 small">
                                    <strong>Critical Error Gate:</strong> Bronze eligibility is blocked by:
                                    <?php
                                        $blockerLabels = array_map(
                                            fn($e) => htmlspecialchars($e['outcome'] . ' (' . $e['code'] . ' x' . $e['count'] . ')'),
                                            array_slice($wcag3Data['critical_errors'], 0, 4)
                                        );
                                        echo implode(', ', $blockerLabels);
                                    ?>
                                </div>
                            <?php endif; ?>
                            <div class="row g-2">
                                <?php foreach($wcag3Data['category_scores'] as $cat => $score): ?>
                                <div class="col-6 col-md-3">
                                    <div class="p-2 bg-white rounded border text-center h-100 d-flex flex-column justify-content-center">
                                        <div class="fw-bold <?= $score >= 3.5 ? 'text-success' : ($score >= 2.0 ? 'text-warning' : 'text-danger') ?>"><?= $score ?></div>
                                        <div class="text-muted" style="font-size: 0.65rem; text-transform: uppercase;"><?= htmlspecialchars($cat) ?></div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ROW 3: HISTORY CHART & SCORING ALGORITHM -->
    <div class="row g-4 mb-4">
        <!-- Site History & Progression Chart -->
        <div class="col-lg-8">
            <div class="card border shadow-sm h-100">
                <div class="card-header bg-white border-bottom-0 pb-2 pt-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div>
                            <h2 class="h6 fw-bold mb-0 text-muted small text-uppercase"><i class="bi bi-graph-up text-primary me-2"></i>Site History & Progression</h2>
                            <small class="text-muted" style="font-size: 0.75rem;">
                                Range: <span class="fw-semibold text-dark"><?= !empty($fromDate) ? date('M d, Y', strtotime($fromDate)) : 'All recorded' ?></span> to <span class="fw-semibold text-dark"><?= date('M d, Y', strtotime($toDate)) ?></span>
                            </small>
                        </div>
                        <ul class="nav nav-pills bg-light rounded p-1" id="trendTabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active btn-sm py-1 px-3 fw-bold text-uppercase rounded" id="scores-tab" data-bs-toggle="pill" data-bs-target="#scores-trend-pane" type="button" role="tab" aria-controls="scores-trend-pane" aria-selected="true" style="font-size: 0.7rem; letter-spacing: 0.05em;">Scores Trend</button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link btn-sm py-1 px-3 fw-bold text-uppercase rounded" id="issues-tab" data-bs-toggle="pill" data-bs-target="#issues-trend-pane" type="button" role="tab" aria-controls="issues-trend-pane" aria-selected="false" style="font-size: 0.7rem; letter-spacing: 0.05em;">Issues Trend</button>
                            </li>
                        </ul>
                    </div>
                    
                    <!-- Date Range Interval Toolbar -->
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top">
                        <div class="btn-group btn-group-sm" role="group" aria-label="Date range interval selector">
                            <a href="?range=7d" class="btn btn-outline-secondary <?= ($selectedRange === '7d') ? 'active fw-bold' : '' ?>" style="font-size: 0.75rem;">7 Days</a>
                            <a href="?range=14d" class="btn btn-outline-secondary <?= ($selectedRange === '14d') ? 'active fw-bold' : '' ?>" style="font-size: 0.75rem;">14 Days</a>
                            <a href="?range=30d" class="btn btn-outline-secondary <?= ($selectedRange === '30d') ? 'active fw-bold' : '' ?>" style="font-size: 0.75rem;">1 Month</a>
                            <a href="?range=180d" class="btn btn-outline-secondary <?= ($selectedRange === '180d') ? 'active fw-bold' : '' ?>" style="font-size: 0.75rem;">6 Months</a>
                            <a href="?range=all" class="btn btn-outline-secondary <?= ($selectedRange === 'all') ? 'active fw-bold' : '' ?>" style="font-size: 0.75rem;">All Time</a>
                            <button type="button" class="btn btn-outline-secondary <?= ($selectedRange === 'custom') ? 'active fw-bold' : '' ?>" data-bs-toggle="collapse" data-bs-target="#customDateCollapse" aria-expanded="<?= $selectedRange === 'custom' ? 'true' : 'false' ?>" aria-controls="customDateCollapse" style="font-size: 0.75rem;">
                                <i class="bi bi-calendar-range me-1"></i>Custom
                            </button>
                        </div>
                    </div>

                    <!-- Collapsible Custom Date Form -->
                    <div class="collapse mt-2 <?= $selectedRange === 'custom' ? 'show' : '' ?>" id="customDateCollapse">
                        <form method="GET" action="" class="p-2 bg-light rounded border d-flex flex-wrap align-items-center gap-2">
                            <input type="hidden" name="range" value="custom">
                            <div class="d-flex align-items-center gap-1">
                                <label for="fromDateInput" class="small text-muted mb-0" style="font-size: 0.75rem;">From:</label>
                                <input type="date" id="fromDateInput" name="from" class="form-control form-control-sm" value="<?= htmlspecialchars($fromDate ?? date('Y-m-d', strtotime('-30 days'))) ?>" style="font-size: 0.75rem; max-width: 140px;">
                            </div>
                            <div class="d-flex align-items-center gap-1">
                                <label for="toDateInput" class="small text-muted mb-0" style="font-size: 0.75rem;">To:</label>
                                <input type="date" id="toDateInput" name="to" class="form-control form-control-sm" value="<?= htmlspecialchars($toDate ?? date('Y-m-d')) ?>" style="font-size: 0.75rem; max-width: 140px;">
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary py-0 px-2" style="font-size: 0.75rem; height: 30px;">
                                <i class="bi bi-filter me-1"></i>Apply Filter
                            </button>
                        </form>
                    </div>
                </div>

                <div class="card-body pt-1">
                    <div class="tab-content" id="trendTabsContent">
                        <div class="tab-pane fade show active" id="scores-trend-pane" role="tabpanel" aria-labelledby="scores-tab">
                            <?php 
                            $chartTitle = 'Omni & Engine Scores Trend (0-100)';
                            $chartDescription = 'Tracking composite audit score and individual engine scores over time. Points indicate actual scan snapshots.';
                            $isScoreChart = true;
                            $chartId = 'scoresHistoryChart';
                            $passedDatasets = $scoreChartDatasets;
                            $noCard = true;
                            require __DIR__ . '/../includes/compliance_history_chart.php'; 
                            ?>
                        </div>
                        <div class="tab-pane fade" id="issues-trend-pane" role="tabpanel" aria-labelledby="issues-tab">
                            <?php 
                            $chartTitle = 'Issue Volume & Instance Trend';
                            $chartDescription = 'Tracking total active issue occurrences and unique issue types across the entire site over time.';
                            $isScoreChart = false;
                            $chartId = 'issuesHistoryChart';
                            $passedDatasets = $chartDatasets;
                            $noCard = true;
                            require __DIR__ . '/../includes/compliance_history_chart.php'; 
                            ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Redesigned Scoring Algorithm & Derivation Block -->
        <div class="col-lg-4">
            <div class="card border shadow-sm h-100">
                <div class="card-header bg-white border-bottom-0 pt-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <h2 class="h6 fw-bold mb-0 text-muted small text-uppercase"><i class="bi bi-calculator text-primary me-2"></i>Scoring Algorithm</h2>
                        <span class="badge bg-primary-subtle text-primary border" style="font-size: 0.7rem;">Omni: <?= $dashUnified ?? 0 ?>/100</span>
                    </div>
                </div>
                <div class="card-body small pt-1">
                    <!-- The 80/20 Variety vs Density Rule -->
                    <div class="mb-3 p-2 bg-light rounded border">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <strong class="text-uppercase text-muted" style="font-size: 0.75rem;">The 80/20 Rule</strong>
                            <span class="badge bg-white text-dark border small" style="font-size: 0.65rem;">Variety vs Density</span>
                        </div>
                        <p class="text-muted mb-2" style="font-size: 0.8rem; line-height: 1.3;">
                            Penalties prioritize <strong>Issue Variety</strong> (diverse WCAG failures) over <strong>Density</strong> (repetition of known instances).
                        </p>
                        <div class="progress" style="height: 14px; font-size: 0.65rem;">
                            <div class="progress-bar bg-danger" role="progressbar" style="width: 80%;" aria-valuenow="80" aria-valuemin="0" aria-valuemax="100" title="80% Variety (Unique Failure Types)">
                                80% Variety
                            </div>
                            <div class="progress-bar bg-warning text-dark" role="progressbar" style="width: 20%;" aria-valuenow="20" aria-valuemin="0" aria-valuemax="100" title="20% Density (Raw Instances)">
                                20% Density
                            </div>
                        </div>
                    </div>

                    <!-- Engine Deductions & Point Drag Table -->
                    <div class="mb-2">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <strong class="text-uppercase text-muted" style="font-size: 0.75rem;">Engine Points & Drag</strong>
                            <small class="text-danger fw-semibold" style="font-size: 0.75rem;">-<?= number_format($totalScoreLoss ?? 0, 1) ?> pts total drag</small>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-borderless align-middle mb-0" style="font-size: 0.75rem;">
                                <thead class="text-muted border-bottom" style="font-size: 0.65rem; text-transform: uppercase;">
                                    <tr>
                                        <th class="ps-0">Engine</th>
                                        <th class="text-center">Weight</th>
                                        <th class="text-center">Score</th>
                                        <th class="text-end pe-0">Drag</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($activeEngineBreakdowns as $engKey => $engData): ?>
                                    <tr>
                                        <td class="ps-0 py-1 text-truncate" style="max-width: 120px;">
                                            <span class="d-inline-block rounded-circle me-1" style="width: 7px; height: 7px; background-color: <?= $engData['color'] ?>;"></span>
                                            <?= htmlspecialchars($engData['label']) ?>
                                        </td>
                                        <td class="text-center py-1 text-muted"><?= $engData['norm_weight_pct'] ?>%</td>
                                        <td class="text-center py-1 fw-bold <?= ($engData['score'] !== null) ? ($engData['score'] >= 80 ? 'text-success' : ($engData['score'] >= 50 ? 'text-warning' : 'text-danger')) : 'text-muted' ?>">
                                            <?= $engData['score'] !== null ? $engData['score'] : '--' ?>
                                        </td>
                                        <td class="text-end pe-0 py-1">
                                            <?php if (($engData['lost_points'] ?? 0) > 0.05): ?>
                                                <span class="text-danger fw-semibold">-<?= number_format($engData['lost_points'], 1) ?></span>
                                            <?php else: ?>
                                                <span class="text-success small"><i class="bi bi-check2"></i> 0.0</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <?php if (($site['values_enabled'] ?? 1) == 1): ?>
                    <div class="p-2 bg-white rounded border mt-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-pink fw-bold" style="font-size: 0.75rem;"><i class="bi bi-heart-fill me-1"></i> Brand Resonance</span>
                            <span class="badge bg-pink text-white"><?= $valuesStats['resonance'] ?? 0 ?>%</span>
                        </div>
                        <p class="text-muted mb-0 mt-1" style="font-size: 0.7rem; line-height: 1.3;">
                            Brand alignment based on organizational keyword dictionary adherence across all scanned pages.
                        </p>
                    </div>
                    <?php endif; ?>

                    <div class="mt-2 pt-2 border-top text-muted" style="font-size: 0.75rem;">
                        <i class="bi bi-award-fill text-warning me-1"></i>
                        <em>Excellence bonus points are applied for full WCAG AAA adherence and zero critical blockers.</em>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ROW 4: DUAL-LAYERED WORK ALLOCATION & PAGE HEALTH DISTRIBUTION -->
    <div class="row g-4">
        <!-- Dual-Layered Work Allocation Card -->
        <div class="col-lg-7">
            <div class="card border shadow-sm h-100">
                <div class="card-header bg-white border-bottom-0 pb-0 pt-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <h2 class="h6 fw-bold mb-0 text-muted small text-uppercase"><i class="bi bi-kanban text-primary me-2"></i>Work Allocation Breakdown</h2>
                            <small class="text-muted" style="font-size: 0.75rem;">Organize remediation tasks by issue nature or custom tags</small>
                        </div>
                        <ul class="nav nav-pills bg-light rounded p-1" id="workAllocationTabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active btn-sm py-1 px-2 fw-bold text-uppercase rounded" id="work-nature-tab" data-bs-toggle="pill" data-bs-target="#work-nature-pane" type="button" role="tab" aria-controls="work-nature-pane" aria-selected="true" style="font-size: 0.7rem; letter-spacing: 0.05em;">By Nature of Work</button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link btn-sm py-1 px-2 fw-bold text-uppercase rounded" id="work-tags-tab" data-bs-toggle="pill" data-bs-target="#work-tags-pane" type="button" role="tab" aria-controls="work-tags-pane" aria-selected="false" style="font-size: 0.7rem; letter-spacing: 0.05em;">Custom Tags</button>
                            </li>
                        </ul>
                    </div>
                </div>
                <div class="card-body pt-3">
                    <div class="tab-content" id="workAllocationTabsContent">
                        <!-- Layer 1: By Nature of Work (Automatic) -->
                        <div class="tab-pane fade show active" id="work-nature-pane" role="tabpanel" aria-labelledby="work-nature-tab">
                            <div class="row g-3 mb-3">
                                <?php foreach ($workNatureBreakdown['categories'] as $catKey => $cat): ?>
                                <div class="col-sm-6">
                                    <div class="p-3 bg-light rounded border h-100">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <div class="d-flex align-items-center">
                                                <i class="bi <?= $cat['icon'] ?> text-primary fs-5 me-2"></i>
                                                <div>
                                                    <span class="fw-bold d-block text-dark" style="font-size: 0.85rem;"><?= htmlspecialchars($cat['label']) ?></span>
                                                    <small class="text-muted" style="font-size: 0.7rem;"><?= htmlspecialchars($cat['desc']) ?></small>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-baseline mt-2">
                                            <span class="h5 mb-0 fw-bold text-dark"><?= number_format($cat['instances']) ?></span>
                                            <span class="badge bg-secondary-subtle text-secondary border small"><?= $cat['percent'] ?>%</span>
                                        </div>
                                        <div class="progress mt-1" style="height: 5px;">
                                            <div class="progress-bar <?= $cat['bg'] ?>" role="progressbar" style="width: <?= $cat['percent'] ?>%;" aria-valuenow="<?= $cat['percent'] ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                        </div>
                                        <div class="d-flex justify-content-between text-muted small mt-1" style="font-size: 0.7rem;">
                                            <span><?= number_format($cat['unique_types']) ?> unique issue types</span>
                                            <span><?= number_format($cat['pages_affected']) ?> pages</span>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Template vs Page Leverage Banner -->
                            <div class="alert alert-info border-0 shadow-sm d-flex align-items-center mb-0 p-2" style="font-size: 0.8rem;">
                                <i class="bi bi-lightbulb text-info fs-5 me-2 flex-shrink-0"></i>
                                <div>
                                    <strong>Template Leverage:</strong>
                                    <span><?= $workNatureBreakdown['template_percent'] ?>% of issues (<?= number_format($workNatureBreakdown['template_instances']) ?> instances) reside in shared layout components or templates. Fixing template issues resolves all occurrences site-wide.</span>
                                </div>
                            </div>
                        </div>

                        <!-- Layer 2: Custom Tag Classification (Human) -->
                        <div class="tab-pane fade" id="work-tags-pane" role="tabpanel" aria-labelledby="work-tags-tab">
                            <?php if (!empty($tagBreakdown['tags'])): ?>
                                <div class="table-responsive mb-3">
                                    <table class="table table-hover align-middle mb-0" style="font-size: 0.85rem;">
                                        <thead class="bg-light text-muted" style="font-size: 0.75rem; text-transform: uppercase;">
                                            <tr>
                                                <th class="ps-2">Custom Tag</th>
                                                <th class="text-center">Unique Issues</th>
                                                <th class="text-center">Total Instances</th>
                                                <th class="text-end pe-2">Share</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($tagBreakdown['tags'] as $tag): ?>
                                            <tr>
                                                <td class="ps-2 py-2">
                                                    <span class="badge rounded-pill" style="background-color: <?= htmlspecialchars($tag['color']) ?>; color: #fff;">
                                                        <i class="bi bi-tag-fill me-1"></i><?= htmlspecialchars($tag['name']) ?>
                                                    </span>
                                                </td>
                                                <td class="text-center py-2 fw-semibold"><?= number_format($tag['issue_count']) ?></td>
                                                <td class="text-center py-2 text-muted"><?= number_format($tag['total_instances']) ?></td>
                                                <td class="text-end pe-2 py-2 fw-bold text-dark"><?= $tag['percent'] ?>%</td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-4 text-muted bg-light rounded border mb-3">
                                    <i class="bi bi-tags fs-2 opacity-50 d-block mb-1"></i>
                                    <p class="mb-1 fw-semibold">No Custom Tags Created Yet</p>
                                    <small class="d-block text-muted">Use custom tags to categorize issues by sprint, priority, or ticket IDs.</small>
                                </div>
                            <?php endif; ?>

                            <!-- Untagged Backlog Metric -->
                            <div class="p-2 bg-light rounded border d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="fw-bold text-muted small text-uppercase" style="font-size: 0.75rem;"><i class="bi bi-inbox me-1"></i>Untagged Backlog:</span>
                                    <span class="ms-1 fw-bold text-dark small"><?= number_format($tagBreakdown['untagged_instances']) ?> instances</span>
                                </div>
                                <span class="badge bg-warning text-dark"><?= $tagBreakdown['untagged_percent'] ?>% of total</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Page Quality & Health Risk Distribution Card -->
        <div class="col-lg-5">
            <div class="card border shadow-sm h-100">
                <div class="card-header bg-white border-bottom-0 pt-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <h2 class="h6 fw-bold mb-0 text-muted small text-uppercase"><i class="bi bi-shield-check text-primary me-2"></i>Page Health Risk Distribution</h2>
                        <span class="badge bg-light text-dark border small" style="font-size: 0.7rem;"><?= number_format($totalPages) ?> Total Pages</span>
                    </div>
                </div>
                <div class="card-body pt-1 small">
                    <!-- Segmented Health Proportions Bar -->
                    <div class="mb-3">
                        <div class="d-flex justify-content-between text-muted mb-1" style="font-size: 0.75rem;">
                            <span>Health Tier Distribution</span>
                            <span>Grade A / B / C</span>
                        </div>
                        <div class="progress" style="height: 12px;">
                            <div class="progress-bar bg-success" role="progressbar" style="width: <?= $pageHealthDistribution['healthy_percent'] ?>%;" aria-valuenow="<?= $pageHealthDistribution['healthy_percent'] ?>" aria-valuemin="0" aria-valuemax="100" title="Grade A: <?= $pageHealthDistribution['counts']['healthy'] ?> Healthy Pages (<?= $pageHealthDistribution['healthy_percent'] ?>%)"></div>
                            <div class="progress-bar bg-warning" role="progressbar" style="width: <?= $pageHealthDistribution['moderate_percent'] ?>%;" aria-valuenow="<?= $pageHealthDistribution['moderate_percent'] ?>" aria-valuemin="0" aria-valuemax="100" title="Grade B: <?= $pageHealthDistribution['counts']['moderate'] ?> Moderate Attention Pages (<?= $pageHealthDistribution['moderate_percent'] ?>%)"></div>
                            <div class="progress-bar bg-danger" role="progressbar" style="width: <?= $pageHealthDistribution['critical_percent'] ?>%;" aria-valuenow="<?= $pageHealthDistribution['critical_percent'] ?>" aria-valuemin="0" aria-valuemax="100" title="Grade C: <?= $pageHealthDistribution['counts']['critical'] ?> Critical Risk Pages (<?= $pageHealthDistribution['critical_percent'] ?>%)"></div>
                        </div>
                        <div class="d-flex justify-content-between mt-1 text-muted" style="font-size: 0.7rem;">
                            <span class="text-success"><i class="bi bi-circle-fill" style="font-size: 0.55rem;"></i> Healthy: <strong><?= $pageHealthDistribution['counts']['healthy'] ?></strong> (<?= $pageHealthDistribution['healthy_percent'] ?>%)</span>
                            <span class="text-warning text-dark"><i class="bi bi-circle-fill" style="font-size: 0.55rem;"></i> Moderate: <strong><?= $pageHealthDistribution['counts']['moderate'] ?></strong> (<?= $pageHealthDistribution['moderate_percent'] ?>%)</span>
                            <span class="text-danger"><i class="bi bi-circle-fill" style="font-size: 0.55rem;"></i> Critical: <strong><?= $pageHealthDistribution['counts']['critical'] ?></strong> (<?= $pageHealthDistribution['critical_percent'] ?>%)</span>
                        </div>
                    </div>

                    <!-- Top Critical Risk Pages List -->
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <strong class="text-uppercase text-muted" style="font-size: 0.75rem;">Top Pages Requiring Remediation</strong>
                            <a href="/site/<?= $site_id ?>/pages/" class="text-decoration-none small" style="font-size: 0.75rem;">View All Pages <i class="bi bi-arrow-right"></i></a>
                        </div>
                        <?php if (!empty($pageHealthDistribution['top_critical_pages'])): ?>
                            <div class="list-group list-group-flush border rounded">
                                <?php foreach ($pageHealthDistribution['top_critical_pages'] as $critPage): 
                                    $pageScore = (int)($critPage['calculated_score'] ?? 0);
                                    $badgeBg = $pageScore >= 80 ? 'bg-success' : ($pageScore >= 50 ? 'bg-warning text-dark' : 'bg-danger');
                                ?>
                                <a href="/site/<?= $site_id ?>/pages/details.php?page_id=<?= $critPage['id'] ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center p-2">
                                    <div class="text-truncate me-2" style="max-width: 220px;">
                                        <div class="d-flex align-items-center gap-1 text-truncate">
                                            <span class="fw-medium text-dark text-truncate" style="font-size: 0.8rem;" title="<?= htmlspecialchars($critPage['url']) ?>">
                                                <?= htmlspecialchars($critPage['url']) ?>
                                            </span>
                                            <?= renderPageQueueBadge($critPage['status'] ?? null, 'ms-1') ?>
                                        </div>
                                        <small class="text-muted" style="font-size: 0.68rem;">
                                            <?= number_format($critPage['unique_issues'] ?? 0) ?> unique issues (<?= number_format($critPage['total_instances'] ?? 0) ?> instances)
                                        </small>
                                    </div>
                                    <span class="badge <?= $badgeBg ?> rounded-pill px-2 py-1" style="font-size: 0.75rem;">
                                        <?= $pageScore ?>
                                    </span>
                                </a>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-3 text-muted bg-light rounded border">
                                <i class="bi bi-check-circle text-success fs-4 d-block mb-1"></i>
                                <span style="font-size: 0.8rem;">All scanned pages meet health and compliance thresholds!</span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>



