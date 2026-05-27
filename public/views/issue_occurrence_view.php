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
<!-- ChartJS and PrismJS for inline snippet (Coy theme) -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
// Pattern: Message (https://dequeuniversity.com/...)
// Extraction logic removed - supersceded by remediation dictionary
$displayMessage = $repo->formatIssueTitle((string)($firstIssue['message'] ?? ''), (string)($firstIssue['wcag_criteria'] ?? ''), (string)$code);

// Fetch Enhanced Remediation Help
$remediationService = new \App\RemediationService();
$remData = $remediationService->getRemediation((string)($view ?? ''), (string)$code);

$issueDesc = $remData['description'] ?? null;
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

<?php if ($issueDesc || $issueHelp): ?>
<div class="card shadow-sm border-0 mb-4 bg-light">
    <div class="card-body">
        <h2 class="text-uppercase text-muted small fw-bold mb-2">Issue Reference</h2>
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
                <h2 class="card-title text-muted text-uppercase small">Instances on Page</h2>
                <div class="display-4 fw-bold text-dark my-2"><?= count($issues) ?></div>
                <small class="text-muted">Total occurrences</small>
            </div>
        </div>
    </div>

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

    <!-- 3. WCAG LEVEL -->
    <div class="col-md-3">
        <div class="card h-100 shadow-sm border-0">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h2 class="card-title text-muted text-uppercase small">WCAG Level</h2>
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
                <h2 class="card-title text-muted text-uppercase small">Issue Code</h2>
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
            <h2 class="text-uppercase text-muted fw-bold small mb-2">Instances</h2>
            <div class="list-group list-group-flush border rounded overflow-auto" style="max-height: 400px;">
                <?php foreach ($issues as $idx => $iss): ?>
                    <a href="#instance-<?= $idx ?>" class="list-group-item list-group-item-action py-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold small">Instance #<?= $idx + 1 ?></span>
                            <?php if (($iss['source_type'] ?? '') === 'values'): ?>
                                <?php if (($iss['type'] ?? '') === 'recommendation'): ?>
                                    <span class="badge bg-info text-dark ms-2">Synonym/Upgrade</span>
                                <?php else: ?>
                                    <span class="badge bg-success ms-2">Keyword Match</span>
                                <?php endif; ?>
                            <?php endif; ?>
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
                    <h3 class="mb-0 d-inline-block h5">Instance #<?= $index + 1 ?></h3>
                    <?php if (($issue['source_type'] ?? '') === 'values'): ?>
                        <?php if (($issue['type'] ?? '') === 'recommendation'): ?>
                            <span class="badge bg-info text-dark ms-2 align-top">Synonym/Upgrade</span>
                        <?php else: ?>
                            <span class="badge bg-success ms-2 align-top">Keyword Match</span>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php 
                    $mHash = $issue['match_hash'] ?? '';
                    if (empty($mHash)) {
                        // Fallback hash generation
                        $normalizedContext = preg_replace('/\s+/', ' ', trim($issue['context'] ?? ''));
                        $rawCode = $issue['code'] ?? $code;
                        // Consistently try to match the scanner's uppercase/underscore logic if it looks like a PhpAlly code
                        $normalizedCode = strpos($rawCode, '-') === false ? str_replace(' ', '_', strtoupper($rawCode)) : $rawCode;
                        $mHash = hash('sha256', $normalizedCode . '|' . ($issue['selector'] ?? '') . '|' . $normalizedContext);
                    }
                    ?>
                    <?php if (($firstIssue['source_type'] ?? '') !== 'values'): ?>
                    <button type="button" class="btn btn-sm btn-link text-decoration-none ms-2" 
                            data-hash="<?= htmlspecialchars($mHash) ?>"
                            onclick="if (typeof window.Logger !== 'undefined') window.Logger.info('Remediating instance with hash', { hash: this.dataset.hash }); openRemediationModal('<?= $page['site_id'] ?>', '<?= $page['id'] ?>', '<?= addslashes($code) ?>', '<?= addslashes($mHash) ?>', '<?= addslashes($page['url']) ?>', 'instance')">
                        <i class="bi bi-shield-check"></i> Remediate
                    </button>
                    <?php endif; ?>
                    <?php
                    $promptData = [
                        'url' => $page['url'],
                        'issue' => $displayMessage,
                        'selector' => $issue['selector'] ?? 'N/A',
                        'context' => $issue['context'] ?? 'N/A',
                        'remediation' => $issueHelp ?? 'N/A'
                    ];
                    $promptJson = htmlspecialchars(json_encode($promptData), ENT_QUOTES, 'UTF-8');
                    ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary ms-2" 
                            data-prompt="<?= $promptJson ?>"
                            onclick="copyAgentPrompt(this)">
                        <i class="bi bi-robot"></i> Copy Prompt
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

<!-- Agent Prompt Modal -->
<div class="modal fade" id="agentPromptModal" tabindex="-1" aria-labelledby="agentPromptModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="agentPromptModalLabel">Agentic Prompt</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="text-muted small">You can copy the prompt below and paste it into an AI assistant (like ChatGPT, Claude, or Gemini) to help fix this issue.</p>
        <textarea id="agentPromptTextarea" class="form-control font-monospace" rows="12" readonly></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-primary" onclick="executeCopyPrompt()">
            <i class="bi bi-clipboard"></i> Copy to Clipboard
        </button>
      </div>
    </div>
  </div>
</div>

<script>
function copyAgentPrompt(btn) {
    try {
        const data = JSON.parse(btn.dataset.prompt);
        let promptText = `I am working on fixing accessibility issues on a webpage. Please help me fix the following issue:\n\n`;
        promptText += `URL: ${data.url}\n`;
        promptText += `Issue: ${data.issue}\n`;
        if (data.selector && data.selector !== 'N/A') {
            promptText += `Element Selector: ${data.selector}\n`;
        }
        if (data.context && data.context !== 'N/A') {
            promptText += `Context/Source:\n${data.context}\n\n`;
        }
        if (data.remediation && data.remediation !== 'N/A') {
            let cleanRemediation = data.remediation.replace(/<[^>]*>?/gm, '');
            promptText += `Suggested Remediation:\n${cleanRemediation}\n`;
        }
        
        document.getElementById('agentPromptTextarea').value = promptText;
        
        const modal = new bootstrap.Modal(document.getElementById('agentPromptModal'));
        modal.show();
    } catch (e) {
        console.error('Failed to parse prompt data', e);
        alert('Could not generate prompt data.');
    }
}

function executeCopyPrompt() {
    const textarea = document.getElementById('agentPromptTextarea');
    textarea.select();
    textarea.setSelectionRange(0, 99999); 
    
    try {
        document.execCommand('copy');
        const btn = document.querySelector('#agentPromptModal .btn-primary');
        const originalHtml = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check2"></i> Copied!';
        btn.classList.replace('btn-primary', 'btn-success');
        setTimeout(() => {
            btn.innerHTML = originalHtml;
            btn.classList.replace('btn-success', 'btn-primary');
        }, 2000);
    } catch (err) {
        console.error('Failed to copy text: ', err);
        alert('Failed to copy to clipboard.');
    }
}
</script>
