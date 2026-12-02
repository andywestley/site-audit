<?php
/**
 * @file issue_occurrence_view.php
 * @description View fragment for displaying a specific occurrence of an accessibility issue, including selectors, snippets, and context.
 * 
 * @package Site Audit\UI\Views
 * @author  Site Audit
 * 
 * @var array       $page
 * @var array       $issues
 * @var string      $code
 * @var bool        $isJourney
 * @var int|null    $journeyId
 * @var string      $backUrl
 * @var string      $lensLabel
 * @var array|null  $chartLabels
 * @var array|null  $chartDatasets
 */
if (empty($issues)) {
    ?>
    <div class="row justify-content-center mt-5">
        <div class="col-md-8 text-center">
            <div class="card shadow-sm border-0 p-5">
                <i class="bi bi-search display-1 text-muted mb-4"></i>
                <h2 class="h4">No occurrences found</h2>
                <p class="text-muted">We couldn't find any specific matching issues for "<?= htmlspecialchars($code) ?>" on this page.</p>
                <div class="mt-4">
                    <a href="<?= $backUrl ?>" class="btn btn-primary">Back to <?= $lensLabel ?></a>
                </div>
            </div>
        </div>
    </div>
    <?php
    return;
}

$firstIssue = $issues[0];
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<link href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-coy.min.css" rel="stylesheet" />
<link rel="stylesheet" href="/assets/css/issue_occurrence.css">
<script src="/assets/js/issue_occurrence.js?v=<?= file_exists(__DIR__ . '/../assets/js/issue_occurrence.js') ? filemtime(__DIR__ . '/../assets/js/issue_occurrence.js') : time() ?>"></script>

<?php
// Pattern: Message (https://dequeuniversity.com/...)
// Extraction logic removed - supersceded by remediation dictionary
$displayMessage = $repo->formatIssueTitle((string)($firstIssue['message'] ?? ''), (string)($firstIssue['wcag_criteria'] ?? ''), (string)$code);

// Fetch Enhanced Remediation Help
$remediationService = new \App\RemediationService();
$promptExportService = new \App\PromptExportService($remediationService);
$remData = $remediationService->getRemediation((string)($view ?? ''), (string)$code);
$tagRepo = new \App\TagRepository($db);
$siteTagMap = $tagRepo->getTagMap((int)($page['site_id'] ?? 0));

$exportToolsEnabled = (bool)($site['export_tools_enabled'] ?? 1);
$exportAiEnabled = (bool)($site['export_ai_prompts_enabled'] ?? 1);
$exportTicketsEnabled = (bool)($site['export_tickets_enabled'] ?? 1);
$exportDevtoolsEnabled = (bool)($site['export_devtools_enabled'] ?? 1);

$issueDesc = $remData['description'] ?? null;
$issueImpact = $remData['impact'] ?? null;
$issueHelp = $remData['remediation'] ?? null;
$references = $remData['references'] ?? [];
?>

<?php if (!($hideTitle ?? false)): ?>
<div class="d-flex justify-content-between align-items-center mb-4 mt-2">
    <div>
        <h1 class="mb-0 text-break h3"><?= htmlspecialchars($displayMessage) ?></h1>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= $backUrl ?>" class="btn btn-secondary shadow-sm">Back to <?= $lensLabel ?></a>
    </div>
</div>
<?php endif; ?>

<?php if ($issueImpact || $issueHelp || !empty($references)): ?>
<div class="card shadow-sm border-0 mb-4 bg-light">
    <div class="card-body p-3.5">
        <div class="row g-3 align-items-start <?= ($issueHelp) ? 'mb-3' : '' ?>">
            <!-- WHY THIS MATTERS (USER IMPACT) -->
            <?php 
                $hasImpactText = (bool)($issueImpact || ($issueDesc && $issueDesc !== $displayMessage));
                $impactColClass = (!empty($references) && $hasImpactText) ? 'col-lg-7 col-md-6' : 'col-12';
            ?>
            <?php if ($hasImpactText): ?>
            <div class="<?= $impactColClass ?>">
                <div class="text-secondary small fw-bold text-uppercase mb-1">
                    <i class="bi bi-info-circle me-1 text-primary"></i>Why This Matters (User Impact)
                </div>
                <p class="mb-0 text-dark"><?= htmlspecialchars($issueImpact ?: $issueDesc) ?></p>
            </div>
            <?php endif; ?>
            
            <!-- HELPFUL RESOURCES (Alongside Why This Matters) -->
            <?php if (!empty($references)): ?>
            <div class="<?= $hasImpactText ? 'col-lg-5 col-md-6' : 'col-12' ?>">
                <div class="text-secondary small fw-bold text-uppercase mb-1">
                    <i class="bi bi-book me-1 text-primary"></i>Helpful Resources
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach ($references as $ref): 
                        $isExample = (stripos($ref['title'] ?? '', 'example') !== false);
                        $icon = $isExample ? 'bi-play-circle' : 'bi-box-arrow-up-right';
                        $btnClass = $isExample ? 'btn-outline-success' : 'btn-outline-primary';
                    ?>
                        <a href="<?= htmlspecialchars($ref['url']) ?>" target="_blank" class="btn <?= $btnClass ?> btn-sm d-inline-flex align-items-center gap-1.5 shadow-sm bg-white">
                            <span class="text-truncate" style="max-width: 230px;"><?= htmlspecialchars($ref['title']) ?></span>
                            <i class="bi <?= $icon ?>" style="font-size: 0.75rem;"></i>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- RECOMMENDED SOLUTION -->
        <?php if ($issueHelp): ?>
            <div class="alert alert-info border-0 d-flex align-items-start mb-0 shadow-sm">
                <i class="bi bi-lightbulb text-info fs-4 me-3 mt-0.5 flex-shrink-0"></i>
                <div>
                    <strong class="d-block mb-1">Recommended Solution:</strong>
                    <div class="text-dark">
                        <?php 
                        $safeHelp = htmlspecialchars($issueHelp);
                        echo preg_replace('/`(.*?)`/', '<code class="bg-white px-1.5 py-0.5 rounded text-dark border border-info border-opacity-25">$1</code>', $safeHelp);
                        ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Dashboard Cards -->
<div class="row g-3 mb-4">
    <!-- 1. INSTANCE COUNT -->
    <div class="<?= ($view ?? '') === 'values' ? 'col-12' : 'col-md-3' ?>">
        <div class="card h-100 shadow-sm border-0 border-start border-4 border-info">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h2 class="card-title text-muted text-uppercase small">Total Occurrences</h2>
                <div class="display-4 fw-bold text-dark my-2"><span id="js-total-count"><?= $valMetrics['occurrences'] ?? count($issues) ?></span></div>
                <small class="text-muted"><span id="js-distinct-count"><?= count($issues) ?></span> distinct instances shown</small>
            </div>
        </div>
    </div>

<?php if (($view ?? '') !== 'values'): ?>
    <!-- 2. SEVERITY -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h2 class="card-title text-muted text-uppercase small">Severity</h2>
                <?php 
                    $isError = ($firstIssue['type'] === 'error');
                    $isRecommendation = ($firstIssue['type'] === 'recommendation');
                    
                    if ($isError) {
                        $badgeClass = 'bg-danger';
                        $textClass = 'text-danger';
                        $severityLabel = 'Critical Fix';
                    } elseif ($isRecommendation) {
                        $badgeClass = 'bg-info text-dark';
                        $textClass = 'text-info';
                        $severityLabel = 'Opportunity';
                    } else {
                        $badgeClass = 'bg-warning text-dark';
                        $textClass = 'text-warning';
                        $severityLabel = 'Recommended';
                    }
                ?>
                <div class="display-4 fw-bold my-2 <?= $textClass ?>">
                    <?= ucfirst($firstIssue['type'] ?? 'Issue') ?>
                </div>
                <div>
                    <span class="badge <?= $badgeClass ?>"><?= $severityLabel ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. ENGINE-ADAPTIVE STANDARD / CRITERIA -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <?php
                $card3Title = 'Standard';
                $card3Value = 'N/A';
                $card3Sub = 'Success Criteria';
                $card3BadgeClass = 'bg-secondary';

                if (in_array(($view ?? ''), ['static', 'issues', 'pages'])) {
                    $card3Title = 'WCAG Level';
                    $level = 'N/A';
                    $levelClass = 'bg-secondary';
                    $tags = explode(',', $firstIssue['wcag_criteria'] ?? '');
                    foreach($tags as $t) {
                        $t = trim($t);
                        if (str_ends_with($t, 'aaa')) { $level = 'AAA'; $levelClass = 'bg-primary'; break; }
                        elseif (str_ends_with($t, 'aa')) { $level = 'AA'; $levelClass = 'bg-warning text-dark'; break; }
                        elseif (str_ends_with($t, 'a')) { $level = 'A'; $levelClass = 'bg-danger'; break; }
                    }
                    $card3Value = $level;
                    $card3BadgeClass = $levelClass;
                    $card3Sub = $level !== 'N/A' ? "Success Criteria" : 'Accessibility Guideline';
                } elseif (in_array(($view ?? ''), ['coga', 'neurodivergence'])) {
                    $card3Title = 'Cognitive Guideline';
                    $card3Value = 'COGA';
                    $card3BadgeClass = 'bg-purple text-white';
                    $card3Sub = 'W3C Cognitive Usability';
                } elseif (($view ?? '') === 'heuristics') {
                    $card3Title = 'Heuristic Lens';
                    $card3Value = 'UX';
                    $card3BadgeClass = 'bg-warning text-dark';
                    $card3Sub = 'Usability & Touch Standard';
                } elseif (($view ?? '') === 'ux') {
                    $card3Title = 'UX Heuristic';
                    $card3Value = 'UX';
                    $card3BadgeClass = 'bg-secondary text-white';
                    $card3Sub = 'Baymard & NN/g Standards';
                } elseif (($view ?? '') === 'insights') {
                    $card3Title = 'Lighthouse Audit';
                    $card3Value = 'SEO / Perf';
                    $card3BadgeClass = 'bg-dark text-white';
                    $card3Sub = 'Web Performance & Hygiene';
                } elseif (in_array(($view ?? ''), ['content', 'values'])) {
                    $card3Title = 'Content Quality';
                    $card3Value = 'NLP';
                    $card3BadgeClass = 'bg-info text-dark';
                    $card3Sub = 'Language & Tone Analysis';
                }
                ?>
                <h2 class="card-title text-muted text-uppercase small"><?= htmlspecialchars($card3Title) ?></h2>
                <div class="display-4 fw-bold text-dark my-2"><?= htmlspecialchars($card3Value) ?></div>
                <div><span class="badge <?= $card3BadgeClass ?>"><?= htmlspecialchars($card3Sub) ?></span></div>
            </div>
        </div>
    </div>

    <!-- 4. PAGE SCORE LIFT -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h2 class="card-title text-muted text-uppercase small">Page Score Lift</h2>
                <?php
                    $pageTotalIssueImpact = 0;
                    if (!empty($page['id'])) {
                        $pageTotalIssueImpact = $repo->calculatePageIssueImpact((int)$page['id'], (string)$code, null, $site['target_version'] ?? '2.2', $site['target_level'] ?? 'AA', $view ?? null);
                    }
                ?>
                <div class="display-4 fw-bold text-success my-2">
                    <?= $pageTotalIssueImpact > 0 ? '+' . $pageTotalIssueImpact : '0' ?> <span class="fs-6 fw-normal text-muted">pts</span>
                </div>
                <div>
                    <?php if ($pageTotalIssueImpact > 0): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle">Estimated Fix Gain</span>
                    <?php else: ?>
                        <span class="badge bg-light text-muted border">No Direct Score Loss</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
</div>

<div class="row">
    <!-- LEFT COLUMN: Metadata & TOC (Sticky) -->
    <div class="col-lg-4">
        <div class="sticky-sidebar pe-lg-3 mb-4">
            <p class="text-muted small mb-4">
                Select an instance below to view visual evidence and source code details.
            </p>

            <!-- Table of Contents -->
            <h2 class="text-uppercase text-muted fw-bold small mb-2">Instances</h2>
            <div class="list-group list-group-flush border rounded overflow-auto" style="max-height: 400px;">
                <?php 
                $scope = \App\ViolationRepository::getAuditScope($code, $firstIssue['selector'] ?? '', $firstIssue['source_type'] ?? ($view ?? ''));
                $isIssueInfra = ($scope === 'infrastructure');
                $isIssueAsset = ($scope === 'asset_pipeline');
                ?>
                <?php foreach ($issues as $idx => $iss): ?>
                    <a href="#instance-<?= $idx ?>" class="list-group-item list-group-item-action py-2 js-instance-nav" data-issue-type="<?= htmlspecialchars($iss['type'] ?? '') ?>">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold small">
                                Instance #<?= $idx + 1 ?>
                                <?php if (($iss['type'] ?? '') === 'recommendation'): ?>
                                    <span class="badge rounded-pill bg-pink text-white ms-1" style="font-size: 0.65em; padding: 0.25em 0.5em;" title="Resonance Opportunity">?</span>
                                <?php endif; ?>
                            </span>
                            <?php if (!empty($iss['line_number'])): ?>
                                <span class="badge bg-light text-dark border">Line <?= (int)$iss['line_number'] ?></span>
                            <?php elseif ($isIssueInfra): ?>
                                <span class="badge bg-info-subtle text-info border border-info-subtle">Server Config</span>
                            <?php elseif ($isIssueAsset): ?>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Global Asset</span>
                            <?php else: ?>
                                <span class="badge bg-light text-muted border">Line Unknown</span>
                            <?php endif; ?>
                        </div>
                        <div class="text-truncate small text-muted font-monospace mt-1" title="<?= htmlspecialchars($iss['selector'] ?? '') ?>">
                            <?php if (!empty($iss['selector'])): ?>
                                <?= htmlspecialchars($iss['selector']) ?>
                            <?php elseif ($isIssueInfra): ?>
                                <span class="text-info font-sans-serif"><i class="bi bi-hdd-network me-1"></i>Site-Wide Infrastructure</span>
                            <?php elseif ($isIssueAsset): ?>
                                <span class="text-primary font-sans-serif"><i class="bi bi-diagram-3 me-1"></i>Asset / Build Pipeline</span>
                            <?php else: ?>
                                <span class="text-muted fst-italic font-sans-serif">Page-level observation</span>
                            <?php endif; ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- RIGHT COLUMN: Instance Cards -->
    <div class="col-lg-8">
        <?php foreach ($issues as $index => $issue): 
            $flaggedWord = null;
            $rawContext = $issue['context'] ?? '';
            $ctxParts = explode('|||', $rawContext);
            if (!empty($ctxParts[2])) {
                $metaDecoded = json_decode($ctxParts[2], true);
                if (!empty($metaDecoded['actual'])) {
                    $flaggedWord = trim($metaDecoded['actual']);
                }
            }
            if (!$flaggedWord && !empty($ctxParts[0])) {
                $cleanedSnippet = trim(strip_tags($ctxParts[0]));
                if (strlen($cleanedSnippet) > 0 && strlen($cleanedSnippet) < 30 && !str_contains($cleanedSnippet, ' ')) {
                    $flaggedWord = $cleanedSnippet;
                }
            }
        ?>
        <div class="card mb-4 border-0 shadow-sm js-instance-card" id="instance-<?= $index ?>" data-issue-type="<?= htmlspecialchars($issue['type'] ?? '') ?>" data-flagged-word="<?= htmlspecialchars(strtolower($flaggedWord ?? '')) ?>" data-index="<?= (int)$index ?>">
            <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <h3 class="mb-0 h5 fw-bold me-1">Instance #<?= $index + 1 ?></h3>
                    <?php 
                    $sharedPageCount = (int)($issue['shared_page_count'] ?? 0);
                    $sharedInstanceCount = (int)($issue['shared_instance_count'] ?? $sharedPageCount);
                    $activeTags = \App\TagRepository::parseTags($issue['tags'] ?? '');
                    ?>
                    <?php if ($sharedPageCount >= 2): ?>
                        <?php if ($isIssueInfra): ?>
                            <span class="badge bg-info-subtle text-info border border-info-subtle me-1" title="Site-wide infrastructure issue affecting <?= $sharedPageCount ?> pages.">
                                <i class="bi bi-hdd-network me-1"></i>Site-Wide Infrastructure &bull; <?= $sharedPageCount ?> Pages
                            </span>
                        <?php elseif ($isIssueAsset): ?>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle me-1" title="Shared asset pipeline issue affecting <?= $sharedPageCount ?> pages.">
                                <i class="bi bi-diagram-3 me-1"></i>Global Asset &bull; <?= $sharedPageCount ?> Pages
                            </span>
                        <?php else: ?>
                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 me-1" title="Shared element appearing on <?= $sharedPageCount ?> pages (<?= $sharedInstanceCount ?> total instances).">
                                <i class="bi bi-grid-1x2-fill me-1"></i>Template Element &bull; <?= $sharedPageCount ?> Pages
                            </span>
                        <?php endif; ?>
                    <?php endif; ?>
                    <div class="js-instance-tag-container d-inline-flex gap-1 align-items-center flex-wrap">
                        <?php foreach ($activeTags as $tSlug): 
                            $tagInfo = $siteTagMap[$tSlug] ?? ['name' => ucfirst($tSlug), 'color' => '#0d6efd'];
                        ?>
                            <span class="badge" style="background-color: <?= htmlspecialchars($tagInfo['color']) ?>; color: #fff;">
                                <i class="bi bi-tag-fill me-1"></i><?= htmlspecialchars($tagInfo['name']) ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                    <?php 
                    $mHash = $issue['match_hash'] ?? '';
                    if (empty($mHash)) {
                        // Fallback hash generation
                        $normalizedContext = preg_replace('/\s+/', ' ', trim($issue['context'] ?? ''));
                        $rawCode = $issue['code'] ?? $code;
                        $normalizedCode = strpos($rawCode, '-') === false ? str_replace(' ', '_', strtoupper($rawCode)) : $rawCode;
                        $mHash = hash('sha256', $normalizedCode . '|' . ($issue['selector'] ?? '') . '|' . $normalizedContext);
                    }
                    $instanceImpact = 0;
                    if (!empty($page['id']) && !empty($issue['id'])) {
                        $instanceImpact = $repo->calculatePageIssueImpact((int)$page['id'], (string)$code, (int)$issue['id'], $site['target_version'] ?? '2.2', $site['target_level'] ?? 'AA', $view ?? null);
                    }
                    $inspectInContextUrl = '/inspect_in_context.php?' . http_build_query([
                        'url' => $page['url'],
                        'selector' => $issue['selector'] ?? '',
                        'code' => $code,
                        'message' => $displayMessage,
                        'line' => (int)($issue['line_number'] ?? 0),
                        'page_id' => (int)($page['id'] ?? 0),
                        'site_id' => (int)($page['site_id'] ?? 0)
                    ]);
                    $promptData = $promptExportService->buildPrompt($page, $issue, (string)($view ?? 'static'), $site ?? null);
                    $promptJson = htmlspecialchars(json_encode($promptData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                    <!-- Quick Tag Button -->
                    <button type="button" class="btn btn-sm btn-outline-secondary"
                            data-tag-btn="1"
                            data-site-id="<?= htmlspecialchars((string)($page['site_id'] ?? '')) ?>"
                            data-page-id="<?= htmlspecialchars((string)($page['id'] ?? '')) ?>"
                            data-code="<?= htmlspecialchars((string)$code) ?>"
                            data-hash="<?= htmlspecialchars((string)$mHash) ?>"
                            data-url="<?= htmlspecialchars((string)($page['url'] ?? '')) ?>"
                            data-scope="instance"
                            data-index="<?= (int)$index ?>"
                            data-selector="<?= htmlspecialchars((string)($issue['selector'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            title="Classify or Tag Instance">
                        <i class="bi bi-tag me-1"></i>Tag
                    </button>
                    <!-- Actions Dropdown -->
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Instance <?= $index + 1 ?> actions">
                            <i class="bi bi-gear me-1" aria-hidden="true"></i> Actions
                        </button>
                        <ul class="dropdown-menu shadow border-0">
                            <?php if (!empty($issue['selector'])): ?>
                            <li>
                                <a class="dropdown-item" href="<?= htmlspecialchars($inspectInContextUrl) ?>" target="_blank" aria-label="Inspect instance <?= $index + 1 ?> in context" title="Open Interactive Live Inspector with toolbar in a new tab">
                                    <i class="bi bi-display text-primary me-2"></i> Inspect in Context
                                </a>
                            </li>
                            <?php endif; ?>
                            <li>
                                <button type="button" class="dropdown-item d-flex align-items-center justify-content-between"
                                        data-tag-btn="1"
                                        data-site-id="<?= htmlspecialchars((string)($page['site_id'] ?? '')) ?>"
                                        data-page-id="<?= htmlspecialchars((string)($page['id'] ?? '')) ?>"
                                        data-code="<?= htmlspecialchars((string)$code) ?>"
                                        data-hash="<?= htmlspecialchars((string)$mHash) ?>"
                                        data-url="<?= htmlspecialchars((string)($page['url'] ?? '')) ?>"
                                        data-scope="instance"
                                        data-index="<?= (int)$index ?>"
                                        data-selector="<?= htmlspecialchars((string)($issue['selector'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <span><i class="bi bi-tag-fill text-primary me-2"></i> Classify / Tag Instance</span>
                                </button>
                            </li>
                            <?php if (($view ?? '') !== 'values' || ($issue['type'] ?? '') === 'recommendation'): ?>
                            <li>
                                <button type="button" class="dropdown-item d-flex align-items-center justify-content-between"
                                        data-remediate-btn="1"
                                        data-site-id="<?= htmlspecialchars((string)($page['site_id'] ?? '')) ?>"
                                        data-page-id="<?= htmlspecialchars((string)($page['id'] ?? '')) ?>"
                                        data-code="<?= htmlspecialchars((string)$code) ?>"
                                        data-hash="<?= htmlspecialchars((string)$mHash) ?>"
                                        data-url="<?= htmlspecialchars((string)($page['url'] ?? '')) ?>"
                                        data-scope="instance"
                                        data-index="<?= (int)$index ?>"
                                        data-impact="<?= $instanceImpact ?>"
                                        data-selector="<?= htmlspecialchars((string)($issue['selector'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <span><i class="bi bi-shield-check text-primary me-2"></i> Remediate Instance</span>
                                    <?php if ($instanceImpact > 0): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle ms-2">+<?= $instanceImpact ?> pts</span>
                                    <?php endif; ?>
                                </button>
                            </li>
                            <?php endif; ?>

                            <?php if ($flaggedWord && in_array($code, ['coga-profane', 'coga-equality', 'coga-simplify', 'coga-cliches', 'coga-overuse', 'coga-intensify'])): 
                                $ruleScope = 'all';
                                $scopeLabel = 'Site-wide';
                                if ($code === 'coga-overuse') { $ruleScope = 'overuse'; $scopeLabel = 'Overuse'; }
                                elseif ($code === 'coga-equality') { $ruleScope = 'equality'; $scopeLabel = 'Inclusive'; }
                                elseif ($code === 'coga-profane') { $ruleScope = 'profane'; $scopeLabel = 'Profanity'; }
                                elseif ($code === 'coga-simplify') { $ruleScope = 'simplify'; $scopeLabel = 'Plain Language'; }
                                elseif ($code === 'coga-cliches') { $ruleScope = 'cliches'; $scopeLabel = 'Clichés'; }
                                elseif ($code === 'coga-intensify') { $ruleScope = 'intensify'; $scopeLabel = 'Filler Words'; }
                            ?>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <button type="button" class="dropdown-item text-success"
                                        data-allowlist-btn="1"
                                        data-site-id="<?= htmlspecialchars((string)($page['site_id'] ?? '')) ?>"
                                        data-word="<?= htmlspecialchars($flaggedWord, ENT_QUOTES, 'UTF-8') ?>"
                                        data-scope="<?= htmlspecialchars($ruleScope) ?>"
                                        title="Allow '<?= htmlspecialchars($flaggedWord) ?>' for <?= htmlspecialchars($scopeLabel) ?> and remove matching issues site-wide">
                                    <i class="bi bi-patch-check text-success me-2"></i> Approve "<?= htmlspecialchars($flaggedWord) ?>" (<?= $scopeLabel ?>)
                                </button>
                            </li>
                            <li>
                                <button type="button" class="dropdown-item text-primary"
                                        data-bs-toggle="modal"
                                        data-bs-target="#flaggedTermsModal"
                                        data-highlight-term="<?= htmlspecialchars($flaggedWord, ENT_QUOTES, 'UTF-8') ?>"
                                        title="Open modal to review all unique flagged terms across the site">
                                    <i class="bi bi-card-checklist text-primary me-2"></i> Review All Flagged Terms Across Site...
                                </button>
                            </li>
                            <?php endif; ?>

                            <?php 
                            $hasExportOptions = $exportToolsEnabled && ($exportTicketsEnabled || $exportAiEnabled);
                            if ($hasExportOptions || ($exportDevtoolsEnabled && !empty($issue['selector']))): 
                            ?>
                            <li><hr class="dropdown-divider"></li>
                            <?php endif; ?>

                            <?php if ($exportToolsEnabled && $exportTicketsEnabled): ?>
                            <li>
                                <button type="button" class="dropdown-item" 
                                        data-prompt="<?= $promptJson ?>"
                                        onclick="copyAgentPrompt(this, 'markdown')"
                                        title="Export Markdown ticket, Email plain text, or AI diagnostic prompt">
                                    <i class="bi bi-box-arrow-up-right text-primary me-2"></i> Export Issue Report...
                                </button>
                            </li>
                            <li>
                                <button type="button" class="dropdown-item" 
                                        data-prompt="<?= $promptJson ?>"
                                        onclick="copyAgentPrompt(this, 'plain')"
                                        title="Export human-readable summary for Email or Slack">
                                    <i class="bi bi-envelope-paper text-success me-2"></i> Export for Email / Slack
                                </button>
                            </li>
                            <?php endif; ?>
                            <?php if ($exportToolsEnabled && $exportAiEnabled): ?>
                            <li>
                                <button type="button" class="dropdown-item" 
                                        data-prompt="<?= $promptJson ?>"
                                        onclick="copyAgentPrompt(this, 'json')"
                                        title="Export structured JSON diagnostic prompt for AI coding assistants">
                                    <i class="bi bi-cpu text-info me-2"></i> Export AI Prompt (JSON)
                                </button>
                            </li>
                            <?php endif; ?>

                            <?php if ($exportDevtoolsEnabled && !empty($issue['selector'])): ?>
                            <li>
                                <button type="button" class="dropdown-item" 
                                        data-selector="<?= htmlspecialchars((string)$issue['selector'], ENT_QUOTES, 'UTF-8') ?>"
                                        onclick="copyLiveInspectorScript(this)">
                                    <i class="bi bi-code-square text-dark me-2"></i> Copy DevTools Snippet
                                </button>
                            </li>
                            <?php endif; ?>

                            <?php 
                            $cardCmsEdit = !empty($page) ? getCmsEditInfo($page) : null;
                            if ($cardCmsEdit): 
                            ?>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item text-success fw-medium" href="<?= htmlspecialchars($cardCmsEdit['admin_url']) ?>" target="_blank" rel="noopener noreferrer">
                                    <i class="bi <?= htmlspecialchars($cardCmsEdit['icon']) ?> text-success me-2"></i> <?= htmlspecialchars($cardCmsEdit['label']) ?>
                                </a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
                <div>
                    <?php if (!empty($issue['line_number'])): ?>
                        <span class="badge bg-primary">Line <?= (int)$issue['line_number'] ?></span>
                    <?php elseif ($isIssueInfra): ?>
                        <span class="badge bg-info-subtle text-info border border-info-subtle"><i class="bi bi-hdd-network me-1"></i>Server Config</span>
                    <?php elseif ($isIssueAsset): ?>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><i class="bi bi-diagram-3 me-1"></i>Global Asset</span>
                    <?php else: ?>
                        <span class="badge bg-secondary">Line Unknown</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body">
                <?php 
                // Prepare Variables for Partial
                if ($isJourney) {
                    // Journey Logic: Extract step from context
                    $stepIdx = 0;
                    if (preg_match('/^\[Step (\d+)[:\]]/', $issue['context'] ?? '', $m)) {
                        $stepIdx = (int)$m[1];
                    }
                    
                    $stepScreenshot = "/data/screenshots/{$journeyId}/step_{$stepIdx}.webp";
                    $fullSystemPath = __DIR__ . '/../../public' . $stepScreenshot;
                    
                    if (!file_exists($fullSystemPath)) {
                        $stepScreenshot = null;
                    }

                    $screenshotUrl = $page['url']; 
                    $screenshotPath = $stepScreenshot;
                    $extraScreenshots = [
                        'desktop' => $stepScreenshot
                    ];
                } else {
                    // Standard Page Logic
                    $mobilePath = "/data/screenshots/pages/{$page['id']}/mobile.webp";
                    if (!file_exists(dirname(__DIR__) . '/data/screenshots/pages/' . $page['id'] . '/mobile.webp')) $mobilePath = null;
                    
                    $spacingPath = "/data/screenshots/pages/{$page['id']}/spacing.webp";
                    $desktopPath = "/data/screenshots/pages/{$page['id']}/desktop.webp";
                    if (!file_exists(dirname(__DIR__) . '/data/screenshots/pages/' . $page['id'] . '/spacing.webp')) $spacingPath = null;
                    if (!file_exists(dirname(__DIR__) . '/data/screenshots/pages/' . $page['id'] . '/desktop.webp')) $desktopPath = null;

                    $screenshotUrl = $page['url'];
                    $screenshotPath = $desktopPath;
                    $extraScreenshots = [
                        'mobile' => $mobilePath,
                        'spacing' => $spacingPath,
                        'desktop' => $desktopPath
                    ];
                }
                $uniqueId = $index;
                $url = $screenshotUrl; // mapping for legacy include

                require __DIR__ . '/../includes/issue_card_visuals.php';
                ?>
            </div>
        </div>
        <?php endforeach; ?>

        <div id="js-all-resolved-container" class="card shadow-sm border-0 p-5 text-center d-none">
            <i class="bi bi-patch-check-fill display-1 text-success mb-3"></i>
            <h3 class="h4 fw-bold">All Issues Resolved!</h3>
            <p class="text-muted mb-4">All occurrences of this issue have been remediated or approved for this page.</p>
            <div>
                <a href="<?= $backUrl ?>" class="btn btn-primary px-4">Back to <?= $lensLabel ?></a>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js"></script>

<div class="row mt-4">
    <div class="col-12">
        <?php 
        $chartTitle = 'Page-Level Trend: ' . htmlspecialchars($code);
        $chartDescription = 'This chart displays the historical trend for this specific issue on this page. There are currently ' . count($issues) . ' active occurrence(s) of this issue on this specific page.';
        require __DIR__ . '/../includes/compliance_history_chart.php'; 
        ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/agent_prompt_modal.php'; ?>
<?php require_once __DIR__ . '/../includes/tag_modal.php'; ?>
<?php require_once __DIR__ . '/../includes/flagged_terms_modal.php'; ?>


