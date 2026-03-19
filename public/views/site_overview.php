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
    <h5 class="mb-0">Site health overview</h5>
</div>
<div class="card-body p-4">
    <!-- ROW 1: ENGINE BREAKDOWN SUMMARY -->
    <div class="row g-4 mb-5">
        <div class="col-12">
            <div class="card border-0 shadow-sm bg-light">
                <div class="card-header bg-white border-bottom-0 pt-3">
                    <h6 class="fw-bold mb-0 text-muted small text-uppercase">Scan Quality Summary</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bg-white">
                                <tr>
                                    <th class="ps-4 border-0">Scanning Engine</th>
                                    <th class="text-center border-0">Unique Issues</th>
                                    <th class="text-center border-0">Total Instances</th>
                                    <th class="text-center border-0">Coverage</th>
                                    <th class="text-center border-0 pe-4">Score</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                    $engines_ui = [
                                        ['id' => 'static',    'label' => 'Static accessibility', 'color' => '#dc3545', 'snap' => $staticSnapshot,    'stats' => $staticStats, 'url' => "/site/$site_id/static/", 'modal' => '#staticScoreModal'],
                                        ['id' => 'heuristic', 'label' => 'Heuristic accessibility', 'color' => '#fd7e14', 'snap' => $heuristicSnapshot, 'stats' => $heuristicStats, 'url' => "/site/$site_id/heuristics/", 'modal' => '#heuristicScoreModal'],
                                        ['id' => 'journey',   'label' => 'Journey accessibility',      'color' => '#198754', 'snap' => $journeySnapshot,   'stats' => $journeyStats, 'url' => "/site/$site_id/journeys/", 'modal' => '#journeyScoreModal'],
                                        ['id' => 'insights',  'label' => 'Lighthouse insights',   'color' => '#ffc107', 'snap' => $insightSnapshot,   'stats' => $insightStats, 'url' => "/site/$site_id/insights/", 'modal' => '#insightsScoreModal'],
                                        ['id' => 'metadata',  'label' => 'Metadata and social insights',       'color' => '#0dcaf0', 'snap' => $metadataSnapshot,  'stats' => $metadataStats, 'url' => "/site/$site_id/metadata/", 'modal' => '#metadataScoreModal'],
                                        ['id' => 'content',   'label' => 'Content insights',  'color' => '#6610f2', 'snap' => $contentSnapshot,   'stats' => $contentStats, 'url' => "/site/$site_id/content/", 'modal' => '#contentScoreModal'],
                                        ['id' => 'values',    'label' => 'Brand values resonance', 'color' => '#d63384', 'snap' => $valuesSnapshot ?? [], 'stats' => $valuesStats ?? [], 'url' => "/site/$site_id/values/", 'modal' => '#valuesScoreModal']
                                    ];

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
                                            <div class="rounded-circle me-3" style="width: 10px; height: 10px; background-color: <?= $e['color'] ?>;"></div>
                                            <a href="<?= $e['url'] ?>" class="text-decoration-none text-dark fw-medium engine-link">
                                                <?= $e['label'] ?>
                                            </a>
                                        </div>
                                    </td>
                                    <td class="text-center fw-bold h4 mb-0"><?= $e['id'] === 'values' ? ($stats['total_matches'] ?? 0) : $uniqueCount ?></td>
                                    <td class="text-center text-muted"><?= $e['id'] === 'values' ? number_format($stats['total_occurrences'] ?? 0) : number_format($instanceCount) ?></td>
                                    <td class="text-center">
                                        <span class="small text-muted">
                                            <?php 
                                            if ($e['id'] === 'values') {
                                                echo ($stats['resonating_pages'] ?? 0) . ' Resonating';
                                            } else {
                                                echo ($e['id'] === 'journey' ? $snap['total_pages'] . ' Journeys' : $snap['total_pages'] . ' Pages');
                                            }
                                            ?>
                                        </span>
                                    </td>
                                    <td class="text-center pe-4">
                                        <?php if ($e['id'] === 'values'): ?>
                                            <div class="fw-bold h5 mb-0 text-primary" data-bs-toggle="tooltip" title="Standardized Resonance Score. Site Avg Resonance: <?= $stats['resonance'] ?? 0 ?>%">
                                                <?= $score ?? '--' ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="fw-bold h5 mb-0 <?= $scoreClass ?>" style="cursor: pointer;" data-bs-toggle="tooltip" title="Analysis Engine Score" data-bs-toggle="modal" data-bs-target="<?= $e['modal'] ?>">
                                                <?= $score ?? '--' ?>
                                            </div>
                                        <?php endif; ?>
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
                                        <span class="badge bg-info" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#compositeScoreModal">SevenCore Omni-Score</span>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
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
                            <span class="fw-bold">25%</span>
                        </div>
                        <div class="progress mb-2" style="height: 6px;">
                            <div class="progress-bar bg-danger" style="width: 25%"></div>
                        </div>
                        
                        <div class="d-flex justify-content-between mb-1">
                            <span>Interactive Heuristics</span>
                            <span class="fw-bold">10%</span>
                        </div>
                        <div class="progress mb-2" style="height: 6px;">
                            <div class="progress-bar bg-warning" style="width: 10%"></div>
                        </div>

                        <div class="d-flex justify-content-between mb-1">
                            <span>User Journeys</span>
                            <span class="fw-bold">15%</span>
                        </div>
                        <div class="progress mb-2" style="height: 6px;">
                            <div class="progress-bar bg-success" style="width: 15%"></div>
                        </div>
                        
                        <div class="d-flex justify-content-between mb-1">
                            <span>Metadata/Social</span>
                            <span class="fw-bold">10%</span>
                        </div>
                        <div class="progress mb-2" style="height: 6px;">
                            <div class="progress-bar bg-info" style="width: 10%"></div>
                        </div>

                        <div class="d-flex justify-content-between mb-1">
                            <span>Content Insights</span>
                            <span class="fw-bold">15%</span>
                        </div>
                        <div class="progress mb-2" style="height: 6px;">
                            <div class="progress-bar bg-primary" style="width: 15%"></div>
                        </div>

                        <div class="d-flex justify-content-between mb-1">
                            <span>Brand Resonance</span>
                            <span class="fw-bold">15%</span>
                        </div>
                        <div class="progress mb-2" style="height: 6px;">
                            <div class="progress-bar bg-pink" style="width: 15%"></div>
                        </div>

                        <div class="d-flex justify-content-between mb-1">
                            <span>Lighthouse Insights</span>
                            <span class="fw-bold">10%</span>
                        </div>
                        <div class="progress mb-3" style="height: 6px;">
                            <div class="progress-bar bg-dark" style="width: 10%"></div>
                        </div>

                        <div class="d-flex justify-content-between mb-1 pt-2 border-top">
                            <span class="text-pink fw-bold"><i class="bi bi-heart-fill me-1"></i> Brand Resonance</span>
                            <span class="fw-bold"><?= $valuesStats['resonance'] ?? 0 ?>%</span>
                        </div>
                        <p class="text-muted mb-0" style="font-size: 0.75rem;">
                            Overall brand alignment based on keyword dictionary adherence across all scanned pages.
                        </p>
                    </div>
                    <p class="text-muted mb-0" style="font-size: 0.85rem;">
                        <em>Excellence bonus points are awarded for WCAG AAA compliance and adherence to accessibility best practices.</em>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>


