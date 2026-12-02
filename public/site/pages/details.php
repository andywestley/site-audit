<?php
/**
 * Page Detail Report.
 *
 * Detailed page report, aggregating issues from all engines 
 * (Static, Heuristic, Insights).
 * 
 * @package Site Audit\UI\Site
 * @author  Site Audit
 */
require_once __DIR__ . '/../../includes/init.php';
use App\Database;
use App\ReportRepository;

$db = new Database(__DIR__ . '/../../../db/database.sqlite');
$repo = new ReportRepository($db);

$page_id = $_GET['page_id'] ?? $_GET['id'] ?? null;
$site_id = $_GET['site_id'] ?? null;
if (!$page_id) {
    abort404("A page identifier is required to view details.", "Page Not Specified", "bi-file-earmark-x");
}

// Fetch Page Details
$page = $repo->getPage($page_id);

if (!$page) {
    abort404("The page record with ID #{$page_id} could not be found in the database.", "Page Not Found", "bi-file-earmark-x");
}

$site = $repo->getSite($page['site_id']);
if (!$site) {
    abort404("The site associated with page #{$page_id} could not be found.", "Site Not Found", "bi-globe");
}

$wcagFilter = $_GET['wcag_filter'] ?? '';

// Custom Tags initialization
$tagRepo = new \App\TagRepository($db);
$siteCustomTags = $tagRepo->getTagsForSite((int)$page['site_id']);
$customTagMap = $tagRepo->getTagMap((int)$page['site_id']);
$pageTagBreakdown = $tagRepo->getPageIssueTagBreakdown((int)$page_id);
$customTagFilter = $_GET['custom_tag_filter'] ?? [];
if (is_string($customTagFilter)) $customTagFilter = explode(',', $customTagFilter);
$customTagFilter = array_filter(array_map('trim', (array)$customTagFilter));

// Fetch Issues Summary (Grouped)
$groupedIssues = $repo->getPageIssuesSummary($page_id, $wcagFilter);

// If custom tag filter is applied, filter grouped issues in PHP
if (!empty($customTagFilter)) {
    $groupedIssues = array_filter($groupedIssues, function($g) use ($pageTagBreakdown, $customTagFilter) {
        $b = $pageTagBreakdown[$g['code']] ?? [];
        foreach ($customTagFilter as $cf) {
            if ($cf === '_untagged' && !empty($b['_untagged'])) return true;
            if (!empty($b[$cf])) return true;
        }
        return false;
    });
}

$promptExportService = new \App\PromptExportService();
$stmtRawIssues = $db->getPdo()->prepare("SELECT * FROM issues WHERE page_id = ? AND status IN ('active', 'needs_review') AND code NOT LIKE 'METRIC_%'");
$stmtRawIssues->execute([(int)$page['id']]);
$rawIssues = $stmtRawIssues->fetchAll(PDO::FETCH_ASSOC);

$fullPagePrompt = $promptExportService->buildPagePrompt($page, $groupedIssues, $site, $rawIssues);
$fullPagePromptJson = htmlspecialchars(json_encode($fullPagePrompt, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');

// Get tags for dropdown
$wcagTags = $repo->getUniqueWcagTags($page['site_id']);
// Fetch Scan History and Average
$scanHistory = $repo->getPageScanHistory($page_id);
$avgDuration = $repo->getAveragePageScanDuration($page_id);

// Helper for engine and lens resolution
if (!function_exists('resolveIssueEngineAndLens')) {
    function resolveIssueEngineAndLens(array $group, array $page): array {
        $st = strtolower(trim((string)($group['source_type'] ?? '')));
        $code = (string)($group['code'] ?? '');
        $pageUrl = (string)($page['url'] ?? '');

        if (str_starts_with($pageUrl, 'JOURNEY:') || $st === 'journey') {
            $engine = 'journey';
        } elseif ($st === 'values' || str_starts_with($code, 'brand-') || str_starts_with($code, 'brand_') || str_starts_with($code, 'VAL_') || str_starts_with($code, 'values-')) {
            $engine = 'values';
        } elseif ($st === 'coga' || str_starts_with($code, 'COGA_') || str_starts_with($code, 'COG_') || str_starts_with($code, 'coga-') || str_starts_with($code, 'cog-')) {
            $engine = 'coga';
        } elseif ($st === 'neurodivergence' || str_starts_with($code, 'neuro-') || str_starts_with($code, 'NEURO_') || str_starts_with($code, 'ADHD_') || str_starts_with($code, 'ASD_') || str_starts_with($code, 'DYS_')) {
            $engine = 'neurodivergence';
        } elseif (str_starts_with($code, 'BP.') || in_array($st, ['insight', 'lighthouse'])) {
            $engine = 'insights';
        } elseif ($st === 'heuristic') {
            $engine = 'heuristic';
        } elseif ($st === 'metadata' || str_starts_with($code, 'og-') || str_starts_with($code, 'twitter-') || str_starts_with($code, 'seo-') || str_starts_with($code, 'meta-')) {
            $engine = 'metadata';
        } elseif ($st === 'content' || str_starts_with($code, 'nlp-') || str_starts_with($code, 'readability-') || str_starts_with($code, 'content-') || str_starts_with($code, 'sentiment-')) {
            $engine = 'content';
        } elseif ($st === 'static' || $st === 'axe') {
            $engine = 'static';
        } elseif ($st !== '') {
            $engine = $st;
        } else {
            $engine = 'unclassified';
        }

        $engineLabels = [
            'static'          => ['label' => 'Static accessibility', 'class' => 'bg-danger'],
            'journey'         => ['label' => 'Journey accessibility', 'class' => 'bg-teal text-white'],
            'heuristic'       => ['label' => 'Heuristic accessibility', 'class' => 'bg-warning text-dark'],
            'insights'        => ['label' => 'Lighthouse insights', 'class' => 'bg-dark text-white'],
            'metadata'        => ['label' => 'Metadata and social insights', 'class' => 'bg-indigo text-white'],
            'content'         => ['label' => 'Content insights', 'class' => 'bg-purple text-white'],
            'values'          => ['label' => 'Brand Values', 'class' => 'bg-pink text-white'],
            'neurodivergence' => ['label' => 'Neurodivergence', 'class' => 'bg-info text-white'],
            'coga'            => ['label' => 'Cognitive & COGA', 'class' => 'bg-info text-white'],
            'unclassified'    => ['label' => 'Unclassified', 'class' => 'bg-secondary text-white']
        ];

        $lensUrlMap = [
            'static'          => 'static',
            'journey'         => 'issues',
            'insights'        => 'insights',
            'heuristic'       => 'heuristics',
            'metadata'        => 'metadata',
            'content'         => 'content',
            'values'          => 'values',
            'neurodivergence' => 'neurodivergence',
            'coga'            => 'coga'
        ];

        $badge = $engineLabels[$engine] ?? [
            'label' => ucwords(str_replace(['_', '-'], ' ', $engine)),
            'class' => 'bg-secondary text-white'
        ];
        $lensUrl = $lensUrlMap[$engine] ?? 'issues';

        return [
            'engine'  => $engine,
            'label'   => $badge['label'],
            'class'   => $badge['class'],
            'lensUrl' => $lensUrl
        ];
    }
}

// --- Calculate Statistics for Dashboard ---
$tagCounts = [];
$totalInstancesCount = 0;
$errCount = 0;
$warnCount = 0;

$engineStats = [
    'static'          => ['issues' => 0, 'instances' => 0, 'errors' => 0, 'warnings' => 0],
    'heuristic'       => ['issues' => 0, 'instances' => 0, 'errors' => 0, 'warnings' => 0],
    'insights'        => ['issues' => 0, 'instances' => 0, 'errors' => 0, 'warnings' => 0],
    'metadata'        => ['issues' => 0, 'instances' => 0, 'errors' => 0, 'warnings' => 0],
    'content'         => ['issues' => 0, 'instances' => 0, 'errors' => 0, 'warnings' => 0],
    'values'          => ['issues' => 0, 'instances' => 0, 'errors' => 0, 'warnings' => 0],
    'neurodivergence' => ['issues' => 0, 'instances' => 0, 'errors' => 0, 'warnings' => 0],
    'coga'            => ['issues' => 0, 'instances' => 0, 'errors' => 0, 'warnings' => 0],
];

foreach ($groupedIssues as $group) {
    $totalInstancesCount += $group['count'];
    if (($group['type'] ?? '') === 'error') $errCount += $group['count'];
    else $warnCount += $group['count'];

    $tags = explode(',', $group['wcag'] ?? '');
    foreach ($tags as $t) {
        $t = trim($t);
        if ($t) $tagCounts[$t] = ($tagCounts[$t] ?? 0) + $group['count'];
    }

    $engInfo = resolveIssueEngineAndLens($group, $page);
    $engKey = $engInfo['engine'];
    if (!isset($engineStats[$engKey])) {
        $engineStats[$engKey] = ['issues' => 0, 'instances' => 0, 'errors' => 0, 'warnings' => 0];
    }
    $engineStats[$engKey]['issues']++;
    $engineStats[$engKey]['instances'] += $group['count'];
    if (($group['type'] ?? '') === 'error') {
        $engineStats[$engKey]['errors'] += $group['count'];
    } else {
        $engineStats[$engKey]['warnings'] += $group['count'];
    }
}

$snapshotCount = [
    'total_pages' => 1,
    'issue_breakdown' => json_encode($tagCounts),
    'site_wide_issues' => 0,
    'site_id' => $page['site_id']
];
$stats = $repo->calculateScore($snapshotCount);
$score = $stats['score'];

// Build Configured Audit Engines List
$enabledEngines = [];

if (($site['engines_static'] ?? 1) == 1) {
    $enabledEngines['static'] = [
        'label'      => 'Static Accessibility',
        'icon'       => 'bi-shield-check',
        'color'      => 'danger',
        'border'     => 'border-danger',
        'issues'     => $engineStats['static']['issues'] ?? 0,
        'instances'  => $engineStats['static']['instances'] ?? 0,
        'metric_val' => ($engineStats['static']['instances'] ?? 0),
        'metric_lbl' => 'Total Violations',
        'sub_metric' => ($engineStats['static']['errors'] ?? 0) . ' Errors / ' . ($engineStats['static']['warnings'] ?? 0) . ' Warnings'
    ];
}

if (($site['engines_heuristics'] ?? 1) == 1) {
    $enabledEngines['heuristic'] = [
        'label'      => 'Heuristic Accessibility',
        'icon'       => 'bi-magic',
        'color'      => 'warning',
        'border'     => 'border-warning',
        'issues'     => $engineStats['heuristic']['issues'] ?? 0,
        'instances'  => $engineStats['heuristic']['instances'] ?? 0,
        'metric_val' => ($engineStats['heuristic']['instances'] ?? 0),
        'metric_lbl' => 'Heuristic Issues',
        'sub_metric' => ($engineStats['heuristic']['issues'] ?? 0) . ' Rules Triggered'
    ];
}

if (($site['engines_lighthouse'] ?? 1) == 1) {
    $enabledEngines['insights'] = [
        'label'         => 'Lighthouse Insights',
        'icon'          => 'bi-speedometer2',
        'color'         => 'dark',
        'border'        => 'border-dark',
        'is_lighthouse' => true,
        'perf'          => $page['lighthouse_perf'] ?? null,
        'bp'            => $page['lighthouse_bp'] ?? null,
        'seo'           => $page['lighthouse_seo'] ?? null,
        'issues'        => $engineStats['insights']['issues'] ?? 0,
        'instances'     => $engineStats['insights']['instances'] ?? 0
    ];
}

if (($site['engines_metadata'] ?? 1) == 1) {
    $mScore = $page['og_score'] ?? null;
    $enabledEngines['metadata'] = [
        'label'      => 'Metadata & Social',
        'icon'       => 'bi-tags-fill',
        'color'      => 'indigo',
        'border'     => 'border-indigo',
        'issues'     => $engineStats['metadata']['issues'] ?? 0,
        'instances'  => $engineStats['metadata']['instances'] ?? 0,
        'metric_val' => $mScore !== null ? $mScore : ($engineStats['metadata']['instances'] ?? 0),
        'metric_lbl' => $mScore !== null ? 'Social / OG Score' : 'Metadata Flags',
        'sub_metric' => ($engineStats['metadata']['instances'] ?? 0) . ' Flags' . ($mScore !== null ? ' · ' . ($mScore >= 80 ? 'Good' : ($mScore >= 50 ? 'Fair' : 'Poor')) : '')
    ];
}

if (($site['engines_content'] ?? 1) == 1) {
    $wordCount = $page['content_word_count'] ?? null;
    $readingTime = $page['content_reading_time'] ?? null;
    $flesch = $page['content_flesch_kincaid'] ?? null;
    $enabledEngines['content'] = [
        'label'      => 'Content Insights',
        'icon'       => 'bi-journal-text',
        'color'      => 'purple',
        'border'     => 'border-purple',
        'issues'     => $engineStats['content']['issues'] ?? 0,
        'instances'  => $engineStats['content']['instances'] ?? 0,
        'metric_val' => $flesch !== null ? number_format($flesch, 1) : ($wordCount ? number_format($wordCount) : ($engineStats['content']['instances'] ?? 0)),
        'metric_lbl' => $flesch !== null ? 'Readability Grade' : ($wordCount ? 'Word Count' : 'Content Issues'),
        'sub_metric' => ($engineStats['content']['instances'] ?? 0) . ' Content Flags' . ($readingTime ? " · ~{$readingTime}m read" : '')
    ];
}

if (($site['values_enabled'] ?? 1) == 1) {
    $vScore = $page['values_score'] ?? null;
    $enabledEngines['values'] = [
        'label'      => 'Brand Values',
        'icon'       => 'bi-heart-fill',
        'color'      => 'pink',
        'border'     => 'border-pink',
        'issues'     => $engineStats['values']['issues'] ?? 0,
        'instances'  => $engineStats['values']['instances'] ?? 0,
        'metric_val' => $vScore !== null ? $vScore . '%' : ($engineStats['values']['instances'] ?? 0),
        'metric_lbl' => $vScore !== null ? 'Resonance Score' : 'Brand Matches',
        'sub_metric' => ($engineStats['values']['instances'] ?? 0) . ' Brand Value Flags'
    ];
}

$includeNeuroGlobal = $repo->getGlobalSetting('include_neurodivergence_checks') ?? 1;
if ($includeNeuroGlobal == 1 && (!isset($site['engines_neurodivergence']) || $site['engines_neurodivergence'] == 1)) {
    $enabledEngines['neurodivergence'] = [
        'label'      => 'Neurodivergence',
        'icon'       => 'bi-puzzle-fill',
        'color'      => 'info',
        'border'     => 'border-info',
        'issues'     => $engineStats['neurodivergence']['issues'] ?? 0,
        'instances'  => $engineStats['neurodivergence']['instances'] ?? 0,
        'metric_val' => ($engineStats['neurodivergence']['instances'] ?? 0),
        'metric_lbl' => 'Neurodivergent Issues',
        'sub_metric' => ($engineStats['neurodivergence']['issues'] ?? 0) . ' Rules Triggered'
    ];
}

if (($site['engines_coga'] ?? 1) == 1) {
    $enabledEngines['coga'] = [
        'label'      => 'Cognitive & COGA',
        'icon'       => 'bi-brain',
        'color'      => 'info',
        'border'     => 'border-info',
        'issues'     => $engineStats['coga']['issues'] ?? 0,
        'instances'  => $engineStats['coga']['instances'] ?? 0,
        'metric_val' => ($engineStats['coga']['instances'] ?? 0),
        'metric_lbl' => 'COGA Issues',
        'sub_metric' => ($engineStats['coga']['issues'] ?? 0) . ' Rules Triggered'
    ];
}

if (($site['engines_ux'] ?? 1) == 1) {
    $enabledEngines['ux'] = [
        'label'      => 'UX Heuristics',
        'icon'       => 'bi-layout-text-window-reverse',
        'color'      => 'secondary',
        'border'     => 'border-secondary',
        'issues'     => $engineStats['ux']['issues'] ?? 0,
        'instances'  => $engineStats['ux']['instances'] ?? 0,
        'metric_val' => ($engineStats['ux']['instances'] ?? 0),
        'metric_lbl' => 'UX Issues',
        'sub_metric' => ($engineStats['ux']['issues'] ?? 0) . ' Rules Triggered'
    ];
}

$site_id = (int)($site['id'] ?? $page['site_id']);
$view = 'pages';

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name'] ?? $page['site_name'] ?? 'Site', 'url' => "/site/$site_id/"],
    ['label' => 'Pages', 'url' => "/site/$site_id/pages/"],
    ['label' => 'Page Report']
];
?>

<?php require_once __DIR__ . '/../../includes/header.php'; ?>

<?php 
$title = $page['site_name'];
$subtitle = "Page: " . formatUrlPath($page['url'], $page['base_url']);
$cmsEdit = getCmsEditInfo($page);

ob_start();
?>
<div class="d-flex gap-2 align-items-center">
    <a href="/site/<?= $page['site_id'] ?>/pages/" class="btn btn-secondary shadow-sm">Back to Pages</a>
    <?php if ($cmsEdit): ?>
        <a href="<?= htmlspecialchars($cmsEdit['admin_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-light text-dark fw-semibold shadow-sm">
            <i class="bi <?= htmlspecialchars($cmsEdit['icon']) ?> text-success me-1"></i> <?= htmlspecialchars($cmsEdit['label']) ?> <i class="bi bi-box-arrow-up-right small ms-1" style="font-size: 0.75rem;"></i>
        </a>
    <?php endif; ?>
    <div class="btn-group">
        <button type="button" class="btn btn-outline-light dropdown-toggle shadow-sm" data-bs-toggle="dropdown">
           Actions
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
            <li><h6 class="dropdown-header">Page Management</h6></li>
            <li><a class="dropdown-item queue-high-priority" href="#" data-id="<?= $page['id'] ?>"><i class="bi bi-lightning-fill text-warning me-2"></i>Queue Re-scan</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><h6 class="dropdown-header">External Tools</h6></li>
            <li><a href="<?= htmlspecialchars($page['url']) ?>" target="_blank" class="dropdown-item"><i class="bi bi-box-arrow-up-right me-2"></i>Open Live Page</a></li>
            <?php if ($cmsEdit): ?>
                <li><a href="<?= htmlspecialchars($cmsEdit['admin_url']) ?>" target="_blank" rel="noopener noreferrer" class="dropdown-item text-success fw-medium"><i class="bi <?= htmlspecialchars($cmsEdit['icon']) ?> text-success me-2"></i><?= htmlspecialchars($cmsEdit['label']) ?></a></li>
            <?php endif; ?>
        </ul>
    </div>
</div>
<?php
$rightContent = ob_get_clean();
require __DIR__ . '/../../views/section_header.php'; 
?>

    <!-- TIER 1: PAGE COMPLIANCE OVERVIEW -->
    <div class="row g-3 mb-4">
        <!-- 1. COMPOSITE PAGE SCORE -->
        <div class="col-md-4">
            <div class="card h-100 shadow-sm border-0 border-start border-4 <?= $score >= 80 ? 'border-success' : ($score >= 50 ? 'border-warning' : 'border-danger') ?>">
                <div class="card-body text-center d-flex flex-column justify-content-center py-4">
                    <h6 class="card-title text-muted text-uppercase small fw-bold mb-1">Page Score</h6>
                    <?php 
                        $textClass = $score >= 80 ? 'text-success' : ($score >= 50 ? 'text-warning' : 'text-danger'); 
                        $badgeClass = $score >= 80 ? 'bg-success' : ($score >= 50 ? 'bg-warning' : 'bg-danger'); 
                        $remMetrics = $repo->calculatePageRemediationMetrics((int)$page_id);
                    ?>
                    <div class="display-3 fw-bold my-1 <?= $textClass ?>"><?= $score ?></div>
                    <div class="mb-2">
                        <span class="badge <?= $badgeClass ?> px-3 py-1"><?= $score >= 90 ? 'Excellent' : ($score >= 80 ? 'Good' : ($score >= 50 ? 'Needs Work' : 'Critical Fix')) ?></span>
                    </div>
                    <div class="d-flex justify-content-center gap-1 flex-wrap">
                        <?php if (($remMetrics['points_saved'] ?? 0) > 0): ?>
                            <span class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1" style="font-size: 0.75rem;" title="Points protected by active remediation rules on this page">
                                <i class="bi bi-shield-check me-1"></i>+<?= $remMetrics['points_saved'] ?> pts saved
                            </span>
                        <?php endif; ?>
                        <?php if (($remMetrics['points_to_gain'] ?? 0) > 0): ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1" style="font-size: 0.75rem;" title="Potential score gain if all issues on this page are fixed">
                                <i class="bi bi-arrow-up-circle me-1"></i>+<?= $remMetrics['points_to_gain'] ?> pts potential
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. TOTAL INSTANCES -->
        <div class="col-md-4">
            <div class="card h-100 shadow-sm border-0 border-start border-4 border-danger">
                <div class="card-body text-center d-flex flex-column justify-content-center py-4">
                    <h6 class="card-title text-muted text-uppercase small fw-bold mb-1">Total Instances</h6>
                    <div class="display-3 fw-bold text-dark my-1"><?= number_format($totalInstancesCount) ?></div>
                    <div class="small text-muted mt-1">
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 me-1"><?= $errCount ?> Errors</span>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1"><?= $warnCount ?> Warnings</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. UNIQUE ISSUES -->
        <div class="col-md-4">
            <div class="card h-100 shadow-sm border-0 border-start border-4 border-warning">
                <div class="card-body text-center d-flex flex-column justify-content-center py-4">
                    <h6 class="card-title text-muted text-uppercase small fw-bold mb-1">Unique Issues</h6>
                    <div class="display-3 fw-bold text-dark my-1"><?= number_format(count($groupedIssues)) ?></div>
                    <div class="small text-muted mt-1">
                        <span class="text-secondary fw-semibold">Distinct Violation Rules</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TIER 2: CONFIGURED AUDIT ENGINES -->
    <div class="mb-4">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <h6 class="text-uppercase text-muted small fw-bold mb-0">
                <i class="bi bi-cpu-fill me-1 text-primary"></i> Configured Audit Engines (<?= count($enabledEngines) ?>)
            </h6>
        </div>

        <div class="row g-3">
            <?php foreach ($enabledEngines as $key => $eng): ?>
                <div class="col-12 col-sm-6 col-lg-3">
                    <div class="card h-100 shadow-sm border-0 border-top border-4 <?= $eng['border'] ?> hover-lift">
                        <div class="card-body d-flex flex-column justify-content-between p-3">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <div class="small fw-bold text-dark d-flex align-items-center text-truncate" title="<?= htmlspecialchars($eng['label']) ?>">
                                    <i class="bi <?= $eng['icon'] ?> text-<?= $eng['color'] ?> me-1 fs-5 flex-shrink-0"></i>
                                    <span class="text-truncate"><?= htmlspecialchars($eng['label']) ?></span>
                                </div>
                                <?php if (!empty($eng['is_lighthouse'])): ?>
                                    <span class="badge bg-dark text-white extra-small" style="font-size: 0.7rem;">LH</span>
                                <?php elseif ($eng['instances'] > 0): ?>
                                    <span class="badge bg-danger rounded-pill extra-small" style="font-size: 0.75rem;"><?= $eng['instances'] ?></span>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill extra-small" style="font-size: 0.75rem;">Clean</span>
                                <?php endif; ?>
                            </div>

                            <?php if (!empty($eng['is_lighthouse'])): ?>
                                <div class="my-2">
                                    <div class="d-flex justify-content-around gap-1 text-center py-1 bg-light rounded">
                                        <div>
                                            <div class="extra-small text-muted text-uppercase" style="font-size: 0.65rem;">Perf</div>
                                            <?php $pC = ($eng['perf'] ?? 0) >= 90 ? 'text-success' : (($eng['perf'] ?? 0) >= 50 ? 'text-warning' : 'text-danger'); ?>
                                            <div class="fw-bold <?= $pC ?>" style="font-size: 1.1rem;"><?= $eng['perf'] !== null ? $eng['perf'] : '-' ?></div>
                                        </div>
                                        <div class="border-start"></div>
                                        <div>
                                            <div class="extra-small text-muted text-uppercase" style="font-size: 0.65rem;">BP</div>
                                            <?php $bC = ($eng['bp'] ?? 0) >= 90 ? 'text-success' : (($eng['bp'] ?? 0) >= 50 ? 'text-warning' : 'text-danger'); ?>
                                            <div class="fw-bold <?= $bC ?>" style="font-size: 1.1rem;"><?= $eng['bp'] !== null ? $eng['bp'] : '-' ?></div>
                                        </div>
                                        <div class="border-start"></div>
                                        <div>
                                            <div class="extra-small text-muted text-uppercase" style="font-size: 0.65rem;">SEO</div>
                                            <?php $sC = ($eng['seo'] ?? 0) >= 90 ? 'text-success' : (($eng['seo'] ?? 0) >= 50 ? 'text-warning' : 'text-danger'); ?>
                                            <div class="fw-bold <?= $sC ?>" style="font-size: 1.1rem;"><?= $eng['seo'] !== null ? $eng['seo'] : '-' ?></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="extra-small text-muted text-center mt-auto" style="font-size: 0.75rem;">
                                    <?= $eng['instances'] ?> Insights Flagged
                                </div>
                            <?php else: ?>
                                <div class="text-center my-2">
                                    <div class="display-6 fw-bold text-dark mb-0"><?= htmlspecialchars((string)$eng['metric_val']) ?></div>
                                    <div class="extra-small text-muted text-uppercase fw-semibold" style="font-size: 0.7rem;"><?= htmlspecialchars($eng['metric_lbl']) ?></div>
                                </div>
                                <div class="extra-small text-muted text-center border-top pt-2 mt-auto" style="font-size: 0.75rem;">
                                    <?= htmlspecialchars($eng['sub_metric']) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- TIER 3: TECHNICAL SCAN DIAGNOSTICS -->
    <div class="card mb-4 border-0 shadow-sm bg-light">
        <div class="card-body p-3">
            <div class="row g-3 align-items-center text-center text-md-start">
                <div class="col-12 col-md-3">
                    <div class="d-flex align-items-center justify-content-center justify-content-md-start gap-2">
                        <i class="bi bi-stopwatch fs-4 text-info"></i>
                        <div>
                            <div class="extra-small text-muted text-uppercase fw-bold" style="font-size: 0.7rem;">Scan Duration</div>
                            <div class="fw-bold text-dark fs-5"><?= !empty($page['last_scan_duration']) ? number_format($page['last_scan_duration'] / 1000, 1) . 's' : '-' ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="d-flex align-items-center justify-content-center justify-content-md-start gap-2">
                        <i class="bi bi-cursor-fill fs-4 text-primary"></i>
                        <div>
                            <div class="extra-small text-muted text-uppercase fw-bold" style="font-size: 0.7rem;">Explorer Interactivity</div>
                            <div>
                                <span class="fw-bold text-dark fs-5 me-1"><?= $page['interactivity_score'] ?? 0 ?></span>
                                <?php if ($page['force_passive'] ?? 0): ?>
                                    <span class="badge bg-info text-dark extra-small">Forced</span>
                                <?php elseif (($page['interactivity_score'] ?? 0) > 5): ?>
                                    <span class="badge bg-success extra-small">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary extra-small">Skipped</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="d-flex align-items-center justify-content-center justify-content-md-start gap-2">
                        <i class="bi bi-file-earmark-text fs-4 text-purple"></i>
                        <div>
                            <div class="extra-small text-muted text-uppercase fw-bold" style="font-size: 0.7rem;">Page Word Count</div>
                            <div class="fw-bold text-dark fs-5">
                                <?= !empty($page['content_word_count']) ? number_format($page['content_word_count']) . ' words' : 'Not recorded' ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="d-flex align-items-center justify-content-center justify-content-md-start gap-2">
                        <i class="bi bi-clock-history fs-4 text-secondary"></i>
                        <div>
                            <div class="extra-small text-muted text-uppercase fw-bold" style="font-size: 0.7rem;">Last Scan Checked</div>
                            <div class="fw-bold text-dark" style="font-size: 0.9rem;">
                                <?= !empty($page['last_checked']) ? '<span class="utc-time" data-format="friendly" data-utc="' . htmlspecialchars($page['last_checked']) . '">' . htmlspecialchars(date('M j, Y H:i', strtotime($page['last_checked']))) . '</span>' : 'Never' ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    window.PageDetailsConfig = {
        pageId: <?= (int)$page_id ?>,
        scanLabels: <?= json_encode(array_map(fn($h) => date('M j, H:i', strtotime($h['created_at'])), $scanHistory)) ?>,
        scanDurations: <?= json_encode(array_map(fn($v) => round($v / 1000, 2), array_column($scanHistory, 'duration_ms'))) ?>
    };
    </script>
    <script src="/assets/js/page_details.js"></script>


    <!-- FILTER BAR -->
    <div class="card mb-3 bg-light border-0">
        <div class="card-body py-2">
            <form method="get" class="row g-2 align-items-center">
                <input type="hidden" name="id" value="<?= $page['id'] ?>">
                
                <div class="col-auto">
                    <label class="col-form-label fw-bold">Filter by Tag:</label>
                </div>
                <div class="col-auto">
                    <!-- WCAG Multi-select Dropdown -->
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="filterDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                            <?php 
                                // Parse Filter (Handle array or string)
                                if (is_string($wcagFilter)) $wcagFilter = !empty($wcagFilter) ? explode(',', $wcagFilter) : [];
                                
                                $count = count($wcagFilter);
                                if ($count === 0) echo "All Criteria";
                                elseif ($count === 1) echo "1 Tag Selected";
                                else echo "$count Tags Selected";
                            ?>
                        </button>
                        <div class="dropdown-menu p-3 shadow-sm border-0" aria-labelledby="filterDropdown" style="min-width: 280px; max-height: 400px; overflow-y: auto;">
                            <?php
                            // Create Label Map
                            $tagLabelMap = [];
                            foreach ($wcagTags as $tag) {
                                $tagLabelMap[$tag['value']] = $tag['label'];
                            }
                            ?>
                            <h6 class="dropdown-header">Select WCAG Criteria</h6>
                            <?php foreach ($wcagTags as $tag): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="wcag_filter[]" 
                                            value="<?= htmlspecialchars($tag['value']) ?>" 
                                            id="tag_<?= htmlspecialchars($tag['value']) ?>"
                                            <?= in_array($tag['value'], $wcagFilter) ? 'checked' : '' ?>>
                                    <label class="form-check-label small" for="tag_<?= htmlspecialchars($tag['value']) ?>">
                                        <?= htmlspecialchars($tag['label']) ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                            <div class="dropdown-divider"></div>
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-sm btn-primary">Apply Filters</button>
                                <a href="?" class="btn btn-sm btn-light">Reset</a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Custom Classification Filter Dropdown -->
                <div class="col-auto ms-lg-2">
                    <label class="col-form-label fw-bold">Classification:</label>
                </div>
                <div class="col-auto">
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="customTagDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                            <?php 
                                $cCount = count($customTagFilter ?? []);
                                if ($cCount === 0) echo "All Classifications";
                                elseif ($cCount === 1) {
                                    $selectedSlug = reset($customTagFilter);
                                    echo htmlspecialchars($customTagMap[$selectedSlug]['name'] ?? ($selectedSlug === '_untagged' ? 'Untagged' : $selectedSlug));
                                }
                                else echo "$cCount Selected";
                            ?>
                        </button>
                        <div class="dropdown-menu p-3 shadow-sm border-0" aria-labelledby="customTagDropdown" style="min-width: 260px; max-height: 400px; overflow-y: auto;">
                            <span class="dropdown-header">Filter by Team / Tag</span>
                            <?php foreach (($siteCustomTags ?? []) as $cTag): ?>
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="checkbox" name="custom_tag_filter[]" 
                                           value="<?= htmlspecialchars($cTag['slug']) ?>" 
                                           id="ctag_<?= htmlspecialchars($cTag['slug']) ?>"
                                           <?= in_array($cTag['slug'], $customTagFilter ?? []) ? 'checked' : '' ?>>
                                    <label class="form-check-label small d-flex align-items-center gap-1" for="ctag_<?= htmlspecialchars($cTag['slug']) ?>">
                                        <span class="badge" style="background-color: <?= htmlspecialchars($cTag['color']) ?>; color: #fff; font-size: 0.75rem;">
                                            <?= htmlspecialchars($cTag['name']) ?>
                                        </span>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                            <div class="form-check mb-1">
                                <input class="form-check-input" type="checkbox" name="custom_tag_filter[]" 
                                       value="_untagged" 
                                       id="ctag_untagged"
                                       <?= in_array('_untagged', $customTagFilter ?? []) ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="ctag_untagged">
                                    <span class="badge bg-secondary-subtle text-secondary border" style="font-size: 0.75rem;">Untagged / Unclassified</span>
                                </label>
                            </div>
                            <div class="dropdown-divider"></div>
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-sm btn-primary">Apply Filters</button>
                                <a href="?" class="btn btn-sm btn-light">Reset</a>
                            </div>
                        </div>
                    </div>
                </div>
                
                <?php if(!empty($wcagFilter) || !empty($customTagFilter)): ?>
                    <div class="col-auto">
                        <?php foreach($wcagFilter as $f): ?>
                            <span class="badge bg-secondary me-1"><?= htmlspecialchars($tagLabelMap[$f] ?? $f) ?> <a href="#" onclick="this.parentNode.remove(); document.forms[0].submit(); return false;" class="text-white text-decoration-none ms-1">&times;</a></span>
                        <?php endforeach; ?>
                        <?php foreach(($customTagFilter ?? []) as $cf): 
                            $cfName = $customTagMap[$cf]['name'] ?? ($cf === '_untagged' ? 'Untagged' : $cf);
                            $cfColor = $customTagMap[$cf]['color'] ?? '#6c757d';
                        ?>
                            <span class="badge me-1" style="background-color: <?= htmlspecialchars($cfColor) ?>; color: #fff;"><?= htmlspecialchars($cfName) ?> <a href="#" onclick="this.parentNode.remove(); document.forms[0].submit(); return false;" class="text-white text-decoration-none ms-1">&times;</a></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </form>
        </div>
    </div>


    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="mb-0 fw-bold">Issues by Rule</h5>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <?php if (!empty($groupedIssues)): ?>
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-primary dropdown-toggle shadow-sm" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Export full page audit report">
                            <i class="bi bi-box-arrow-up-right me-1"></i> Export Page Report
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                            <li>
                                <button type="button" class="dropdown-item" data-prompt="<?= $fullPagePromptJson ?>" onclick="copyAgentPrompt(this, 'markdown')">
                                    <i class="bi bi-markdown text-primary me-2"></i> Markdown Ticket
                                </button>
                            </li>
                            <li>
                                <button type="button" class="dropdown-item" data-prompt="<?= $fullPagePromptJson ?>" onclick="copyAgentPrompt(this, 'plain')">
                                    <i class="bi bi-envelope-paper text-success me-2"></i> Plain Text (Email / Slack)
                                </button>
                            </li>
                            <li>
                                <button type="button" class="dropdown-item" data-prompt="<?= $fullPagePromptJson ?>" onclick="copyAgentPrompt(this, 'json')">
                                    <i class="bi bi-cpu text-info me-2"></i> AI Prompt (JSON)
                                </button>
                            </li>
                        </ul>
                    </div>
                <?php endif; ?>
                <?php 
                $pageCmsEdit = getCmsEditInfo($page);
                if ($pageCmsEdit): 
                ?>
                    <a href="<?= htmlspecialchars($pageCmsEdit['admin_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-light border text-dark fw-semibold shadow-sm">
                        <i class="bi <?= htmlspecialchars($pageCmsEdit['icon']) ?> text-success me-1"></i> <?= htmlspecialchars($pageCmsEdit['label']) ?> <i class="bi bi-box-arrow-up-right small ms-1" style="font-size: 0.75rem;"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body p-0">
             <?php if (count($groupedIssues) > 0): ?>
                <!-- Desktop Table View -->
                <table class="table table-hover mb-0 d-none d-md-table">
                    <thead class="table-light small text-uppercase">
                        <tr>
                            <th>Issue</th>
                            <th>Engine</th>
                            <th>Category</th>
                            <th style="width: 140px;">Workload</th>
                            <th class="text-center">Score Lift</th>
                            <th class="text-center">Count</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($groupedIssues as $group): 
                            $info = resolveIssueEngineAndLens($group, $page);
                            $rowImpact = $repo->calculatePageIssueImpact((int)$page['id'], (string)$group['code']);
                        ?>
                        <tr>
                            <td>
                                <div class="fw-bold">
                                    <a href="/site/<?= $page['site_id'] ?>/<?= $info['lensUrl'] ?>/<?= urlencode($group['code']) ?>/<?= $page['id'] ?>/" class="text-decoration-none fw-bold text-dark">
                                        <?= htmlspecialchars($group['message']) ?>
                                    </a>
                                </div>
                                <small class="text-muted font-monospace"><?= htmlspecialchars($group['code']) ?></small>
                            </td>
                            <td>
                                <span class="badge <?= $info['class'] ?>"><?= $info['label'] ?></span>
                            </td>
                            <td>
                                <?php
                                $tags = !empty($group['wcag']) ? explode(',', $group['wcag']) : [];
                                $displayTags = [];
                                $seen = [];
                                
                                foreach ($tags as $t) {
                                    $t = trim($t);
                                    if (empty($t) || in_array($t, $seen)) continue;
                                    $seen[] = $t;
                                    $displayTags[] = $t;
                                }

                                if (!empty($displayTags)): ?>
                                    <?php 
                                    $displayBadges = [];
                                    foreach ($displayTags as $t): 
                                        $label = $t;
                                        $badgeClass = 'bg-secondary';
                                        if (str_contains($t, 'wcag')) {
                                            if (str_ends_with($t, 'aaa')) { $label = "WCAG AAA"; $badgeClass = 'bg-primary'; }
                                            elseif (str_ends_with($t, 'aa')) { $label = "WCAG AA"; $badgeClass = 'bg-warning text-dark'; }
                                            elseif (str_ends_with($t, 'a')) { $label = "WCAG A"; $badgeClass = 'bg-danger'; }
                                            else continue;
                                        } elseif ($t === 'best-practice') { $label = 'Best Practice'; $badgeClass = 'bg-success'; }
                                        elseif ($t === 'brand-value' || $t === 'brand') { $label = 'Brand Values'; $badgeClass = 'bg-pink text-white'; }
                                        elseif ($t === 'coga' || str_starts_with($t, 'coga-')) { $label = 'COGA'; $badgeClass = 'bg-info text-white'; }
                                        elseif ($t === 'neurodivergence' || str_starts_with($t, 'neuro-')) { $label = 'Neurodivergence'; $badgeClass = 'bg-info text-white'; }
                                        elseif ($t === 'section508') { $label = 'Section 508'; }
                                        elseif ($t === 'review-item') { $label = 'Needs Review'; $badgeClass = 'bg-warning text-dark border border-dark'; }
                                        elseif (str_starts_with($t, 'cat.')) continue;
                                        
                                        $displayBadges[$label] = $badgeClass;
                                    endforeach; 
 
                                    $desiredOrder = ["WCAG A", "WCAG AA", "WCAG AAA", "Best Practice", "Brand Values", "COGA", "Neurodivergence", "Section 508", "Needs Review"];
                                    foreach ($desiredOrder as $lbl) {
                                        if (isset($displayBadges[$lbl])) {
                                            echo "<span class=\"badge {$displayBadges[$lbl]} me-1\">" . htmlspecialchars($lbl) . "</span>";
                                        }
                                    }
                                    ?>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <?php
                            // Workload distribution calculation for page issue
                            $bData = $pageTagBreakdown[$group['code']] ?? ['_total' => (int)$group['count'], '_untagged' => (int)$group['count']];
                            $tot = max(1, (int)($bData['_total'] ?? $group['count']));
                            $tooltipParts = [];
                            $segments = [];

                            foreach (($siteCustomTags ?? []) as $st) {
                                $cVal = (int)($bData[$st['slug']] ?? 0);
                                if ($cVal > 0) {
                                    $pct = round(($cVal / $tot) * 100, 1);
                                    $tooltipParts[] = htmlspecialchars($st['name']) . ": {$cVal} ({$pct}%)";
                                    $segments[] = [
                                        'name' => $st['name'],
                                        'color' => $st['color'],
                                        'count' => $cVal,
                                        'pct' => $pct
                                    ];
                                }
                            }
                            $untaggedVal = (int)($bData['_untagged'] ?? 0);
                            if ($untaggedVal > 0) {
                                $pct = round(($untaggedVal / $tot) * 100, 1);
                                $tooltipParts[] = "Untagged: {$untaggedVal} ({$pct}%)";
                                $segments[] = [
                                    'name' => 'Untagged',
                                    'color' => '#dee2e6',
                                    'count' => $untaggedVal,
                                    'pct' => $pct
                                ];
                            }
                            $fullTooltip = !empty($tooltipParts) ? implode(' &bull; ', $tooltipParts) : "Untagged: {$tot}";
                            ?>
                            <td>
                                <div class="d-flex flex-column gap-1" style="min-width: 110px;">
                                    <div class="progress" style="height: 8px; border-radius: 6px; overflow: hidden; background-color: #dee2e6; cursor: pointer;" data-bs-toggle="tooltip" data-bs-html="true" data-bs-placement="top" title="<?= $fullTooltip ?>">
                                        <?php foreach ($segments as $seg): ?>
                                            <div class="progress-bar" role="progressbar" style="width: <?= $seg['pct'] ?>%; background-color: <?= htmlspecialchars($seg['color']) ?>;" aria-valuenow="<?= $seg['count'] ?>" aria-valuemin="0" aria-valuemax="<?= $tot ?>"></div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center small text-muted" style="font-size: 0.72rem;">
                                        <span class="text-truncate" style="max-width: 85px;" title="<?= $fullTooltip ?>">
                                            <?php 
                                            if (count($segments) === 1 && $segments[0]['name'] === 'Untagged') {
                                                echo '<span class="text-muted opacity-75">Untagged</span>';
                                            } elseif (!empty($segments)) {
                                                $primarySeg = null;
                                                foreach ($segments as $s) {
                                                    if ($s['name'] !== 'Untagged') { $primarySeg = $s; break; }
                                                }
                                                if ($primarySeg) {
                                                    echo '<span style="color:' . htmlspecialchars($primarySeg['color']) . '; font-weight:600;">' . htmlspecialchars($primarySeg['name']) . '</span>';
                                                }
                                            }
                                            ?>
                                        </span>
                                        <span class="badge bg-light text-dark border p-1" style="font-size: 0.65rem;" title="<?= $tot ?> total"><?= $tot ?></span>
                                    </div>
                                    <span class="visually-hidden"><?= $fullTooltip ?></span>
                                </div>
                            </td>
                            <td class="text-center">
                                <?php if ($rowImpact > 0): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">+<?= $rowImpact ?> pts</span>
                                <?php else: ?>
                                    <span class="text-muted small">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?= $group['count'] ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Mobile Stacked Card View -->
                <div class="d-md-none">
                    <div class="list-group list-group-flush">
                        <?php foreach ($groupedIssues as $group): 
                            $info = resolveIssueEngineAndLens($group, $page);
                            $rowImpact = $repo->calculatePageIssueImpact((int)$page['id'], (string)$group['code']);
                            $bData = $pageTagBreakdown[$group['code']] ?? ['_total' => (int)$group['count'], '_untagged' => (int)$group['count']];
                            $tot = max(1, (int)($bData['_total'] ?? $group['count']));
                            $tooltipParts = [];
                            $segments = [];

                            foreach (($siteCustomTags ?? []) as $st) {
                                $cVal = (int)($bData[$st['slug']] ?? 0);
                                if ($cVal > 0) {
                                    $pct = round(($cVal / $tot) * 100, 1);
                                    $tooltipParts[] = htmlspecialchars($st['name']) . ": {$cVal} ({$pct}%)";
                                    $segments[] = [
                                        'name' => $st['name'],
                                        'color' => $st['color'],
                                        'count' => $cVal,
                                        'pct' => $pct
                                    ];
                                }
                            }
                            $untaggedVal = (int)($bData['_untagged'] ?? 0);
                            if ($untaggedVal > 0) {
                                $pct = round(($untaggedVal / $tot) * 100, 1);
                                $tooltipParts[] = "Untagged: {$untaggedVal} ({$pct}%)";
                                $segments[] = [
                                    'name' => 'Untagged',
                                    'color' => '#dee2e6',
                                    'count' => $untaggedVal,
                                    'pct' => $pct
                                ];
                            }
                            $fullTooltip = !empty($tooltipParts) ? implode(' &bull; ', $tooltipParts) : "Untagged: {$tot}";
                        ?>
                            <div class="list-group-item p-3">
                                <div class="mb-2">
                                    <a href="/site/<?= $page['site_id'] ?>/<?= $info['lensUrl'] ?>/<?= urlencode($group['code']) ?>/<?= $page['id'] ?>/" class="text-decoration-none fw-bold text-dark d-block mb-1" style="font-size: 0.95rem; line-height: 1.4;">
                                        <?= htmlspecialchars($group['message']) ?>
                                    </a>
                                    <small class="text-muted font-monospace"><?= htmlspecialchars($group['code']) ?></small>
                                </div>

                                <div class="d-flex flex-wrap gap-1 align-items-center mb-3">
                                    <span class="badge <?= $info['class'] ?> me-1" style="font-size: 0.75rem;"><?= $info['label'] ?></span>

                                    <?php
                                    $tags = !empty($group['wcag']) ? explode(',', $group['wcag']) : [];
                                    $displayTags = [];
                                    $seen = [];
                                    foreach ($tags as $t) {
                                        $t = trim($t);
                                        if (empty($t) || in_array($t, $seen)) continue;
                                        $seen[] = $t;
                                        $displayTags[] = $t;
                                    }
                                    if (!empty($displayTags)) {
                                        $displayBadges = [];
                                        foreach ($displayTags as $t) {
                                            $label = $t;
                                            $badgeClass = 'bg-secondary';
                                            if (str_contains($t, 'wcag')) {
                                                if (str_ends_with($t, 'aaa')) { $label = "WCAG AAA"; $badgeClass = 'bg-primary'; }
                                                elseif (str_ends_with($t, 'aa')) { $label = "WCAG AA"; $badgeClass = 'bg-warning text-dark'; }
                                                elseif (str_ends_with($t, 'a')) { $label = "WCAG A"; $badgeClass = 'bg-danger'; }
                                                else continue;
                                            } elseif ($t === 'best-practice') { $label = 'Best Practice'; $badgeClass = 'bg-success'; }
                                            elseif ($t === 'brand-value' || $t === 'brand') { $label = 'Brand Values'; $badgeClass = 'bg-pink text-white'; }
                                            elseif ($t === 'coga' || str_starts_with($t, 'coga-')) { $label = 'COGA'; $badgeClass = 'bg-info text-white'; }
                                            elseif ($t === 'neurodivergence' || str_starts_with($t, 'neuro-')) { $label = 'Neurodivergence'; $badgeClass = 'bg-info text-white'; }
                                            elseif ($t === 'section508') { $label = 'Section 508'; }
                                            elseif ($t === 'review-item') { $label = 'Needs Review'; $badgeClass = 'bg-warning text-dark border border-dark'; }
                                            $displayBadges[$label] = $badgeClass;
                                        }
                                        $desiredOrder = ["WCAG A", "WCAG AA", "WCAG AAA", "Best Practice", "Brand Values", "COGA", "Neurodivergence", "Section 508", "Needs Review"];
                                        foreach ($desiredOrder as $lbl) {
                                            if (isset($displayBadges[$lbl])) {
                                                echo "<span class=\"badge {$displayBadges[$lbl]} me-1\" style='font-size: 0.75rem;'>" . htmlspecialchars($lbl) . "</span>";
                                            }
                                        }
                                    }
                                    ?>
                                </div>

                                <!-- Workload Progress Bar on Mobile -->
                                <div class="mb-2">
                                    <div class="d-flex justify-content-between align-items-center small text-muted mb-1" style="font-size: 0.75rem;">
                                        <span>Workload</span>
                                        <span><?= $fullTooltip ?></span>
                                    </div>
                                    <div class="progress" style="height: 6px; border-radius: 4px; overflow: hidden; background-color: #dee2e6;">
                                        <?php foreach ($segments as $seg): ?>
                                            <div class="progress-bar" role="progressbar" style="width: <?= $seg['pct'] ?>%; background-color: <?= htmlspecialchars($seg['color']) ?>;" aria-valuenow="<?= $seg['count'] ?>" aria-valuemin="0" aria-valuemax="<?= $tot ?>"></div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="text-muted small pt-2 border-top d-flex justify-content-between align-items-center">
                                    <?php if ($rowImpact > 0): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">+<?= $rowImpact ?> pts lift</span>
                                    <?php else: ?>
                                        <span></span>
                                    <?php endif; ?>
                                    <span class="badge bg-danger rounded-pill px-2 py-1" style="font-size: 0.8rem;"><?= number_format($group['count']) ?> instances</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

            <?php else: ?>
                <div class="text-center py-5">
                    <p class="text-success fs-5">No accessibility issues found!</p>
                    <p class="text-muted">This page passed all configured checks.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- INTERACTIVITY ASSESSMENT -->
    <?php if (isset($page['interactivity_score']) && $page['interactivity_score'] !== null): ?>
    <?php 
        $iScore = $page['interactivity_score'];
        $iDetails = json_decode($page['interactivity_details'] ?? '{}', true);
        $iClass = $iScore > 50 ? 'text-success' : ($iScore > 20 ? 'text-warning' : 'text-secondary');
        $proBarClass = $iScore > 50 ? 'bg-success' : ($iScore > 20 ? 'bg-warning' : 'bg-secondary');
    ?>
    <div class="card mb-4 border-0 shadow-sm mt-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center" role="button" data-bs-toggle="collapse" data-bs-target="#interactivityCollapse">
             <h5 class="mb-0"><i class="bi bi-diagram-3 me-2 text-primary"></i>Interactivity Assessment</h5>
             <div class="d-flex align-items-center gap-2">
                <span class="badge bg-light text-dark border">Score: <?= $iScore ?></span>
                <i class="bi bi-chevron-down text-muted"></i>
             </div>
        </div>
        <div class="collapse show" id="interactivityCollapse">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-3 text-center border-end">
                        <div class="display-4 fw-bold <?= $iClass ?>"><?= $iScore ?></div>
                        <div class="text-muted small text-uppercase">Interaction Score</div>
                        <div class="mt-2">
                             <?php if ($page['force_passive'] ?? 0): ?>
                                 <span class="badge bg-info text-dark" title="Forced via page settings">Passive: Forced</span>
                             <?php elseif ($iScore > 5): ?>
                                 <span class="badge bg-success">Passive: Enabled</span>
                             <?php else: ?>
                                 <span class="badge bg-secondary">Passive: Skipped</span>
                             <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-9 ps-md-4">
                        <div class="progress mb-3" style="height: 10px;">
                            <div class="progress-bar <?= $proBarClass ?>" role="progressbar" style="width: <?= min($iScore, 100) ?>%"></div>
                        </div>
                        
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0 small text-center">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-start">Category</th>
                                        <th>Count</th>
                                        <th>Weight</th>
                                        <th>Points</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($iDetails): ?>
                                        <?php 
                                        $weights = [
                                            'buttons' => 2.0,
                                            'inputs' => 2.0,
                                            'aria' => 3.0,
                                            'handlers' => 2.0,
                                            'links' => 0.5
                                        ];
                                        foreach ($weights as $key => $w): 
                                            $count = $iDetails[$key] ?? 0;
                                            $pts = $count * $w;
                                        ?>
                                            <tr>
                                                <td class="text-start"><?= ucfirst($key) ?></td>
                                                <td><?= $count ?></td>
                                                <td class="text-muted"><?= number_format($w, 1) ?></td>
                                                <td class="fw-bold"><?= $pts ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php 
                                            $sCount = $iDetails['scripts'] ?? 0;
                                            $sPts = ($sCount > 5 ? 7 : ($sCount > 0 ? 2 : 0));
                                        ?>
                                        <tr>
                                            <td class="text-start">Scripts</td>
                                            <td><?= $sCount ?></td>
                                            <td class="text-muted">Complexity</td>
                                            <td class="fw-bold"><?= $sPts ?></td>
                                        </tr>
                                    <?php else: ?>
                                        <tr><td colspan="4" class="text-muted py-3">No details available.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                                <?php if ($iDetails): ?>
                                <tfoot class="table-light">
                                    <tr>
                                        <th colspan="3" class="text-end">Raw Score:</th>
                                        <th class="text-primary"><?= array_sum(array_map(fn($k) => ($iDetails[$k]??0)*$weights[$k], array_keys($weights))) + $sPts ?></th>
                                    </tr>
                                </tfoot>
                                <?php endif; ?>
                            </table>
                        </div>
                        
                        <?php if ($iScore > 5): ?>
                            <div class="mt-3 small text-muted">
                                <i class="bi bi-info-circle me-1"></i> A high score indicates a dynamic page eligible for <strong>Passive Testing</strong>.
                            </div>
                        <?php else: ?>
                            <div class="mt-3 small text-muted">
                                <i class="bi bi-exclamation-circle me-1"></i> Low score indicates a static page. Passive testing may be skipped.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- METADATA ANALYSIS -->
    <?php if (isset($page['og_score']) && $page['og_score'] !== null): ?>
    <?php 
        $ogDetails = json_decode($page['og_details'] ?? '{}', true);
        $mScore = $page['og_score'];
        $mClass = $mScore >= 80 ? 'text-success' : ($mScore >= 50 ? 'text-warning' : 'text-danger');
    ?>
    <div class="card mb-4 border-0 shadow-sm mt-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center" role="button" data-bs-toggle="collapse" data-bs-target="#metadataSectionCollapse">
             <h5 class="mb-0"><i class="bi bi-tags me-2 text-primary"></i>Metadata & Social Analysis</h5>
             <div class="d-flex align-items-center gap-2">
                <span class="badge bg-light text-dark border">Quality: <?= $mScore ?>%</span>
                <i class="bi bi-chevron-down text-muted"></i>
             </div>
        </div>
        <div class="collapse show" id="metadataSectionCollapse">
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6 border-end">
                        <h6 class="text-uppercase small fw-bold text-muted mb-3">Open Graph Data</h6>
                        <table class="table table-sm table-borderless small">
                            <tr><th style="width: 120px;">Title:</th><td><?= htmlspecialchars($ogDetails['og_title'] ?? $ogDetails['title'] ?? '-') ?></td></tr>
                            <tr><th>Description:</th><td><?= htmlspecialchars($ogDetails['og_description'] ?? $ogDetails['description'] ?? '-') ?></td></tr>
                            <tr><th>Type:</th><td><span class="badge bg-secondary"><?= htmlspecialchars($ogDetails['og_type'] ?? '-') ?></span></td></tr>
                            <tr><th>URL:</th><td class="text-truncate" style="max-width: 250px;"><?= htmlspecialchars($ogDetails['og_url'] ?? '-') ?></td></tr>
                            <tr><th>Site Name:</th><td><?= htmlspecialchars($ogDetails['og_site_name'] ?? '-') ?></td></tr>
                        </table>
                    </div>
                    <div class="col-md-6 ps-md-4">
                        <h6 class="text-uppercase small fw-bold text-muted mb-3">Social Preview Image</h6>
                        <?php if (!empty($ogDetails['og_image'])): ?>
                            <div class="border rounded p-1 bg-light text-center" style="max-height: 200px; overflow: hidden;">
                                <img src="<?= htmlspecialchars($ogDetails['og_image']) ?>" class="img-fluid rounded" alt="OG Preview" style="max-height: 180px;">
                            </div>
                            <div class="small text-muted mt-2 text-truncate"><?= htmlspecialchars($ogDetails['og_image']) ?></div>
                        <?php else: ?>
                            <div class="border rounded p-4 bg-light text-center">
                                <i class="bi bi-image text-muted display-6"></i>
                                <p class="text-muted small mb-0 mt-2">No preview image found</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <hr class="my-3">
                
                <div class="row">
                    <div class="col-md-6 border-end">
                        <h6 class="text-uppercase small fw-bold text-muted mb-3">Twitter Card</h6>
                        <table class="table table-sm table-borderless small">
                            <tr><th style="width: 120px;">Card:</th><td><?= htmlspecialchars($ogDetails['twitter_card'] ?? '-') ?></td></tr>
                            <tr><th>Site:</th><td><?= htmlspecialchars($ogDetails['twitter_site'] ?? '-') ?></td></tr>
                            <tr><th>Title:</th><td><?= htmlspecialchars($ogDetails['twitter_title'] ?? '-') ?></td></tr>
                            <tr><th>Description:</th><td><?= htmlspecialchars($ogDetails['twitter_description'] ?? '-') ?></td></tr>
                        </table>
                    </div>
                    <div class="col-md-6 ps-md-4">
                        <h6 class="text-uppercase small fw-bold text-muted mb-3">Technical Meta</h6>
                        <table class="table table-sm table-borderless small">
                            <tr><th style="width: 120px;">Charset:</th><td><?= htmlspecialchars($ogDetails['charset'] ?? '-') ?></td></tr>
                            <tr><th>Viewport:</th><td><code><?= htmlspecialchars($ogDetails['viewport'] ?? '-') ?></code></td></tr>
                            <tr><th>Keywords:</th><td><?= htmlspecialchars($ogDetails['keywords'] ?? '-') ?></td></tr>
                            <tr><th>Robots:</th><td><code><?= htmlspecialchars($ogDetails['robots'] ?? '-') ?></code></td></tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- CONTENT COMPLEXITY ANALYSIS -->
    <?php if (isset($page['content_word_count']) && $page['content_word_count'] !== null && $page['content_word_count'] > 0): ?>
    <?php 
        $fkScore = $page['content_flesch_kincaid'] ?? 0;
        $cClass = $fkScore > 9 ? ($fkScore > 12 ? 'text-danger' : 'text-warning') : 'text-success';
    ?>
    <div class="card mb-4 border-0 shadow-sm mt-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center" role="button" data-bs-toggle="collapse" data-bs-target="#contentComplexityCollapse">
             <h5 class="mb-0"><i class="bi bi-book me-2 text-primary"></i>Content Complexity Analysis</h5>
             <div class="d-flex align-items-center gap-2">
                <span class="badge bg-light text-dark border">Grade Level: <?= number_format($fkScore, 1) ?></span>
                <i class="bi bi-chevron-down text-muted"></i>
             </div>
        </div>
        <div class="collapse show" id="contentComplexityCollapse">
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4 text-center border-end">
                        <div class="display-4 fw-bold <?= $cClass ?>"><?= number_format($fkScore, 1) ?></div>
                        <div class="text-muted small text-uppercase">Flesch-Kincaid Grade</div>
                        <div class="mt-2">
                            <?php if ($fkScore > 12): ?>
                                <span class="badge bg-danger">University Level</span>
                            <?php elseif ($fkScore > 9): ?>
                                <span class="badge bg-warning text-dark">High School Level</span>
                            <?php else: ?>
                                <span class="badge bg-success">Accessible</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-8 ps-md-4">
                        <div class="row g-3 mt-2">
                            <div class="col-sm-4 text-center border-end">
                                <h6 class="text-uppercase small fw-bold text-muted mb-1">Word Count</h6>
                                <div class="fs-4 fw-bold text-dark"><?= number_format($page['content_word_count']) ?></div>
                            </div>
                            <div class="col-sm-4 text-center border-end">
                                <h6 class="text-uppercase small fw-bold text-muted mb-1">Est. Reading Time</h6>
                                <div class="fs-4 fw-bold text-dark"><?= $page['content_reading_time'] ?> min</div>
                            </div>
                            <div class="col-sm-4 text-center">
                                <h6 class="text-uppercase small fw-bold text-muted mb-1">Detected Lang</h6>
                                <div class="fs-4 fw-bold text-dark text-uppercase"><?= htmlspecialchars($page['content_language']) ?></div>
                            </div>
                        </div>
                        <div class="mt-4 small text-muted">
                            <i class="bi bi-info-circle me-1"></i> WCAG 3.1.5 recommends a reading level equivalent to lower secondary education (approximately Grade 9). Texts exceeding this level may require simplified alternatives.
                        </div>

                        <?php 
                            $sentiment = $page['content_sentiment'] ?? 0;
                            $sentLabel = $sentiment > 0 ? "Positive" : ($sentiment < 0 ? "Negative" : "Neutral");
                            $sentClass = $sentiment > 0 ? "text-success" : ($sentiment < 0 ? "text-danger" : "text-secondary");
                            $keywords = json_decode($page['content_keywords'] ?? '[]', true);
                        ?>
                        <hr class="my-3">
                        <div class="row align-items-center">
                            <div class="col-sm-4 border-end text-center">
                                <h6 class="text-uppercase small fw-bold text-muted mb-1">Sentiment</h6>
                                <div class="fs-5 fw-bold <?= $sentClass ?>">
                                    <?= $sentLabel ?> (<?= ($sentiment > 0 ? '+' : '') . $sentiment ?>)
                                </div>
                            </div>
                            <div class="col-sm-8">
                                <h6 class="text-uppercase small fw-bold text-muted mb-1">Top Keywords</h6>
                                <div>
                                    <?php if (!empty($keywords)): ?>
                                        <?php foreach (array_slice($keywords, 0, 7) as $kw): ?>
                                            <span class="badge bg-light text-dark border me-1"><?= htmlspecialchars($kw) ?></span>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span class="text-muted small">No significant keywords extracted.</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- BRAND VALUES ADHERENCE ANALYSIS -->
    <?php if (isset($page['values_metrics']) && !empty($page['values_metrics'])): ?>
    <?php 
        $valuesMetrics = json_decode($page['values_metrics'], true);
        $dictionary = json_decode($site['values_dictionary'] ?? '{}', true);
    ?>
    <div class="card mb-4 border-0 shadow-sm mt-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center" role="button" data-bs-toggle="collapse" data-bs-target="#valuesAdherenceCollapse">
             <h5 class="mb-0"><i class="bi bi-heart-pulse me-2" style="color: #e83e8c;"></i>Brand Values Adherence</h5>
             <div class="d-flex align-items-center gap-1">
                <i class="bi bi-info-circle text-muted small ms-1" data-bs-toggle="tooltip" title="Resonance measures how well this page aligns with your defined brand values based on unique keyword matches."></i>
                <i class="bi bi-chevron-down text-muted ms-2"></i>
             </div>
        </div>
        <div class="collapse show" id="valuesAdherenceCollapse">
            <div class="card-body">
                <?php if (empty($valuesMetrics)): ?>
                    <div class="text-muted text-center py-3">No values resonance detected on this page.</div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($valuesMetrics as $valName => $metric): 
                            $vScore = $metric['score'] ?? 0;
                            // Add a little visual flair based on score
                            $vClass = $vScore > 75 ? 'text-success' : ($vScore > 40 ? 'text-warning text-dark' : 'text-danger');
                            $vBg = $vScore > 75 ? 'bg-success' : ($vScore > 40 ? 'bg-warning' : 'bg-danger');
                        ?>
                        <div class="col-md-4">
                            <div class="border rounded p-3 h-100 text-center shadow-sm position-relative overflow-hidden hover-lift">
                                <h6 class="text-uppercase fw-bold text-muted mb-2"><?= htmlspecialchars($valName) ?></h6>
                                <div class="display-6 fw-bold <?= $vClass ?> mb-2" data-bs-toggle="tooltip" title="Resonance Score: Percentage of unique dictionary keywords matched on this page."><?= number_format($vScore, 1) ?>%</div>
                                <div class="progress mb-2" style="height: 6px;">
                                    <div class="progress-bar <?= $vBg ?>" role="progressbar" style="width: <?= min($vScore, 100) ?>%"></div>
                                </div>
                                <div class="text-muted small mb-2">Resonance Score</div>
                                
                                <?php 
                                $vMatches = $metric['matches'] ?? 0;
                                $vCore = $metric['matches_core'] ?? null;
                                $vExpanded = $metric['matches_expanded'] ?? null;
                                $vTotal = isset($dictionary[$valName]) ? count($dictionary[$valName]['keywords'] ?? []) : 0;
                                if ($vTotal > 0): ?>
                                    <div class="mt-2 small text-primary fw-bold border-top pt-2" data-bs-toggle="tooltip" title="Total unique keywords matched out of <?= $vTotal ?> possible.">
                                        Matched <?= $vMatches ?> of <?= $vTotal ?> keywords
                                        <i class="bi bi-info-circle ms-1 small"></i>
                                    </div>
                                    
                                    <?php if ($vCore !== null || $vExpanded !== null): ?>
                                        <div class="d-flex justify-content-center gap-2 mt-2">
                                            <span class="badge bg-light text-dark border small fw-normal" title="Core Matches (Direct dictionary hits)">Core: <?= $vCore ?? 0 ?></span>
                                            <span class="badge bg-light text-info border small fw-normal" title="Expanded Matches (Thesaurus expansion hits)">Exp: <?= $vExpanded ?? 0 ?></span>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($vScore > 0 && $vMatches == 0): ?>
                                        <div class="mt-2 py-1 px-2 bg-light rounded text-info border border-info-subtle small d-inline-block" data-bs-toggle="tooltip" title="This resonance score is derived from context and related terms (Thesaurus expansion) as no exact keywords were found.">
                                            <i class="bi bi-magic me-1"></i> Contextual Match
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- VISUAL ANALYSIS -->
    <?php
    $screenshotDir = __DIR__ . '/../../../public/data/screenshots/pages/' . $page['id'];
    $hasDesktop = file_exists($screenshotDir . '/desktop.webp');
    $hasMobile = file_exists($screenshotDir . '/mobile.webp');
    $hasSpacing = file_exists($screenshotDir . '/spacing.webp');
    $hasAnyScreenshot = $hasDesktop || $hasMobile || $hasSpacing;
    ?>
    <?php if ($hasAnyScreenshot): ?>
    <div class="card mb-4 border-0 shadow-sm mt-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center collapsed" role="button" data-bs-toggle="collapse" data-bs-target="#visualAnalysisCollapse" aria-expanded="false">
             <h5 class="mb-0"><i class="bi bi-camera me-2 text-primary"></i>Visual Analysis</h5>
             <i class="bi bi-chevron-down text-muted"></i>
        </div>
        <div class="collapse" id="visualAnalysisCollapse">
            <div class="card-body">
                <div class="row g-4">
                    <?php if ($hasDesktop): ?>
                    <div class="col-md-6">
                        <h6 class="text-uppercase small fw-bold text-muted mb-3">Desktop View (1280px)</h6>
                        <div class="border rounded p-1 bg-light text-center shadow-sm">
                            <a href="/data/screenshots/pages/<?= $page['id'] ?>/desktop.webp?t=<?= time() ?>" target="_blank">
                                <img src="/data/screenshots/pages/<?= $page['id'] ?>/desktop.webp?t=<?= time() ?>" class="img-fluid rounded" alt="Desktop View">
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($hasSpacing): ?>
                    <div class="col-md-6">
                        <h6 class="text-uppercase small fw-bold text-muted mb-3">Text Spacing (WCAG 1.4.12)</h6>
                        <div class="border rounded p-1 bg-light text-center shadow-sm">
                            <a href="/data/screenshots/pages/<?= $page['id'] ?>/spacing.webp?t=<?= time() ?>" target="_blank">
                                <img src="/data/screenshots/pages/<?= $page['id'] ?>/spacing.webp?t=<?= time() ?>" class="img-fluid rounded" alt="Text Spacing View">
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($hasMobile): ?>
                    <div class="col-md-4">
                        <h6 class="text-uppercase small fw-bold text-muted mb-3">Mobile View (320px)</h6>
                        <div class="text-center bg-light p-3 rounded shadow-sm d-inline-block border" style="max-width: 100%;">
                            <div style="border: 8px solid #333; border-radius: 20px; overflow: hidden; display: inline-block;">
                                <a href="/data/screenshots/pages/<?= $page['id'] ?>/mobile.webp?t=<?= time() ?>" target="_blank">
                                    <img src="/data/screenshots/pages/<?= $page['id'] ?>/mobile.webp?t=<?= time() ?>" alt="Mobile View" style="display: block; width: 320px; height: auto; max-width: 100%;">
                                </a>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- COMPLIANCE HISTORY -->
    <?php
    $pageHistory = array_filter($scanHistory, fn($h) => isset($h['success']) && $h['success'] == 1);
    if (!empty($pageHistory)) {
        $chartLabels = array_map(fn($h) => date('M j', strtotime($h['created_at'])), array_reverse($pageHistory));
        $errData = array_reverse(array_map(fn($h) => (int)($h['error_count'] ?? 0), $pageHistory));
        $warnData = array_reverse(array_map(fn($h) => (int)($h['warning_count'] ?? 0), $pageHistory));
        
        $chartDatasets = [
            [
                'label' => 'Errors',
                'data' => $errData,
                'borderColor' => '#dc3545',
                'backgroundColor' => 'rgba(220, 53, 69, 0.1)',
                'tension' => 0.4,
                'fill' => true,
                'yAxisID' => 'y'
            ],
            [
                'label' => 'Warnings',
                'data' => $warnData,
                'borderColor' => '#ffc107',
                'backgroundColor' => 'rgba(255, 193, 7, 0.1)',
                'tension' => 0.4,
                'fill' => true,
                'yAxisID' => 'y'
            ]
        ];
        
        echo '<div class="mb-4">';
        $chartId = 'pageComplianceChart';
        $chartTitle = 'Page Issue History';
        $chartDescription = 'This chart tracks the overall historical count of active errors and warnings detected on this specific page over time.';
        require __DIR__ . '/../../includes/compliance_history_chart.php';
        echo '</div>';
    }
    ?>

    <!-- SCAN METADATA -->
    <div class="mt-4 mb-5">
        <div class="d-flex justify-content-between align-items-center mb-3 p-2 bg-light rounded border" role="button" data-bs-toggle="collapse" data-bs-target="#metadataCollapse">
            <h6 class="mb-0 text-uppercase small fw-bold text-muted"><i class="bi bi-graph-up me-2"></i>Scan Metadata & Performance</h6>
            <i class="bi bi-chevron-down text-muted"></i>
        </div>

        <div class="collapse show" id="metadataCollapse">
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="card h-100 shadow-sm border-0">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h6 class="card-title text-muted text-uppercase small">Last Scan Duration</h6>
                            <div class="display-6 fw-bold text-dark my-1">
                                <?= !empty($page['last_scan_duration']) ? number_format($page['last_scan_duration'] / 1000, 2) . 's' : '-' ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card h-100 shadow-sm border-0">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h6 class="card-title text-muted text-uppercase small">Average Scan Duration</h6>
                            <div class="display-6 fw-bold text-dark my-1">
                                <?= $avgDuration > 0 ? number_format($avgDuration / 1000, 2) . 's' : '-' ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mt-3">
                <div class="card-body">
                    <h6 class="card-title text-muted text-uppercase small mb-3">Scan Duration Timeline (Seconds)</h6>
                    <div style="height: 150px;">
                        <canvas id="durationChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>


    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        document.addEventListener('click', function(e) {
            const queueBtn = e.target.closest('.queue-high-priority');
            if (!queueBtn) return;
            e.preventDefault();
            
            const id = queueBtn.getAttribute('data-id');
            if (!id) return;
            
            const originalHtml = queueBtn.innerHTML;
            queueBtn.classList.add('disabled');
            queueBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Queuing...';

            fetch('/api/queue_scan.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ 
                    page_id: parseInt(id),
                    priority: 'high'
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (typeof window.showToast !== 'undefined') {
                        window.showToast('Page queued for re-scan (HIGH PRIORITY).', 'success');
                    }
                    
                    // Update header badge
                    const badgeContainer = document.getElementById('page-scan-badge-container');
                    if (badgeContainer) {
                        let queueBadge = document.getElementById('page-queue-badge');
                        if (!queueBadge) {
                            queueBadge = document.createElement('span');
                            queueBadge.id = 'page-queue-badge';
                            queueBadge.className = 'badge bg-warning text-dark fw-bold';
                            queueBadge.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" style="width: 0.7rem; height: 0.7rem;"></span>Queued (High Priority)';
                            badgeContainer.appendChild(queueBadge);
                        }
                    }

                    setTimeout(() => {
                        window.location.reload();
                    }, 1200);
                } else {
                    if (typeof window.showToast !== 'undefined') {
                        window.showToast('Error: ' + (data.error || 'Unknown error'), 'danger');
                    }
                    queueBtn.classList.remove('disabled');
                    queueBtn.innerHTML = originalHtml;
                }
            })
            .catch(err => {
                if (typeof window.showToast !== 'undefined') {
                    window.showToast('Network error while queuing page.', 'danger');
                }
                queueBtn.classList.remove('disabled');
                queueBtn.innerHTML = originalHtml;
            });
        });
    });
    </script>
    <script src="/assets/js/issue_occurrence.js?v=<?= file_exists(__DIR__ . '/../../assets/js/issue_occurrence.js') ? filemtime(__DIR__ . '/../../assets/js/issue_occurrence.js') : time() ?>"></script>
<?php require_once __DIR__ . '/../../includes/tag_modal.php'; ?>
<?php require_once __DIR__ . '/../../includes/agent_prompt_modal.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>

