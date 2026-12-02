<?php
/**
 * @file scanner_optimization_modal.php
 * @description Modal for analyzing active scanner velocity, duty cycle, and tuning batch size and cron schedule.
 * 
 * @package Site Audit\Includes
 * @author  Site Audit
 */
?>
<!-- Scanner Throughput & Schedule Optimizer Modal -->
<div class="modal fade" id="scannerOptimizationModal" tabindex="-1" aria-labelledby="scannerOptimizationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content shadow border-0">
            <!-- Modal Header -->
            <div class="modal-header bg-dark text-white py-3 border-secondary">
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-warning text-dark p-2 rounded shadow-sm">
                        <i class="bi bi-speedometer2 fs-4"></i>
                    </div>
                    <div>
                        <h2 class="modal-title h5 fw-bold mb-0 text-white" id="scannerOptimizationModalLabel">
                            Scanner Velocity &amp; Schedule Optimizer
                        </h2>
                        <small class="text-white-50">
                            Strict active processing throughput and batch/cron tuning to eliminate empty idle time between runs.
                        </small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <!-- Modal Body -->
            <div class="modal-body p-3 p-md-4 bg-light">
                <!-- Inline Alert Feedback -->
                <div id="optModalAlert" class="alert alert-success d-none py-2 px-3 mb-3 small d-flex align-items-center justify-content-between shadow-sm" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-check-circle-fill fs-5" id="optModalAlertIcon"></i>
                        <span id="optModalAlertMsg"></span>
                    </div>
                    <button type="button" class="btn-close btn-sm" aria-label="Close" onclick="document.getElementById('optModalAlert').classList.add('d-none')"></button>
                </div>

                <!-- Range Selector Bar -->
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 bg-white p-2 rounded border shadow-sm">
                    <div class="d-flex align-items-center gap-2">
                        <span class="text-muted small fw-bold text-uppercase"><i class="bi bi-funnel me-1"></i>Analysis Window:</span>
                        <div class="btn-group btn-group-sm" role="group" aria-label="Time range">
                            <button type="button" class="btn btn-outline-secondary js-opt-range active" data-range="24h">Last 24 Hours</button>
                            <button type="button" class="btn btn-outline-secondary js-opt-range" data-range="1h">Last 1 Hour</button>
                            <button type="button" class="btn btn-outline-secondary js-opt-range" data-range="7d">Last 7 Days</button>
                        </div>
                    </div>
                    <div class="text-muted small" id="optFallbackNotice" style="display: none;">
                        <span class="badge bg-secondary-subtle text-secondary border"><i class="bi bi-info-circle me-1"></i>Using recent scan telemetry</span>
                    </div>
                </div>

                <!-- Loading Spinner State -->
                <div id="optModalLoading" class="text-center py-5">
                    <div class="spinner-border text-primary mb-2" role="status"></div>
                    <div class="text-muted small">Calculating active scanner velocity...</div>
                </div>

                <!-- Main Content (Populated via JS) -->
                <div id="optModalContent" class="d-none">
                    <!-- 4 Metric Cards Grid -->
                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-3">
                            <div class="card border-0 shadow-sm border-start border-4 border-warning bg-white h-100">
                                <div class="card-body p-3">
                                    <div class="text-muted small text-uppercase fw-semibold">Active Velocity</div>
                                    <div class="d-flex align-items-baseline gap-1 my-1">
                                        <span class="fs-2 fw-bold text-dark" id="optStatActiveSpeed">-</span>
                                        <span class="text-muted small">jobs/min</span>
                                    </div>
                                    <small class="text-muted d-block" id="optStatAvgDuration">Avg: -s per page</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-6 col-md-3">
                            <div class="card border-0 shadow-sm border-start border-4 border-info bg-white h-100">
                                <div class="card-body p-3">
                                    <div class="text-muted small text-uppercase fw-semibold">Active Duty Cycle</div>
                                    <div class="d-flex align-items-baseline gap-1 my-1">
                                        <span class="fs-2 fw-bold text-dark" id="optStatDutyCycle">-</span>
                                        <span class="text-muted small">active</span>
                                    </div>
                                    <small class="text-muted d-block" id="optStatIdleGap">Idle gap: - min</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-6 col-md-3">
                            <div class="card border-0 shadow-sm border-start border-4 border-primary bg-white h-100">
                                <div class="card-body p-3">
                                    <div class="text-muted small text-uppercase fw-semibold">Current Batch Size</div>
                                    <div class="d-flex align-items-baseline gap-1 my-1">
                                        <span class="fs-2 fw-bold text-dark" id="optStatBatchLimit">-</span>
                                        <span class="text-muted small">jobs / run</span>
                                    </div>
                                    <small class="text-muted d-block" id="optStatBatchRuntime">Takes ~- to run</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-6 col-md-3">
                            <div class="card border-0 shadow-sm border-start border-4 border-success bg-white h-100">
                                <div class="card-body p-3">
                                    <div class="text-muted small text-uppercase fw-semibold">Observed Cron Schedule</div>
                                    <div class="d-flex align-items-baseline gap-1 my-1">
                                        <span class="fs-2 fw-bold text-dark" id="optStatCronInterval">-</span>
                                        <span class="text-muted small">minutes</span>
                                    </div>
                                    <small class="text-muted d-block" id="optStatCapacity">Max: ~- jobs/hr</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Visual Duty Cycle Timeline Bar -->
                    <div class="card border-0 shadow-sm bg-white mb-3">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-1">
                                <strong class="small text-uppercase text-muted">Single Cron Cycle Timeline Breakdown</strong>
                                <span class="small text-muted" id="optTimelineLegend">
                                    <span class="badge bg-primary me-1">&nbsp;</span> Active Scanning &nbsp;
                                    <span class="badge bg-secondary-subtle text-dark border me-1">&nbsp;</span> Empty Idle Gap
                                </span>
                            </div>

                            <div class="progress" style="height: 28px; border-radius: 6px; font-size: 0.8rem; font-weight: 600;">
                                <div id="optProgressBarActive" class="progress-bar bg-primary progress-bar-striped progress-bar-animated" role="progressbar" style="width: 50%;" aria-valuenow="50" aria-valuemin="0" aria-valuemax="100">
                                    <span id="optProgressLabelActive">Active: 2.1m (42%)</span>
                                </div>
                                <div id="optProgressBarIdle" class="progress-bar bg-light text-muted border-start" role="progressbar" style="width: 50%;" aria-valuenow="50" aria-valuemin="0" aria-valuemax="100">
                                    <span id="optProgressLabelIdle">Idle Gap: 2.9m (58%)</span>
                                </div>
                            </div>

                            <div class="small text-muted mt-2" id="optCycleExplanation">
                                The scanner completes its batch in <strong>2.1 minutes</strong> and exits. The server sits idle for <strong>2.9 minutes</strong> before the next scheduled cron restart, leaving the queue paused.
                            </div>
                        </div>
                    </div>

                    <!-- Interactive What-If Tuning Calculator & Direct Action -->
                    <div class="row g-3 mb-3">
                        <!-- Left: Interactive Tuning Controls -->
                        <div class="col-12 col-lg-7">
                            <div class="card border-0 shadow-sm bg-white h-100">
                                <div class="card-header bg-white py-2 border-bottom d-flex justify-content-between align-items-center">
                                    <strong class="text-dark"><i class="bi bi-sliders text-warning me-1"></i> Interactive Batch &amp; Schedule Calculator</strong>
                                    <span class="badge bg-light text-muted border">Live Preview</span>
                                </div>
                                <div class="card-body p-3">
                                    <!-- Batch Size Slider -->
                                    <div class="mb-3">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <label for="optCalcBatchInput" class="form-label mb-0 fw-semibold small">
                                                Batch Size (<code>worker_limit</code>)
                                            </label>
                                            <span class="badge bg-primary fs-6 px-2 py-1" id="optCalcBatchBadge">5 jobs</span>
                                        </div>
                                        <input type="range" class="form-range" min="1" max="50" step="1" id="optCalcBatchSlider" value="5">
                                        <div class="d-flex justify-content-between small text-muted">
                                            <span>1 job (safe memory)</span>
                                            <span>25 jobs</span>
                                            <span>50 jobs (continuous)</span>
                                        </div>
                                    </div>

                                    <!-- Cron Interval Selector -->
                                    <div class="mb-3">
                                        <label for="optCalcCronSelect" class="form-label fw-semibold small mb-1">
                                            Cron Schedule Frequency
                                        </label>
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text bg-light text-muted"><i class="bi bi-clock"></i></span>
                                            <select id="optCalcCronSelect" class="form-select">
                                                <option value="1">Every 1 minute (Fastest turnaround)</option>
                                                <option value="2">Every 2 minutes</option>
                                                <option value="3">Every 3 minutes</option>
                                                <option value="5" selected>Every 5 minutes (Standard default)</option>
                                                <option value="10">Every 10 minutes</option>
                                                <option value="15">Every 15 minutes</option>
                                            </select>
                                        </div>
                                    </div>

                                    <!-- Projected Result Summary Callout -->
                                    <div class="p-3 bg-light rounded border small">
                                        <div class="row g-2 text-center">
                                            <div class="col-4 border-end">
                                                <div class="text-muted small">Batch Runtime</div>
                                                <strong class="fs-6 text-dark" id="optCalcRuntimeDisplay">-</strong>
                                            </div>
                                            <div class="col-4 border-end">
                                                <div class="text-muted small">Idle Gap</div>
                                                <strong class="fs-6 text-dark" id="optCalcIdleDisplay">-</strong>
                                            </div>
                                            <div class="col-4">
                                                <div class="text-muted small">Effective Rate</div>
                                                <strong class="fs-6 text-success" id="optCalcRateDisplay">- / hr</strong>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Dynamic Overlap Warning Banner -->
                                    <div id="optCalcWarning" class="alert alert-warning py-2 px-3 mt-3 mb-0 small d-none">
                                        <i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>
                                        <strong>Potential Overlap:</strong> The estimated batch runtime exceeds your cron interval. Ensure your worker slot limit (<code>max_scanner_workers</code>) allows concurrent processes, or decrease the batch size.
                                    </div>
                                </div>
                                <div class="card-footer bg-white border-top py-2 d-flex justify-content-between align-items-center">
                                    <small class="text-muted">Updates <code>worker_limit</code> in database</small>
                                    <button type="button" class="btn btn-sm btn-primary shadow-sm" id="btnSaveBatchSize">
                                        <i class="bi bi-check2-circle me-1"></i> Apply Batch Size (<span id="btnSaveBatchNum">5</span>)
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Right: Actionable Tuning Presets -->
                        <div class="col-12 col-lg-5">
                            <div class="card border-0 shadow-sm bg-white h-100">
                                <div class="card-header bg-white py-2 border-bottom">
                                    <strong class="text-dark"><i class="bi bi-lightning-charge text-warning me-1"></i> Recommended Presets</strong>
                                </div>
                                <div class="card-body p-3 d-flex flex-column gap-2">
                                    <!-- Preset 1: Zero Idle Gap -->
                                    <div class="border rounded p-2 bg-light">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <strong class="small text-primary"><i class="bi bi-infinity me-1"></i>Continuous Flow</strong>
                                            <button type="button" class="btn btn-xs btn-outline-primary py-0 px-2 rounded-pill js-apply-preset" id="btnPresetZeroGap" style="font-size: 0.75rem;">Apply</button>
                                        </div>
                                        <div class="small text-muted mb-1" id="presetZeroGapDesc">
                                            Increase batch to <strong>11 jobs</strong> to match your 5m cron, eliminating the idle gap.
                                        </div>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 0.7rem;">90% duty cycle</span>
                                    </div>

                                    <!-- Preset 2: Low-Latency Quick Recycling -->
                                    <div class="border rounded p-2 bg-light">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <strong class="small text-success"><i class="bi bi-arrow-repeat me-1"></i>Low-Latency Recycling</strong>
                                            <button type="button" class="btn btn-xs btn-outline-success py-0 px-2 rounded-pill js-apply-preset" id="btnPresetQuickRecycle" style="font-size: 0.75rem;">Apply</button>
                                        </div>
                                        <div class="small text-muted mb-1">
                                            Keep batch at <strong>5 jobs</strong> (low Chrome RAM) and tighten Plesk cron to <strong>every 2 mins</strong>.
                                        </div>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.7rem;">Fast pickup</span>
                                    </div>

                                    <!-- Preset 3: VPS Conservative -->
                                    <div class="border rounded p-2 bg-light">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <strong class="small text-secondary"><i class="bi bi-shield-check me-1"></i>VPS Conservative</strong>
                                            <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 rounded-pill js-apply-preset" id="btnPresetConservative" style="font-size: 0.75rem;">Apply</button>
                                        </div>
                                        <div class="small text-muted mb-1">
                                            Standard batch of <strong>5 jobs</strong> every <strong>5 mins</strong> for low CPU/RAM environments.
                                        </div>
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle" style="font-size: 0.7rem;">Lowest RAM</span>
                                    </div>

                                    <!-- Cron Task Snippet -->
                                    <div class="mt-auto pt-2 border-top">
                                        <label class="form-label small text-muted mb-1">Plesk Scheduled Task Command:</label>
                                        <div class="input-group input-group-sm">
                                            <input type="text" class="form-control font-monospace bg-light" id="optCronCommandSnippet" value="/path/to/site-audit/scripts/run_cron_worker.sh 5m" readonly style="font-size: 0.75rem;">
                                            <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('optCronCommandSnippet').value); this.innerText='Copied!'; setTimeout(() => this.innerText='Copy', 1500);" title="Copy cron command">Copy</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Job Duration Distribution (Fast vs Heavy Pages) -->
                    <div class="card border-0 shadow-sm bg-white">
                        <div class="card-body p-3">
                            <strong class="small text-uppercase text-muted d-block mb-2">Scan Duration Distribution</strong>
                            <div class="row g-2 text-center small">
                                <div class="col-4">
                                    <div class="p-2 border rounded bg-light">
                                        <span class="text-success fw-bold d-block fs-5" id="optCountFast">0</span>
                                        <span class="text-muted">Fast (< 15s)</span>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="p-2 border rounded bg-light">
                                        <span class="text-primary fw-bold d-block fs-5" id="optCountModerate">0</span>
                                        <span class="text-muted">Moderate (15s – 45s)</span>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="p-2 border rounded bg-light">
                                        <span class="text-danger fw-bold d-block fs-5" id="optCountHeavy">0</span>
                                        <span class="text-muted">Heavy (> 45s)</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="modal-footer bg-light py-2 d-flex justify-content-between align-items-center">
                <div class="small text-muted">
                    <i class="bi bi-info-circle me-1"></i> Active velocity calculated strictly from page scanning execution time in <code>scan_history</code>.
                </div>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Script -->
<script>
(function() {
    const modalEl = document.getElementById('scannerOptimizationModal');
    if (!modalEl) return;

    let currentMetrics = null;
    let activeRange = '24h';

    const rangeBtns = modalEl.querySelectorAll('.js-opt-range');
    const loadingEl = document.getElementById('optModalLoading');
    const contentEl = document.getElementById('optModalContent');
    const alertBox = document.getElementById('optModalAlert');
    const alertMsg = document.getElementById('optModalAlertMsg');
    const alertIcon = document.getElementById('optModalAlertIcon');
    const fallbackNotice = document.getElementById('optFallbackNotice');

    // Controls
    const batchSlider = document.getElementById('optCalcBatchSlider');
    const batchBadge = document.getElementById('optCalcBatchBadge');
    const cronSelect = document.getElementById('optCalcCronSelect');
    const btnSaveBatch = document.getElementById('btnSaveBatchSize');
    const btnSaveBatchNum = document.getElementById('btnSaveBatchNum');
    const cronCommandSnippet = document.getElementById('optCronCommandSnippet');

    function showAlert(msg, type) {
        type = type || 'success';
        if (!alertBox || !alertMsg) return;
        alertBox.className = `alert alert-${type} py-2 px-3 mb-3 small d-flex align-items-center justify-content-between shadow-sm`;
        if (alertIcon) {
            alertIcon.className = type === 'success' ? 'bi bi-check-circle-fill fs-5 text-success me-2' : 'bi bi-exclamation-triangle-fill fs-5 text-danger me-2';
        }
        alertMsg.textContent = msg;
        alertBox.classList.remove('d-none');
    }

    // Fetch metrics from API
    function fetchMetrics(range) {
        range = range || activeRange;
        loadingEl.classList.remove('d-none');
        contentEl.classList.add('d-none');

        fetch(`/api/scanner_throughput.php?range=${encodeURIComponent(range)}`)
            .then(r => r.json())
            .then(data => {
                loadingEl.classList.add('d-none');
                if (data.success && data.metrics) {
                    currentMetrics = data.metrics;
                    contentEl.classList.remove('d-none');
                    renderMetrics(currentMetrics);
                } else {
                    showAlert(data.error || 'Could not fetch throughput metrics.', 'danger');
                }
            })
            .catch(err => {
                loadingEl.classList.add('d-none');
                showAlert('Failed to connect to throughput API: ' + err.message, 'danger');
            });
    }

    // Render metrics onto DOM
    function renderMetrics(m) {
        // Fallback indicator
        if (fallbackNotice) {
            fallbackNotice.style.display = m.is_fallback ? 'block' : 'none';
        }

        // 4 KPI Cards
        document.getElementById('optStatActiveSpeed').textContent = m.active_jobs_per_min;
        document.getElementById('optStatAvgDuration').textContent = `Avg: ${m.avg_duration_sec}s per page`;
        document.getElementById('optStatDutyCycle').textContent = `${m.duty_cycle_percent}%`;
        document.getElementById('optStatIdleGap').textContent = `Idle gap: ${m.idle_gap_min}m`;
        document.getElementById('optStatBatchLimit').textContent = m.batch_limit;
        document.getElementById('optStatBatchRuntime').textContent = `Takes ~${m.batch_duration_min}m to run`;
        document.getElementById('optStatCronInterval').textContent = m.cron_interval_minutes;
        document.getElementById('optStatCapacity').textContent = `Max: ~${m.jobs_per_hour_continuous} jobs/hr`;

        // Timeline Progress Bar
        const activePct = Math.min(100, Math.max(5, m.duty_cycle_percent));
        const idlePct = Math.max(0, 100 - activePct);

        const pbActive = document.getElementById('optProgressBarActive');
        const pbIdle = document.getElementById('optProgressBarIdle');
        const lblActive = document.getElementById('optProgressLabelActive');
        const lblIdle = document.getElementById('optProgressLabelIdle');

        if (pbActive) {
            pbActive.style.width = activePct + '%';
            pbActive.setAttribute('aria-valuenow', activePct);
        }
        if (pbIdle) {
            pbIdle.style.width = idlePct + '%';
            pbIdle.setAttribute('aria-valuenow', idlePct);
        }
        if (lblActive) {
            lblActive.textContent = `Active: ${m.batch_duration_min}m (${m.duty_cycle_percent}%)`;
        }
        if (lblIdle) {
            lblIdle.textContent = m.idle_gap_min > 0 ? `Idle Gap: ${m.idle_gap_min}m (${m.idle_percent}%)` : 'Continuous (0m idle)';
        }

        const explanationEl = document.getElementById('optCycleExplanation');
        if (explanationEl) {
            if (m.idle_gap_min > 0) {
                explanationEl.innerHTML = `At current speed (<strong>${m.avg_duration_sec}s</strong> per page), a batch of <strong>${m.batch_limit}</strong> jobs completes in <strong>${m.batch_duration_min} minutes</strong>. The worker exits, leaving the scanner idle for <strong>${m.idle_gap_min} minutes</strong> until the next scheduled cron restart.`;
            } else {
                explanationEl.innerHTML = `At current speed (<strong>${m.avg_duration_sec}s</strong> per page), a batch of <strong>${m.batch_limit}</strong> jobs spans the entire <strong>${m.cron_interval_minutes}m</strong> cron window with near zero idle downtime.`;
            }
        }

        // Job Duration Distribution
        document.getElementById('optCountFast').textContent = m.count_fast.toLocaleString();
        document.getElementById('optCountModerate').textContent = m.count_moderate.toLocaleString();
        document.getElementById('optCountHeavy').textContent = m.count_heavy.toLocaleString();

        // Preset 1: Zero Gap Recommendation
        const recBatch = m.recommendations.optimal_batch_size || 10;
        const zeroGapDesc = document.getElementById('presetZeroGapDesc');
        if (zeroGapDesc) {
            zeroGapDesc.innerHTML = `Increase batch to <strong>${recBatch} jobs</strong> to match your ${m.cron_interval_minutes}m cron, eliminating the idle gap.`;
        }

        // Sync Calculator Initial Controls
        if (batchSlider) {
            batchSlider.value = m.batch_limit;
            if (batchBadge) batchBadge.textContent = `${m.batch_limit} jobs`;
            if (btnSaveBatchNum) btnSaveBatchNum.textContent = m.batch_limit;
        }
        if (cronSelect) {
            const availOptions = Array.from(cronSelect.options).map(o => parseInt(o.value, 10));
            if (availOptions.includes(m.cron_interval_minutes)) {
                cronSelect.value = String(m.cron_interval_minutes);
            }
        }

        updateCalculatorPreview();
    }

    // Dynamic Live Calculator Preview
    function updateCalculatorPreview() {
        if (!currentMetrics) return;

        const batch = parseInt(batchSlider.value, 10) || 5;
        const cronMin = parseInt(cronSelect.value, 10) || 5;
        const avgSec = currentMetrics.avg_duration_sec || 25;
        const scanDelay = currentMetrics.scan_delay || 0;

        if (batchBadge) batchBadge.textContent = `${batch} jobs`;
        if (btnSaveBatchNum) btnSaveBatchNum.textContent = batch;

        // Calculations
        const runtimeSec = Math.round(batch * (avgSec + scanDelay));
        const runtimeMin = (runtimeSec / 60).toFixed(1);
        const cronSec = cronMin * 60;
        const idleSec = Math.max(0, cronSec - runtimeSec);
        const idleMin = (idleSec / 60).toFixed(1);

        const batchesPerHour = cronMin > 0 ? (60 / cronMin) : 12;
        const effectiveRatePerHour = Math.round(batchesPerHour * batch);

        const runtimeEl = document.getElementById('optCalcRuntimeDisplay');
        const idleEl = document.getElementById('optCalcIdleDisplay');
        const rateEl = document.getElementById('optCalcRateDisplay');
        const warningEl = document.getElementById('optCalcWarning');

        if (runtimeEl) runtimeEl.textContent = `${runtimeMin}m (${runtimeSec}s)`;
        if (idleEl) idleEl.textContent = idleSec > 0 ? `${idleMin}m gap` : '0s (full)';
        if (rateEl) rateEl.textContent = `~${effectiveRatePerHour} / hr`;

        // Warning if runtime exceeds cron
        if (warningEl) {
            if (runtimeSec > cronSec) {
                warningEl.classList.remove('d-none');
            } else {
                warningEl.classList.add('d-none');
            }
        }

        // Update copyable snippet
        if (cronCommandSnippet) {
            cronCommandSnippet.value = `/path/to/site-audit/scripts/run_cron_worker.sh ${cronMin}m`;
        }
    }

    // Event Listeners for Controls
    if (batchSlider) {
        batchSlider.addEventListener('input', updateCalculatorPreview);
    }
    if (cronSelect) {
        cronSelect.addEventListener('change', updateCalculatorPreview);
    }

    // Presets
    const btnPresetZeroGap = document.getElementById('btnPresetZeroGap');
    if (btnPresetZeroGap) {
        btnPresetZeroGap.addEventListener('click', function() {
            if (!currentMetrics) return;
            const rec = currentMetrics.recommendations.optimal_batch_size || 10;
            batchSlider.value = rec;
            cronSelect.value = String(currentMetrics.cron_interval_minutes || 5);
            updateCalculatorPreview();
        });
    }

    const btnPresetQuickRecycle = document.getElementById('btnPresetQuickRecycle');
    if (btnPresetQuickRecycle) {
        btnPresetQuickRecycle.addEventListener('click', function() {
            batchSlider.value = 5;
            cronSelect.value = '2';
            updateCalculatorPreview();
        });
    }

    const btnPresetConservative = document.getElementById('btnPresetConservative');
    if (btnPresetConservative) {
        btnPresetConservative.addEventListener('click', function() {
            batchSlider.value = 5;
            cronSelect.value = '5';
            updateCalculatorPreview();
        });
    }

    // Save Batch Size Action
    if (btnSaveBatch) {
        btnSaveBatch.addEventListener('click', function() {
            const batchVal = parseInt(batchSlider.value, 10);
            if (!batchVal || batchVal < 1) return;

            const origHtml = btnSaveBatch.innerHTML;
            btnSaveBatch.disabled = true;
            btnSaveBatch.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

            fetch('/api/scanner_throughput.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ worker_limit: batchVal }).toString()
            })
            .then(r => r.json())
            .then(data => {
                btnSaveBatch.disabled = false;
                btnSaveBatch.innerHTML = origHtml;

                if (data.success) {
                    showAlert(`Batch size updated to ${batchVal} jobs! The next scheduled worker run will apply this limit.`, 'success');
                    if (data.metrics) {
                        currentMetrics = data.metrics;
                        renderMetrics(currentMetrics);
                    }
                    // Trigger queue monitor live refresh if available
                    if (typeof updateStats === 'function') {
                        updateStats();
                    }
                } else {
                    showAlert(data.error || 'Failed to update batch setting.', 'danger');
                }
            })
            .catch(err => {
                btnSaveBatch.disabled = false;
                btnSaveBatch.innerHTML = origHtml;
                showAlert('Network error: ' + err.message, 'danger');
            });
        });
    }

    // Range Buttons
    rangeBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            rangeBtns.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            activeRange = this.dataset.range || '24h';
            fetchMetrics(activeRange);
        });
    });

    // Modal Shown Event
    modalEl.addEventListener('show.bs.modal', function() {
        if (alertBox) alertBox.classList.add('d-none');
        fetchMetrics(activeRange);
    });
})();
</script>

