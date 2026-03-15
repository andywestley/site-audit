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

// Fetch Enhanced Remediation Help
$remediationService = new \App\RemediationService();
$remData = $remediationService->getRemediation($view, $code);

$issueDesc = $remData['description'] ?? null;
$issueHelp = $remData['remediation'] ?? null;
$references = $remData['references'] ?? [];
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

<?php if ($issueDesc || $issueHelp): ?>
<div class="card shadow-sm border-0 mb-4 bg-light">
    <div class="card-body">
        <h6 class="text-uppercase text-muted small fw-bold mb-2">Issue Reference</h6>
        <?php if ($issueDesc): ?>
            <p class="mb-3 fs-5"><?= htmlspecialchars($issueDesc) ?></p>
        <?php endif; ?>
        <?php if ($issueHelp): ?>
            <div class="alert alert-info border-0 d-flex align-items-start mb-0 shadow-sm">
                <i class="bi bi-lightbulb text-info fs-3 me-3 mt-1"></i>
                <div>
                    <strong>Recommended Solution:</strong><br>
                    <?php 
                    $safeHelp = htmlspecialchars($issueHelp);
                    echo preg_replace('/`(.*?)`/', '<code>$1</code>', $safeHelp);
                    ?>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($references)): ?>
            <?php require __DIR__ . '/remediation_references.php'; ?>
        <?php endif; ?>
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
