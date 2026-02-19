<?php
/**
 * Heuristic Master List
 * This defines all observable heuristics the system checks for.
 */
$heuristicMaster = [
    'Focus Management' => [
        'focus-order-visual' => ['label' => 'Visual Focus Order', 'desc' => 'Checks for significant upward jumps in focus movement.'],
        'focus-order-tabindex' => ['label' => 'Tabindex Logic', 'desc' => 'Detects illogical or inconsistent use of positive tabindex.'],
        'focus-occlusion' => ['label' => 'Focus Occlusion', 'desc' => 'Checks if the active element is obscured by sticky/fixed overlays.'],
        'focus-invisible' => ['label' => 'Focus Visibility', 'desc' => 'Detects elements that have removed the default focus ring without replacement.'],
        'focus-reset' => ['label' => 'Focus Reset', 'desc' => 'Identifies when focus is unexpectedly reset to the document body.'],
        'keyboard-trap' => ['label' => 'Keyboard Trap', 'desc' => 'Detects cyclical focus loops that prevent navigation.'],
    ],
    'Interaction Integrity' => [
        'ghost-modal' => ['label' => 'Ghost Modals', 'desc' => 'Identifies visual overlays that lack proper dialog roles or modal attributes.'],
        'aria-integrity' => ['label' => 'ARIA State Integrity', 'desc' => 'Checks for mismatches between visual states and ARIA attributes.'],
        'validation-focus-fail' => ['label' => 'Validation Focus', 'desc' => 'Ensures focus moves to error fields after a blocked form submission.'],
        'validation-association-fail' => ['label' => 'Validation Association', 'desc' => 'Checks if focused error fields are properly associated with error messages.'],
        'silent-update' => ['label' => 'Silent Updates', 'desc' => 'Detects dynamic content changes that aren\'t announced via ARIA live regions.'],
        'state-mismatch-ghost' => ['label' => 'Ghost States', 'desc' => 'Detects ARIA state changes that have no corresponding visual feedback.'],
        'state-mismatch-broken' => ['label' => 'Broken Interactions', 'desc' => 'Identifies interactive elements that fail to trigger any response.'],
        'validation-good' => ['label' => 'Positive Validation', 'desc' => 'Correctly moves focus to invalid fields with appropriate error states.'],
    ],
    'Sensory & Visual' => [
        'color-dependency' => ['label' => 'Color Dependency', 'desc' => 'Checks for elements that rely solely on color to convey information.'],
        'visual-only-captcha' => ['label' => 'Visual-Only CAPTCHA', 'desc' => 'Identifies CAPTCHAs that lack accessible alternatives.'],
        'layout-shift' => ['label' => 'Visual Stability (CLS)', 'desc' => 'Detects unexpected layout shifts during interaction.'],
    ],
    'Timing & Motion' => [
        'motion-actuation' => ['label' => 'Motion Actuation', 'desc' => 'Detects reliance on device motion without alternative inputs.'],
        'meta-refresh' => ['label' => 'Meta Refresh', 'desc' => 'Identifies time-based page refreshes that can disrupt users.'],
        'session-timeout' => ['label' => 'Session Timeout', 'desc' => 'Checks for session expiration warnings and extension mechanisms.'],
        'motion-unstoppable' => ['label' => 'Unstoppable Motion', 'desc' => 'Detects continuous animations (e.g. carousels) without a pause mechanism.'],
        'vanishing-content' => ['label' => 'Vanishing Content', 'desc' => 'Detects context changes or content that disappears too quickly.'],
    ]
];

// Index site issues by code for quick lookup
$issuesByCode = [];
foreach ($siteIssues as $issue) {
    $issuesByCode[$issue['code']] = $issue;
}
?>

<!-- VIEW HEADER -->
<div class="card-header bg-light d-flex justify-content-between align-items-center">
    <div>
        <h6 class="mb-0 fw-bold">Observable Heuristics</h6>
        <p class="text-muted small mb-0">
            Measures interaction stability. Issues are discovered via <strong>Autonomous Discovery</strong> (exploratory passive testing) and <strong>Passive DOM Analysis</strong>.
        </p>
    </div>
    <div class="text-end">
        <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i> PASS</span>
        <span class="badge bg-danger ms-2"><i class="bi bi-x-circle me-1"></i> FAIL</span>
    </div>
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
                    <th width="100" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($heuristicMaster as $category => $heuristics): ?>
                    <tr class="table-light">
                        <td colspan="5" class="fw-bold small px-3"><?= htmlspecialchars($category) ?></td>
                    </tr>
                    <?php foreach ($heuristics as $code => $info): ?>
                        <?php 
                        $issue = $issuesByCode[$code] ?? null; 
                        $isFail = ($issue !== null);
                        ?>
                        <tr>
                            <td>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($info['label']) ?></div>
                                <small class="text-muted"><?= htmlspecialchars($info['desc']) ?></small>
                                <?php if ($isFail): ?>
                                    <div class="mt-1">
                                        <small class="badge bg-light text-danger border border-danger fw-normal">
                                            Code: <?= htmlspecialchars($code) ?>
                                        </small>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($isFail): ?>
                                    <i class="bi bi-x-circle-fill text-danger fs-5"></i>
                                <?php else: ?>
                                    <i class="bi bi-check-circle-fill text-success fs-5"></i>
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
                            <td class="text-end pe-3">
                                <?php if ($isFail): ?>
                                    <a href="/site/<?= $site_id ?>/heuristics/<?= htmlspecialchars($code) ?>/index.php" 
                                       class="btn btn-sm btn-outline-primary">
                                        Investigate
                                    </a>
                                <?php else: ?>
                                    <button class="btn btn-sm btn-outline-secondary disabled" disabled>Passed</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card-footer bg-light py-3">
    <div class="row align-items-center">
        <div class="col-md-8">
            <h6 class="small fw-bold mb-1">What are heuristics?</h6>
            <p class="small text-muted mb-0">Unlike static rules (e.g. "alt text exists"), heuristics look for failures in <strong>interaction flow</strong> and <strong>pattern stability</strong>. They represent the "negative space" of accessibility—things that only break when a user tries to use the interface.</p>
        </div>
        <div class="col-md-4 text-md-end">
            <div class="d-inline-block text-start">
                <div class="small fw-bold">Legend:</div>
                <div class="small"><i class="bi bi-check-circle-fill text-success me-1"></i> Pass: No issues found across site.</div>
                <div class="small"><i class="bi bi-x-circle-fill text-danger me-1"></i> Fail: Issues detected in scans.</div>
            </div>
        </div>
    </div>
</div>
