<div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="text-muted mb-0">Interactive flows allow you to script and test complex interactions (e.g. login, checkout).</p>
        <div class="d-flex gap-2">
            <a href="edit_journey.php?site_id=<?= $site_id ?>" class="btn btn-outline-primary btn-sm">+ New Journey</a>
        </div>
    </div>

    <?php if (empty($journeys)): ?>
        <div class="alert alert-info py-4 text-center">
            <h4 class="alert-heading"><i class="bi bi-diagram-3"></i> No Journeys Yet</h4>
            <p>Create your first journey to test interactive parts of your site.</p>
            <a href="edit_journey.php?site_id=<?= $site_id ?>" class="btn btn-primary mt-2">Create Journey</a>
        </div>
    <?php else: ?>
        <form method="POST" id="bulkJourneyForm"></form>
            <!-- BULK ACTIONS TOOLBAR -->
            <div class="d-flex align-items-center justify-content-between bg-light p-2 mb-3 rounded border">
                <div class="d-flex align-items-center gap-3">
                    <div class="form-check ms-2">
                        <input class="form-check-input" type="checkbox" id="selectAllJourneys" form="bulkJourneyForm">
                        <label class="form-check-label small text-muted text-uppercase fw-bold" for="selectAllJourneys">Select All</label>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="dropdown">
                        <button class="btn btn-secondary btn-sm dropdown-toggle disabled" type="button" id="bulkActionBtn" data-bs-toggle="dropdown" aria-expanded="false">
                            Bulk Actions (<span id="selectedCount">0</span>)
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                            <li>
                                <button type="submit" form="bulkJourneyForm" name="bulk_journey_action" value="queue_journeys" class="dropdown-item d-flex align-items-center gap-2 py-2">
                                    <i class="bi bi-arrow-clockwise text-primary"></i>
                                    <span>Rescan Selected</span>
                                </button>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <button type="submit" form="bulkJourneyForm" name="bulk_journey_action" value="delete_journeys" 
                                        class="dropdown-item d-flex align-items-center gap-2 py-2 text-danger"
                                        onclick="return confirm('Delete all selected journeys?');">
                                    <i class="bi bi-trash"></i>
                                    <span>Delete Selected</span>
                                </button>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-column gap-3">
            <?php foreach ($journeys as $j): 
                $steps = json_decode($j['steps'], true);
                $stepCount = is_array($steps) ? count($steps) : 0;
                $displayStepCount = $stepCount + 1; // + Load step
                
                $runStats = $repo->getJourneyRunStats($site_id, $j['id']);

                $score = '-';
                $scoreClass = 'text-muted';
                $scoreBadgeClass = 'bg-light text-muted border';
                $scoreLabel = 'Pending';
                $c = ['A'=>0, 'AA'=>0, 'AAA'=>0, 'BP'=>0, '508'=>0, 'Review'=>0, 'Total'=>0];
                $lastScanned = 'Never';
                $hasData = false;
                $isQueued = false;

                if ($runStats) {
                    $isQueued = ($runStats['status'] === 'queued');
                    
                    if (!$isQueued && $runStats['last_checked']) {
                        $hasData = true;
                        $lastScanned = date('M d, H:i', strtotime($runStats['last_checked']));
                        
                        $score = $runStats['score'];
                        $c = $runStats['counts'] ?? $c;
                        
                        $scoreClass = $score >= 80 ? 'text-success' : ($score >= 50 ? 'text-warning' : 'text-danger');
                        $scoreBadgeClass = $score >= 80 ? 'bg-success' : ($score >= 50 ? 'bg-warning' : 'bg-danger');
                        $scoreLabel = $score >= 90 ? 'Excellent' : ($score >= 80 ? 'Good' : ($score >= 50 ? 'Needs Work' : 'Critical'));
                    } elseif ($isQueued) {
                        $lastScanned = 'Queued'; 
                    }
                }
            ?>
                <div class="card shadow-sm border-0 journey-card">
                    <div class="card-body p-3">
                        <div class="row align-items-center">
                            
                            <!-- 0. Multi-select -->
                            <div class="col-auto">
                                <div class="form-check ms-1">
                                    <input class="form-check-input journey-checkbox" type="checkbox" name="journey_ids[]" value="<?= $j['id'] ?>" form="bulkJourneyForm">
                                </div>
                            </div>

                            <!-- 1. Info Section (Title & Desc Tooltip) -->
                            <div class="col">
                                <div class="d-flex align-items-center">
                                    <h5 class="mb-0">
                                        <a href="journey_report.php?id=<?= $j['id'] ?>" class="text-decoration-none text-dark">
                                            <?= htmlspecialchars($j['name']) ?>
                                        </a>
                                    </h5>
                                    <?php if (!empty($j['description'])): ?>
                                        <i class="bi bi-info-circle text-muted ms-2" 
                                           data-bs-toggle="tooltip" 
                                           data-bs-placement="top" 
                                           title="<?= htmlspecialchars($j['description']) ?>"></i>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- 2. Metrics (Steps) -->
                            <div class="col-auto text-center border-start d-none d-md-block" style="width: 100px;">
                                <span class="h5 d-block mb-0 text-dark"><?= $displayStepCount ?></span>
                                <small class="text-muted text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.5px;">Steps</small>
                            </div>

                            <!-- 3. Metrics (Score) -->
                            <div class="col-auto text-center border-start" style="width: 140px;">
                                <?php if ($isQueued): ?>
                                     <div class="badge bg-secondary"><i class="bi bi-hourglass-split me-1"></i>Queued</div>
                                <?php elseif ($hasData): ?>
                                     <div class="h5 mb-0 <?= $scoreClass ?>"><?= $score ?></div>
                                     <span class="badge rounded-pill <?= $scoreBadgeClass ?>" style="font-size: 0.6rem;"><?= $scoreLabel ?></span>
                                <?php else: ?>
                                     <span class="text-muted">-</span>
                                <?php endif; ?>
                            </div>

                            <!-- 4. Issues Breakdown -->
                            <div class="col-auto border-start d-none d-lg-block" style="width: 280px;">
                                <?php if($hasData && !$isQueued): ?>
                                    <div class="d-flex flex-wrap gap-1 justify-content-start">
                                        <?php if(($c['A']??0) > 0): ?><span class="badge bg-danger">Level A</span><?php endif; ?>
                                        <?php if(($c['AA']??0) > 0): ?><span class="badge bg-warning text-dark">Level AA</span><?php endif; ?>
                                        <?php if(($c['AAA']??0) > 0): ?><span class="badge bg-primary">Level AAA</span><?php endif; ?>
                                        <?php if(($c['BP']??0) > 0): ?><span class="badge bg-success">Best Practice</span><?php endif; ?>
                                        <?php if(($c['508']??0) > 0): ?><span class="badge bg-secondary">Section 508</span><?php endif; ?>
                                        <?php if(($c['Review']??0) > 0): ?><span class="badge bg-warning text-dark border border-dark">Needs Review</span><?php endif; ?>
                                        <?php if(array_sum($c) === 0): ?><span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Pass</span><?php endif; ?>
                                    </div>
                                <?php elseif($isQueued): ?>
                                    <div class="text-center"><small class="text-muted fst-italic">Scanner running...</small></div>
                                <?php else: ?>
                                    <div class="text-center"><small class="text-muted">No data</small></div>
                                <?php endif; ?>
                            </div>

                            <!-- 5. Actions & Meta -->
                            <div class="col-auto border-start text-end" style="width: 180px;">
                                <div class="d-flex align-items-center justify-content-end gap-2">
                                    <div class="text-end me-0 d-none d-md-block" style="min-width: 100px;">
                                        <small class="d-block text-muted" style="font-size: 0.7rem;">Last Scanned</small>
                                        <small class="fw-bold text-dark" style="font-size: 0.8rem;"><?= $isQueued ? 'Queued' : $lastScanned ?></small>
                                        <?php if (!$isQueued && !empty($runStats['last_scan_duration'])): ?>
                                            <small class="d-block text-muted small" style="font-size: 0.65rem;">
                                                <i class="bi bi-stopwatch"></i> <?= number_format($runStats['last_scan_duration'] / 1000, 2) ?>s
                                            </small>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="dropdown">
                                        <button class="btn btn-light btn-sm dropdown-toggle border" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                            <i class="bi bi-three-dots"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 fs-6">
                                            <li>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="queue_journey_id" value="<?= $j['id'] ?>">
                                                    <button type="submit" class="dropdown-item d-flex align-items-center gap-2 py-2">
                                                        <i class="bi bi-arrow-clockwise text-primary"></i>
                                                        <span>Rescan now</span>
                                                    </button>
                                                </form>
                                            </li>
                                            <li><hr class="dropdown-divider my-1"></li>
                                            <li>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Delete this journey?');">
                                                    <input type="hidden" name="delete_journey_id" value="<?= $j['id'] ?>">
                                                    <button type="submit" class="dropdown-item d-flex align-items-center gap-2 py-2 text-danger">
                                                        <i class="bi bi-trash"></i>
                                                        <span>Delete journey</span>
                                                    </button>
                                                </form>
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
            </div>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            const selectAll = document.getElementById('selectAllJourneys');
            const checkboxes = document.querySelectorAll('.journey-checkbox');
            const bulkBtn = document.getElementById('bulkActionBtn');
            const selectedCount = document.getElementById('selectedCount');

            function updateUI() {
                const count = Array.from(checkboxes).filter(cb => cb.checked).length;
                selectedCount.textContent = count;
                
                if (count > 0) {
                    bulkBtn.classList.remove('disabled');
                } else {
                    bulkBtn.classList.add('disabled');
                }
            }

            selectAll.addEventListener('change', function() {
                checkboxes.forEach(cb => {
                    cb.checked = selectAll.checked;
                });
                updateUI();
            });

            checkboxes.forEach(cb => {
                cb.addEventListener('change', function() {
                    updateUI();
                    // Sync selectAll state
                    if (!this.checked) selectAll.checked = false;
                    else if (Array.from(checkboxes).every(c => c.checked)) selectAll.checked = true;
                });
            });
        });
        </script>
    <?php endif; ?>
</div>
