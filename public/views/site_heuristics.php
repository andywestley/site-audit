<?php
/**
 * @file site_heuristics.php
 * @description View for displaying heuristic analysis results and interaction friction points.
 * 
 * @package FourCore\UI\Views
 * @author  FourCore
 */
/**
 * Heuristic Master List
 * This defines all observable heuristics the system checks for.
 */
$heuristicMaster = require __DIR__ . '/../includes/heuristics_config.php';

// Index site issues by code for quick lookup
$issuesByCode = [];
foreach ($siteIssues as $issue) {
    $issuesByCode[$issue['code']] = $issue;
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
    <div class="table-responsive">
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
                                <a href="/site/<?= $site_id ?>/heuristics/<?= htmlspecialchars($code) ?>/<?= isset($view) ? '?engine=' . urlencode($view) : '' ?>" class="text-decoration-none">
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
</div>
