<div class="card-header bg-white">
    <h5 class="mb-0">Accessibility Health Overview</h5>
</div>
<div class="card-body p-4">
    <div class="row g-4 mb-5">
        <!-- Static Health -->
        <div class="col-md-4">
            <div class="card h-100 border shadow-sm">
                <div class="card-body text-center">
                    <div class="mb-2 text-muted small text-uppercase fw-bold">
                        Static Page Compliance
                        <i class="bi bi-info-circle ms-1" data-bs-toggle="tooltip" title="Baseline WCAG success rate across all crawled pages. Measures presence of errors like missing alt text, labels, and color contrast."></i>
                    </div>
                    <?php 
                        $sVal = $unifiedScore['static_score'];
                        $sClass = $sVal >= 80 ? 'bg-success' : ($sVal >= 50 ? 'bg-warning text-dark' : 'bg-danger');
                    ?>
                    <div class="display-4 fw-bold mb-3"><?= $sVal ?></div>
                    <div class="badge <?= $sClass ?> p-2 px-3 rounded-pill mb-3">
                        <?= $sVal >= 90 ? 'Excellent' : ($sVal >= 80 ? 'Good' : ($sVal >= 50 ? 'Needs Work' : 'Critical')) ?>
                    </div>
                    <p class="small text-muted mb-4">Baseline WCAG coverage across crawled pages.</p>
                    <a href="site.php?id=<?= $site_id ?>&view=issues" class="btn btn-sm btn-outline-primary">View Issues</a>
                </div>
            </div>
        </div>

        <!-- Heuristic Health -->
        <div class="col-md-4">
            <div class="card h-100 border shadow-sm">
                <div class="card-body text-center">
                    <div class="mb-2 text-muted small text-uppercase fw-bold">
                        Interaction heuristics
                        <i class="bi bi-info-circle ms-1" data-bs-toggle="tooltip" title="Heuristic analysis of interactive elements. Detects UX/AX issues like Ghost Modals, Focus Occlusion, and Layout Instability."></i>
                    </div>
                    <?php 
                        $hVal = $unifiedScore['heuristic_score'];
                        if ($hVal !== null):
                            $hClass = $hVal >= 80 ? 'bg-success' : ($hVal >= 50 ? 'bg-warning text-dark' : 'bg-danger');
                    ?>
                        <div class="display-4 fw-bold mb-3"><?= $hVal ?></div>
                        <div class="badge <?= $hClass ?> p-2 px-3 rounded-pill mb-3">
                            <?= $hVal >= 90 ? 'Perfect' : ($hVal >= 80 ? 'Stable' : ($hVal >= 50 ? 'Unstable' : 'Broken')) ?>
                        </div>
                        <p class="small text-muted mb-4">Automated pattern health and interactive safety.</p>
                        <span class="text-success small"><i class="bi bi-check-circle-fill me-1"></i> Monitored</span>
                    <?php else: ?>
                        <div class="display-4 fw-bold mb-3 text-secondary opacity-25">--</div>
                        <div class="badge bg-light text-muted p-2 px-3 rounded-pill mb-3">Not Scanned</div>
                        <p class="small text-muted mb-4">No heuristic data available for this site yet.</p>
                        <button class="btn btn-sm btn-outline-secondary disabled">Learn More</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Journey Health -->
        <div class="col-md-4">
            <div class="card h-100 border shadow-sm">
                <div class="card-body text-center">
                    <div class="mb-2 text-muted small text-uppercase fw-bold">
                        User journey analysis
                        <i class="bi bi-info-circle ms-1" data-bs-toggle="tooltip" title="Success rate of critical manual/automated flows. Ensures key tasks like 'Checkouts' or 'Logins' are fully accessible."></i>
                    </div>
                    <?php 
                        $jVal = $unifiedScore['journey_score'];
                        if ($jVal !== null):
                            $jClass = $jVal >= 80 ? 'bg-success' : ($jVal >= 50 ? 'bg-warning text-dark' : 'bg-danger');
                    ?>
                        <div class="display-4 fw-bold mb-3"><?= $jVal ?></div>
                        <div class="badge <?= $jClass ?> p-2 px-3 rounded-pill mb-3">
                            <?= $jVal >= 90 ? 'Robust' : ($jVal >= 80 ? 'Safe' : ($jVal >= 50 ? 'Risky' : 'Blocked')) ?>
                        </div>
                        <p class="small text-muted mb-4">Status of pre-defined critical user journeys.</p>
                        <a href="site.php?id=<?= $site_id ?>&view=journeys" class="btn btn-sm btn-outline-primary">View Journeys</a>
                    <?php else: ?>
                        <div class="display-4 fw-bold mb-3 text-secondary opacity-25">--</div>
                        <div class="badge bg-light text-muted p-2 px-3 rounded-pill mb-3">Untested</div>
                        <p class="small text-muted mb-4">Define journeys to test critical paths like Checkout.</p>
                        <a href="journeys.php?site_id=<?= $site_id ?>" class="btn btn-sm btn-outline-primary">Set Up Journeys</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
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
