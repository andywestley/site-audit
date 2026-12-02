<?php
/**
 * @file shared_scripts.php
 * @description Shared JavaScript components and UI logic for site views, including score breakdown modals and chart initializations.
 * 
 * @package Site Audit\Site
 * @author  Site Audit
 */
?>
<!-- Global JS Dependencies -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<?php if (!empty($siteScanHistory)): ?>
<div class="card shadow-sm mt-4">
    <div class="card-body">
        <h3 class="text-muted text-uppercase small mb-3 h6">
            Site-wide Average <?= $view === 'journeys' ? 'Journey ' : 'Page ' ?> Scan Duration (Last 30 Days)
        </h3>
        <div style="height: 150px;">
            <canvas id="siteDurationChart"></canvas>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    new Chart(document.getElementById('siteDurationChart'), {
        type: 'line',
        data: {
            labels: <?= json_encode(array_column($siteScanHistory, 'scan_date')) ?>,
            datasets: [{
                label: 'Avg Duration (s)',
                data: <?= json_encode(array_map(fn($v) => round($v / 1000, 2), array_column($siteScanHistory, 'avg_duration'))) ?>,
                borderColor: '<?= ($view === 'journeys' || $view === 'heuristics') ? '#0d6efd' : '#198754' ?>',
                backgroundColor: '<?= ($view === 'journeys' || $view === 'heuristics') ? 'rgba(13, 110, 253, 0.1)' : 'rgba(25, 135, 84, 0.1)' ?>',
                tension: 0.3,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, title: { display: true, text: 'seconds' } },
                x: { grid: { display: false } }
            }
        }
    });
});
</script>
<?php endif; ?>

<!-- MODALS -->
<!-- Composite Score Modal -->
<div class="modal fade" id="compositeScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-dark text-white">
        <h2 class="modal-title h5"><i class="bi bi-cpu me-2"></i>Site Audit Analysis Engine</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
        <div class="d-flex align-items-center justify-content-center mb-4">
             <div class="display-1 fw-bold text-dark"><?= $unifiedResults['score'] ?? 'N/A' ?></div>
             <div class="ms-4 text-start border-start ps-4">
                 <div class="small fw-bold text-uppercase text-muted tracking-wider">Site Omni-Score</div>
                 <div class="badge bg-primary px-3 py-2 mt-2"><?= $unifiedResults['label'] ?? 'Unified Score' ?></div>
             </div>
        </div>

        <div class="card bg-light border-0 mb-4">
            <div class="card-body py-3 text-center">
                <h3 class="text-uppercase text-muted small fw-bold mb-2 h6"><i class="bi bi-calculator-fill me-2"></i>Site Score Computation</h3>
                <div class="font-monospace small">
                    OmniScore = (Static × 0.20) + (Heuristic × 0.10) + (Journey × 0.15) + (Metadata × 0.10) + (Content × 0.15) + (Neuro × 0.10) + (Values × 0.10) + (Insights × 0.10) + (COGA × 0.10) + (UX × 0.10)
                </div>
            </div>
        </div>

        <h3 class="border-bottom pb-2 mb-3 h6">Engine Performance</h3>
        <div class="row g-3 text-center mb-4">
            <div class="col-md-3">
                <div class="card bg-white border-danger h-100">
                    <div class="card-header bg-danger text-white fw-bold py-1 small">Static (20%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['static_score'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-white border-warning h-100">
                    <div class="card-header bg-warning text-dark fw-bold py-1 small">Heuristics (10%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['heuristic_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-white border-success h-100">
                    <div class="card-header bg-success text-white fw-bold py-1 small">Journeys (15%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['journey_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-white border-info h-100">
                    <div class="card-header bg-info text-dark fw-bold py-1 small">Metadata (10%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['metadata_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-white border-primary h-100">
                    <div class="card-header bg-primary text-white fw-bold py-1 small">Content (15%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['content_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-white border-info h-100" style="border-color: #17a2b8 !important;">
                    <div class="card-header text-white fw-bold py-1 small" style="background-color: #17a2b8;">Neurodivergent (10%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['neuro_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-white border-pink h-100">
                    <div class="card-header bg-pink text-white fw-bold py-1 small">Brand Values (10%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['values_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-white border-dark h-100">
                    <div class="card-header bg-dark text-white fw-bold py-1 small">Insights (10%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['insights_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-white h-100" style="border-color: #0dcaf0 !important;">
                    <div class="card-header text-white fw-bold py-1 small" style="background-color: #0dcaf0;">Cognitive (COGA) (10%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['coga_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-white border-secondary h-100">
                    <div class="card-header bg-secondary text-white fw-bold py-1 small">UX Heuristics (10%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['ux_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-white border rounded p-3">
            <h3 class="text-uppercase text-muted small fw-bold mb-3 h6">Individual Engine Algorithm</h3>
            <div class="row align-items-center">
                <div class="col-md-7">
                    <div class="font-monospace small p-2 bg-light rounded text-center mb-2">
                        EngineScore = (Density × 0.6) + (Breadth × 0.2) + (Excellence × 0.2)
                    </div>
                    <ul class="small text-muted mb-0 mt-2">
                        <li><strong>Smart Density (60%):</strong> Weighted by failure severity (A/AA/AAA).</li>
                        <li><strong>Criteria Breadth (20%):</strong> variety of WCAG criteria failed.</li>
                        <li><strong>Excellence (20%):</strong> adherence to AAA and Best Practices.</li>
                    </ul>
                </div>
                <div class="col-md-5 border-start">
                    <div class="small">
                        <div class="fw-bold text-primary mb-1">The 80/20 Rule</div>
                        <p class="text-muted mb-0" style="font-size: 0.8rem;">To reward fixing template-level issues, <strong>80%</strong> of penalty comes from unique types, and <strong>20%</strong> from total instances.</p>
                    </div>
                </div>
            </div>
        </div>
        <?php if ((isset($unifiedResults['heuristic_score']) && $unifiedResults['heuristic_score'] !== null) || (isset($unifiedResults['journey_score']) && $unifiedResults['journey_score'] !== null)): ?>
            <div class="alert alert-warning mt-4 d-flex align-items-start border">
                <i class="bi bi-shield-lock-fill fs-4 me-3 text-warning"></i>
                <div>
                    <strong>Tiered Safety Valves:</strong><br>
                    <ul class="mb-0 small mt-1">
                        <li><strong>Critical Journey Fail:</strong> If Journey Score is <strong>&lt; 40</strong>, Overall Score is capped at <strong>60</strong>.</li>
                        <li><strong>Interaction heuristics:</strong> If Heuristic Score is <strong>&lt; 50</strong>, Overall Score is capped at <strong>75</strong>.</li>
                    </ul>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-info mt-4 d-flex align-items-center border">
                <i class="bi bi-info-circle-fill fs-4 me-3 text-info"></i>
                <div class="small">
                    <strong>Static-Only Mode:</strong> This site has no Heuristic or Journey analysis. The score is derived 100% from Static Analysis.
                </div>
            </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Static Score Modal -->
<div class="modal fade" id="staticScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-danger text-white">
        <h2 class="modal-title h5"><i class="bi bi-file-earmark-text me-2"></i>Static Audit Breakdown</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
          <div class="text-center mb-4">
             <div class="display-2 fw-bold text-danger"><?= $staticStats['score'] ?></div>
             <p class="mb-0 text-muted">Core WCAG audit across <strong><?= number_format($staticStats['total_pages']) ?></strong> scannable pages.</p>
         </div>
         <?php $stats = $staticStats; include __DIR__ . '/../views/engine_formula_card.php'; ?>
      </div>
    </div>
  </div>
</div>

<!-- Heuristic Score Modal -->
<div class="modal fade" id="heuristicScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-warning text-dark">
        <h2 class="modal-title h5"><i class="bi bi-eye me-2"></i>Heuristic Analysis Breakdown</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
         <div class="text-center mb-4">
             <div class="display-2 fw-bold text-warning"><?= $heuristicStats['score'] ?></div>
             <p class="mb-0 text-muted">UX & Interaction heuristics across <strong><?= number_format($heuristicStats['total_pages']) ?></strong> patterns.</p>
         </div>
         <?php $stats = $heuristicStats; include __DIR__ . '/../views/engine_formula_card.php'; ?>
      </div>
    </div>
  </div>
</div>

<!-- Journey Score Modal -->
<div class="modal fade" id="journeyScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-success text-white">
        <h2 class="modal-title h5"><i class="bi bi-diagram-3 me-2"></i>User Journey Breakdown</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
         <div class="text-center mb-4">
             <div class="display-2 fw-bold text-success"><?= $journeyStats['score'] ?></div>
             <p class="mb-0 text-muted">Critical flow analysis across <strong><?= number_format($journeyStats['total_pages']) ?></strong> journeys.</p>
         </div>
         <?php $stats = $journeyStats; include __DIR__ . '/../views/engine_formula_card.php'; ?>
      </div>
    </div>
  </div>
</div>

<!-- Insights Modal -->
<div class="modal fade" id="insightsScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-dark text-white">
        <h2 class="modal-title h5"><i class="bi bi-lightbulb me-2"></i>Lighthouse Insights Breakdown</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
         <div class="text-center mb-4">
             <div class="display-2 fw-bold text-dark"><?= $insightStats['score'] ?></div>
             <p class="mb-0 text-muted">Core Web Vitals and Best Practices across <strong><?= number_format($insightStats['total_pages']) ?></strong> pages.</p>
         </div>
         <?php $stats = $insightStats; include __DIR__ . '/../views/engine_formula_card.php'; ?>
      </div>
    </div>
  </div>
</div>

<!-- Metadata Modal -->
<div class="modal fade" id="metadataScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-info text-dark">
        <h2 class="modal-title h5"><i class="bi bi-search me-2"></i>Metadata & Social Breakdown</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
         <div class="text-center mb-4">
             <div class="display-2 fw-bold text-info"><?= $metadataStats['score'] ?></div>
             <p class="mb-0 text-muted">SEO and Social graph integrity across <strong><?= number_format($metadataStats['total_pages']) ?></strong> pages.</p>
         </div>
         <?php $stats = $metadataStats; include __DIR__ . '/../views/engine_formula_card.php'; ?>
      </div>
    </div>
  </div>
</div>

<!-- Content Modal -->
<div class="modal fade" id="contentScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h2 class="modal-title h5"><i class="bi bi-fonts me-2"></i>Content Insights Breakdown</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
         <div class="text-center mb-4">
             <div class="display-2 fw-bold text-primary"><?= $contentStats['score'] ?></div>
             <p class="mb-0 text-muted">Readability and semantic quality across <strong><?= number_format($contentStats['total_pages']) ?></strong> pages.</p>
         </div>
         <?php $stats = $contentStats; include __DIR__ . '/../views/engine_formula_card.php'; ?>
      </div>
    </div>
  </div>
</div>

<!-- Brand Values Modal -->
<div class="modal fade" id="valuesScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-pink text-white">
        <h2 class="modal-title h5"><i class="bi bi-heart me-2"></i>Brand Values Resonance</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
         <div class="row g-3 mb-4">
             <div class="col-md-6">
                 <div class="card bg-light border-0 text-center p-3">
                     <div class="text-uppercase text-muted small fw-bold">Penalization Logic</div>
                     <div class="h5 mb-0">Thesaurus Expansion</div>
                     <small class="text-muted mt-1">Matches include exact terms AND related contextual synonyms defined in the Brand Dictionary.</small>
                 </div>
             </div>
             <div class="col-md-6">
                 <div class="card bg-light border-0 text-center p-3">
                     <div class="text-uppercase text-muted small fw-bold">Mathematical Model</div>
                     <div class="h5 mb-0">Resonance Scaling</div>
                     <small class="text-muted mt-1">The final score is a normalized value where <strong>50% site-wide resonance</strong> yields a perfect 100 score.</small>
                 </div>
             </div>
         </div>

         <div class="card bg-white border rounded p-3 mb-4">
             <h3 class="text-uppercase text-muted small fw-bold mb-3 h6">Formula Verification</h3>
             <div class="font-monospace small p-2 bg-light rounded text-center mb-0">
                 EngineScore = (AvgResonance % × 2) [Capped at 100]
             </div>
         </div>

         <div class="table-responsive">
             <table class="table table-bordered align-middle">
                 <thead class="bg-light">
                     <tr>
                         <th>Component</th>
                         <th width="15%" class="text-center">Value</th>
                         <th width="15%" class="text-center">Contribution</th>
                         <th>Description</th>
                     </tr>
                 </thead>
                 <tbody>
                     <tr>
                         <td><strong>1. Total Matches</strong></td>
                         <td class="text-center"><?= number_format($valuesStats['total_matches'] ?? 0) ?></td>
                         <td class="text-center fw-bold text-pink">--</td>
                         <td><small>Total number of unique brand value keywords or synonyms identified on the site.</small></td>
                     </tr>
                     <tr>
                         <td><strong>2. Site Resonance</strong></td>
                         <td class="text-center"><?= $valuesStats['resonance'] ?>%</td>
                         <td class="text-center fw-bold text-pink"><?= $valuesStats['score'] ?></td>
                         <td><small>Average percentage of keywords encountered across all scanned pages.</small></td>
                     </tr>
                     <tr>
                         <td><strong>3. Resonating Pages</strong></td>
                         <td class="text-center"><?= number_format($valuesStats['resonating_pages'] ?? 0) ?></td>
                         <td class="text-center fw-bold text-pink">--</td>
                         <td><small>Total number of pages that contain at least one resonance match.</small></td>
                     </tr>
                 </tbody>
             </table>
         </div>
      </div>
    </div>
  </div>
</div>

<!-- Neurodivergent Score Modal -->
<div class="modal fade" id="neuroScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header text-white" style="background-color: #17a2b8;">
        <h2 class="modal-title h5"><i class="bi bi-brain me-2"></i>Neurodivergent Accessibility Breakdown</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
          <div class="text-center mb-4">
             <div class="display-2 fw-bold" style="color: #17a2b8;"><?= $neurodivergenceStats['score'] ?></div>
             <p class="mb-0 text-muted">Neurodivergent heuristics audit across <strong><?= number_format($neurodivergenceStats['total_pages']) ?></strong> scannable pages.</p>
         </div>
         <?php $stats = $neurodivergenceStats; include __DIR__ . '/../views/engine_formula_card.php'; ?>
      </div>
    </div>
  </div>
</div>

<!-- COGA Score Modal -->
<div class="modal fade" id="cogaScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header text-white" style="background-color: #0dcaf0;">
        <h2 class="modal-title h5"><i class="bi bi-person-check me-2"></i>Cognitive Accessibility (COGA) Breakdown</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
          <div class="text-center mb-4">
             <div class="display-2 fw-bold text-info"><?= $cogaStats['score'] ?? '--' ?></div>
             <p class="mb-0 text-muted">Cognitive accessibility (W3C COGA) audit across <strong><?= number_format($cogaStats['total_pages'] ?? 0) ?></strong> scannable pages.</p>
         </div>
         <?php $stats = $cogaStats; include __DIR__ . '/../views/engine_formula_card.php'; ?>
      </div>
    </div>
  </div>
</div>

<!-- UX Heuristics Score Modal -->
<div class="modal fade" id="uxScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-secondary text-white">
        <h2 class="modal-title h5"><i class="bi bi-layout-text-window-reverse me-2"></i>UX Heuristics Breakdown</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
          <div class="text-center mb-4">
             <div class="display-2 fw-bold text-secondary"><?= $uxStats['score'] ?? '--' ?></div>
             <p class="mb-0 text-muted">UX Heuristics and usability pattern audit across <strong><?= number_format($uxStats['total_pages'] ?? 0) ?></strong> scannable pages.</p>
         </div>
         <?php $stats = $uxStats; include __DIR__ . '/../views/engine_formula_card.php'; ?>
      </div>
    </div>
  </div>
</div>

<!-- Dedicated Accessibility Score Modal -->
<div class="modal fade" id="accessibilityScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h2 class="modal-title h5"><i class="bi bi-universal-access me-2"></i>Accessibility Compliance Model</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
        <div class="d-flex align-items-center justify-content-center mb-4">
             <div class="display-1 fw-bold <?= ($accessibilityResults['score'] >= 80) ? 'text-success' : (($accessibilityResults['score'] >= 50) ? 'text-warning' : 'text-danger') ?>"><?= $accessibilityResults['score'] ?? 'N/A' ?></div>
             <div class="ms-4 text-start border-start ps-4">
                 <div class="small fw-bold text-uppercase text-muted tracking-wider">Accessibility Score</div>
                 <div class="badge bg-primary px-3 py-2 mt-2"><?= $accessibilityResults['label'] ?? 'Accessibility Compliance Model' ?></div>
             </div>
        </div>

        <div class="card bg-light border-0 mb-4">
            <div class="card-body py-3 text-center">
                <h3 class="text-uppercase text-muted small fw-bold mb-2 h6"><i class="bi bi-calculator-fill me-2"></i>Dedicated Accessibility Formula</h3>
                <div class="font-monospace small">
                    AccessibilityScore = (Static × 0.35) + (Heuristic × 0.20) + (Journey × 0.15) + (COGA × 0.15) + (Neurodivergence × 0.15)
                </div>
                <small class="text-muted d-block mt-2">Explicitly isolates pure compliance &amp; cognitive accessibility metrics (omits SEO, performance, and brand resonance).</small>
            </div>
        </div>

        <h3 class="border-bottom pb-2 mb-3 h6">Accessibility Engine Performance</h3>
        <div class="row g-3 text-center mb-4">
            <div class="col-md-4 col-sm-6">
                <div class="card bg-white border-danger h-100">
                    <div class="card-header bg-danger text-white fw-bold py-1 small">Static WCAG (35%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $accessibilityResults['static_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 col-sm-6">
                <div class="card bg-white border-warning h-100">
                    <div class="card-header bg-warning text-dark fw-bold py-1 small">Heuristics (20%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $accessibilityResults['heuristic_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 col-sm-6">
                <div class="card bg-white border-success h-100">
                    <div class="card-header bg-success text-white fw-bold py-1 small">Journeys (15%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $accessibilityResults['journey_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-sm-6">
                <div class="card bg-white h-100" style="border-color: #0dcaf0 !important;">
                    <div class="card-header text-white fw-bold py-1 small" style="background-color: #0dcaf0;">Cognitive Accessibility (COGA) (15%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $accessibilityResults['coga_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-sm-6">
                <div class="card bg-white h-100" style="border-color: #17a2b8 !important;">
                    <div class="card-header text-white fw-bold py-1 small" style="background-color: #17a2b8;">Neurodivergent Accessibility (15%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $accessibilityResults['neuro_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-white border rounded p-3">
            <h3 class="text-uppercase text-muted small fw-bold mb-3 h6">Evaluation Standards</h3>
            <p class="small text-muted mb-0">
                The Accessibility Score synthesizes automated static code checks (axe-core WCAG 2.2 criteria), interaction-level heuristic state audits, multi-step critical journey validations, cognitive readability thresholds (W3C COGA guidance), and neurodivergent visual comfort rules into an authoritative 0–100 benchmark.
            </p>
        </div>
      </div>
    </div>
  </div>
</div>
