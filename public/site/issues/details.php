<?php
/**
 * Issues Detail Page.
 *
 * Detailed view for a specific accessibility violation, showing 
 * affected pages and historical trends.
 * 
 * @package Site Audit\UI\Site
 * @author  Site Audit
 */
require_once __DIR__ . '/../../includes/init.php';
use App\Database;
use App\ReportRepository;

$db = new Database(__DIR__ . '/../../../db/database.sqlite');
$repo = new ReportRepository($db);

$id = $_GET['site_id'] ?? $_GET['id'] ?? null;
$code = $_GET['code'] ?? null;
$engine = $_GET['engine'] ?? $_GET['lens'] ?? 'issues';

if (!$id || !$code) {
    abort404("Site ID and Issue Code are required.", "Issue Not Specified", "bi-exclamation-triangle");
}

// Fetch Site Info
$site = $repo->getSite($id);

if (!$site) {
    abort404("The site with ID #{$id} could not be found.", "Site Not Found", "bi-globe");
}

// Fetch Pages with this Issue
$pages = $repo->getPagesWithViolation($id, $code, true);
$pageBreakdowns = $repo->getPageSharedVsUniqueCounts((int)$id, $code);

// Get Issue Name
$issueName = $repo->getIssueTitle($code, $engine);
$issueDesc = '';
$issueImpact = '';
$issueHelp = '';

// Fetch Enhanced Remediation Help
$remediationService = new \App\RemediationService();
$remData = $remediationService->getRemediation($engine, $code);

if ($remData) {
    if (isset($remData['title']) && empty($issueName)) $issueName = $remData['title'];
    if (isset($remData['description'])) $issueDesc = $remData['description'];
    if (isset($remData['impact'])) $issueImpact = $remData['impact'];
    if (isset($remData['remediation'])) $issueHelp = $remData['remediation'];
    $references = $remData['references'] ?? [];
}

// Get Issue Metadata (type and wcag) from any instance
$violationRepo = new \App\ViolationRepository($db);
$meta = $violationRepo->getIssueMeta($code, (int)$id);
$auditScope = \App\ViolationRepository::getAuditScope($code, '', $engine);

$totalSiteInstances = array_sum(array_column($pages, 'instance_count'));

$targetV = $site['target_version'] ?? '2.2';
$targetL = $site['target_level'] ?? 'AA';

// Calculate Score Lift Impact for each page
$pageLifts = [];
$totalGains = 0;
$affectedCount = 0;
foreach ($pages as $p) {
    $gain = $violationRepo->calculatePageIssueImpact((int)$p['id'], $code, null, $targetV, $targetL, $engine);
    $pageLifts[$p['id']] = $gain;
    if ($gain > 0) {
        $totalGains += $gain;
        $affectedCount++;
    }
}
$avgGain = $affectedCount > 0 ? round($totalGains / $affectedCount, 1) : 0;
$siteTotalLift = $violationRepo->calculateSiteIssueImpact((int)$id, $code, $targetV, $targetL, $engine);

$pageSiteContribs = [];
foreach ($pages as $p) {
    $pLift = $pageLifts[$p['id']] ?? 0;
    $pageSiteContribs[$p['id']] = ($totalGains > 0 && $siteTotalLift > 0) 
        ? round(($pLift / $totalGains) * $siteTotalLift, 2) 
        : 0;
}

// Build Site-Wide Export Prompt Payload (Markdown Ticket, Plain Text, AI Prompt JSON)
$exportToolsEnabled = (bool)($site['export_tools_enabled'] ?? 1);
$exportAiEnabled = (bool)($site['export_ai_prompts_enabled'] ?? 1);
$exportTicketsEnabled = (bool)($site['export_tickets_enabled'] ?? 1);
$canShowExportHeader = $exportToolsEnabled && ($exportTicketsEnabled || $exportAiEnabled);

$allOccurrencesPromptJson = null;
if ($canShowExportHeader && !empty($pages)) {
    $stmtSiteIssues = $db->getPdo()->prepare("
        SELECT i.id, i.page_id, i.code, i.type, i.message, i.context, i.selector, i.wcag_criteria, i.line_number, i.source_type,
               p.url as page_url, p.og_details as page_og_details
        FROM issues i
        JOIN pages p ON i.page_id = p.id
        WHERE p.site_id = ? AND i.code = ? AND i.status IN ('active', 'needs_review')
        ORDER BY p.url ASC, i.id ASC
    ");
    $stmtSiteIssues->execute([(int)$id, $code]);
    $siteIssues = $stmtSiteIssues->fetchAll(PDO::FETCH_ASSOC);

    foreach ($siteIssues as &$si) {
        $pTitle = '';
        if (!empty($si['page_og_details'])) {
            $og = json_decode((string)$si['page_og_details'], true);
            if (is_array($og)) {
                $pTitle = trim((string)($og['data']['ogTitle'] ?? ($og['title'] ?? ($og['og_title'] ?? ''))));
            }
        }
        $si['page_title'] = $pTitle;
    }
    unset($si);

    $promptExportService = new \App\PromptExportService($remediationService);
    $sitePromptPayload = $promptExportService->buildSiteIssuePrompt($site, $siteIssues, (string)$code, (string)$engine, $pages);
    $allOccurrencesPromptJson = htmlspecialchars(json_encode($sitePromptPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
}

// Issue History
$historyData = $repo->getIssueHistory((int)$id, $code);
$chartLabels = [];
$dataInstances = [];

foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataInstances[] = (int)$h['instance_count'];
}

// Live Injection: If the live count differs from the last recorded snapshot, append a Live data point
if (!empty($historyData)) {
    $lastH = end($historyData);
    $lastCount = (int)$lastH['instance_count'];
    if ($totalSiteInstances !== $lastCount) {
        $chartLabels[] = 'Live';
        $dataInstances[] = (int)$totalSiteInstances;
    }
} elseif ($totalSiteInstances > 0) {
    $chartLabels[] = 'Live';
    $dataInstances[] = (int)$totalSiteInstances;
}

if (!empty($chartLabels)) {
    $chartDatasets = [
        ['label' => 'Total Instances', 'data' => $dataInstances, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(220, 53, 69, 0.05)', 'tension' => 0.4, 'fill' => true]
    ];
}

$lensLabel = 'Issues';
$engineLabel = 'Issues';
if ($engine === 'insights') $engineLabel = 'Lighthouse insights';
elseif ($engine === 'heuristics') $engineLabel = 'Heuristic accessibility';
elseif ($engine === 'content') $engineLabel = 'Content insights';
elseif ($engine === 'static') $engineLabel = 'Static accessibility';
elseif ($engine === 'metadata') $engineLabel = 'Metadata and social insights';
elseif ($engine === 'neurodivergence') $engineLabel = 'Neurodivergence';
elseif ($engine === 'coga') $engineLabel = 'Cognitive & COGA';
elseif ($engine === 'values') $engineLabel = 'Brand Values';

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name'], 'url' => "/site/" . $site['id'] . "/"],
    ['label' => $engineLabel, 'url' => "/site/" . $site['id'] . "/" . $engine . "/"],
    ['label' => 'Issue Detail']
];

$site_id = (int)$site['id'];
$view = $engine;

require_once __DIR__ . '/../../includes/header.php';
?>

<?php 
$title = $issueName ?: ($issueDesc ?: $code);

$subtitleParts = [];
$subtitleParts[] = "Engine: " . $engineLabel;
$subtitleParts[] = "Rule: " . $code;
if (!empty($meta['wcag_criteria'])) {
    $wcagRefs = $violationRepo->mapIssueToCriteria($meta['wcag_criteria']);
    if (!empty($wcagRefs)) {
        $subtitleParts[] = "WCAG " . implode(', ', $wcagRefs);
    }
}
$subtitle = implode('  •  ', $subtitleParts);

$rescan_page_ids = !empty($pages) ? array_column($pages, 'id') : [];
require __DIR__ . '/../../views/section_header.php'; 
?>

    <?php if ($issueImpact || $issueHelp || !empty($references)): ?>
    <!-- REMEDIATION & CONTEXT CARD -->
    <div class="card shadow-sm border-0 mb-4 bg-light">
        <div class="card-body p-3.5">
            <div class="row g-3 align-items-start <?= ($issueHelp) ? 'mb-3' : '' ?>">
                <!-- WHY THIS MATTERS (USER IMPACT) -->
                <?php 
                    $hasImpactText = (bool)($issueImpact || ($issueDesc && $issueDesc !== $title));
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
        <!-- 1. PAGES AFFECTED -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0 border-start border-4 border-warning">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Pages Affected</h6>
                    <div class="display-4 fw-bold text-dark my-2"><?= count($pages) ?></div>
                    <small class="text-muted">Unique URLs</small>
                </div>
            </div>
        </div>

        <!-- 2. TOTAL INSTANCES -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0 border-start border-4 border-danger">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Total Instances</h6>
                    <?php 
                        $totalTemplateForCode = array_sum(array_column($pageBreakdowns, 'template'));
                        $totalUniqueForCode = array_sum(array_column($pageBreakdowns, 'unique'));
                    ?>
                    <div class="display-4 fw-bold text-dark my-2"><?= $totalSiteInstances ?></div>
                    <?php if ($auditScope === 'infrastructure'): ?>
                        <div><span class="badge bg-info-subtle text-info border border-info-subtle" title="Site-wide infrastructure issue affecting <?= count($pages) ?> pages"><i class="bi bi-hdd-network me-1"></i>Site-Wide Infrastructure (<?= count($pages) ?> Pages)</span></div>
                    <?php elseif ($auditScope === 'asset_pipeline'): ?>
                        <div><span class="badge bg-primary-subtle text-primary border border-primary-subtle" title="Global asset pipeline issue affecting <?= count($pages) ?> pages"><i class="bi bi-diagram-3 me-1"></i>Global Asset Pipeline (<?= count($pages) ?> Pages)</span></div>
                    <?php elseif ($totalTemplateForCode > 0): ?>
                        <div><span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25" title="<?= $totalTemplateForCode ?> template instances across pages"><i class="bi bi-grid-1x2-fill me-1"></i><?= $totalTemplateForCode ?> Template</span> <small class="text-muted ms-1"><?= $totalUniqueForCode ?> Unique</small></div>
                    <?php else: ?>
                        <small class="text-muted">All <?= $totalSiteInstances ?> Unique</small>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- 3. SEVERITY / TYPE -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Severity</h6>
                    <?php 
                        $isError = (($meta['type'] ?? 'error') === 'error');
                        $badgeClass = $isError ? 'bg-danger' : 'bg-warning text-dark';
                    ?>
                    <div class="display-4 fw-bold my-2 <?= $isError ? 'text-danger' : 'text-warning' ?>">
                        <?= ucfirst($meta['type'] ?? 'error') ?>
                    </div>
                    <div>
                        <span class="badge <?= $badgeClass ?>"><?= $isError ? 'Critical Fix' : 'Recommended' ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. ENGINE-ADAPTIVE CRITERIA / STANDARD -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <?php
                    $card4Title = 'Standard';
                    $card4Value = 'N/A';
                    $card4Sub = 'Global Standard';
                    $card4BadgeClass = 'bg-secondary';

                    if (in_array($engine, ['static', 'issues'])) {
                        $card4Title = 'WCAG Level';
                        $level = 'N/A';
                        $levelClass = 'bg-secondary';
                        $tags = explode(',', $meta['wcag_criteria'] ?? '');
                        foreach($tags as $t) {
                            $t = trim($t);
                            if (str_ends_with($t, 'aaa')) { $level = 'AAA'; $levelClass = 'bg-primary'; break; }
                            elseif (str_ends_with($t, 'aa')) { $level = 'AA'; $levelClass = 'bg-warning text-dark'; break; }
                            elseif (str_ends_with($t, 'a')) { $level = 'A'; $levelClass = 'bg-danger'; break; }
                        }
                        $card4Value = $level;
                        $card4BadgeClass = $levelClass;
                        $card4Sub = $level !== 'N/A' ? "WCAG {$targetV} Standard" : 'Accessibility Guideline';
                    } elseif (in_array($engine, ['coga', 'neurodivergence'])) {
                        $card4Title = 'Cognitive Guideline';
                        $card4Value = 'COGA';
                        $card4BadgeClass = 'bg-purple text-white';
                        $card4Sub = 'W3C Cognitive Usability';
                    } elseif ($engine === 'heuristics') {
                        $card4Title = 'Heuristic Lens';
                        $card4Value = 'UX';
                        $card4BadgeClass = 'bg-warning text-dark';
                        $card4Sub = 'Usability & Touch Standard';
                    } elseif ($engine === 'ux') {
                        $card4Title = 'UX Heuristic';
                        $card4Value = 'UX';
                        $card4BadgeClass = 'bg-secondary text-white';
                        $card4Sub = 'Baymard & NN/g Standards';
                    } elseif ($engine === 'insights') {
                        $card4Title = 'Lighthouse Audit';
                        $card4Value = 'SEO / Perf';
                        $card4BadgeClass = 'bg-dark text-white';
                        $card4Sub = 'Web Performance & Hygiene';
                    } elseif (in_array($engine, ['content', 'values'])) {
                        $card4Title = 'Content Quality';
                        $card4Value = 'NLP';
                        $card4BadgeClass = 'bg-info text-dark';
                        $card4Sub = 'Language & Tone Analysis';
                    }
                    ?>
                    <h6 class="card-title text-muted text-uppercase small"><?= htmlspecialchars($card4Title) ?></h6>
                    <div class="display-4 fw-bold text-dark my-2"><?= htmlspecialchars($card4Value) ?></div>
                    <div><span class="badge <?= $card4BadgeClass ?>"><?= htmlspecialchars($card4Sub) ?></span></div>
                </div>
            </div>
        </div>
    </div>

    <!-- REMEDIATION ACTION BAR -->
    <div class="card shadow-sm border-0 mb-4 bg-white">
        <div class="card-body d-flex justify-content-between align-items-center">
            <div>
                <h6 class="mb-0 fw-bold">Remediation Status</h6>
                <?php if ($auditScope === 'infrastructure'): ?>
                    <p class="text-muted small mb-0">This is a site-wide web server or hosting infrastructure issue. Resolving it in server configuration or hosting settings will fix all <?= count($pages) ?> pages at once.</p>
                <?php elseif ($auditScope === 'asset_pipeline'): ?>
                    <p class="text-muted small mb-0">This is a shared asset pipeline or bundle issue. Resolving it in your build pipeline, asset preloader, or CSS/JS bundles will optimize all <?= count($pages) ?> pages at once.</p>
                <?php else: ?>
                    <p class="text-muted small mb-0">Is this issue a false positive or part of a shared template? Remediating will discount it from active scoring.</p>
                <?php endif; ?>
                <?php if ($avgGain > 0 || $siteTotalLift > 0): ?>
                    <div class="mt-1">
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                            <i class="bi bi-arrow-up-circle me-1"></i>Site Score Lift: +<?= $siteTotalLift ?> pts (Avg +<?= $avgGain ?> pts page lift across <?= count($pages) ?> affected URLs)
                        </span>
                    </div>
                <?php endif; ?>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <?php if (in_array($code, ["coga-equality", "coga-simplify", "coga-profane", "coga-cliches", "coga-overuse", "coga-intensify"])): ?>
                <button type="button" class="btn btn-outline-warning text-dark" data-bs-toggle="modal" data-bs-target="#flaggedTermsModal">
                    <i class="bi bi-card-checklist me-1"></i> Review Flagged Terms
                </button>
                <?php endif; ?>
                <button type="button" class="btn btn-outline-secondary"
                        data-tag-btn="1"
                        data-site-id="<?= htmlspecialchars((string)$site['id']) ?>"
                        data-code="<?= htmlspecialchars((string)$code) ?>"
                        data-hash="<?= htmlspecialchars((string)($meta['match_hash'] ?? '')) ?>"
                        data-scope="site">
                    <i class="bi bi-tag me-1"></i> Tag Site-wide
                </button>
                <button type="button" class="btn btn-outline-primary" 
                        data-remediate-btn="1"
                        data-site-id="<?= htmlspecialchars((string)$site['id']) ?>"
                        data-code="<?= htmlspecialchars((string)$code) ?>"
                        data-hash="<?= htmlspecialchars((string)($meta['match_hash'] ?? '')) ?>"
                        data-url=""
                        data-scope="site">
                    <i class="bi bi-shield-check me-1"></i> Remediate Site-wide
                </button>
                <?php if ($allOccurrencesPromptJson && $canShowExportHeader): ?>
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-primary dropdown-toggle shadow-sm" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Export all <?= $totalSiteInstances ?> <?= $totalSiteInstances === 1 ? 'instance' : 'instances' ?> across <?= count($pages) ?> <?= count($pages) === 1 ? 'page' : 'pages' ?>">
                            <i class="bi bi-box-arrow-up-right me-1"></i> Export (<?= $totalSiteInstances ?> <?= $totalSiteInstances === 1 ? 'Instance' : 'Instances' ?>)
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
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h5 class="mb-0">Pages with this Issue</h5>
                <small class="text-muted" id="issuePagesCount">Showing <?= count($pages) ?> pages</small>
            </div>
            <div class="d-flex align-items-center gap-2">
                <div class="input-group input-group-sm position-relative" style="min-width: 260px; max-width: 360px;">
                    <span class="input-group-text bg-light text-muted border-end-0">
                        <i class="bi bi-search"></i>
                    </span>
                    <input type="text" id="issueUrlFilter" class="form-control form-control-sm border-start-0 pe-4" placeholder="Filter by URL or /regex/..." aria-label="Filter pages by URL or regular expression">
                    <button type="button" id="btnClearIssueUrlFilter" class="btn btn-link text-muted position-absolute end-0 top-50 translate-middle-y me-1 p-0 text-decoration-none d-none" style="z-index: 5;" aria-label="Clear filter">
                        <i class="bi bi-x-circle-fill"></i>
                    </button>
                </div>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0" id="issuePagesTable">
                <thead class="table-light">
                    <tr>
                        <th data-type="text">Page URL</th>
                        <?php if ($auditScope === 'infrastructure' || $auditScope === 'asset_pipeline'): ?>
                            <th class="text-center" data-type="text">Scope</th>
                            <th class="text-center" data-type="text">Type</th>
                        <?php else: ?>
                            <th class="text-center" data-type="numeric">Template Instances</th>
                            <th class="text-center" data-type="numeric">Unique Instances</th>
                        <?php endif; ?>
                        <th class="text-center" data-type="numeric">Total Instances</th>
                        <th class="text-center" data-type="numeric">
                            Page Score Lift <i class="bi bi-info-circle text-muted ms-1 small" role="img" aria-label="Page score lift explanation" data-bs-toggle="tooltip" data-bs-placement="top" title="Estimated score improvement for this individual page if all instances of this issue on this page are resolved or remediated."></i>
                        </th>
                        <th class="text-center" data-type="numeric">
                            Site Contribution <i class="bi bi-info-circle text-muted ms-1 small" role="img" aria-label="Site contribution explanation" data-bs-toggle="tooltip" data-bs-placement="top" title="This page's contribution towards the overall site score lift of +<?= $siteTotalLift ?> pts."></i>
                        </th>
                    </tr>
                </thead>
                <tbody id="issuePagesTableBody">
                    <?php foreach ($pages as $p): 
                        $breakdown = $pageBreakdowns[$p['id']] ?? ['template' => 0, 'unique' => 0];
                        $lift = $pageLifts[$p['id']] ?? 0;
                        $contrib = $pageSiteContribs[$p['id']] ?? 0;
                    ?>
                    <tr>
                        <td>
                            <a href="/site/<?= $id ?>/<?= $engine ?>/<?= urlencode($code) ?>/<?= $p['id'] ?>/" class="text-decoration-none fw-bold text-break">
                                <?= htmlspecialchars(formatUrlPath($p['url'], $site['base_url'])) ?>
                            </a>
                            <?= renderPageQueueBadge($p['status'] ?? null) ?>
                            <a href="/site/<?= $id ?>/pages/<?= $p['id'] ?>/" class="text-muted ms-2" title="View Page Report" aria-label="View Page Report for <?= htmlspecialchars(formatUrlPath($p['url'], $site['base_url'])) ?>">
                                <i class="bi bi-box-arrow-up-right small" aria-hidden="true"></i>
                            </a>
                        </td>
                        <?php if ($auditScope === 'infrastructure'): ?>
                            <td class="text-center">
                                <span class="badge bg-info-subtle text-info border border-info-subtle"><i class="bi bi-hdd-network me-1"></i>Site-Wide</span>
                            </td>
                            <td class="text-center text-muted small">Server Config</td>
                        <?php elseif ($auditScope === 'asset_pipeline'): ?>
                            <td class="text-center">
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><i class="bi bi-diagram-3 me-1"></i>Global Asset</span>
                            </td>
                            <td class="text-center text-muted small">Asset Pipeline</td>
                        <?php else: ?>
                            <td class="text-center">
                                <?= $breakdown['template'] ?>
                            </td>
                            <td class="text-center">
                                <?= $breakdown['unique'] ?>
                            </td>
                        <?php endif; ?>
                        <td class="text-center fw-bold">
                            <?= $p['instance_count'] ?>
                        </td>
                        <td class="text-center">
                            <?php if ($lift > 0): ?>
                                <span class="text-success fw-bold">+<?= $lift ?></span> <span class="small text-muted">pts</span>
                            <?php else: ?>
                                <span class="text-muted small">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($contrib > 0): ?>
                                <span class="text-primary fw-bold">+<?= number_format($contrib, 2) ?></span> <span class="small text-muted">pts</span>
                            <?php else: ?>
                                <span class="text-muted small">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="row mt-4">
        <div class="col-12">
            <?php 
            $chartTitle = 'Historical Trend for Issue: ' . htmlspecialchars($code);
            $chartDescription = 'This chart displays the total number of times this specific issue was found across all scanned pages on the site over time.';
            require __DIR__ . '/../../includes/compliance_history_chart.php'; 
            ?>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof initTableUrlFilter === 'function') {
            initTableUrlFilter({
                input: '#issueUrlFilter',
                tbody: '#issuePagesTableBody',
                colIndex: 0,
                counter: '#issuePagesCount',
                clearBtn: '#btnClearIssueUrlFilter'
            });
        }
    });
    </script>
    <script src="/assets/js/issue_occurrence.js?v=<?= file_exists(__DIR__ . '/../../assets/js/issue_occurrence.js') ? filemtime(__DIR__ . '/../../assets/js/issue_occurrence.js') : time() ?>"></script>
<?php require_once __DIR__ . '/../../includes/agent_prompt_modal.php'; ?>
<?php require_once __DIR__ . '/../../includes/tag_modal.php'; ?>
<?php require_once __DIR__ . '/../../includes/remediation_modal.php'; ?>
<?php require_once __DIR__ . '/../../includes/flagged_terms_modal.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
