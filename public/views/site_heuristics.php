<?php
/**
 * @file site_heuristics.php
 * @description View for displaying heuristic analysis results and interaction friction points.
 * 
 * @package Site Audit\UI\Views
 * @author  Site Audit
 */
/**
 * Heuristic Master List
 * This defines all observable heuristics the system checks for.
 */
$heuristicMaster = require __DIR__ . '/../includes/heuristics_config.php';

// Index site issues by code for quick lookup, accumulating counts
$issuesByCode = [];
foreach ($siteIssues as $issue) {
    $c = $issue['code'];
    if (!isset($issuesByCode[$c])) {
        $issuesByCode[$c] = $issue;
    } else {
        $issuesByCode[$c]['total_count'] += (int)($issue['total_count'] ?? 0);
        $issuesByCode[$c]['page_count'] = max((int)$issuesByCode[$c]['page_count'], (int)($issue['page_count'] ?? 0));
    }
}
?>

<!-- VIEW HEADER -->
<div class="card-header bg-light">
    <div class="d-flex align-items-center">
        <h6 class="mb-0 fw-bold">Heuristic Accessibility Engine</h6>
    </div>
</div>

<!-- HEURISTICS VIEW -->
<div class="card-body p-0">
    <!-- Desktop Table View -->
    <div class="table-responsive d-none d-md-block">
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr class="align-middle">
                    <th>Heuristic Definition</th>
                    <th width="150">Category</th>
                    <th width="80" class="text-center">Status</th>
                    <th class="text-center" width="160">Pages/Journeys Affected</th>
                    <th class="text-center" width="140">Total Instances</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($heuristicMaster as $category => $heuristics): ?>
                    <?php foreach ($heuristics as $code => $info): ?>
                        <?php 
                        $issue = $issuesByCode[$code] ?? null; 
                        $isFail = ($issue !== null);
                        ?>
                        <tr class="align-middle">
                            <td>
                                <a href="/site/<?= $site_id ?>/heuristics/<?= htmlspecialchars($code) ?>/" class="text-decoration-none">
                                    <div class="fw-bold text-primary"><?= htmlspecialchars($info['label']) ?></div>
                                </a>
                                <small class="text-muted"><?= htmlspecialchars($info['desc']) ?></small>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border fw-normal"><?= htmlspecialchars($category) ?></span>
                            </td>
                            <td class="text-center">
                                <?php if ($isFail): ?>
                                    <i class="bi bi-x-circle-fill text-danger fs-5" data-bs-toggle="tooltip" title="Fail: Issues detected in scans."></i>
                                <?php else: ?>
                                    <i class="bi bi-question-circle-fill text-warning fs-5" data-bs-toggle="tooltip" title="Requires manual testing: Hand-verification recommended."></i>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($isFail): ?>
                                    <div class="fs-5 fw-bold"><?= number_format($issue['page_count']) ?></div>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($isFail): ?>
                                    <div class="fs-5 fw-bold"><?= number_format($issue['total_count']) ?></div>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Mobile Stacked Card View -->
    <div class="d-md-none">
        <div class="list-group list-group-flush">
            <?php foreach ($heuristicMaster as $category => $heuristics): ?>
                <?php foreach ($heuristics as $code => $info): ?>
                    <?php 
                    $issue = $issuesByCode[$code] ?? null; 
                    $isFail = ($issue !== null);
                    ?>
                    <div class="list-group-item p-3">
                        <div class="mb-2">
                            <a href="/site/<?= $site_id ?>/heuristics/<?= htmlspecialchars($code) ?>/" class="text-decoration-none fw-bold text-dark d-block mb-1" style="font-size: 0.95rem; line-height: 1.4;">
                                <?= htmlspecialchars($info['label']) ?>
                            </a>
                            <small class="text-muted d-block" style="line-height: 1.3;"><?= htmlspecialchars($info['desc']) ?></small>
                        </div>
                        
                        <div class="d-flex flex-wrap gap-1 align-items-center mb-3">
                            <span class="badge bg-light text-dark border"><?= htmlspecialchars($category) ?></span>
                            <?php if ($isFail): ?>
                                <span class="badge bg-danger">Fail: Issues detected</span>
                            <?php else: ?>
                                <span class="badge bg-warning text-dark">Manual Check Required</span>
                            <?php endif; ?>
                        </div>

                        <?php if ($isFail): ?>
                            <div class="d-flex justify-content-between align-items-center small text-muted pt-2 border-top">
                                <div>
                                    <span class="fw-bold text-dark"><?= number_format($issue['page_count']) ?></span> pages/journeys
                                </div>
                                <div>
                                    <span class="badge bg-danger rounded-pill px-2 py-1" style="font-size: 0.8rem;"><?= number_format($issue['total_count']) ?> instances</span>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>
    </div>
</div>
