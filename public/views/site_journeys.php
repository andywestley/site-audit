<div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="text-muted mb-0">Interactive flows allow you to script and test complex interactions (e.g. login, checkout).</p>
        <a href="edit_journey.php?site_id=<?= $site_id ?>" class="btn btn-primary">+ New Journey</a>
    </div>

    <?php if (empty($journeys)): ?>
        <div class="alert alert-info py-4 text-center">
            <h4 class="alert-heading"><i class="bi bi-diagram-3"></i> No Journeys Yet</h4>
            <p>Create your first journey to test interactive parts of your site.</p>
            <a href="edit_journey.php?site_id=<?= $site_id ?>" class="btn btn-primary mt-2">Create Journey</a>
        </div>
    <?php else: ?>
        
        <div class="d-flex flex-column gap-3">
        <?php foreach ($journeys as $j): 
            $steps = json_decode($j['steps'], true);
            $stepCount = is_array($steps) ? count($steps) : 0;
            $displayStepCount = $stepCount + 1; // + Load step
            
            // Fetch stats (similar to journeys.php)
            // Ideally this Logic should be in Controller or Repository to avoid DB calls in View.
            // But for refactor parity, we keep it here or move to Controller loop.
            // Optimized approach: Controller fetches all pages for journeys? 
            // For now, keep as is for safe refactor.
            
            $stmtPage = $db->getPdo()->prepare("SELECT id, last_checked, status FROM pages WHERE url = ? AND site_id = ?");
            $stmtPage->execute(["JOURNEY:" . $j['id'], $site_id]);
            $pageRow = $stmtPage->fetch(PDO::FETCH_ASSOC);

            $score = '-';
            $scoreClass = 'text-muted';
            $scoreBadgeClass = 'bg-light text-muted border';
            $scoreLabel = 'Pending';
            $c = ['A'=>0, 'AA'=>0, 'AAA'=>0, 'BP'=>0, '508'=>0, 'Review'=>0, 'Total'=>0];
            $lastScanned = 'Never';
            $hasData = false;
            $isQueued = $pageRow && $pageRow['status'] === 'queued';

            if ($pageRow && !$isQueued) {
                $lastScanned = $pageRow['last_checked'] ? date('M d, H:i', strtotime($pageRow['last_checked'])) : 'Never';
                $hasData = true;

                $stmtIssues = $db->getPdo()->prepare("SELECT * FROM issues WHERE page_id = ?");
                $stmtIssues->execute([$pageRow['id']]);
                $allIssues = $stmtIssues->fetchAll(PDO::FETCH_ASSOC);

                $tagCounts = [];
                foreach ($allIssues as $i) {
                    $tags = explode(',', $i['wcag_criteria'] ?? '');
                    foreach($tags as $t) if(trim($t)) $tagCounts[trim($t)] = ($tagCounts[trim($t)] ?? 0) + 1;
                }
                
                // Use Repo for consistency
                if (isset($repo)) {
                    $stats = $repo->calculateScore([
                        'total_pages' => 1,
                        'issue_breakdown' => json_encode($tagCounts),
                        'site_wide_issues' => 0
                    ]);
                    $score = $stats['score'];
                    $c = $stats['counts'] ?? $c;
                    $scoreClass = $score >= 80 ? 'text-success' : ($score >= 50 ? 'text-warning' : 'text-danger');
                    $scoreBadgeClass = $score >= 80 ? 'bg-success' : ($score >= 50 ? 'bg-warning' : 'bg-danger');
                    $scoreLabel = $score >= 90 ? 'Excellent' : ($score >= 80 ? 'Good' : ($score >= 50 ? 'Needs Work' : 'Critical'));
                }
            }
        ?>
            <div class="card shadow-sm border-0">
                <div class="card-body d-flex align-items-center p-3">
                    
                    <!-- 1. Info Section (Title & Desc) -->
                    <div class="flex-grow-1 pe-3" style="min-width: 250px;">
                        <h5 class="mb-1 text-truncate">
                            <a href="journey_report.php?id=<?= $j['id'] ?>" class="text-decoration-none text-dark stretched-link">
                                <?= htmlspecialchars($j['name']) ?>
                            </a>
                        </h5>
                        <p class="text-muted small mb-0 text-truncate" style="max-width: 350px;">
                            <?= htmlspecialchars($j['description'] ?? 'No description') ?>
                        </p>
                    </div>

                    <!-- 2. Metrics (Steps) -->
                    <div class="px-4 border-start text-center d-none d-md-block" style="min-width: 100px;">
                        <span class="h5 d-block mb-0 text-dark"><?= $displayStepCount ?></span>
                        <small class="text-muted text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.5px;">Steps</small>
                    </div>

                    <!-- 3. Metrics (Score) -->
                    <div class="px-4 border-start text-center d-none d-md-block" style="min-width: 140px;">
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
                    <div class="px-4 border-start d-none d-lg-block" style="width: 300px;">
                        <?php if($hasData && !$isQueued): ?>
                            <div class="d-flex flex-wrap gap-1">
                                <?php if(($c['A']??0) > 0): ?><span class="badge bg-danger">Level A</span><?php endif; ?>
                                <?php if(($c['AA']??0) > 0): ?><span class="badge bg-warning text-dark">Level AA</span><?php endif; ?>
                                <?php if(($c['AAA']??0) > 0): ?><span class="badge bg-primary">Level AAA</span><?php endif; ?>
                                <?php if(($c['BP']??0) > 0): ?><span class="badge bg-success">Best Practice</span><?php endif; ?>
                                <?php if(($c['508']??0) > 0): ?><span class="badge bg-secondary">Section 508</span><?php endif; ?>
                                <?php if(($c['Review']??0) > 0): ?><span class="badge bg-warning text-dark border border-dark">Needs Review</span><?php endif; ?>
                                <?php if(array_sum($c) === 0): ?><span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Pass</span><?php endif; ?>
                            </div>
                        <?php elseif($isQueued): ?>
                            <small class="text-muted fst-italic">Scanner running...</small>
                        <?php else: ?>
                            <small class="text-muted">No data</small>
                        <?php endif; ?>
                    </div>

                    <!-- 5. Actions & Meta -->
                    <div class="ps-3 border-start text-end ms-auto" style="min-width: 160px; z-index: 2; position: relative;">
                        <div class="d-flex align-items-center justify-content-end gap-2">
                            <div class="text-end me-2">
                                <small class="d-block text-muted" style="font-size: 0.7rem;">Last Scanned</small>
                                <small class="fw-bold text-dark" style="font-size: 0.8rem;"><?= $isQueued ? 'Queued' : $lastScanned ?></small>
                            </div>
                            
                            <div class="dropdown">
                                <button class="btn btn-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    Actions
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
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
