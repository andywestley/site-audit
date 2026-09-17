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
$cmsEdit = !empty($page) ? getCmsEditInfo($page) : null;
$promptExportService = $promptExportService ?? new \App\PromptExportService();
$allOccurrencesPromptJson = null;
if (!empty($page) && !empty($issues)) {
    $promptPayload = $promptExportService->buildIssueOccurrencesPrompt(
        $page, 
        $issues, 
        (string)($code ?? ($issues[0]['code'] ?? '')), 
        (string)($view ?? ($issues[0]['source_type'] ?? 'static')), 
        $site ?? null
    );
    $allOccurrencesPromptJson = htmlspecialchars(json_encode($promptPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
}
?>
<div class="card shadow-sm border-0 mb-4 overflow-hidden">
    <div class="card-header bg-white py-3">
        <div class="d-flex align-items-center justify-content-between">
            <h2 class="mb-0 h5 fw-bold">Issue occurrence context</h2>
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
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <?php if ($allOccurrencesPromptJson): ?>
                            <button type="button" class="btn btn-sm btn-primary shadow-sm"
                                    data-prompt="<?= $allOccurrencesPromptJson ?>"
                                    onclick="copyAgentPrompt(this)"
                                    title="Export all <?= count($issues) ?> <?= count($issues) === 1 ? 'instance' : 'instances' ?> of this issue on this page as a structured AI JSON prompt">
                                <i class="bi bi-cpu me-1"></i> Export AI Fix Prompt (<?= count($issues) ?> <?= count($issues) === 1 ? 'Instance' : 'Instances' ?>)
                            </button>
                        <?php endif; ?>
                        <?php if ($cmsEdit): ?>
                            <a href="<?= htmlspecialchars($cmsEdit['admin_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-light border text-dark fw-semibold shadow-sm">
                                <i class="bi <?= htmlspecialchars($cmsEdit['icon']) ?> text-success me-1"></i> <?= htmlspecialchars($cmsEdit['label']) ?> <i class="bi bi-box-arrow-up-right small ms-1" style="font-size: 0.75rem;"></i>
                            </a>
                        <?php endif; ?>
                    </div>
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
