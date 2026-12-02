<?php
/**
 * @file engine_overview_cards.php
 * @description Standardized 4-card summary metric strip for all engine dashboard pages.
 * 
 * Expected parameters:
 * - $cardPagesAffected (int)
 * - $cardTotalPages (int)
 * - $cardTotalInstances (int)
 * - $cardUniqueIssues (int|string)
 * - $cardUniqueSubtitle (string)
 * - $cardScore (int|string)
 * - $cardScoreLabel (string)
 * - $cardScoreSubtext (string)
 * - $cardScoreClass (string)
 * - $cardScoreModal (string)
 * 
 * @package Site Audit\UI\Includes
 */

$cardPagesAffected = $cardPagesAffected ?? 0;
$cardTotalPages = $cardTotalPages ?? 0;
$cardTotalInstances = $cardTotalInstances ?? 0;
$cardUniqueIssues = $cardUniqueIssues ?? 0;
$cardUniqueSubtitle = $cardUniqueSubtitle ?? 'Unique Rules Failing';
$cardUniqueLabel = $cardUniqueLabel ?? 'Unique Issues';

$cardScore = $cardScore ?? 'N/A';
$cardScoreLabel = $cardScoreLabel ?? 'Compliance Score';
$cardScoreSubtext = $cardScoreSubtext ?? 'Standard Target Score';
$cardScoreClass = $cardScoreClass ?? 'text-dark';
$cardScoreModal = $cardScoreModal ?? null;

$affectedPct = ($cardTotalPages > 0) ? round(($cardPagesAffected / $cardTotalPages) * 100, 1) : 0;
?>

<div class="row g-3 mb-4">
    <!-- 1. PAGES AFFECTED -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0 border-start border-4 border-info">
            <div class="card-body text-center d-flex flex-column justify-content-center p-3">
                <span class="text-muted text-uppercase fw-semibold small">Pages Affected</span>
                <div class="fs-2 fw-bold text-dark my-1"><?= number_format((int)$cardPagesAffected) ?></div>
                <small class="text-muted">
                    <?php if ($cardTotalPages > 0): ?>
                        <?= number_format((int)$cardPagesAffected) ?> of <?= number_format((int)$cardTotalPages) ?> scanned (<?= $affectedPct ?>%)
                    <?php else: ?>
                        Pages with Active Findings
                    <?php endif; ?>
                </small>
            </div>
        </div>
    </div>

    <!-- 2. TOTAL INSTANCES -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0 border-start border-4 border-danger">
            <div class="card-body text-center d-flex flex-column justify-content-center p-3">
                <span class="text-muted text-uppercase fw-semibold small">Total Instances</span>
                <div class="fs-2 fw-bold text-dark my-1"><?= number_format((int)$cardTotalInstances) ?></div>
                <small class="text-muted">Total Findings Across Site</small>
            </div>
        </div>
    </div>

    <!-- 3. UNIQUE ISSUES / CRITERIA -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0 border-start border-4 border-success">
            <div class="card-body text-center d-flex flex-column justify-content-center p-3">
                <span class="text-muted text-uppercase fw-semibold small"><?= htmlspecialchars($cardUniqueLabel) ?></span>
                <div class="fs-2 fw-bold text-dark my-1"><?= $cardUniqueIssues ?></div>
                <small class="text-muted"><?= htmlspecialchars($cardUniqueSubtitle) ?></small>
            </div>
        </div>
    </div>

    <!-- 4. ENGINE SCORE / COMPLIANCE -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0 border-start border-4 border-primary">
            <div class="card-body text-center d-flex flex-column justify-content-center p-3">
                <span class="text-muted text-uppercase fw-semibold small"><?= htmlspecialchars($cardScoreLabel) ?></span>
                <div class="fs-2 fw-bold my-1 <?= $cardScoreClass ?>" 
                     <?php if ($cardScoreModal): ?>style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="<?= htmlspecialchars($cardScoreModal) ?>" title="View Score Calculation Modal"<?php endif; ?>>
                    <?= $cardScore ?>
                </div>
                <small class="text-muted"><?= htmlspecialchars($cardScoreSubtext) ?></small>
            </div>
        </div>
    </div>
</div>
