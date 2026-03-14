<?php
/**
 * @file issue_occurrence_view.php
 * @description View fragment for displaying a specific occurrence of an accessibility issue, including selectors, snippets, and context.
 * 
 * @package FourCore\UI\Views
 * @author  FourCore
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

$firstIssue = $issues[0];
?>
<!-- PrismJS for inline snippet (Coy theme) -->
<link href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-coy.min.css" rel="stylesheet" />
<style> 
    /* Override Prism pre margin in cards */
    pre[class*="language-"] { 
        margin: 0 !important; 
        border-radius: 4px; 
        border: 1px solid #e9ecef !important; 
        background-color: #f8f9fa !important; 
        box-shadow: none !important; 
    }
    pre[class*="language-"]:after, pre[class*="language-"]:before {
        box-shadow: none !important; 
    }
    code[class*="language-"] { box-shadow: none !important; } 
    
    /* Sticky Sidebar */
    .sticky-sidebar {
        position: -webkit-sticky;
        position: sticky;
        top: 20px;
        max-height: calc(100vh - 40px);
        overflow-y: auto;
    }
</style>
<script>
    window.showLoader = function(type, index) {
        const loader = document.getElementById('loader-' + type + '-' + index);
        if (loader) loader.classList.remove('d-none');
    };

    window.hideLoader = function(type, index) {
        const loader = document.getElementById('loader-' + type + '-' + index);
        if (loader) loader.classList.add('d-none');
    };

    window.loadIframe = function(index, urlEncoded, selectorEncoded, code) {
        const iframe = document.getElementById('iframe-' + index);
        if (iframe && iframe.src === 'about:blank') {
            showLoader('visual', index);
            iframe.src = '/view_in_context.php?url=' + urlEncoded + '&selector=' + selectorEncoded + '&code=' + code;
        }
    };
    
    window.loadSource = function(index, urlEncoded, lineNumber, snippetEncoded) {
        const iframe = document.getElementById('iframe-source-' + index);
        if (iframe && iframe.src === 'about:blank') {
            showLoader('source', index);
            iframe.src = '/view_in_context.php?mode=source&url=' + urlEncoded + '&line=' + lineNumber + '&snippet=' + snippetEncoded;
        }
    };
</script>

<?php
// Display Message & Extraction of Axe URL
$displayMessage = $firstIssue['message'];
$axeHelpUrl = null;

// Pattern: Message (https://dequeuniversity.com/...)
if (preg_match('/^(.*?)\s*\((https?:\/\/dequeuniversity\.com[^\)]+)\)$/i', $displayMessage, $m)) {
    $displayMessage = trim($m[1]);
    $axeHelpUrl = trim($m[2]);
}

$heuristicExplanations = [
    'focus-invisible' => "The scanner detected interactive elements where the focus ring has been suppressed (e.g., outline: none) without providing a custom visual alternative.",
    'keyboard-trap' => "The scanner detected a focus loop where keyboard focus moves continuously between a subset of elements without escaping to the rest of the document.",
    'motion-actuation' => "The page registers device motion or orientation listeners without providing a visible alternative control (like a button) to trigger the same action.",
    'complex-pointer' => "The scanner detected touch-specific listeners requiring specific drag/swipe paths without a corresponding simple click or keyboard alternative.",
    'focus-reset' => "Focus management failure. After interacting with an element, the focus incorrectly dropped back to the top-level <body> element instead of moving to a logical next step.",
    'silent-update' => "A significant visual change occurred in the UI shortly after an interaction, but no aria-live announcement or programmatic focus change was triggered to inform screen reader users.",
    'state-mismatch-ghost' => "An ARIA state attribute (like aria-expanded) was toggled, but no corresponding visual change occurred on the page.",
    'state-mismatch-broken' => "An interaction occurred on an ARIA-enabled control, but neither its ARIA state nor the visual layout changed.",
    'color-dependency' => "An indicator element relies solely on color to convey meaning, lacking any text, aria-label, or specific title attribute.",
    'focus-occlusion' => "The currently focused element is visually hidden or obstructed by a fixed or sticky overlay (like a sticky header or tooltip).",
    'layout-shift' => "Unexpected layout shifts (CLS) occurred on the page without direct prior user input.",
    'accordion-yoyo' => "Interacting with one component (like opening an accordion) caused an unexpected layout shift in another part of the page.",
    'ghost-modal' => "A visual overlay dominates the screen (mimicking a modal dialog) but lacks the required 'dialog' role or 'aria-modal' attributes.",
    'motion-unstoppable' => "Continuous visual mutations were detected persisting for more than 2.5 seconds, but no 'Pause' or 'Stop' controls were found on the page.",
    'vanishing-content' => "Status text or a toast notification appeared and disappeared rapidly without giving the user a mechanism to extend the time limit or dismiss it manually.",
    'mouse-only-sortable' => "An element responds to mouse drag events but lacks keyboard focusability or key listeners to perform the same action.",
    'meta-refresh' => "The page uses a meta-refresh tag which forces a page reload or redirect without user consent.",
    'session-timeout' => "Text patterns indicate a timed session expiry risk without a clear mechanism to extend the session.",
    'visual-only-captcha' => "A visual security check (CAPTCHA) was detected without an obvious audio or text-based bypass mechanism.",
    'focus-order-visual' => "The visual layout of elements significantly deviates from their programmatic DOM order.",
    'focus-order-tabindex' => "Positive tabindex values are used, which unpredictably alters the natural reading and focus order."
];

$explanation = $heuristicExplanations[$code] ?? null;
?>

<div class="d-flex justify-content-between align-items-center mb-4 mt-2">
    <div>
        <h1 class="mb-0 text-break h3"><?= htmlspecialchars($displayMessage) ?></h1>
        <div class="text-muted mb-1 small mt-2">
            Site: <a href="/site/<?= (int)$page['site_id'] ?>/" class="text-decoration-none fw-bold text-dark"><?= htmlspecialchars($page['site_name']) ?></a>
            <span class="mx-1">&bull;</span> <?= htmlspecialchars(getDisplayHostname($page['base_url'])) ?>
        </div>
        <p class="text-muted mb-0 small">
            Page: <a href="<?= htmlspecialchars($page['url']) ?>" target="_blank" class="text-decoration-none fw-bold text-primary"><?= htmlspecialchars(formatUrlPath($page['url'], $page['base_url'])) ?> <i class="bi bi-box-arrow-up-right small"></i></a>
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= $backUrl ?>" class="btn btn-secondary shadow-sm">Back to <?= $lensLabel ?></a>
        <?php if ($axeHelpUrl || str_starts_with($code, 'wcag')): ?>
        <div class="btn-group">
            <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown">
               Actions
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><h6 class="dropdown-header">External Resources</h6></li>
                <li>
                    <a href="<?= htmlspecialchars($axeHelpUrl ?: "https://dequeuniversity.com/rules/axe/4.8/" . $code) ?>" target="_blank" class="dropdown-item">
                       <i class="bi bi-info-circle me-1"></i> Fix Advice (Deque)
                    </a>
                </li>
            </ul>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($explanation): ?>
<div class="alert alert-info border-0 shadow-sm mb-4">
    <div class="d-flex">
        <div class="me-3">
            <i class="bi bi-info-circle-fill fs-4 text-info"></i>
        </div>
        <div>
            <h6 class="alert-heading fw-bold mb-1">Heuristic Explanation</h6>
            <p class="mb-0 small"><?= htmlspecialchars($explanation) ?></p>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Dashboard Cards -->
<div class="row g-3 mb-4">
    <!-- 1. INSTANCE COUNT -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0 border-start border-4 border-info">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h6 class="card-title text-muted text-uppercase small">Instances on Page</h6>
                <div class="display-4 fw-bold text-dark my-2"><?= count($issues) ?></div>
                <small class="text-muted">Total occurrences</small>
            </div>
        </div>
    </div>

    <!-- 2. SEVERITY -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h6 class="card-title text-muted text-uppercase small">Severity</h6>
                <?php 
                    $isError = ($firstIssue['type'] === 'error');
                    $badgeClass = $isError ? 'bg-danger' : 'bg-warning text-dark';
                ?>
                <div class="display-4 fw-bold my-2 <?= $isError ? 'text-danger' : 'text-warning' ?>">
                    <?= ucfirst($firstIssue['type'] ?? 'Issue') ?>
                </div>
                <div>
                    <span class="badge <?= $badgeClass ?>"><?= $isError ? 'Critical Fix' : 'Recommended' ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. WCAG LEVEL -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h6 class="card-title text-muted text-uppercase small">WCAG Level</h6>
                <?php
                    $level = 'N/A';
                    $levelClass = 'bg-secondary';
                    $tags = explode(',', $firstIssue['wcag_criteria'] ?? '');
                    foreach($tags as $t) {
                        $t = trim($t);
                        if (str_ends_with($t, 'aaa')) { $level = 'AAA'; $levelClass = 'bg-primary'; break; }
                        elseif (str_ends_with($t, 'aa')) { $level = 'AA'; $levelClass = 'bg-warning text-dark'; break; }
                        elseif (str_ends_with($t, 'a')) { $level = 'A'; $levelClass = 'bg-danger'; break; }
                    }
                ?>
                <div class="display-4 fw-bold text-dark my-2"><?= $level ?></div>
                <div><span class="badge <?= $levelClass ?>">Success Criteria</span></div>
            </div>
        </div>
    </div>

    <!-- 4. ISSUE CODE -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h6 class="card-title text-muted text-uppercase small">Issue Code</h6>
                <div class="fs-5 fw-bold text-dark my-2 font-monospace text-truncate px-2" title="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?></div>
                <small class="text-muted">Engine Identifier</small>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- LEFT COLUMN: Metadata & TOC (Sticky) -->
    <div class="col-lg-4">
        <div class="sticky-sidebar pe-lg-3 mb-4">
            <p class="text-muted small mb-4">
                Select an instance below to view visual evidence and source code details.
            </p>

            <!-- Table of Contents -->
            <h6 class="text-uppercase text-muted fw-bold small mb-2">Instances</h6>
            <div class="list-group list-group-flush border rounded overflow-auto" style="max-height: 400px;">
                <?php foreach ($issues as $idx => $iss): ?>
                    <a href="#instance-<?= $idx ?>" class="list-group-item list-group-item-action py-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold small">Instance #<?= $idx + 1 ?></span>
                            <?php if (!empty($iss['line_number'])): ?>
                                <span class="badge bg-light text-dark border">Line <?= (int)$iss['line_number'] ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="text-truncate small text-muted font-monospace mt-1" title="<?= htmlspecialchars($iss['selector'] ?? '') ?>">
                            <?= htmlspecialchars($iss['selector'] ?? '') ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- RIGHT COLUMN: Instance Cards -->
    <div class="col-lg-8">
        <?php foreach ($issues as $index => $issue): ?>
        <div class="card mb-4 border-0 shadow-sm" id="instance-<?= $index ?>">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-0 d-inline-block">Instance #<?= $index + 1 ?></h5>
                    <button type="button" class="btn btn-sm btn-link text-decoration-none ms-2" 
                            onclick="openRemediationModal('<?= $page['site_id'] ?>', '<?= addslashes($code) ?>', '<?= addslashes($issue['match_hash']) ?>', '<?= addslashes($page['url']) ?>', 'instance')">
                        <i class="bi bi-shield-check"></i> Remediate
                    </button>
                </div>
                <?php if (!empty($issue['line_number'])): ?>
                    <span class="badge bg-primary">Line <?= (int)$issue['line_number'] ?></span>
                <?php else: ?>
                    <span class="badge bg-secondary">Line Unknown</span>
                <?php endif; ?>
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
                    if (!file_exists(__DIR__ . '/../../public/data/screenshots/pages/' . $page['id'] . '/mobile.webp')) $mobilePath = null;
                    
                    $spacingPath = "/data/screenshots/pages/{$page['id']}/spacing.webp";
                    $desktopPath = "/data/screenshots/pages/{$page['id']}/desktop.webp";
                    if (!file_exists(__DIR__ . '/../../public/data/screenshots/pages/' . $page['id'] . '/spacing.webp')) $spacingPath = null;
                    if (!file_exists(__DIR__ . '/../../public/data/screenshots/pages/' . $page['id'] . '/desktop.webp')) $desktopPath = null;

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
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js"></script>

<div class="row mt-4">
    <div class="col-12">
        <?php 
        $chartTitle = 'Compliance Trend: ' . htmlspecialchars($code);
        require __DIR__ . '/../includes/compliance_history_chart.php'; 
        ?>
    </div>
</div>
