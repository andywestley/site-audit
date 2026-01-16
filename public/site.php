<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;
use App\ReportRepository;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$repo = new ReportRepository($db);

$site_id = $_GET['id'] ?? null;
if (!$site_id) die("ID required");

$site = $repo->getSite($site_id);
if (!$site) die("Site not found");

$view = $_GET['view'] ?? 'issues'; // Default to Issues view
$filter = $_GET['filter'] ?? 'scannable';

// --- Logic for ISSUES View (Default) ---
$siteIssues = [];

// Prepare available tags for filter (Fixed: was missing)
$wcagTags = $repo->getUniqueWcagTags($site_id);

// Parse Filter (Handle array or string)
$wcagFilter = $_GET['wcag_filter'] ?? [];
if (is_string($wcagFilter)) $wcagFilter = explode(',', $wcagFilter);

if ($view === 'issues') {
    $siteIssues = $repo->getSiteViolations($site_id, $wcagFilter);
}

// --- Logic for PAGES View ---
$pages = [];
if ($view === 'pages') {
    $pages = $repo->getSitePages($site_id, $filter);
}

// Fetch History for Chart
$historyData = $repo->getSiteHistory($site_id);
// Get Latest for Score (Always use Live Data for consistency with Issues table)
$latestSnapshot = $repo->getLiveSnapshot($site_id);

// --- Current Score ---
$currentStats = $repo->calculateScore($latestSnapshot);
$score = $currentStats['score'];

// Prepare Chart.js Data
$chartLabels = [];
$dataTotal = [];
$dataA = [];
$dataAA = [];
$dataBP = [];
$dataScore = [];

foreach ($historyData as $h) {
    // X Axis: "M d" (Jan 1) or "M d H:i" if needed
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataTotal[] = (int)$h['total_issues'];
    
    // Calculate historical score
    $histStats = $repo->calculateScore($h);
    $dataScore[] = $histStats['score'];
    
    // For chart breakdown, we used strictly matching tags before.
    // Let's use the counts from the calculator to match exactly.
    // The calculator returns 'counts' array with consolidated sums.
    $c = $histStats['counts'];
    $dataA[] = $c['A'];
    $dataAA[] = $c['AA'];
    $dataBP[] = $c['BP'];
}
?>
// Create Label Map for Filters
$tagLabelMap = [];
foreach ($wcagTags as $tag) {
    $tagLabelMap[$tag['value']] = $tag['label'];
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><?= htmlspecialchars($site['name']) ?></h1>
        
        <div>
            <a href="edit_site.php?id=<?= $site_id ?>" class="btn btn-outline-secondary me-1">Settings</a>
            <a href="scan.php?site_id=<?= $site_id ?>" class="btn btn-outline-info me-1" title="Read sitemap to find new pages">Import New Pages</a>
            <button id="queueScan" class="btn btn-warning">Request Manual Scan</button>
            <div class="btn-group ms-2">
                <button type="button" class="btn btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                    Export
                </button>
                <ul class="dropdown-menu">
                    <li><a class="dropdown-menu-item dropdown-item" href="api/export_report.php?id=<?= $site_id ?>">Export Criteria Report (Markdown)</a></li>
                    <li><a class="dropdown-menu-item dropdown-item" href="api/export_statement.php?id=<?= $site_id ?>">Generated Statement (Markdown)</a></li>
                </ul>
            </div>
            <a href="/" class="btn btn-secondary ms-2">Back</a>
        </div>
    </div>

    <!-- OVERVIEW SECTION -->
    <div class="row mb-4">
        <!-- SCORE CARD -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <?php if (($latestSnapshot['total_pages'] ?? 0) > 0): ?>
                        <h5 class="card-title text-muted text-uppercase fs-6">
                            Accessibility Score
                            <a href="#" class="text-muted ms-1" data-bs-toggle="modal" data-bs-target="#scoreExplainerModal"><small><i class="bi bi-info-circle"></i> (?)</small></a>
                        </h5>
                        <?php 
                            $textClass = $score >= 80 ? 'text-success' : ($score >= 50 ? 'text-warning' : 'text-danger'); 
                            $badgeClass = $score >= 80 ? 'bg-success' : ($score >= 50 ? 'bg-warning' : 'bg-danger'); 
                        ?>
                        <div class="display-1 fw-bold my-2 <?= $textClass ?>"><?= $score ?></div>
                        <div>
                            <span class="badge <?= $badgeClass ?> fw-normal fs-6">
                                <?= $score >= 90 ? 'Excellent' : ($score >= 80 ? 'Good' : ($score >= 50 ? 'Needs Work' : 'Critical')) ?>
                            </span>
                        </div>
                    <?php else: ?>
                         <h5 class="card-title text-muted text-uppercase fs-6">Accessibility Score</h5>
                         <div class="display-4 fw-bold my-3 text-secondary opacity-50">--</div>
                         <div><span class="badge bg-secondary fw-normal fs-6">Pending Scan</span></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- BREAKDOWN CARDS -->
        <div class="col-md-9">
            <div class="row g-3 h-100">
                <?php
                // Calculate breakdown from Live Data (latest snapshot)
                $bd = json_decode($latestSnapshot['issue_breakdown'] ?? '{}', true);
                
                // Helper to sum wildcard keys
                $sumTags = function($pattern) use ($bd) {
                    $sum = 0;
                    foreach ($bd as $tag => $count) {
                        if ($pattern === 'wcag2a' && ($tag === 'wcag2a' || $tag === 'wcag21a' || $tag === 'wcag22a')) $sum += $count;
                        if ($pattern === 'wcag2aa' && ($tag === 'wcag2aa' || $tag === 'wcag21aa' || $tag === 'wcag22aa')) $sum += $count;
                        if ($pattern === 'wcag2aaa' && ($tag === 'wcag2aaa' || $tag === 'wcag21aaa' || $tag === 'wcag22aaa')) $sum += $count;
                        if ($pattern === 'best-practice' && $tag === 'best-practice') $sum += $count;
                        if ($pattern === 'section508' && $tag === 'section508') $sum += $count;
                        if ($pattern === 'review-item' && $tag === 'review-item') $sum += $count;
                    }
                    return $sum;
                };

                $countA = $sumTags('wcag2a');
                $countAA = $sumTags('wcag2aa');
                $countBP = $sumTags('best-practice');
                $countAAA = $sumTags('wcag2aaa'); 
                $count508 = $sumTags('section508');
                $countReview = $sumTags('review-item');
                if ($countReview == 0 && isset($bd['review-item'])) $countReview = $bd['review-item'];
                ?>
                
                <div class="col-md-2">
                    <div class="card h-100 border-0 shadow-sm bg-light">
                        <div class="card-body text-center px-1">
                            <h6 class="text-muted text-uppercase small" style="font-size: 0.7rem;">Level A</h6>
                            <div class="display-6 fw-bold text-danger"><?= $countA ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 order-md-last">
                     <div class="card h-100 border-0 shadow-sm bg-warning bg-opacity-10">
                        <div class="card-body text-center px-1">
                            <h6 class="text-muted text-uppercase small" style="font-size: 0.7rem;">Needs Review</h6>
                            <div class="display-6 fw-bold text-warning text-dark"><?= $countReview ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="card h-100 border-0 shadow-sm bg-light">
                        <div class="card-body text-center px-1">
                            <h6 class="text-muted text-uppercase small" style="font-size: 0.7rem;">Level AA</h6>
                            <div class="display-6 fw-bold text-warning text-dark"><?= $countAA ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="card h-100 border-0 shadow-sm bg-light">
                        <div class="card-body text-center px-1">
                            <h6 class="text-muted text-uppercase small" style="font-size: 0.7rem;">Level AAA</h6>
                            <div class="display-6 fw-bold text-primary"><?= $countAAA ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="card h-100 border-0 shadow-sm bg-light">
                        <div class="card-body text-center px-1">
                            <h6 class="text-muted text-uppercase small" style="font-size: 0.7rem;">Section 508</h6>
                            <div class="display-6 fw-bold text-secondary"><?= $count508 ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="card h-100 border-0 shadow-sm bg-light">
                        <div class="card-body text-center px-1">
                            <h6 class="text-muted text-uppercase small" style="font-size: 0.7rem;">Best Practice</h6>
                            <div class="display-6 fw-bold text-success"><?= $countBP ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- EAA / EN 301 549 NOTE -->
    <div class="row mb-3">
        <div class="col-12">
            <div class="alert alert-light border d-flex align-items-center justify-content-between py-2">
                <span class="small text-muted"><i class="bi bi-info-circle me-2"></i><strong>EAA / EN 301 549 Compliance:</strong> This standard maps equivalent to <strong>WCAG 2.1 Level AA</strong>. If you have 0 errors in Level A and AA columns above, you are likely compliant.</span>
            </div>
        </div>
    </div>
    
    <!-- CHART SECTION -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card h-100 shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-muted">Performance Trend</span>
                    <div class="d-flex align-items-center gap-3">
                        <div class="form-check form-check-inline m-0">
                             <input class="form-check-input" type="checkbox" id="toggleScore" checked onchange="toggleDataset(0)">
                             <label class="form-check-label small" for="toggleScore" style="color: #20c997">Score</label>
                        </div>
                        <div class="form-check form-check-inline m-0">
                             <input class="form-check-input" type="checkbox" id="toggleTotal" checked onchange="toggleDataset(1)">
                             <label class="form-check-label small" for="toggleTotal" style="color: #dc3545">Total</label>
                        </div>
                        <div class="form-check form-check-inline m-0 ms-2 border-start ps-2">
                             <input class="form-check-input" type="checkbox" id="toggleA" onchange="toggleDataset(2)">
                             <label class="form-check-label small text-muted" for="toggleA">Level A</label>
                        </div>
                        <div class="form-check form-check-inline m-0">
                             <input class="form-check-input" type="checkbox" id="toggleAA" onchange="toggleDataset(3)">
                             <label class="form-check-label small text-muted" for="toggleAA">Level AA</label>
                        </div>
                        <div class="form-check form-check-inline m-0">
                             <input class="form-check-input" type="checkbox" id="toggleBP" onchange="toggleDataset(4)">
                             <label class="form-check-label small text-muted" for="toggleBP">Best Practice</label>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (!empty($historyData)): ?>
                        <canvas id="complianceChart" style="width: 100%; height: 200px;"></canvas>
                    <?php else: ?>
                        <div class="d-flex align-items-center justify-content-center h-100 text-muted" style="min-height: 200px;">
                            <div class="text-center">
                                <i class="bi bi-bar-chart fs-1 opacity-25"></i>
                                <p class="mb-0 mt-2">Not enough data for trend analysis.</p>
                                <small>Waiting for background worker snapshots...</small>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

        <div class="card-header">
            <ul class="nav nav-tabs card-header-tabs">
                <li class="nav-item">
                    <a class="nav-link <?= $view === 'issues' ? 'active' : '' ?>" href="site.php?id=<?= $site_id ?>&view=issues">Violations</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $view === 'pages' ? 'active' : '' ?>" href="site.php?id=<?= $site_id ?>&view=pages">Pages</a>
                </li>
            </ul>
        </div>

        <?php if ($view === 'issues'): ?>
            <!-- FILTER BAR -->
            <div class="card-header bg-light border-top-0">
                <form method="get" class="row g-2 align-items-center">
                    <input type="hidden" name="id" value="<?= $site['id'] ?>">
                    <input type="hidden" name="view" value="issues">
                    
                    <div class="col-auto">
                        <label class="col-form-label fw-bold">Filter by Tag:</label>
                    </div>
                    <div class="col-auto">
                        <!-- Multi-select Dropdown -->
                        <div class="dropdown">
                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="filterDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                <?php 
                                    $count = count($wcagFilter);
                                    if ($count === 0) echo "All Criteria";
                                    elseif ($count === 1) echo "1 Tag Selected";
                                    else echo "$count Tags Selected";
                                ?>
                            </button>
                            <div class="dropdown-menu p-3" aria-labelledby="filterDropdown" style="min-width: 300px; max-height: 400px; overflow-y: auto;">
                                <h6 class="dropdown-header">Select Tags</h6>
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
                                    <a href="site.php?id=<?= $site['id'] ?>&view=issues" class="btn btn-sm btn-light">Reset</a>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <?php if(!empty($wcagFilter)): ?>
                        <div class="col-auto">
                            <?php foreach($wcagFilter as $f): ?>
                                <span class="badge bg-secondary me-1"><?= htmlspecialchars($tagLabelMap[$f] ?? $f) ?> <a href="#" onclick="this.parentNode.remove(); document.forms[0].submit(); return false;" class="text-white text-decoration-none ms-1">&times;</a></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </form>
            </div>

            <!-- ISSUES VIEW -->
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Violation</th>
                            <th>Tags</th>
                            <th class="text-center">Pages Affected</th>
                            <th class="text-center">Total Instances</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($siteIssues) > 0): ?>
                            <?php foreach ($siteIssues as $issue): ?>
                            <tr>
                                <td>
                                    <?php
                                    // 1. Pre-process tags to find SC numbers and filter list
                                    $tags = !empty($issue['wcag_criteria']) ? explode(',', $issue['wcag_criteria']) : [];
                                    $scNumbers = [];
                                    $displayTags = [];
                                    $seen = [];

                                    foreach ($tags as $t) {
                                        $t = trim($t);
                                        if (empty($t) || in_array($t, $seen)) continue;
                                        $seen[] = $t;

                                        // Check for SC tags (wcag111 -> 1.1.1)
                                        if (preg_match('/^wcag(\d)(\d)(\d)$/', $t, $matches)) {
                                            $scNumbers[] = "{$matches[1]}.{$matches[2]}.{$matches[3]}";
                                        } else {
                                            // Keep other tags for badges
                                            $displayTags[] = $t;
                                        }
                                    }
                                    ?>
                                    
                                    <!-- Violation Title + SC -->
                                    <div class="fw-bold text-danger">
                                        <?= htmlspecialchars($issue['message']) ?>
                                        <?php if (!empty($scNumbers)): ?>
                                            <span class="text-muted small fw-normal ms-2">
                                                (WCAG <?= implode(', ', $scNumbers) ?>)
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <small class="text-muted font-monospace"><?= htmlspecialchars($issue['code']) ?></small>
                                </td>
                                <td>
                                    <?php 
                                    // 2. Render simplified badges
                                    if (!empty($displayTags)) {
                                        foreach($displayTags as $t) {
                                            $label = $t;
                                            $badgeClass = 'bg-secondary';
                                            
                                            // Map to readable labels and colors
                                            if (str_contains($t, 'wcag')) {
                                                // 1. Identify Version for Label
                                                $ver = '2.0';
                                                if (str_contains($t, '21')) $ver = '2.1';
                                                if (str_contains($t, '22')) $ver = '2.2';
                                                
                                                // 2. Identify Level
                                                // Check AAA first (longest match)
                                                if (str_ends_with($t, 'aaa')) {
                                                    $label = "WCAG $ver AAA";
                                                    $badgeClass = 'bg-primary';
                                                } elseif (str_ends_with($t, 'aa')) {
                                                    $label = "WCAG $ver AA";
                                                    $badgeClass = 'bg-warning text-dark';
                                                } elseif (str_ends_with($t, 'a')) { 
                                                    // This handles wcag2a, wcag21a, wcag22a correctly now
                                                    $label = "WCAG $ver A";
                                                    $badgeClass = 'bg-danger';
                                                } else {
                                                    // Skip specific SC tags that somehow got here (though filtered above)
                                                    continue; 
                                                }
                                                // Remove "Level " from label to check my previous logic? 
                                                // I'm explicitly setting full label now: "WCAG 2.1 A"
                                                // User wanted "WCAG A"? 
                                                // User's previous request: "show specific WCAG criteria in the title and simplified badges"
                                                // Let's standardise on "Level A", "Level AA" or "WCAG A"?
                                                // The mock showed "Level A". Let's stick to "Level X" but maybe add version if distinct?
                                                // Actually, "Level A" is cleaner if we assume 2.1 is standard.
                                                // Let's just use "Level A" / "Level AA" to match the breakdown cards.
                                                
                                                $levelName = substr($label, strrpos($label, ' ')+1); // Expects "A", "AA", "AAA"
                                                $label = "Level $levelName"; // "Level A"

                                            } elseif ($t === 'best-practice') {
                                                $label = 'Best Practice';
                                                $badgeClass = 'bg-success';
                                            } elseif ($t === 'section508') {
                                                $label = 'Section 508';
                                                $badgeClass = 'bg-secondary';
                                            } elseif ($t === 'review-item') {
                                                $label = 'Needs Review';
                                                $badgeClass = 'bg-warning text-dark border border-dark';
                                            } elseif (str_starts_with($t, 'cat.')) {
                                                // Skip categories in main list? Or keep them grey?
                                                // User list was: WCAG A/AA/AAA, 508, BP, Needs Review.
                                                // Let's Skip categories to keep it clean as requested "lozenges to be [List]"
                                                continue;
                                            }

                                            echo "<span class=\"badge $badgeClass me-1\">" . htmlspecialchars($label) . "</span>";
                                        }
                                    } else {
                                        echo '<span class="text-muted">-</span>';
                                    }
                                    ?>
                                </td>
                                <td class="text-center"><span class="badge bg-light text-dark border"><?= $issue['page_count'] ?></span></td>
                                <td class="text-center"><span class="badge bg-light text-dark border"><?= $issue['total_count'] ?></span></td>
                                <td>
                                    <a href="site_issue.php?site_id=<?= $site_id ?>&code=<?= $issue['code'] ?>" class="btn btn-sm btn-outline-primary">View Pages</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="5" class="text-center py-5 text-success">No violations found! Great job.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($view === 'pages'): ?>
            <!-- PAGES VIEW -->
            <div class="card-header bg-light border-top-0">
                <form method="get" action="site.php" class="d-flex align-items-center">
                    <input type="hidden" name="id" value="<?= $site_id ?>">
                    <input type="hidden" name="view" value="pages">
                    <span class="me-3 fw-bold">Filter:</span>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="filter" id="filterScannable" value="scannable" <?= $filter === 'scannable' ? 'checked' : '' ?> onchange="this.form.submit()">
                        <label class="form-check-label" for="filterScannable">Scannable Pages</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="filter" id="filterAll" value="all" <?= $filter === 'all' ? 'checked' : '' ?> onchange="this.form.submit()">
                        <label class="form-check-label" for="filterAll">All Pages (Include Excluded)</label>
                    </div>
                </form>
            </div>
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>URL</th>
                            <th>Status</th>
                            <th>Issues</th>
                            <th>Last Checked</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($pages) > 0): ?>
                            <?php foreach ($pages as $page): ?>
                            <tr>
                                <td><?= $page['id'] ?></td>
                                <td>
                                    <a href="page.php?id=<?= $page['id'] ?>" class="text-decoration-none fw-bold">
                                        <?= htmlspecialchars($page['url']) ?>
                                    </a>
                                </td>
                                <td>
                                    <?php if ($page['status'] === 'scanned'): ?>
                                        <span class="badge bg-success">Scanned</span>
                                    <?php elseif($page['status'] === 'queued'): ?>
                                        <span class="badge bg-primary">Queued</span>
                                    <?php elseif($page['status'] === 'processing'): ?>
                                        <span class="badge bg-info blink">Processing</span>
                                    <?php elseif($page['status'] === 'error'): ?>
                                        <span class="badge bg-danger">Error</span>
                                    <?php elseif($page['status'] === 'excluded'): ?>
                                        <span class="badge bg-secondary">Excluded</span>
                                    <?php elseif($page['status'] === 'unscannable'): ?>
                                        <span class="badge bg-warning text-dark">Unscannable</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><?= htmlspecialchars($page['status']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($page['status'] === 'scanned'): ?>
                                        <a href="page.php?id=<?= $page['id'] ?>" class="badge rounded-pill <?= $page['issue_count'] > 0 ? 'bg-danger' : 'bg-success' ?> text-decoration-none">
                                            <?= $page['issue_count'] ?> Issues
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $page['last_checked'] ? htmlspecialchars($page['last_checked']) : '<span class="text-muted">Never</span>' ?></td>
                                <td>
                                    <a href="page.php?id=<?= $page['id'] ?>" class="btn btn-sm btn-outline-primary">Details</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">No pages found matching this filter.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script type="text/javascript">
        <?php if (!empty($historyData)): ?>
        const ctx = document.getElementById('complianceChart').getContext('2d');
        const chart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?= json_encode($chartLabels) ?>,
                datasets: [
                    {
                        label: 'Accessibility Score',
                        data: <?= json_encode($dataScore) ?>,
                        borderColor: '#20c997',
                        backgroundColor: 'rgba(32, 201, 151, 0.1)',
                        tension: 0.4,
                        yAxisID: 'y1',
                        borderWidth: 3,
                        pointRadius: 0,
                        pointHoverRadius: 6
                    },
                    {
                        label: 'Total Issues',
                        data: <?= json_encode($dataTotal) ?>,
                        borderColor: '#212529',
                        backgroundColor: 'rgba(33, 37, 41, 0.05)',
                        tension: 0.4,
                        yAxisID: 'y',
                        fill: true
                    },
                    {
                        label: 'Level A',
                        data: <?= json_encode($dataA) ?>,
                        borderColor: '#dc3545',
                        borderDash: [],
                        tension: 0.4,
                        hidden: false,
                         yAxisID: 'y'
                    },
                    {
                        label: 'Level AA',
                        data: <?= json_encode($dataAA) ?>,
                        borderColor: '#ffc107',
                        borderDash: [],
                        tension: 0.4,
                        hidden: false,
                         yAxisID: 'y'
                    },
                    {
                        label: 'Best Practice',
                        data: <?= json_encode($dataBP) ?>,
                        borderColor: '#198754',
                        borderDash: [2, 2],
                        tension: 0.4,
                        hidden: false,
                         yAxisID: 'y'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }, // HIDE DEFAULT LEGEND
                    tooltip: { mode: 'index', intersect: false }
                },
                scales: {
                    y: { 
                        type: 'linear',
                        display: true,
                        position: 'left',
                        beginAtZero: true, 
                        grid: { borderDash: [2, 2] },
                        title: { display: true, text: 'Issues' }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        min: 0,
                        max: 100,
                        grid: { display: false },
                        title: { display: true, text: 'Score' }
                    },
                    x: { grid: { display: false } }
                }
            }
        });

        // Function to toggle datasets via checkboxes
        function toggleDataset(index) {
            const isVisible = chart.isDatasetVisible(index);
            if (isVisible) {
                chart.hide(index);
            } else {
                chart.show(index);
            }
        }
        <?php endif; ?>

        // Re-scan Site (Queue Background Scan)
        document.getElementById('queueScan').addEventListener('click', function() {
            if (!confirm('This will reset all pages to "queued" and the background worker will re-scan them. Continue?')) return;

            this.disabled = true;
            this.textContent = 'Queuing...';

            fetch('api/queue_scan.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ site_id: <?= $site_id ?> })
            })
            .then(async response => {
                const isJson = response.headers.get('content-type')?.includes('application/json');
                const data = isJson ? await response.json() : null;
                const text = !isJson ? await response.text() : '';

                if (!response.ok) {
                    const error = (data && data.error) || text || response.statusText;
                    throw new Error(`API Error (${response.status}): ${error}`);
                }

                if (!data && text) {
                     // Response was 200 OK but not JSON?
                     throw new Error(`Invalid Response: ${text.substring(0, 100)}...`);
                }

                if (data.success) {
                    alert('Manual scan requested! Pages have been added to the queue.');
                    location.reload();
                } else {
                    throw new Error(data.error || 'Unknown server error');
                }
            })
            .catch(error => {
                if (window.Logger) window.Logger.error('Failed to queue scan', {error: error.toString()});
                console.error(error);
                // alert('DEBUG ERROR: ' + error.message);
                
                // Remove existing error box if any
                const existingInfo = document.getElementById('scan-error-debug');
                if (existingInfo) existingInfo.remove();

                // Create a copyable error box
                const debugDiv = document.createElement('div');
                debugDiv.id = 'scan-error-debug';
                debugDiv.className = 'mt-2';
                debugDiv.innerHTML = `
                    <div class="alert alert-danger">
                        <strong>Scan Request Failed:</strong><br>
                        <textarea class="form-control mt-1" rows="3" readonly style="font-family: monospace; font-size: 0.85rem;">${error.message}</textarea>
                        <div class="mt-1 small text-muted">Please copy the error above and share it with support.</div>
                    </div>
                `;
                
                // Append after the button container (or find button)
                const btn = document.getElementById('queueScan');
                btn.parentNode.appendChild(debugDiv); // btn is inside a div? check layout.
                // Layout: <div class="btn-group"> ... <button id="queueScan">
                // Actually button is: <button id="queueScan" ...>Request Manual Scan</button>
                // It is inside <div>...</div> in header.
                
                this.disabled = false;
                this.textContent = 'Request Manual Scan';
            });
        });
    </script>

    <!-- Score Explainer Modal -->
    <div class="modal fade" id="scoreExplainerModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">How is this calculated?</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>The <strong>Accessibility Score (0-100)</strong> is based on the <em>density</em> of issues relative to the size of your site.</p>
                    
                    <h6>Current Stats:</h6>
                    <ul>
                        <li>Total Scanned Pages: <strong><?= $latestSnapshot['total_pages'] ?? 0 ?></strong></li>
                        <li>Weighted Issues: <strong><?= number_format($currentStats['weighted'], 1) ?></strong></li>
                    </ul>

                    <div class="alert alert-light border">
                        <small class="d-block text-muted text-uppercase fw-bold mb-1">Formula</small>
                        <code>100 - ( (Weighted Issues / Pages) × 6 )</code>
                    </div>

                    <p class="small text-muted">
                        <strong>Weights:</strong> Level A (3.0), Level AA (1.5), Level AAA (0.5), Best Practice (0.1), Needs Review (0.1).<br>
                        <em>A perfect score requires 0 weighted issues. The score drops as the density of errors per page increases.</em>
                    </p>
                </div>
            </div>
        </div>
    </div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

