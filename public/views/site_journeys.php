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
        <form method="POST" id="bulkJourneyForm" action="site.php?id=<?= $site_id ?>&view=journeys">
            <!-- BULK ACTIONS TOOLBAR -->
            <div class="d-flex align-items-center justify-content-between bg-light p-2 mb-3 rounded border">
                <div class="d-flex align-items-center gap-3">
                    <div class="form-check ms-2">
                        <input class="form-check-input" type="checkbox" id="selectAllJourneys">
                        <label class="form-check-label small text-muted text-uppercase fw-bold" for="selectAllJourneys">Select All</label>
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-secondary btn-sm dropdown-toggle disabled" type="button" id="bulkActionBtn" data-bs-toggle="dropdown" aria-expanded="false">
                            Bulk Actions (<span id="selectedCount">0</span>)
                        </button>
                        <ul class="dropdown-menu shadow border-0">
                            <li>
                                <button type="submit" name="bulk_journey_action" value="queue_journeys" class="dropdown-item d-flex align-items-center gap-2 py-2">
                                    <i class="bi bi-arrow-clockwise text-primary"></i>
                                    <span>Rescan Selected</span>
                                </button>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <button type="submit" name="bulk_journey_action" value="delete_journeys" 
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

            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th width="40"></th>
                            <th data-type="text">Journey Name</th>
                            <th data-type="numeric" class="text-center">Steps</th>
                            <th data-type="numeric" class="text-center">Score</th>
                            <th data-type="text">Issue categories</th>
                            <th data-type="numeric">Time</th>
                            <th data-type="numeric">Last Checked</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($journeys as $j): 
                            $steps = json_decode($j['steps'], true);
                            $stepCount = (is_array($steps) ? count($steps) : 0) + 1; // +1 for Load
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
                                    $lastScanned = date('M j, Y H:i', strtotime($runStats['last_checked']));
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
                        <tr>
                            <td class="text-center">
                                <input type="checkbox" name="journey_ids[]" value="<?= $j['id'] ?>" class="form-check-input journey-checkbox">
                            </td>
                            <td>
                                <a href="journey_report.php?id=<?= $j['id'] ?>" class="text-decoration-none fw-bold text-dark">
                                    <?= htmlspecialchars($j['name']) ?>
                                </a>
                                <?php if (!empty($j['description'])): ?>
                                    <i class="bi bi-info-circle text-muted ms-1 small" data-bs-toggle="tooltip" title="<?= htmlspecialchars($j['description']) ?>"></i>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-light text-dark border"><?= $stepCount ?></span>
                            </td>
                            <td class="text-center" data-sort="<?= $hasData ? $score : -1 ?>">
                                <?php if ($isQueued): ?>
                                     <span class="badge bg-secondary"><i class="bi bi-hourglass-split"></i></span>
                                <?php elseif ($hasData): ?>
                                     <span class="badge <?= $scoreBadgeClass ?>" title="<?= $scoreLabel ?>"><?= $score ?></span>
                                <?php else: ?>
                                     <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if($hasData && !$isQueued): ?>
                                    <div class="d-flex flex-wrap gap-1">
                                        <?php if(($c['A']??0) > 0): ?><span class="badge bg-danger me-1">Level A</span><?php endif; ?>
                                        <?php if(($c['AA']??0) > 0): ?><span class="badge bg-warning text-dark me-1">Level AA</span><?php endif; ?>
                                        <?php if(($c['AAA']??0) > 0): ?><span class="badge bg-primary me-1">Level AAA</span><?php endif; ?>
                                        <?php if(($c['BP']??0) > 0): ?><span class="badge bg-success me-1">Best Practice</span><?php endif; ?>
                                        <?php if(($c['508']??0) > 0): ?><span class="badge bg-secondary me-1">Section 508</span><?php endif; ?>
                                        <?php if(($c['Review']??0) > 0): ?><span class="badge bg-warning text-dark border border-dark me-1">Needs Review</span><?php endif; ?>
                                        <?php if(array_sum($c) === 0): ?><span class="text-muted small">-</span><?php endif; ?>
                                    </div>
                                <?php elseif($isQueued): ?>
                                    <small class="text-muted fst-italic">Scanning...</small>
                                <?php else: ?>
                                    <span class="text-muted small">-</span>
                                <?php endif; ?>
                            </td>
                            <td data-sort="<?= $runStats['last_scan_duration'] ?? 0 ?>">
                                <?php if (!$isQueued && !empty($runStats['last_scan_duration'])): ?>
                                    <span class="text-muted small">
                                        <i class="bi bi-stopwatch"></i> <?= number_format($runStats['last_scan_duration'] / 1000, 2) ?>s
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted small">-</span>
                                <?php endif; ?>
                            </td>
                            <td data-sort="<?= $runStats['last_checked'] ? strtotime($runStats['last_checked']) : 0 ?>">
                                <span class="small text-dark"><?= $isQueued ? 'Queued' : $lastScanned ?></span>
                            </td>
                            <td class="text-end">
                                <div class="dropdown">
                                    <button class="btn btn-light btn-sm dropdown-toggle border" type="button" data-bs-toggle="dropdown">
                                        <i class="bi bi-three-dots"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 fs-6">
                                        <li>
                                            <button type="submit" name="queue_journey_id" value="<?= $j['id'] ?>" class="dropdown-item d-flex align-items-center gap-2 py-2">
                                                <i class="bi bi-arrow-clockwise text-primary"></i>
                                                <span>Rescan now</span>
                                            </button>
                                        </li>
                                        <li><hr class="dropdown-divider my-1"></li>
                                        <li>
                                            <button type="submit" name="delete_journey_id" value="<?= $j['id'] ?>" class="dropdown-item d-flex align-items-center gap-2 py-2 text-danger" onclick="return confirm('Delete this journey?');">
                                                <i class="bi bi-trash"></i>
                                                <span>Delete journey</span>
                                            </button>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </form>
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

    <?php if (!empty($siteScanHistory)): ?>
    <div class="card border shadow-sm mt-4">
        <div class="card-body">
            <h6 class="text-muted text-uppercase small mb-3">Site-wide Average Journey Scan Duration (Last 30 Days)</h6>
            <div style="height: 150px;">
                <canvas id="siteJourneyDurationChart"></canvas>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
    new Chart(document.getElementById('siteJourneyDurationChart'), {
        type: 'line',
        data: {
            labels: <?= json_encode(array_column($siteScanHistory, 'scan_date')) ?>,
            datasets: [{
                label: 'Avg Duration (s)',
                data: <?= json_encode(array_map(fn($v) => round($v / 1000, 2), array_column($siteScanHistory, 'avg_duration'))) ?>,
                borderColor: '#0d6efd',
                backgroundColor: 'rgba(13, 110, 253, 0.1)',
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
    </script>
    <?php endif; ?>

</div>

