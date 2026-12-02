<?php
/**
 * Insights Detail Page.
 *
 * Detailed view for a specific insight, including rationale 
 * and suggested remediations.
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
    abort404("Page ID is required.", "Page Not Specified", "bi-file-earmark-x");
}

// Fetch Page Details
$page = $repo->getPage($page_id);
if (!$page) {
    abort404("The page record with ID #{$page_id} could not be found.", "Page Not Found", "bi-file-earmark-x");
}

// Fetch the main site for breadcrumbs
$site = $repo->getSite($page['site_id']);
if (!$site) {
    abort404("The site associated with this page could not be found.", "Site Not Found", "bi-globe");
}

// Fetch Lighthouse issues specifically
$violationRepo = new \App\ViolationRepository($db);
$lighthouseIssues = $violationRepo->getLighthouseIssuesForPage((int)$page_id);

// Fetch Scan History for Trend
$scanHistory = $repo->getPageScanHistory($page_id);
if (!empty($scanHistory)) {
    $compLabels = array_map(fn($h) => date('M j', strtotime($h['created_at'])), array_reverse($scanHistory));
    $perfData = array_reverse(array_map(fn($h) => (int)($h['lighthouse_perf'] ?? 0), $scanHistory));
    $bpData = array_reverse(array_map(fn($h) => (int)($h['lighthouse_bp'] ?? 0), $scanHistory));
    $seoData = array_reverse(array_map(fn($h) => (int)($h['lighthouse_seo'] ?? 0), $scanHistory));
    
    $compDatasets = [
        ['label' => 'Performance', 'data' => $perfData, 'borderColor' => '#0cce6b', 'tension' => 0.4, 'fill' => false],
        ['label' => 'Best Practices', 'data' => $bpData, 'borderColor' => '#ffa400', 'tension' => 0.4, 'fill' => false],
        ['label' => 'SEO', 'data' => $seoData, 'borderColor' => '#ff4e42', 'tension' => 0.4, 'fill' => false]
    ];
}

// Separate the metric issue from the audit issues
$metrics = [];
$audits = [];
foreach ($lighthouseIssues as $iss) {
    if ($iss['code'] === 'METRIC_LIGHTHOUSE') {
        $metrics = json_decode($iss['message'], true);
    } elseif ($iss['status'] === 'active' || $iss['status'] === 'needs_review') {
        $audits[] = $iss;
    }
}

// Fallback to page columns if metric record is missing
if (empty($metrics)) {
    $metrics = [
        'performance' => $page['lighthouse_perf'],
        'bestPractices' => $page['lighthouse_bp'],
        'seo' => $page['lighthouse_seo']
    ];
}

// Group audits by Category and then by Level
$categories = [
    'Performance' => ['page' => [], 'element' => []],
    'Best Practices' => ['page' => [], 'element' => []],
    'SEO' => ['page' => [], 'element' => []]
];

foreach ($audits as $a) {
    $tagStr = $a['wcag_criteria'] ?? '';
    
    // Determine Level
    $level = 'page';
    if (strpos($tagStr, 'level-element') !== false) $level = 'element';
    
    // Determine Category
    $foundCat = false;
    foreach (array_keys($categories) as $catName) {
        if (strpos($tagStr, $catName) !== false) {
            $categories[$catName][$level][] = $a;
            $foundCat = true;
            break;
        }
    }
    
    // Fallback if no specific category found in tags (shouldn't happen with new scans)
    if (!$foundCat) {
        // Simple heuristic for legacy data
        if (($a['group'] ?? '') === 'load-opportunity' || (strpos($a['message'], 'savings') !== false)) {
            $categories['Performance'][$level][] = $a;
        } else {
            $categories['Best Practices'][$level][] = $a;
        }
    }
}

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name'], 'url' => "/site/" . $site['id'] . "/"],
    ['label' => 'Best Practice Insights', 'url' => "/site/" . $site['id'] . "/insights/"],
    ['label' => 'Lighthouse Report']
];

$site_id = (int)$site['id'];
$view = 'insights';

require_once __DIR__ . '/../../includes/header.php';

// Helper for Gauge Color
    function getScoreColor($score) {
        if ($score >= 90) return 'text-success';
        if ($score >= 50) return 'text-warning';
        return 'text-danger';
    }

    function getScoreBackground($score) {
        if ($score >= 90) return 'bg-success';
        if ($score >= 50) return 'bg-warning text-dark';
        return 'bg-danger';
    }
?>

<style>
    .metric-card {
        border: none;
        border-radius: 12px;
        transition: transform 0.2s;
    }
    .metric-card:hover {
        transform: translateY(-2px);
    }
    .lab-data-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1.5rem;
    }
    .lab-item {
        padding: 1rem;
        border-bottom: 2px solid #f8f9fa;
    }
    .lab-item:last-child {
        border-bottom: none;
    }
    .audit-group-header {
        font-weight: 700;
        text-transform: uppercase;
        font-size: 0.85rem;
        letter-spacing: 0.05rem;
        color: #6c757d;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    .audit-card {
        border-radius: 8px;
        margin-bottom: 1rem;
        border: 1px solid #edf2f7;
    }
    .audit-card-header {
        cursor: pointer;
        padding: 1rem;
        background: #fff;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .audit-card-content {
        padding: 0 1rem 1rem 1rem;
        color: #4a5568;
        font-size: 0.9rem;
    }
</style>

    <!-- Header -->
<?php 
$view = 'insights';
$title = htmlspecialchars($site['name']);
$subtitle = "Page: " . htmlspecialchars(formatUrlPath($page['url'], $page['base_url']));

ob_start();
?>
<?php
$hasLighthouseSnapshot = file_exists(__DIR__ . '/../../../data/lighthouse/' . (int)$page['id'] . '.json.gz');
?>
<div class="d-flex gap-2">
    <a href="/site/<?= $site['id'] ?>/insights/" class="btn btn-secondary shadow-sm">Back to Insights</a>
    
    <div class="btn-group">
        <button type="button" class="btn btn-outline-primary dropdown-toggle shadow-sm" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-download me-1"></i> Export Lighthouse
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="min-width: 290px;">
            <li><span class="dropdown-header text-uppercase extra-small fw-bold">Standard Formats</span></li>
            <li><a class="dropdown-item" href="/api/export_lighthouse.php?page_id=<?= (int)$page['id'] ?>&format=html" target="_blank"><i class="bi bi-browser-chrome text-primary me-2"></i>Interactive HTML Report</a></li>
            <li><a class="dropdown-item" href="/api/export_lighthouse.php?page_id=<?= (int)$page['id'] ?>&format=html&download=1"><i class="bi bi-filetype-html text-danger me-2"></i>Download HTML (.html)</a></li>
            <li><a class="dropdown-item" href="/api/export_lighthouse.php?page_id=<?= (int)$page['id'] ?>&format=json&download=1"><i class="bi bi-filetype-json text-info me-2"></i>Download Results (.json)</a></li>
            <li><a class="dropdown-item" href="/api/export_lighthouse.php?page_id=<?= (int)$page['id'] ?>&format=csv&download=1"><i class="bi bi-filetype-csv text-success me-2"></i>Download Summary (.csv)</a></li>
            <li><hr class="dropdown-divider"></li>
            <li class="px-3 py-1 text-muted extra-small" style="font-size: 0.8rem; line-height: 1.35;">
                <i class="bi bi-info-circle me-1"></i> <strong>Snapshot Notice:</strong> Raw engine export. Excludes manual status overrides and local remediations in Site Audit.
            </li>
        </ul>
    </div>

    <div class="btn-group">
        <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
           Actions
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
            <li><a class="dropdown-item" href="/site/<?= $site['id'] ?>/pages/<?= $page['id'] ?>/"><i class="bi bi-file-earmark-medical me-2"></i>View Page Accessibility</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><h6 class="dropdown-header">External Tools</h6></li>
            <li><a href="https://pagespeed.web.dev/report?url=<?= urlencode($page['url']) ?>" target="_blank" class="dropdown-item"><i class="bi bi-speedometer2 me-2"></i>PageSpeed Insights</a></li>
        </ul>
    </div>
</div>
<?php
$rightContent = ob_get_clean();
require __DIR__ . '/../../views/section_header.php'; 
?>

    <!-- Dashboard Cards -->
    <div class="row g-3 mb-4">
        <?php 
        $dashboardItems = [
            ['label' => 'Performance', 'score' => (int)($metrics['performance']['score'] ?? 0)],
            ['label' => 'Best Practices', 'score' => (int)($metrics['bestPractices']['score'] ?? 0)],
            ['label' => 'SEO', 'score' => (int)($metrics['seo']['score'] ?? 0)]
        ];
        foreach ($dashboardItems as $item): 
            $s = $item['score'];
        ?>
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small"><?= $item['label'] ?></h6>
                    <div class="display-4 fw-bold my-2 <?= getScoreColor($s) ?>"><?= $s ?></div>
                    <div>
                        <span class="badge <?= getScoreBackground($s) ?>"><?= $s >= 90 ? 'High' : ($s >= 50 ? 'Average' : 'Poor') ?></span>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>

        <!-- 4th Card: Lab Metrics Summary -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0 border-start border-4 border-info">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">LCP Metric</h6>
                    <div class="fs-2 fw-bold text-dark my-1"><?= htmlspecialchars($metrics['performance']['metrics']['largest-contentful-paint']['displayValue'] ?? '-') ?></div>
                    <small class="text-muted">Largest Contentful Paint</small>
                </div>
            </div>
        </div>
    </div>

<!-- Lab Data / Core Web Vitals -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom-0 pt-4 px-4">
                <h5 class="mb-0 fw-bold"><i class="bi bi-speedometer2 me-2"></i>Lab Data</h5>
                <p class="text-muted small mb-0">Real-time performance metrics captured during the scan.</p>
            </div>
            <div class="card-body p-4">
                <div class="row g-4">
                    <div class="col-md-4 col-sm-6">
                        <div class="p-3 bg-light rounded-3 h-100">
                            <div class="small fw-bold text-muted text-uppercase mb-1">First Contentful Paint</div>
                            <div class="fs-3 fw-bold"><?= $metrics['fcp'] ?? '-' ?></div>
                        </div>
                    </div>
                    <div class="col-md-4 col-sm-6">
                        <div class="p-3 bg-light rounded-3 h-100">
                            <div class="small fw-bold text-muted text-uppercase mb-1">Largest Contentful Paint</div>
                            <div class="fs-3 fw-bold"><?= $metrics['lcp'] ?? '-' ?></div>
                        </div>
                    </div>
                    <div class="col-md-4 col-sm-6">
                        <div class="p-3 bg-light rounded-3 h-100">
                            <div class="small fw-bold text-muted text-uppercase mb-1">Speed Index</div>
                            <div class="fs-3 fw-bold"><?= $metrics['si'] ?? '-' ?></div>
                        </div>
                    </div>
                    <div class="col-md-4 col-sm-6">
                        <div class="p-3 bg-light rounded-3 h-100">
                            <div class="small fw-bold text-muted text-uppercase mb-1">Total Blocking Time</div>
                            <div class="fs-3 fw-bold"><?= $metrics['tbt'] ?? '-' ?></div>
                        </div>
                    </div>
                    <div class="col-md-4 col-sm-6">
                        <div class="p-3 bg-light rounded-3 h-100">
                            <div class="small fw-bold text-muted text-uppercase mb-1">Cumulative Layout Shift</div>
                            <div class="fs-3 fw-bold"><?= $metrics['cls'] ?? '-' ?></div>
                        </div>
                    </div>
                    <div class="col-md-4 col-sm-6">
                        <div class="p-3 bg-light rounded-3 h-100 d-flex flex-column justify-content-center align-items-center text-center">
                            <i class="bi bi-info-circle text-muted fs-4 mb-1"></i>
                            <div class="small text-muted">Metrics simulate a high-end mobile/desktop device.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <?php foreach ($categories as $catName => $levels): 
        $totalIssues = count($levels['page']) + count($levels['element']);
        $metricsKey = lcfirst(str_replace(' ', '', $catName));
        if ($totalIssues === 0 && ($metrics[$metricsKey] ?? 0) >= 90) continue;
    ?>
    <div class="col-12 mb-5">
        <div class="d-flex align-items-center gap-3 mb-3 border-bottom pb-2">
            <h4 class="mb-0 fw-bold"><?= $catName ?></h4>
            <span class="badge <?= getScoreBackground($metrics[$metricsKey] ?? 0) ?> rounded-pill fs-6 px-3">
                Score: <?= $metrics[$metricsKey] ?? 0 ?>
            </span>
        </div>

        <div class="row">
            <!-- Page-level Issues -->
            <div class="col-lg-6 mb-4">
                <div class="audit-group-header">
                    <i class="bi bi-file-earmark-text text-primary"></i> Page-level Insights
                </div>
                <?php if (empty($levels['page'])): ?>
                    <div class="text-muted small p-3 bg-light rounded-3 border-dashed">No page-level issues found in this category.</div>
                <?php else: foreach ($levels['page'] as $a): ?>
                    <div class="audit-card shadow-sm border-start border-4 border-<?= getLighthouseClass($a['score'] < 0.5 ? 0 : 50) ?>">
                        <div class="audit-card-header" data-bs-toggle="collapse" data-bs-target="#audit-<?= $a['id'] ?>">
                            <div class="d-flex align-items-center gap-2">
                                <span class="fw-bold"><?= htmlspecialchars($a['message'] ?? $a['code']) ?></span>
                            </div>
                            <span class="badge bg-light text-dark border small"><?= htmlspecialchars($a['code']) ?></span>
                        </div>
                        <div id="audit-<?= $a['id'] ?>" class="collapse">
                            <div class="audit-card-content">
                                <?php 
                                    $parts = explode('|||', $a['context'] ?? '');
                                    echo htmlspecialchars($parts[2] ?? ($parts[0] ?? ''));
                                ?>
                                <div class="mt-2">
                                    <a href="https://developer.chrome.com/docs/lighthouse/<?= strtolower(str_replace(' ', '-', $catName)) ?>/<?= str_replace('-', '_', $a['code']) ?>/" target="_blank" class="text-primary small text-decoration-none">Learn more <i class="bi bi-box-arrow-up-right"></i></a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <!-- Element-level Issues -->
            <div class="col-lg-6 mb-4">
                <div class="audit-group-header">
                    <i class="bi bi-layers text-info"></i> Element-level Instances
                </div>
                <?php 
                if (empty($levels['element'])): ?>
                    <div class="text-muted small p-3 bg-light rounded-3 border-dashed">No specific element failures found in this category.</div>
                <?php else: 
                    // Group instances by code
                    $groupedElement = [];
                    foreach ($levels['element'] as $a) {
                        $groupedElement[$a['code']][] = $a;
                    }
                    foreach ($groupedElement as $code => $instances): 
                        $first = $instances[0];
                ?>
                    <div class="audit-card shadow-sm border-start border-4 border-<?= getLighthouseClass($first['score'] < 0.5 ? 0 : 50) ?>">
                        <div class="audit-card-header" data-bs-toggle="collapse" data-bs-target="#audit-<?= $first['id'] ?>">
                            <div class="d-flex align-items-center gap-2">
                                <span class="fw-bold"><?= htmlspecialchars($first['message'] ?? $first['code']) ?></span>
                                <span class="badge rounded-pill bg-info bg-opacity-10 text-info fw-normal small px-2"><?= count($instances) ?> instances</span>
                            </div>
                            <span class="badge bg-light text-dark border small"><?= htmlspecialchars($first['code']) ?></span>
                        </div>
                        <div id="audit-<?= $first['id'] ?>" class="collapse">
                            <div class="audit-card-content">
                                <p class="small text-muted mb-3">
                                    <?php 
                                        $parts = explode('|||', $first['context'] ?? '');
                                        echo htmlspecialchars($parts[2] ?? '');
                                    ?>
                                </p>
                                <div class="list-group list-group-flush border rounded-3 overflow-hidden">
                                    <?php foreach ($instances as $idx => $inst): 
                                        $iParts = explode('|||', $inst['context'] ?? '');
                                    ?>
                                        <div class="list-group-item p-2">
                                            <div class="d-flex justify-content-between align-items-start mb-1">
                                                <code class="text-danger small"><?= htmlspecialchars($inst['selector']) ?></code>
                                            </div>
                                            <?php if (!empty($iParts[0])): ?>
                                                <pre class="mb-0 mt-1 p-2 bg-dark text-white rounded small overflow-auto" style="max-height: 100px;"><code><?= htmlspecialchars($iParts[0]) ?></code></pre>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="mt-3">
                                    <a href="https://developer.chrome.com/docs/lighthouse/<?= strtolower(str_replace(' ', '-', $catName)) ?>/<?= str_replace('-', '_', $code) ?>/" target="_blank" class="text-primary small text-decoration-none">Learn more <i class="bi bi-box-arrow-up-right"></i></a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Passed Audits -->
<div class="card border-0 shadow-sm mb-5">
    <div class="card-header bg-white py-3 border-0" data-bs-toggle="collapse" data-bs-target="#passed-audits" style="cursor: pointer;">
        <h6 class="mb-0 text-success fw-bold"><i class="bi bi-check-circle-fill me-2"></i>Passed Audits (<?= count($metrics['passedAudits'] ?? []) ?>)</h6>
    </div>
    <div id="passed-audits" class="collapse">
        <div class="card-body pt-0">
            <ul class="list-unstyled mb-0 row row-cols-1 row-cols-md-2 g-2">
                <?php foreach (($metrics['passedAudits'] ?? []) as $pa): ?>
                    <li class="col small text-muted"><i class="bi bi-check2 text-success me-2"></i><?= htmlspecialchars($pa['title']) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>

<?php if (!empty($scanHistory)): ?>
<div class="card border-0 shadow-sm mb-5">
    <div class="card-body">
        <?php 
        $chartId = 'lighthouseHistoryChart';
        $chartTitle = 'Lighthouse Metric History';
        $chartLabels = $compLabels;
        $chartDatasets = $compDatasets;
        require __DIR__ . '/../../includes/compliance_history_chart.php'; 
        ?>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
