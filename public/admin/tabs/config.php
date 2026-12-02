<?php
// public/admin/tabs/config.php
?>
<div class="tab-pane fade show active" id="config" role="tabpanel">
    <form method="post">
        <input type="hidden" name="action" value="config">
        <h5>Reporting Thresholds</h5>
        <p class="text-muted small">Define when an issue is flagged as "Systemic / Template" vs "Isolated / Content".</p>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label fw-bold small text-uppercase">Template Threshold (%)</label>
                <div class="input-group input-group-sm">
                    <input type="number" name="template_threshold" class="form-control" value="<?= $settings['template_threshold'] ?? 80 ?>" min="1" max="100">
                    <span class="input-group-text px-2">%</span>
                </div>
                <div class="form-text extra-small">Issues appearing on more than this % of pages.</div>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label fw-bold small text-uppercase">Content Threshold (%)</label>
                <div class="input-group input-group-sm">
                    <input type="number" name="content_threshold" class="form-control" value="<?= $settings['content_threshold'] ?? 10 ?>" min="1" max="100">
                    <span class="input-group-text px-2">%</span>
                </div>
                <div class="form-text extra-small">Issues appearing on fewer than this % of pages.</div>
            </div>
        </div>

        <hr>
        <h5>Scan Criteria</h5>
        <p class="text-muted small">Global defaults for all scans.</p>
        <div class="mb-3">
            <label class="form-label fw-bold small text-uppercase">WCAG Level</label>
            <select name="wcag_level" class="form-select form-select-sm">
                <option value="AA" <?= ($settings['wcag_level'] ?? 'AA') === 'AA' ? 'selected' : '' ?>>Level AA (Standard)</option>
                <option value="AAA" <?= ($settings['wcag_level'] ?? 'AA') === 'AAA' ? 'selected' : '' ?>>Level AAA (Strict)</option>
            </select>
        </div>

        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="include_neurodivergence_checks" id="include_neurodivergence_checks" <?= ($settings['include_neurodivergence_checks'] ?? 1) == 1 ? 'checked' : '' ?>>
            <label class="form-check-label fw-bold small text-uppercase" for="include_neurodivergence_checks">
                Include Neurodivergence Checks
            </label>
            <div class="form-text extra-small">Check for small target sizes, justified text, reading level, blocked paste, and other cognitive barriers.</div>
        </div>

        <hr>
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
                <h5 class="mb-0"><i class="bi bi-shield-lock-fill text-warning me-1"></i> Scheduled Maintenance Windows</h5>
                <p class="text-muted small mb-0">Lock specific hours from the scheduler. During locked hours, scans cannot be scheduled and the active worker queue automatically pauses to prevent server resource contention during routine maintenance and backups.</p>
            </div>
            <div class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" onclick="setLockedHoursPreset([0,1])"><i class="bi bi-clock-history me-1"></i> Nightly (00:00-02:00)</button>
                <button type="button" class="btn btn-outline-secondary" onclick="setLockedHoursPreset([3,4])">Early (03:00-05:00)</button>
                <button type="button" class="btn btn-outline-secondary" onclick="setLockedHoursPreset([])">Clear All</button>
            </div>
        </div>


        <?php if (!empty($conflictingSchedules)): ?>
            <div class="alert alert-warning border shadow-sm d-flex justify-content-between align-items-center my-3">
                <div>
                    <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill text-warning me-1"></i> Schedule Conflict Warning</div>
                    <div class="small">
                        <strong><?= count($conflictingSchedules) ?> site(s)</strong> are currently scheduled during protected hours:
                        <ul class="mb-0 mt-1 ps-3">
                            <?php foreach ($conflictingSchedules as $cs): ?>
                                <li><strong><?= htmlspecialchars($cs['name']) ?></strong> (Scheduled at <?= htmlspecialchars($cs['scan_time']) ?> &rarr; Suggested next free slot: <strong><?= htmlspecialchars($cs['suggested_time']) ?></strong>)</li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-warning text-dark fw-bold ms-3" onclick="triggerMigrateConflicts()"><i class="bi bi-arrow-right-circle-fill me-1"></i> Auto-Move to Next Available Hour</button>
            </div>
        <?php endif; ?>

        <div class="card bg-light border-0 p-3 mb-3">
            <label class="form-label fw-bold small text-uppercase mb-2">Select Locked Hours (24-Hour UTC/Server Time)</label>
            <div class="d-flex flex-wrap gap-2" id="lockedHoursSelector">
                <?php for ($h = 0; $h < 24; $h++): 
                    $isLocked = in_array($h, $lockedHours, true);
                    $label = sprintf("%02d:00", $h);
                ?>
                    <div class="form-check form-check-inline m-0">
                        <input class="btn-check" type="checkbox" name="locked_hours[]" id="lock_hour_<?= $h ?>" value="<?= $h ?>" <?= $isLocked ? 'checked' : '' ?>>
                        <label class="btn btn-sm <?= $isLocked ? 'btn-danger' : 'btn-outline-secondary' ?> hour-pill" for="lock_hour_<?= $h ?>" style="min-width: 68px;">
                            <i class="bi <?= $isLocked ? 'bi-lock-fill' : 'bi-unlock' ?> me-1"></i><?= $label ?>
                        </label>
                    </div>
                <?php endfor; ?>
            </div>
            <div class="form-text extra-small mt-2">Green/Grey buttons are open for scanning. Red locked buttons will be completely bypassed by the worker queue and disabled in all site schedule forms.</div>
        </div>
        
        <button type="submit" class="btn btn-primary mt-2">Save Configuration</button>
    </form>
</div>

<script>
function setLockedHoursPreset(hours) {
    for (let h = 0; h < 24; h++) {
        const checkbox = document.getElementById('lock_hour_' + h);
        if (checkbox) {
            checkbox.checked = hours.includes(h);
            const label = document.querySelector('label[for="lock_hour_' + h + '"]');
            if (label) {
                if (checkbox.checked) {
                    label.className = 'btn btn-sm btn-danger hour-pill';
                    label.innerHTML = `<i class="bi bi-lock-fill me-1"></i>${h.toString().padStart(2, '0')}:00`;
                } else {
                    label.className = 'btn btn-sm btn-outline-secondary hour-pill';
                    label.innerHTML = `<i class="bi bi-unlock me-1"></i>${h.toString().padStart(2, '0')}:00`;
                }
            }
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    for (let h = 0; h < 24; h++) {
        const checkbox = document.getElementById('lock_hour_' + h);
        if (checkbox) {
            checkbox.addEventListener('change', function() {
                const label = document.querySelector('label[for="lock_hour_' + h + '"]');
                if (label) {
                    if (this.checked) {
                        label.className = 'btn btn-sm btn-danger hour-pill';
                        label.innerHTML = `<i class="bi bi-lock-fill me-1"></i>${h.toString().padStart(2, '0')}:00`;
                    } else {
                        label.className = 'btn btn-sm btn-outline-secondary hour-pill';
                        label.innerHTML = `<i class="bi bi-unlock me-1"></i>${h.toString().padStart(2, '0')}:00`;
                    }
                }
            });
        }
    }
});

function triggerMigrateConflicts() {
    if (!confirm("Automatically advance all conflicting site scan schedules to their next available unlocked hour?")) return;
    fetch('/api/schedules.php?action=migrate_conflicts', { method: 'POST' })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                alert(res.message);
                window.location.reload();
            } else {
                alert("Error: " + (res.error || "Failed to migrate schedules"));
            }
        })
        .catch(e => alert("Network error: " + e.message));
}
</script>

