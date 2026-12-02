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

// Calculate site-wide score impact for active issues
$targetV = $site['target_version'] ?? '2.2';
$targetL = $site['target_level'] ?? 'AA';
$siteLifts = $repo->calculateSiteIssuesImpacts((int)$site_id, array_keys($issuesByCode), $targetV, $targetL, 'heuristic');
$siteTemplateBreakdown = $repo->getSiteTemplateBreakdown((int)$site_id, array_keys($issuesByCode));
?>

<!-- VIEW HEADER -->
<div class="card-header bg-light">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h6 class="mb-0 fw-bold">Heuristic Accessibility Engine</h6>
        <div class="input-group input-group-sm" style="max-width: 240px;">
            <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
            <input type="text" id="heuristicFilterInput" class="form-control border-start-0 ps-0" placeholder="Filter heuristics (text or /regex/)..." aria-label="Filter heuristics">
            <button class="btn btn-outline-secondary d-none" type="button" id="heuristicFilterClear" title="Clear filter">&times;</button>
        </div>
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
                    <th width="130">Category</th>
                    <th width="230">Status</th>
                    <th class="text-center" width="120">Pages/Journeys</th>
                    <th class="text-center" width="100">Template</th>
                    <th class="text-center" width="110">Total Instances</th>
                    <th class="text-center" width="120">
                        Site Score Lift <i class="bi bi-info-circle text-muted ms-1 small" data-bs-toggle="tooltip" data-bs-placement="top" title="Estimated increase in overall site score across all scanned pages/journeys if this issue is resolved everywhere."></i>
                    </th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($heuristicMaster as $category => $heuristics): ?>
                    <?php foreach ($heuristics as $code => $info): ?>
                        <?php 
                        $issue = $issuesByCode[$code] ?? null; 
                        $isFail = ($issue !== null);
                        $lift = $siteLifts[$code] ?? 0;
                        $tplStats = $siteTemplateBreakdown[$code] ?? ['template_instances' => 0, 'unique_instances' => 0, 'max_shared_pages' => 0];
                        $tplCount = $tplStats['template_instances'];
                        $isWorkoutDependent = in_array($code, ['keyboard-trap', 'silent-update', 'validation-focus-fail', 'validation-association-fail', 'state-mismatch-ghost', 'state-mismatch-broken', 'vanishing-content'], true);
                        $passDesc = $isWorkoutDependent 
                            ? 'Monitored during automated exploratory workout with zero violations observed.'
                            : 'Evaluated across scanned pages with zero violations detected.';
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
                            <td>
                                <?php if ($isFail): ?>
                                    <div class="d-flex align-items-center gap-1 mb-1">
                                        <i class="bi bi-x-circle-fill text-danger me-1"></i>
                                        <span class="badge bg-danger">Fail</span>
                                    </div>
                                    <small class="text-danger d-block lh-sm">Issues detected in scans.</small>
                                <?php else: ?>
                                    <div class="d-flex align-items-center gap-1 mb-1">
                                        <i class="bi bi-check-circle-fill text-success me-1"></i>
                                        <span class="badge bg-success">Pass</span>
                                    </div>
                                    <small class="text-muted d-block lh-sm"><?= htmlspecialchars($passDesc) ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($isFail): ?>
                                    <span class="text-dark fw-semibold"><?= number_format($issue['page_count']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($isFail && $tplCount > 0): ?>
                                    <span class="text-primary fw-semibold" title="<?= number_format($tplCount) ?> instances across <?= $tplStats['max_shared_pages'] ?> pages share this template component."><?= number_format($tplCount) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($isFail): ?>
                                    <span class="text-dark fw-semibold"><?= number_format($issue['total_count']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($isFail && $lift > 0): ?>
                                    <span class="text-success fw-semibold">+<?= $lift ?> pts</span>
                                <?php else: ?>
                                    <span class="text-muted small">-</span>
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
                    $lift = $siteLifts[$code] ?? 0;
                    $isWorkoutDependent = in_array($code, ['keyboard-trap', 'silent-update', 'validation-focus-fail', 'validation-association-fail', 'state-mismatch-ghost', 'state-mismatch-broken', 'vanishing-content'], true);
                    $passDesc = $isWorkoutDependent 
                        ? 'Monitored during automated exploratory workout with zero violations observed.'
                        : 'Evaluated across scanned pages with zero violations detected.';
                    ?>
                    <div class="list-group-item p-3">
                        <div class="mb-2">
                            <a href="/site/<?= $site_id ?>/heuristics/<?= htmlspecialchars($code) ?>/" class="text-decoration-none fw-bold text-dark d-block mb-1" style="font-size: 0.95rem; line-height: 1.4;">
                                <?= htmlspecialchars($info['label']) ?>
                            </a>
                            <small class="text-muted d-block" style="line-height: 1.3;"><?= htmlspecialchars($info['desc']) ?></small>
                        </div>
                        
                        <div class="d-flex flex-column gap-1 mb-3">
                            <div class="d-flex flex-wrap gap-1 align-items-center">
                                <span class="badge bg-light text-dark border"><?= htmlspecialchars($category) ?></span>
                                <?php if ($isFail): ?>
                                    <span class="badge bg-danger"><i class="bi bi-x-circle-fill me-1"></i>Fail</span>
                                <?php else: ?>
                                    <span class="badge bg-success"><i class="bi bi-check-circle-fill me-1"></i>Pass</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($isFail): ?>
                                <small class="text-danger">Issues detected in scans.</small>
                            <?php else: ?>
                                <small class="text-muted"><?= htmlspecialchars($passDesc) ?></small>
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
                                <?php if ($lift > 0): ?>
                                    <div>
                                        <span class="text-success fw-bold">+<?= $lift ?> pts lift</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof initTableIssueFilter === 'function') {
        initTableIssueFilter({
            input: '#heuristicFilterInput',
            tbody: 'table tbody',
            colIndex: 0,
            clearBtn: '#heuristicFilterClear'
        });
    }
});
</script>
