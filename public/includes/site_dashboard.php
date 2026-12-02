<?php
/**
 * @file site_dashboard.php
 * @description Dynamic dashboard rendering logic. Aggregates and displays metrics for issues, pages, journeys, and heuristics based on the active view.
 * 
 * @package Site Audit\UI\Partials
 * @author  Site Audit
 */
if ($view === 'issues' || $view === 'pages' || $view === 'journeys' || $view === 'heuristics' || $view === 'insights'): ?>
    <?php if ($view === 'insights'): ?>
        <?php
        $pages = $pages ?? $repo->getPagesWithLighthouse($site_id);
        $avgPerf = !empty($pages) ? array_sum(array_column($pages, 'lighthouse_perf')) / count($pages) : 0;
        $avgBP = !empty($pages) ? array_sum(array_column($pages, 'lighthouse_bp')) / count($pages) : 0;
        $avgSEO = !empty($pages) ? array_sum(array_column($pages, 'lighthouse_seo')) / count($pages) : 0;
        ?>
        <!-- Insights Metrics Row -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card h-100 shadow-sm border-0 border-start border-4 border-success">
                    <div class="card-body text-center d-flex flex-column justify-content-center">
                        <h6 class="card-title text-muted text-uppercase small">Avg Performance</h6>
                        <div class="display-4 fw-bold text-dark my-2"><?= round($avgPerf) ?></div>
                        <small class="text-muted">Speed & Efficiency</small>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card h-100 shadow-sm border-0 border-start border-4 border-info">
                    <div class="card-body text-center d-flex flex-column justify-content-center">
                        <h6 class="card-title text-muted text-uppercase small">Avg Best Practices</h6>
                        <div class="display-4 fw-bold text-dark my-2"><?= round($avgBP) ?></div>
                        <small class="text-muted">Web Security & Quality</small>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card h-100 shadow-sm border-0 border-start border-4 border-primary">
                    <div class="card-body text-center d-flex flex-column justify-content-center">
                        <h6 class="card-title text-muted text-uppercase small">Avg SEO</h6>
                        <div class="display-4 fw-bold text-dark my-2"><?= round($avgSEO) ?></div>
                        <small class="text-muted">Search Visibility</small>
                    </div>
                </div>
            </div>
        </div>
    <?php elseif ($view === 'heuristics'): ?>
        <!-- Heuristic Metrics Row -->
        <div class="row g-3 mb-4">
            <!-- 1. PAGES AFFECTED -->
            <div class="col-md-3">
                <div class="card h-100 shadow-sm border-0 border-start border-4 border-info">
                    <div class="card-body text-center d-flex flex-column justify-content-center">
                        <h6 class="card-title text-muted text-uppercase small">Pages Affected</h6>
                        <div class="display-4 fw-bold text-dark my-2"><?= number_format($heuristicOverview['pages_affected'] ?? 0) ?></div>
                        <small class="text-muted">Pages with Heuristic Failures</small>
                    </div>
                </div>
            </div>

            <!-- 2. TOTAL INSTANCES -->
            <div class="col-md-3">
                <div class="card h-100 shadow-sm border-0 border-start border-4 border-danger">
                    <div class="card-body text-center d-flex flex-column justify-content-center">
                        <h6 class="card-title text-muted text-uppercase small">Total Instances</h6>
                        <div class="display-4 fw-bold text-dark my-2"><?= number_format($heuristicOverview['total_instances'] ?? 0) ?></div>
                        <small class="text-muted">Total Occurrences Found</small>
                    </div>
                </div>
            </div>

            <!-- 3. HEURISTICS PASSED -->
            <div class="col-md-3">
                <div class="card h-100 shadow-sm border-0 border-start border-4 border-success">
                    <div class="card-body text-center d-flex flex-column justify-content-center">
                        <h6 class="card-title text-muted text-uppercase small">Heuristics Passed</h6>
                        <div class="display-4 fw-bold text-dark my-2">
                            <?= $heuristicOverview['passed_count'] ?? 0 ?> <span class="fs-4 text-muted">of <?= $heuristicOverview['total_count'] ?? 0 ?></span>
                        </div>
                        <small class="text-muted">Criteria Meeting Standard</small>
                    </div>
                </div>
            </div>

            <!-- 4. COMPLIANCE RATE -->
            <div class="col-md-3">
                <div class="card h-100 shadow-sm border-0 border-start border-4 border-primary">
                    <div class="card-body text-center d-flex flex-column justify-content-center">
                        <h6 class="card-title text-muted text-uppercase small">Compliance Rate</h6>
                        <div class="display-4 fw-bold text-dark my-2"><?= $heuristicOverview['pass_rate'] ?? 0 ?>%</div>
                        <small class="text-muted">Overall Heuristic Success</small>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-3 mb-4">
            
            <!-- 2. UNIQUE ISSUES -->
            <div class="col-md-6">
                <div class="card h-100 shadow-sm border-0 border-start border-4 border-warning">
                    <div class="card-body text-center d-flex flex-column justify-content-center">
                        <h6 class="card-title text-muted text-uppercase small">Unique Issues (<?= ucwords($view) ?>)</h6>
                        <div class="display-4 fw-bold text-dark my-2"><?= number_format($dashUnique) ?></div>
                        <small class="text-muted">Distinct Violation Types</small>
                    </div>
                </div>
            </div>

            <!-- 3. TOTAL INSTANCES -->
            <div class="col-md-6">
                <div class="card h-100 shadow-sm border-0 border-start border-4 border-danger">
                    <div class="card-body text-center d-flex flex-column justify-content-center">
                        <h6 class="card-title text-muted text-uppercase small">Total Instances (<?= ucwords($view) ?>)</h6>
                        <div class="display-4 fw-bold text-dark my-2"><?= number_format($dashInstances) ?></div>
                        <small class="text-muted">Total Occurrences Found</small>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
    


    <!-- ROW 2: Breakdown Cards (WCAG 2.2) -->
    <?php if ($view !== 'heuristics' && $view !== 'journeys'): ?>
    <div class="row g-3 mb-4">
        <?php
        $cards = $cardsData ?? [];
        ?>

        <?php foreach ($cards as $c): ?>
        <div class="col-md-2">
            <div class="card h-100 shadow-sm border-0 <?= $c['border'] ?? '' ?> <?= ($c['is_beyond'] ?? false) ? 'opacity-50' : '' ?>" 
                 style="<?= ($c['is_beyond'] ?? false) ? 'filter: grayscale(1); transition: opacity 0.3s;' : '' ?>">
                <div class="card-body text-center p-3">
                     <h6 class="card-subtitle mb-3 text-muted text-uppercase d-flex align-items-center justify-content-center" style="font-size: 0.75rem;">
                         <?= $c['title'] ?>
                         <?php if ($c['is_beyond'] ?? false): ?>
                             <i class="bi bi-info-circle ms-1 cursor-pointer" 
                                data-bs-toggle="tooltip" 
                                title="This category is beyond your current target. Issues here lower your 'Excellence' score but do not penalize primary compliance."></i>
                         <?php endif; ?>
                     </h6>
                     
                     <div class="mb-3">
                        <div class="fs-2 fw-bold text-dark"><?= number_format($c['unique']) ?></div>
                        <div class="small text-muted text-uppercase">Unique Issues</div>
                     </div>
                     <div>
                        <div class="fs-2 fw-bold text-dark"><?= number_format($c['count']) ?></div>
                        <div class="small text-muted text-uppercase">Total Instances</div>
                     </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    
    <!-- COMPLIANCE HISTORY CHART -->
    <?php if (!($hideChart ?? false)): ?>
    <div class="row mb-4">
        <div class="col-12">
            <?php 
            $chartTitle = 'Compliance history';
            require __DIR__ . '/compliance_history_chart.php'; 
            ?>
        </div>
    </div>
    <?php endif; ?>
<?php endif; ?>

