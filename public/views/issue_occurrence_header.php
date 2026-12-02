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

$exportToolsEnabled = (bool)($site['export_tools_enabled'] ?? 1);
$exportAiEnabled = (bool)($site['export_ai_prompts_enabled'] ?? 1);
$exportTicketsEnabled = (bool)($site['export_tickets_enabled'] ?? 1);
$canShowExportHeader = $exportToolsEnabled && ($exportTicketsEnabled || $exportAiEnabled);

if (!empty($page) && !empty($issues) && $canShowExportHeader) {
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
<div class="card shadow-sm border-0 mb-4 bg-white">
    <div class="card-body py-2.5 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 text-truncate" style="max-width: 65%;">
            <i class="bi <?= htmlspecialchars($iconClass ?? 'bi-link-45deg') ?> <?= htmlspecialchars($themeColorClass ?? 'text-primary') ?> fs-5 flex-shrink-0"></i>
            <span class="text-muted small fw-bold text-uppercase flex-shrink-0"><?= htmlspecialchars($targetLabel ?? 'Target Page') ?>:</span>
            <div class="text-truncate small">
                <?= $targetHtml ?>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($allOccurrencesPromptJson && $canShowExportHeader): ?>
                <div class="dropdown d-inline-block">
                    <button class="btn btn-sm btn-primary dropdown-toggle shadow-sm" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Export all <?= count($issues) ?> <?= count($issues) === 1 ? 'instance' : 'instances' ?> on this page">
                        <i class="bi bi-box-arrow-up-right me-1"></i> Export (<?= count($issues) ?> <?= count($issues) === 1 ? 'Instance' : 'Instances' ?>)
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                        <?php if ($exportTicketsEnabled): ?>
                        <li>
                            <button type="button" class="dropdown-item" data-prompt="<?= $allOccurrencesPromptJson ?>" onclick="copyAgentPrompt(this, 'markdown')">
                                <i class="bi bi-markdown text-primary me-2"></i> Markdown Ticket
                            </button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item" data-prompt="<?= $allOccurrencesPromptJson ?>" onclick="copyAgentPrompt(this, 'plain')">
                                <i class="bi bi-envelope-paper text-success me-2"></i> Plain Text (Email / Slack)
                            </button>
                        </li>
                        <?php endif; ?>
                        <?php if ($exportAiEnabled): ?>
                        <li>
                            <button type="button" class="dropdown-item" data-prompt="<?= $allOccurrencesPromptJson ?>" onclick="copyAgentPrompt(this, 'json')">
                                <i class="bi bi-cpu text-info me-2"></i> AI Prompt (JSON)
                            </button>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <?php if ($cmsEdit): ?>
                <a href="<?= htmlspecialchars($cmsEdit['admin_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-light border text-dark fw-semibold shadow-sm">
                    <i class="bi <?= htmlspecialchars($cmsEdit['icon']) ?> text-success me-1"></i> <?= htmlspecialchars($cmsEdit['label']) ?> <i class="bi bi-box-arrow-up-right small ms-1" style="font-size: 0.75rem;"></i>
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>
