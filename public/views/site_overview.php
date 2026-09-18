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
<div class="card-header bg-white">
    <h2 class="h5 mb-0">Site health overview</h2>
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
                                    <th class="text-center border-0">Coverage <i class="bi bi-info-circle text-muted small ms-1" role="img" aria-label="Coverage Info" data-bs-toggle="tooltip" title="Total scanned scope (pages or journeys) evaluated by this engine."></i></th>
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
                                            <?= ($e['id'] === 'journey' ? ($snap['total_pages'] ?? 0) . ' Journeys' : ($snap['total_pages'] ?? 0) . ' Pages') ?>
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
                                        <?= $totalPages ?> Pages / <?= $journeySnapshot['total_pages'] ?? 0 ?> Journeys
                                    </td>
                                    <td class="text-center pe-4 py-3">
                                        <div class="d-flex flex-column align-items-center">
                                            <div class="h3 mb-0 fw-bold text-primary" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#compositeScoreModal"><?= $dashUnified ?? 0 ?></div>
                                            <span class="badge bg-info mt-1" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#compositeScoreModal">Audit summary score</span>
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

    <!-- WCAG 3.0 DRAFT PREVIEW -->
    <div class="row g-4 mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm" style="background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);">
                <div class="card-header bg-transparent border-0 pt-3 d-flex justify-content-between align-items-center">
                    <h2 class="h6 fw-bold mb-0 text-muted small text-uppercase">WCAG 3.0 (Draft) Preview</h2>
                    <span class="badge bg-secondary-soft text-secondary border small">EXPERIMENTAL</span>
                </div>
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-md-3 text-center border-end">
                            <div class="display-4 fw-bold text-primary mb-0"><?= $wcag3Data['average_score'] ?></div>
                            <div class="text-muted small text-uppercase fw-bold">Avg Outcome Score</div>
                            <div class="mt-2">
                                <?php if($wcag3Data['bronze_eligible']): ?>
                                    <span class="badge bg-bronze text-white" style="background-color: #8c4f10;">BRONZE ELIGIBLE</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-muted border">BELOW BRONZE</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-9">
                            <div class="row g-2">
                                <?php foreach($wcag3Data['category_scores'] as $cat => $score): ?>
                                <div class="col-6 col-md-3 col-lg-2">
                                    <div class="p-2 bg-white rounded border text-center">
                                        <div class="fw-bold <?= $score >= 3.5 ? 'text-success' : 'text-warning' ?>"><?= $score ?></div>
                                        <div class="text-muted" style="font-size: 0.65rem; text-transform: uppercase;"><?= $cat ?></div>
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

    <!-- History Chart -->
    <div class="row g-4">
        <div class="col-md-8">
            <div class="card border shadow-sm h-100">
                <div class="card-header bg-white border-bottom-0 pb-0 pt-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h2 class="h6 fw-bold mb-0 text-muted small text-uppercase"><i class="bi bi-graph-up text-primary me-2"></i>Site History & Progression</h2>
                        <ul class="nav nav-pills bg-light rounded p-1" id="trendTabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active btn-sm py-1 px-3 fw-bold text-uppercase rounded" id="scores-tab" data-bs-toggle="pill" data-bs-target="#scores-trend-pane" type="button" role="tab" aria-controls="scores-trend-pane" aria-selected="true" style="font-size: 0.7rem; letter-spacing: 0.05em;">Scores Trend</button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link btn-sm py-1 px-3 fw-bold text-uppercase rounded" id="issues-tab" data-bs-toggle="pill" data-bs-target="#issues-trend-pane" type="button" role="tab" aria-controls="issues-trend-pane" aria-selected="false" style="font-size: 0.7rem; letter-spacing: 0.05em;">Issues Trend</button>
                            </li>
                        </ul>
                    </div>
                </div>
                <div class="card-body pt-1">
                    <div class="tab-content" id="trendTabsContent">
                        <div class="tab-pane fade show active" id="scores-trend-pane" role="tabpanel" aria-labelledby="scores-tab">
                            <?php 
                            $chartTitle = 'Omni & Engine Scores Trend (0-100)';
                            $chartDescription = 'This chart tracks the overall audit composite score and individual engine scores across the entire site over time.';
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
                            $chartDescription = 'This chart tracks the total active issue counts and global unique issues across the entire site over time.';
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
        <div class="col-md-4">
            <div class="card border shadow-sm h-100">
                <div class="card-header bg-white border-bottom-0 pt-3">
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-info-circle-fill text-primary me-2"></i>Scoring Algorithm</h2>
                </div>
                <div class="card-body small">
                    <div class="mb-3 p-2 bg-light rounded border">
                        <strong class="text-uppercase text-muted" style="font-size: 0.75rem;">The 80/20 Rule</strong>
                        <p class="mb-0 mt-1">Penalty is weighted towards **Variety** over **Density**:</p>
                        <ul class="ps-3 mt-1 mb-0">
                            <li><strong>80% Weight</strong>: Number of unique WCAG types failed.</li>
                            <li><strong>20% Weight</strong>: Total instances of those failures.</li>
                        </ul>
                    </div>
                    
                    <strong class="text-uppercase text-muted" style="font-size: 0.75rem;">Analysis Hierarchy</strong>
                    <div class="mt-2">
                        <?php
                            $baseWeights = [
                                'static' => ['label' => 'Static Compliance', 'weight' => 0.20, 'bg' => 'bg-danger'],
                                'heuristic' => ['label' => 'Interactive Heuristics', 'weight' => 0.10, 'bg' => 'bg-warning'],
                                'journey' => ['label' => 'User Journeys', 'weight' => 0.15, 'bg' => 'bg-success'],
                                'metadata' => ['label' => 'Metadata/Social', 'weight' => 0.10, 'bg' => 'bg-info'],
                                'content' => ['label' => 'Content Insights', 'weight' => 0.15, 'bg' => 'bg-primary'],
                                'neurodivergence' => ['label' => 'Neurodivergent accessibility', 'weight' => 0.10, 'bg' => 'bg-info'],
                                'values' => ['label' => 'Brand Resonance', 'weight' => 0.10, 'bg' => 'bg-pink'],
                                'insights' => ['label' => 'Lighthouse Insights', 'weight' => 0.10, 'bg' => 'bg-dark'],
                            ];
                            $activeWeights = [];
                            $totalBaseWeight = 0;
                            
                            if (($site['engines_static'] ?? 1) == 1) { $activeWeights['static'] = $baseWeights['static']; $totalBaseWeight += $baseWeights['static']['weight']; }
                            if (($site['engines_heuristics'] ?? 1) == 1) { $activeWeights['heuristic'] = $baseWeights['heuristic']; $totalBaseWeight += $baseWeights['heuristic']['weight']; }
                            if (($site['engines_journey'] ?? 1) == 1) { $activeWeights['journey'] = $baseWeights['journey']; $totalBaseWeight += $baseWeights['journey']['weight']; }
                            if (($site['engines_metadata'] ?? 1) == 1) { $activeWeights['metadata'] = $baseWeights['metadata']; $totalBaseWeight += $baseWeights['metadata']['weight']; }
                            if (($site['engines_content'] ?? 1) == 1) { $activeWeights['content'] = $baseWeights['content']; $totalBaseWeight += $baseWeights['content']['weight']; }
                            if ($eNeuro) { $activeWeights['neurodivergence'] = $baseWeights['neurodivergence']; $totalBaseWeight += $baseWeights['neurodivergence']['weight']; }
                            if (($site['values_enabled'] ?? 1) == 1) { $activeWeights['values'] = $baseWeights['values']; $totalBaseWeight += $baseWeights['values']['weight']; }
                            if (($site['engines_lighthouse'] ?? 1) == 1) { $activeWeights['insights'] = $baseWeights['insights']; $totalBaseWeight += $baseWeights['insights']['weight']; }

                            foreach ($activeWeights as $aw): 
                                $relPct = $totalBaseWeight > 0 ? round(($aw['weight'] / $totalBaseWeight) * 100) : 0;
                        ?>
                            <div class="d-flex justify-content-between mb-1">
                                <span><?= $aw['label'] ?></span>
                                <span class="fw-bold"><?= $relPct ?>%</span>
                            </div>
                            <div class="progress mb-2" style="height: 6px;">
                                <div class="progress-bar <?= $aw['bg'] ?>" style="width: <?= $relPct ?>%"></div>
                            </div>
                        <?php endforeach; ?>

                        <?php if (($site['values_enabled'] ?? 1) == 1): ?>
                        <div class="d-flex justify-content-between mb-1 pt-2 border-top">
                            <span class="text-pink fw-bold"><i class="bi bi-heart-fill me-1"></i> Brand Resonance</span>
                            <span class="fw-bold"><?= $valuesStats['resonance'] ?? 0 ?>%</span>
                        </div>
                        <p class="text-muted mb-0" style="font-size: 0.75rem;">
                            Overall brand alignment based on keyword dictionary adherence across all scanned pages.
                        </p>
                        <?php endif; ?>
                    </div>
                    <p class="text-muted mb-0" style="font-size: 0.85rem;">
                        <em>Excellence bonus points are awarded for WCAG AAA compliance and adherence to accessibility best practices.</em>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>


