<?php
/**
 * @file shared_scripts.php
 * @description Shared JavaScript components and UI logic for site views, including score breakdown modals and chart initializations.
 * 
 * @package FourCore\Site
 * @author  FourCore
 */
?>
<!-- Global JS Dependencies -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<?php if (!empty($siteScanHistory)): ?>
<div class="card shadow-sm mt-4">
    <div class="card-body">
        <h6 class="text-muted text-uppercase small mb-3">
            Site-wide Average <?= $view === 'journeys' ? 'Journey ' : 'Page ' ?> Scan Duration (Last 30 Days)
        </h6>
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
        <h5 class="modal-title"><i class="bi bi-cpu me-2"></i>SixCore Analysis Engine</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
        <div class="d-flex align-items-center justify-content-center mb-4">
             <div class="display-1 fw-bold text-dark"><?= $unifiedResults['score'] ?? 'N/A' ?></div>
             <div class="ms-4 text-start border-start ps-4">
                 <div class="small fw-bold text-uppercase text-muted tracking-wider">Site Omni-Score</div>
                 <div class="badge bg-primary px-3 py-2 mt-2"><?= $unifiedResults['label'] ?? 'SixCore Unified' ?></div>
             </div>
        </div>

        <div class="card bg-light border-0 mb-4">
            <div class="card-body py-3">
                <h6 class="text-uppercase text-muted small fw-bold mb-2"><i class="bi bi-calculator-fill me-2"></i>Site Score Computation</h6>
                <div class="font-monospace small">
                    OmniScore = (Static × 0.30) + (Heuristic × 0.15) + (Journey × 0.15) + (Metadata × 0.15) + (Content × 0.15) + (Insights × 0.10)
                </div>
            </div>
        </div>

        <h6 class="border-bottom pb-2 mb-3">Engine Performance</h6>
        <div class="row g-3 text-center mb-4">
            <div class="col-md-4">
                <div class="card bg-white border-danger h-100">
                    <div class="card-header bg-danger text-white fw-bold py-1 small">Static (30%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['static_score'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-white border-warning h-100">
                    <div class="card-header bg-warning text-dark fw-bold py-1 small">Heuristics (15%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['heuristic_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-white border-success h-100">
                    <div class="card-header bg-success text-white fw-bold py-1 small">Journeys (15%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['journey_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-white border-info h-100">
                    <div class="card-header bg-info text-dark fw-bold py-1 small">Metadata (15%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['metadata_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-white border-primary h-100">
                    <div class="card-header bg-primary text-white fw-bold py-1 small">Content (15%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['content_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-white border-dark h-100">
                    <div class="card-header bg-dark text-white fw-bold py-1 small">Insights (10%)</div>
                    <div class="card-body py-2">
                        <div class="h3 mb-0"><?= $unifiedResults['insights_score'] ?? '--' ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-white border rounded p-3">
            <h6 class="text-uppercase text-muted small fw-bold mb-3">Individual Engine Algorithm</h6>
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
                        <li><strong>Critical Journey Fail:</strong> If Journey Score is <strong>< 40</strong>, Overall Score is capped at <strong>60</strong>.</li>
                        <li><strong>Interaction heuristics:</strong> If Heuristic Score is <strong>< 50</strong>, Overall Score is capped at <strong>75</strong>.</li>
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
      <div class="modal-header bg-success text-white">
        <h5 class="modal-title"><i class="bi bi-file-earmark-text me-2"></i>Static Page Compliance Score</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
          <div class="text-center mb-4">
             <div class="display-2 fw-bold text-success"><?= $staticStats['score'] ?></div>
             <p class="mb-0 text-muted">Measures target compliance (<strong>WCAG <?= htmlspecialchars($site['target_version'] ?? '2.2') ?> <?= htmlspecialchars($site['target_level'] ?? 'AA') ?></strong>) across <strong><?= number_format($staticStats['total_pages']) ?></strong> pages.</p>
         </div>
         <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card bg-light border-0 text-center p-3">
                    <div class="text-uppercase text-muted small fw-bold">The 80/20 Rule</div>
                    <div class="h5 mb-0">Weighted Variety</div>
                    <small class="text-muted mt-1">Unique violation types contribute **80%** to the penalty, while frequency contributes only **20%**.</small>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card bg-light border-0 text-center p-3">
                    <div class="text-uppercase text-muted small fw-bold">Weighted Impact</div>
                    <div class="h5 mb-0">Severity Multipliers</div>
                    <small class="text-muted mt-1">Level **A** (3x), Level **AA** (2x), Level **AAA** (1x), Best Practice (0.5x).</small>
                </div>
            </div>
         </div>
         <div class="table-responsive">
             <table class="table table-bordered align-middle">
                 <thead class="bg-light">
                     <tr>
                         <th>Component</th>
                         <th width="15%" class="text-center">Weight</th>
                         <th width="15%" class="text-center">Your Score</th>
                         <th>Description</th>
                     </tr>
                 </thead>
                 <tbody>
                     <tr>
                         <td><strong>1. Issue Density</strong></td>
                         <td class="text-center">60%</td>
                         <td class="text-center fw-bold text-primary"><?= $staticStats['breakdown']['compliance'] ?></td>
                         <td><small>Calculated using <strong>Smart Density</strong>. This rewards fixing template-level issues that affect many pages.</small></td>
                     </tr>
                     <tr>
                         <td><strong>2. Criteria Breadth</strong></td>
                         <td class="text-center">20%</td>
                         <td class="text-center fw-bold text-primary"><?= $staticStats['breakdown']['breadth'] ?></td>
                         <td><small>Penalizes the variety of WCAG criteria failed.</small></td>
                     </tr>
                     <tr>
                         <td><strong>3. Excellence</strong></td>
                         <td class="text-center">20%</td>
                         <td class="text-center fw-bold text-primary"><?= $staticStats['breakdown']['excellence'] ?></td>
                         <td><small>Bonus points for adhering to **WCAG AAA** standards and **Best Practices**.</small></td>
                     </tr>
                 </tbody>
             </table>
         </div>
      </div>
    </div>
  </div>
</div>

<!-- Interactive/Heuristic/Journey Modal -->
<div class="modal fade" id="journeyScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title"><i class="bi bi-diagram-3 me-2"></i>Interactive Score</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
         <div class="text-center mb-4">
             <div class="display-2 fw-bold text-primary"><?= $journeyStats['score'] ?></div>
             <p class="mb-0 text-muted">Measures interaction quality against target <strong>WCAG <?= htmlspecialchars($site['target_version'] ?? '2.2') ?> <?= htmlspecialchars($site['target_level'] ?? 'AA') ?></strong>.</p>
         </div>
         <div class="table-responsive">
             <table class="table table-bordered align-middle">
                 <thead class="bg-light">
                     <tr><th>Component</th><th width="15%" class="text-center">Weight</th><th width="15%" class="text-center">Your Score</th><th>Description</th></tr>
                 </thead>
                 <tbody>
                     <tr><td><strong>1. Interaction Density</strong></td><td class="text-center">60%</td><td class="text-center fw-bold text-primary"><?= $journeyStats['breakdown']['compliance'] ?></td><td><small>Penalizes functional blockers like traps and focus loss.</small></td></tr>
                     <tr><td><strong>2. Journey Health</strong></td><td class="text-center">20%</td><td class="text-center fw-bold text-primary"><?= $journeyStats['breakdown']['breadth'] ?></td><td><small>Success rate of critical flows.</small></td></tr>
                     <tr><td><strong>3. Pattern Analysis</strong></td><td class="text-center">20%</td><td class="text-center fw-bold text-primary"><?= $journeyStats['breakdown']['excellence'] ?></td><td><small>Excellence score for advanced heuristics.</small></td></tr>
                 </tbody>
             </table>
         </div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="heuristicScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-warning text-dark">
        <h5 class="modal-title"><i class="bi bi-eye me-2"></i>Heuristic Score</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
         <div class="text-center mb-4">
             <div class="display-2 fw-bold text-warning"><?= $heuristicStats['score'] ?></div>
             <p class="mb-0 text-muted">Measures heuristic compliance against target <strong>WCAG <?= htmlspecialchars($site['target_version'] ?? '2.2') ?> <?= htmlspecialchars($site['target_level'] ?? 'AA') ?></strong>.</p>
         </div>
      </div>
    </div>
  </div>
</div>


<script type="text/javascript">
    const queueBtn = document.getElementById('queueScan');
    if(queueBtn) {
        queueBtn.addEventListener('click', function() {
            if (!confirm('This will reset all pages to "queued" and the background worker will re-scan them. Continue?')) return;
            this.disabled = true; this.textContent = 'Queuing...';
            fetch('/api/queue_scan.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ site_id: <?= $site_id ?> })
            })
            .then(async response => {
                const isJson = response.headers.get('content-type')?.includes('application/json');
                const data = isJson ? await response.json() : null;
                if (!response.ok) throw new Error(`API Error (${response.status})`);
                if (data && data.success) { alert('Manual scan requested!'); location.reload(); }
                else throw new Error(data.error || 'Unknown server error');
            })
            .catch(error => { alert('Error queuing scan: ' + error.message); this.disabled = false; this.textContent = 'Request Manual Scan'; });
        });
    }
</script>
