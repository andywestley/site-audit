<?php
/**
 * Site Overview Component.
 *
 * Dashboard view providing a high-level summary of a site's 
 * accessibility health using the Trinity scoring model.
 * 
 * @package FourCore\UI\Views
 * @author  FourCore
 */
?>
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
                        <span class="badge bg-secondary p-2 px-3 rounded-pill"><?= $dashLabel ?></span>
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
                ['val' => $unifiedResults['static_score'], 'label' => 'Static', 'id' => 'staticScoreModal', 'desc' => 'Baseline WCAG success rate across all crawled pages.'],
                ['val' => $unifiedResults['heuristic_score'], 'label' => 'Heuristic', 'id' => 'heuristicScoreModal', 'desc' => 'Heuristic analysis of interactive elements.'],
                ['val' => $unifiedResults['journey_score'], 'label' => 'Journey', 'id' => 'journeyScoreModal', 'desc' => 'Success rate of critical manual/automated flows.'],
                ['val' => $unifiedResults['metadata_score'], 'label' => 'Metadata', 'id' => 'metadataScoreModal', 'desc' => 'Open Graph and social metadata validation.']
            ];
        ?>
        <?php foreach ($segments as $seg): ?>
            <div class="col-md-3">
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

    <!-- History Chart -->
    <div class="row g-4">
        <div class="col-md-8">
            <?php 
            $chartTitle = 'Compliance Trend';
            require __DIR__ . '/../includes/compliance_history_chart.php'; 
            ?>
        </div>
        <div class="col-md-4">
            <div class="card border shadow-sm h-100">
                <div class="card-header bg-white border-bottom-0 pt-3">
                    <h6 class="fw-bold mb-0"><i class="bi bi-info-circle-fill text-primary me-2"></i>Scoring Algorithm</h6>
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
                        <div class="d-flex justify-content-between mb-1">
                            <span>Static Compliance</span>
                            <span class="fw-bold">50%</span>
                        </div>
                        <div class="progress mb-2" style="height: 6px;">
                            <div class="progress-bar bg-success" style="width: 50%"></div>
                        </div>
                        
                        <div class="d-flex justify-content-between mb-1">
                            <span>Interaction Heuristics</span>
                            <span class="fw-bold">20%</span>
                        </div>
                        <div class="progress mb-2" style="height: 6px;">
                            <div class="progress-bar bg-warning" style="width: 20%"></div>
                        </div>
                        
                        <div class="d-flex justify-content-between mb-1">
                            <span>Journey Reliability</span>
                            <span class="fw-bold">20%</span>
                        </div>
                        <div class="progress mb-2" style="height: 6px;">
                            <div class="progress-bar bg-primary" style="width: 20%"></div>
                        </div>

                        <div class="d-flex justify-content-between mb-1">
                            <span>Metadata Analysis</span>
                            <span class="fw-bold">10%</span>
                        </div>
                        <div class="progress mb-3" style="height: 6px;">
                            <div class="progress-bar bg-info" style="width: 10%"></div>
                        </div>
                    </div>
                    <p class="text-muted mb-0" style="font-size: 0.85rem;">
                        <em>Excellence bonus points are awarded for WCAG AAA compliance and adherence to accessibility best practices.</em>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>


