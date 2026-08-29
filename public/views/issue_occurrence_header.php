<?php
/**
 * @file issue_occurrence_header.php
 * @description Shared context card header for all occurrence views.
 * 
 * @var string      $themeColorClass      e.g. 'text-orange', 'text-pink', 'text-primary', etc.
 * @var string      $iconClass            e.g. 'bi-geo-alt', 'bi-heart-fill', 'bi-lightbulb-fill'
 * @var string      $badgeLabel           The badge on the top right
 * @var string      $targetLabel          e.g. 'Target Page', 'Journey Source'
 * @var string      $targetHtml           HTML for the target page/url section
 * @var string      $matchLabel           e.g. 'Accessibility Match', 'Resonance match'
 * @var string      $matchIconClass       e.g. 'bi-exclamation-triangle-fill', 'bi-heart-fill'
 * @var string      $matchHtml            HTML for the match section
 */
<?php
$cmsEdit = !empty($page) ? getCmsEditInfo($page) : null;
?>
<div class="card shadow-sm border-0 mb-4 overflow-hidden">
    <div class="card-header bg-white py-3">
        <div class="d-flex align-items-center justify-content-between">
            <h5 class="mb-0 fw-bold">Issue occurrence context</h5>
            <span class="badge bg-light text-dark border fw-normal"><?= htmlspecialchars($badgeLabel) ?></span>
        </div>
    </div>
    <div class="card-body bg-light bg-opacity-50">
        <div class="row align-items-center">
            <div class="col-md-1 text-center d-none d-md-block">
                <i class="bi <?= htmlspecialchars($iconClass) ?> fs-2 <?= htmlspecialchars($themeColorClass) ?>"></i>
            </div>
            <div class="col-md-11">
                <div class="text-muted small text-uppercase fw-bold mb-1"><?= htmlspecialchars($targetLabel) ?></div>
                <div class="h6 mb-3 text-break d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <?= $targetHtml ?>
                    </div>
                    <?php if ($cmsEdit): ?>
                        <div>
                            <a href="<?= htmlspecialchars($cmsEdit['admin_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-light border text-dark fw-semibold shadow-sm">
                                <i class="bi <?= htmlspecialchars($cmsEdit['icon']) ?> text-success me-1"></i> <?= htmlspecialchars($cmsEdit['label']) ?> <i class="bi bi-box-arrow-up-right small ms-1" style="font-size: 0.75rem;"></i>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="text-muted small text-uppercase fw-bold mb-1"><?= htmlspecialchars($matchLabel) ?></div>
                <div class="h6 mb-0">
                    <i class="bi <?= htmlspecialchars($matchIconClass) ?> <?= htmlspecialchars($themeColorClass) ?> me-2"></i>
                    <?= $matchHtml ?>
                </div>
            </div>
        </div>
    </div>
</div>
