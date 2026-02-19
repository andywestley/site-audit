<?php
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
    <h6 class="mb-0 fw-bold">Observable Heuristics</h6>
</div>

<!-- HEURISTICS VIEW -->
<div class="card-body p-0">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th>Heuristic Definition</th>
                    <th width="80" class="text-center">Status</th>
                    <th class="text-center">Pages Affected</th>
                    <th class="text-center">Total Instances</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($heuristicMaster as $category => $heuristics): ?>
                    <tr class="table-light">
                        <td colspan="4" class="fw-bold small px-3 text-uppercase text-muted" style="letter-spacing: 0.05rem;"><?= htmlspecialchars($category) ?></td>
                    </tr>
                    <?php foreach ($heuristics as $code => $info): ?>
                        <?php 
                        $issue = $issuesByCode[$code] ?? null; 
                        $isFail = ($issue !== null);
                        ?>
                        <tr>
                            <td>
                                <a href="/site/<?= $site_id ?>/heuristics/<?= htmlspecialchars($code) ?>/index.php" class="text-decoration-none">
                                    <div class="fw-bold text-primary"><?= htmlspecialchars($info['label']) ?></div>
                                </a>
                                <small class="text-muted"><?= htmlspecialchars($info['desc']) ?></small>
                            </td>
                            <td class="text-center">
                                <?php if ($isFail): ?>
                                    <i class="bi bi-x-circle-fill text-danger fs-5" data-bs-toggle="tooltip" title="Fail: Issues detected in scans."></i>
                                <?php else: ?>
                                    <i class="bi bi-check-circle-fill text-success fs-5" data-bs-toggle="tooltip" title="Pass: No issues found across site."></i>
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
