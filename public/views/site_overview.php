<div class="card-header bg-white">
    <h5 class="mb-0">Accessibility Health Overview</h5>
</div>
<div class="card-body p-4">
    <!-- ROW 1: SITE COMPOSITE METRICS -->
    <div class="row g-4 mb-5">
        <!-- Site Composite Score -->
        <div class="col-md-4">
            <div class="card h-100 border shadow-sm">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <div class="mb-2 text-muted small text-uppercase fw-bold">
                        SITE COMPOSITE SCORE
                        <i class="bi bi-info-circle ms-1" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#compositeScoreModal"></i>
                    </div>
                    <?php 
                        $uScore = $unifiedScore['score'];
                        $uClass = ($uScore !== null) ? ($uScore >= 80 ? 'text-success' : ($uScore >= 50 ? 'text-warning' : 'text-danger')) : 'text-secondary';
                    ?>
                    <div class="display-3 fw-bold my-1 <?= $uClass ?>"><?= $uScore ?? '--' ?></div>
                    <div>
                        <span class="badge bg-secondary p-2 px-3 rounded-pill">Trinity analysis</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Total Pages -->
        <div class="col-md-4">
            <div class="card h-100 border shadow-sm">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <div class="mb-2 text-muted small text-uppercase fw-bold">TOTAL PAGES</div>
                    <div class="display-3 fw-bold text-dark my-1"><?= $totalPages ?></div>
                    <div class="small text-muted">Crawled depth</div>
                </div>
            </div>
        </div>

        <!-- Total Journeys -->
        <div class="col-md-4">
            <div class="card h-100 border shadow-sm">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <div class="mb-2 text-muted small text-uppercase fw-bold">TOTAL JOURNEYS</div>
                    <div class="display-3 fw-bold text-dark my-1"><?= $journeySnapshot['total_pages'] ?? 0 ?></div>
                    <div class="small text-muted">Interactive flows</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-5">
        <?php 
            // Prepare segments for the Trinity view
            $segments = [
                ['val' => $unifiedScore['static_score'], 'label' => 'Static', 'id' => 'staticScoreModal', 'desc' => 'Baseline WCAG success rate across all crawled pages.'],
                ['val' => $unifiedScore['heuristic_score'], 'label' => 'Heuristic', 'id' => 'heuristicScoreModal', 'desc' => 'Heuristic analysis of interactive elements.'],
                ['val' => $unifiedScore['journey_score'], 'label' => 'Journey', 'id' => 'journeyScoreModal', 'desc' => 'Success rate of critical manual/automated flows.']
            ];
        ?>
        <?php foreach ($segments as $seg): ?>
            <div class="col-md-4">
                <div class="card h-100 border shadow-sm">
                    <div class="card-body text-center d-flex flex-column justify-content-center">
                        <div class="mb-2 text-muted small text-uppercase fw-bold">
                            <?= $seg['label'] ?> ANALYSIS
                            <i class="bi bi-info-circle ms-1" style="cursor: pointer;" data-bs-toggle="tooltip" title="<?= $seg['desc'] ?>"></i>
                        </div>
                        <?php if ($seg['val'] !== null): ?>
                            <?php 
                                $val = $seg['val'];
                                $textClass = $val >= 80 ? 'text-success' : ($val >= 50 ? 'text-warning' : 'text-danger'); 
                                $badgeClass = $val >= 80 ? 'bg-success' : ($val >= 50 ? 'bg-warning' : 'bg-danger'); 
                            ?>
                            <div class="display-3 fw-bold my-1 <?= $textClass ?>"><?= $val ?></div>
                            <div>
                                <span class="badge <?= $badgeClass ?> p-2 px-3 rounded-pill"><?= $val >= 90 ? 'Excellent' : ($val >= 80 ? 'Good' : ($val >= 50 ? 'Needs Work' : 'Critical')) ?></span>
                            </div>
                        <?php else: ?>
                            <div class="display-3 fw-bold my-2 text-secondary opacity-25">--</div>
                            <div>
                                <span class="badge bg-light text-muted p-2 px-3 rounded-pill">Not Scanned</span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- History Chart (Re-using the logic from site.php) -->
    <div class="card bg-light border-0">
        <div class="card-body">
            <h6 class="fw-bold mb-3">Compliance History</h6>
            <div style="height: 300px;">
                <canvas id="complianceChart"></canvas>
            </div>
        </div>
    </div>
</div>

<script>
// We wait for the main site.php to have its chart logic, 
// but we'll need to mirror the global siteHistory data if we want it here.
// For now, site.php already has a chart. Let's see if we should move it here.
</script>
