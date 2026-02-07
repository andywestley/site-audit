<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;
use App\ReportRepository;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$repo = new ReportRepository($db);

$page_id = $_GET['page_id'] ?? null;
$code = $_GET['code'] ?? null;

if (!$page_id || !$code) die("Page ID and Issue Code required");

// Fetch Page Info
$page = $repo->getPage($page_id);

if (!$page) die("Page not found");

// Fetch Issues
$issues = $repo->getIssueInstances($page_id, $code);

if (count($issues) === 0) die("No issues found for this code.");

$firstIssue = $issues[0];
$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $page['site_name'], 'url' => "site.php?id=" . $page['site_id']],
    ['label' => 'Page Report', 'url' => "page.php?id=" . $page['id']],
    ['label' => 'Issue Details']
];

require_once __DIR__ . '/includes/header.php';
?>

    <!-- PrismJS for inline snippet (Coy theme) -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-coy.min.css" rel="stylesheet" />
    <style> 
        /* Override Prism pre margin in cards */
        pre[class*="language-"] { 
            margin: 0; 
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
                iframe.src = 'view_in_context.php?url=' + urlEncoded + '&selector=' + selectorEncoded + '&code=' + code;
            }
        };
        
        window.loadSource = function(index, urlEncoded, lineNumber, snippetEncoded) {
            const iframe = document.getElementById('iframe-source-' + index);
            if (iframe && iframe.src === 'about:blank') {
                showLoader('source', index);
                iframe.src = 'view_in_context.php?mode=source&url=' + urlEncoded + '&line=' + lineNumber + '&snippet=' + snippetEncoded;
            }
        };
    </script>

    <div class="mb-4">
        <h1 class="h4 mb-2"><?= htmlspecialchars($firstIssue['message']) ?></h1>
        <a href="<?= htmlspecialchars($page['url']) ?>" target="_blank" class="text-break text-decoration-none fw-bold small text-muted">
            <?= htmlspecialchars($page['url']) ?> <i class="bi bi-box-arrow-up-right small ms-1"></i>
        </a>
    </div>

    <div class="row">
        <!-- LEFT COLUMN: Metadata & TOC (Sticky) -->
        <div class="col-lg-4">
            <div class="sticky-sidebar pe-lg-3 mb-4">
                
                <div class="card bg-light border-0 mb-3">
                    <div class="card-body py-3">
                        <?php if (!empty($firstIssue['wcag_criteria'])): ?>
                            <small class="text-muted fw-bold text-uppercase me-2 d-block mb-2">Tags</small>
                            <div>
                            <?php 
                                $tags = explode(',', $firstIssue['wcag_criteria']); 
                                foreach ($tags as $t) {
                                    $t = trim($t);
                                    if (empty($t)) continue;

                                    $label = $t;
                                    $badgeClass = 'bg-secondary';
                                    
                                    // Map to readable labels and colors
                                    if (str_contains($t, 'wcag')) {
                                        $ver = str_contains($t, '21') ? '2.1' : (str_contains($t, '22') ? '2.2' : '2.0');
                                        if (str_ends_with($t, 'aaa')) { $label = "Level AAA"; $badgeClass = 'bg-primary'; }
                                        elseif (str_ends_with($t, 'aa')) { $label = "Level AA"; $badgeClass = 'bg-warning text-dark'; }
                                        elseif (str_ends_with($t, 'a')) { $label = "Level A"; $badgeClass = 'bg-danger'; }
                                    } elseif ($t === 'best-practice') { $label = 'Best Practice'; $badgeClass = 'bg-success'; }
                                    elseif ($t === 'section508') { $label = 'Section 508'; }
                                    elseif ($t === 'review-item') { $label = 'Needs Review'; $badgeClass = 'bg-warning text-dark border border-dark'; }
                                    
                                    echo '<span class="badge ' . $badgeClass . ' me-1 mb-1">' . htmlspecialchars($label) . '</span>';
                                }
                            ?>
                            </div>
                        <?php else: ?>
                            <span class="text-muted small">No tags available.</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="mb-3">
                     <a href="https://dequeuniversity.com/rules/axe/4.8/<?= htmlspecialchars($code) ?>" target="_blank" class="btn btn-info text-white w-100 text-start">
                        <i class="bi bi-info-circle me-2"></i> Fix Advice (Deque University)
                    </a>
                </div>
                
                <p class="text-muted small mb-4">
                    Found <strong><?= count($issues) ?></strong> instances on this page.
                </p>

                <!-- Table of Contents -->
                <h6 class="text-uppercase text-muted fw-bold small mb-2">Instances</h6>
                <div class="list-group list-group-flush border rounded overflow-auto" style="max-height: 400px;">
                    <?php foreach ($issues as $idx => $iss): ?>
                        <a href="#instance-<?= $idx ?>" class="list-group-item list-group-item-action py-2">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="fw-bold small">Instance #<?= $idx + 1 ?></span>
                                <?php if (!empty($iss['line_number'])): ?>
                                    <span class="badge bg-light text-dark border">Line <?= $iss['line_number'] ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="text-truncate small text-muted font-monospace mt-1" title="<?= htmlspecialchars($iss['selector']) ?>">
                                <?= htmlspecialchars($iss['selector']) ?>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>

            </div>
        </div>

        <!-- RIGHT COLUMN: Instance Cards -->
        <div class="col-lg-8">
            <?php foreach ($issues as $index => $issue): ?>
            <div class="card mb-4" id="instance-<?= $index ?>">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Instance #<?= $index + 1 ?></h5>
                    <?php if (!empty($issue['line_number'])): ?>
                        <span class="badge bg-primary">Line <?= $issue['line_number'] ?></span>
                    <?php else: ?>
                        <span class="badge bg-secondary">Line Unknown</span>
                    <?php endif; ?>
                </div>
                <div class="card-body">

                    <?php 
                    // Prepare Variables for Partial
                    // Reflow Paths
                    $mobilePath = "data/screenshots/pages/{$page['id']}/mobile.jpg";
                    if (!file_exists(__DIR__ . '/data/screenshots/pages/' . $page['id'] . '/mobile.jpg')) $mobilePath = null;
                    
                    // Spacing Paths
                    $spacingPath = "data/screenshots/pages/{$page['id']}/spacing.jpg";
                    $desktopPath = "data/screenshots/pages/{$page['id']}/desktop.jpg";
                    if (!file_exists(__DIR__ . '/data/screenshots/pages/' . $page['id'] . '/spacing.jpg')) $spacingPath = null;
                    if (!file_exists(__DIR__ . '/data/screenshots/pages/' . $page['id'] . '/desktop.jpg')) $desktopPath = null;

                    // Render Partial
                    $url = $page['url'];
                    $screenshotPath = $desktopPath; // Default for bounding box
                    $extraScreenshots = [
                        'mobile' => $mobilePath,
                        'spacing' => $spacingPath,
                        'desktop' => $desktopPath
                    ];
                    $uniqueId = $index;

                    require __DIR__ . '/includes/issue_card_visuals.php';
                    ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    

    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js"></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
