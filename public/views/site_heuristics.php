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
    <div class="d-flex align-items-center">
        <h6 class="mb-0 fw-bold">Heuristic Accessibility Lens</h6>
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
                    <th width="140">Source</th>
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
                            <td>
                                <?php if ($isFail): ?>
                                    <div class="d-flex flex-wrap gap-1">
                                        <?php 
                                        $sources = explode(',', $issue['detection_source'] ?? '');
                                        sort($sources); // Ensure consistent order
                                        foreach ($sources as $source): 
                                            $badgeClass = ($source === 'Journey') ? 'bg-purple text-white' : 'bg-primary';
                                            $icon = ($source === 'Journey') ? 'bi-diagram-3' : 'bi-code-slash';
                                        ?>
                                            <span class="badge <?= $badgeClass ?> shadow-sm">
                                                <i class="bi <?= $icon ?> me-1"></i> <?= htmlspecialchars($source) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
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
