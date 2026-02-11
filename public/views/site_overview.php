<div class="card-header bg-white">
    <h5 class="mb-0">Accessibility Health Overview</h5>
</div>
<div class="card-body p-4">
    <div class="row g-4 mb-5">
        <?php 
            // Prepare segments for the Trinity view
            $segments = [
                ['val' => $unifiedScore['static_score'], 'label' => 'Static', 'id' => 'staticScoreModal', 'desc' => 'Baseline WCAG success rate across all crawled pages. Measures presence of errors like missing alt text, labels, and color contrast.'],
                ['val' => $unifiedScore['heuristic_score'], 'label' => 'Heuristic', 'id' => 'heuristicScoreModal', 'desc' => 'Heuristic analysis of interactive elements. Detects UX/AX issues like Ghost Modals, Focus Occlusion, and Layout Instability.'],
                ['val' => $unifiedScore['journey_score'], 'label' => 'Journey', 'id' => 'journeyScoreModal', 'desc' => 'Success rate of critical manual/automated flows. Ensures key tasks like \'Checkouts\' or \'Logins\' are fully accessible.']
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
