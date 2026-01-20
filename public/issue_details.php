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
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

    <!-- PrismJS for inline snippet (Coy theme) -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-coy.min.css" rel="stylesheet" />
    <style> 
        /* Override Prism pre margin in cards */
        pre[class*="language-"] { margin: 0; border-radius: 4px; } 
        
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

    <!-- FULL WIDTH HEADER -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb small">
            <li class="breadcrumb-item"><a href="/">Dashboard</a></li>
            <li class="breadcrumb-item"><a href="site.php?id=<?= $page['site_id'] ?>"><?= htmlspecialchars($page['site_name']) ?></a></li>
            <li class="breadcrumb-item"><a href="page.php?id=<?= $page['id'] ?>">Page Report</a></li>
            <li class="breadcrumb-item active" aria-current="page">Details</li>
        </ol>
    </nav>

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
            <div class="card mb-4 shadow-sm" id="instance-<?= $index ?>">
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
                    // Contrast Preview Logic
                    $code = $issue['code'];
                    $fgColor = null;
                    $bgColor = null;
                    $ratio = null;
                    $expected = null;
                    
                    // Parse Context/Detail split
                    $rawContext = $issue['context'];
                    $parts = explode('|||', $rawContext);
                    $htmlSnippet = $parts[0];
                    $failureDetails = $parts[1] ?? $issue['message'];

                    if ($code === 'color-contrast') {
                        if (preg_match('/Foreground color: (#(?:[0-9a-fA-F]{3}){1,2})[^,]*, background color: (#(?:[0-9a-fA-F]{3}){1,2})/i', $failureDetails, $matches)) {
                            $fgColor = $matches[1];
                            $bgColor = $matches[2];
                        }
                        if (preg_match('/contrast (?:ratio )?of ([\d\.]+)/i', $failureDetails, $matches)) {
                            $ratio = $matches[1];
                        }
                        if (preg_match('/expected (?:contrast ratio of )?([\d\.]+)/i', $failureDetails, $matches)) {
                            $expected = $matches[1];
                        }
                    }
                    ?>

                    <!-- Contrast Preview Card -->
                    <?php if ($fgColor && $bgColor): ?>
                    <div class="card mb-4 shadow-sm border-start border-4 border-warning">
                        <div class="card-body">
                            <div class="row align-items-center">
                                <div class="col-md-6">
                                    <label class="text-muted small fw-bold text-uppercase mb-2">Visual Preview</label>
                                    <div class="p-4 border rounded d-flex align-items-center justify-content-center" 
                                            style="background-color: <?= $bgColor ?>; color: <?= $fgColor ?>; min-height: 100px;">
                                        <span class="fs-3 fw-bold">Sample Text</span>
                                    </div>
                                </div>
                                <div class="col-md-6 mt-3 mt-md-0">
                                    <div class="ps-md-3">
                                        <h6 class="text-uppercase text-muted fw-bold small mb-2">Contrast Ratio</h6>
                                        <div class="d-flex align-items-baseline mb-2">
                                            <span class="display-4 fw-bold <?= ($ratio < $expected) ? 'text-danger' : 'text-success' ?>">
                                                <?= $ratio ? $ratio . ':1' : '?' ?>
                                            </span>
                                            <?php if ($expected): ?>
                                                <span class="text-muted ms-2 fs-5">(Target: <?= $expected ?>:1)</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="font-monospace small text-muted">
                                            Foreground: <span class="fw-bold text-dark"><?= $fgColor ?></span><br>
                                            Background: <span class="fw-bold text-dark"><?= $bgColor ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Heading Hierarchy Map -->
                    <?php if ($code === 'heading-order'): ?>
                        <?php
                        // Fetch hierarchy
                        // snippet might be partial, so we pass what we have
                        $hierarchy = \App\HeadingMap::getHierarchy($page['url'], $htmlSnippet);
                        ?>
                        <?php if ($hierarchy): ?>
                        <div class="card mb-4 shadow-sm border-start border-4 border-info">
                            <div class="card-body">
                                <h6 class="text-uppercase text-muted fw-bold small mb-3">Heading Hierarchy Map</h6>
                                <p class="small text-muted mb-3">
                                    The following outline shows the surrounding headings. 
                                    A skipped level (e.g., H2 to H4) disrupts navigation for screen reader users.
                                </p>
                                <div class="bg-light p-3 rounded font-monospace" style="font-size: 0.9rem;">
                                    <?php foreach ($hierarchy as $h): ?>
                                        <?php 
                                            $indent = ($h['level'] - 1) * 20; 
                                            $isTarget = $h['is_target'];
                                            $colorClass = $isTarget ? 'text-danger fw-bold' : 'text-dark';
                                            $bgClass = $isTarget ? 'bg-white border rounded ps-2 pe-2 py-1 shadow-sm' : '';
                                        ?>
                                        <div class="d-flex align-items-center mb-1" style="margin-left: <?= $indent ?>px;">
                                            <span class="badge bg-secondary me-2" style="font-size: 0.7rem;">H<?= $h['level'] ?></span>
                                            <span class="<?= $colorClass ?> <?= $bgClass ?>">
                                                <?php if ($isTarget): ?><i class="bi bi-exclamation-circle-fill me-1"></i><?php endif; ?>
                                                <?= htmlspecialchars($h['text']) ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                    
                    <?php if ($htmlSnippet): ?>
                        <div class="mb-3">
                            <label class="form-label text-muted small text-uppercase fw-bold">Code Snippet</label>
                            <pre><code class="language-html"><?= htmlspecialchars($htmlSnippet) ?></code></pre>
                        </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label text-muted small text-uppercase fw-bold">Selector</label>
                        <div class="input-group">
                            <input type="text" class="form-control font-monospace" value="<?= htmlspecialchars($issue['selector']) ?>" readonly>
                        </div>
                    </div>

                    <div class="d-grid mb-3">
                        <button class="btn btn-outline-dark" type="button" data-bs-toggle="collapse" data-bs-target="#inspect-<?= $index ?>" aria-expanded="false" onclick="loadSource(<?= $index ?>, '<?= urlencode($page['url']) ?>', '<?= $issue['line_number'] ?? 0 ?>', '<?= urlencode($htmlSnippet) ?>')">
                            <i class="bi bi-search me-1"></i> Inspect Issue (Page Source & Visual)
                        </button>
                    </div>

                    <div class="collapse" id="inspect-<?= $index ?>">
                        <div class="card card-body p-0 border-0">
                            <ul class="nav nav-tabs" id="tab-<?= $index ?>" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active" id="source-tab-<?= $index ?>" data-bs-toggle="tab" data-bs-target="#source-<?= $index ?>" type="button" role="tab" onclick="loadSource(<?= $index ?>, '<?= urlencode($page['url']) ?>', '<?= $issue['line_number'] ?? 0 ?>', '<?= urlencode($htmlSnippet) ?>')">
                                        <i class="bi bi-code-slash"></i> Full Page Source
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="visual-tab-<?= $index ?>" data-bs-toggle="tab" data-bs-target="#visual-<?= $index ?>" type="button" role="tab" onclick="loadIframe(<?= $index ?>, '<?= urlencode($page['url']) ?>', '<?= urlencode($issue['selector']) ?>', '<?= $issue['code'] ?>')">
                                        <i class="bi bi-eye"></i> Visual Preview
                                    </button>
                                </li>
                            </ul>
                            <div class="tab-content border-start border-end border-bottom p-3 bg-white" id="tabContent-<?= $index ?>">
                                    <div class="tab-pane fade show active" id="source-<?= $index ?>" role="tabpanel" style="position: relative;">
                                    <div id="loader-source-<?= $index ?>" class="position-absolute top-50 start-50 translate-middle d-none">
                                        <div class="spinner-border text-primary" role="status">
                                            <span class="visually-hidden">Loading...</span>
                                        </div>
                                    </div>
                                    <div class="ratio ratio-16x9">
                                        <iframe id="iframe-source-<?= $index ?>" src="about:blank" title="Page Source" class="border" onload="hideLoader('source', <?= $index ?>)"></iframe>
                                    </div>
                                </div>
                                <div class="tab-pane fade" id="visual-<?= $index ?>" role="tabpanel" style="position: relative;">
                                    <div id="loader-visual-<?= $index ?>" class="position-absolute top-50 start-50 translate-middle d-none">
                                        <div class="spinner-border text-primary" role="status">
                                            <span class="visually-hidden">Loading...</span>
                                        </div>
                                    </div>
                                    <div class="ratio ratio-16x9">
                                        <iframe id="iframe-<?= $index ?>" src="about:blank" title="Visual Preview" class="border" onload="hideLoader('visual', <?= $index ?>)"></iframe>
                                    </div>
                                    <div class="text-center mt-2 small text-muted">
                                        <i class="bi bi-info-circle"></i> Element should be highlighted. <a href="view_in_context.php?url=<?= urlencode($page['url']) ?>&selector=<?= urlencode($issue['selector']) ?>" target="_blank">Open in new tab</a> if restricted.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    

    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js"></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
