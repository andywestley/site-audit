<?php
require_once __DIR__ . '/../../../vendor/autoload.php';
use App\Database;
use App\ReportRepository;

$db = new Database(__DIR__ . '/../../../db/database.sqlite');
$repo = new ReportRepository($db);

$page_id = $_GET['page_id'] ?? $_GET['id'] ?? null;
$site_id = $_GET['site_id'] ?? null;

if (!$page_id) die("Page ID required");

// Fetch Page Details
$page = $repo->getPage($page_id);
if (!$page) die("Page not found");

// Fetch the main site for breadcrumbs
$site = $repo->getSite($page['site_id']);

// Fetch Lighthouse issues specifically
// We use the PDO directly or extend the repo if needed. 
// Existing getPageIssuesSummary filters by status, but we want to filter by source_type='lighthouse'
$stmt = $db->getPdo()->prepare("SELECT * FROM issues WHERE page_id = ? AND source_type = 'lighthouse' AND status IN ('active', 'needs_review')");
$stmt->execute([$page_id]);
$lighthouseIssues = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Separate the metric issue from the audit issues
$metrics = [];
$audits = [];
foreach ($lighthouseIssues as $iss) {
    if ($iss['code'] === 'METRIC_LIGHTHOUSE') {
        $metrics = json_decode($iss['message'], true);
    } else {
        $audits[] = $iss;
    }
}

// Fallback to page columns if metric record is missing (shouldn't happen with new scans)
if (empty($metrics)) {
    $metrics = [
        'performance' => $page['lighthouse_perf'],
        'bestPractices' => $page['lighthouse_bp'],
        'seo' => $page['lighthouse_seo']
    ];
}

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name'], 'url' => "/site/" . $site['id'] . "/"],
    ['label' => 'Best Practice Insights', 'url' => "/site/" . $site['id'] . "/insights/"],
    ['label' => 'Lighthouse Report']
];

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="mb-0 text-break h3">Lighthouse Report</h1>
        <p class="text-muted mb-0">
            For: <a href="/site/<?= $site['id'] ?>/pages/<?= $page['id'] ?>/" class="text-decoration-none fw-bold"><?= htmlspecialchars($page['url']) ?></a>
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="/site/<?= $site['id'] ?>/insights/" class="btn btn-secondary">Back to Insights</a>
        <a href="/site/<?= $site['id'] ?>/pages/<?= $page['id'] ?>/" class="btn btn-outline-primary">View Page Accessibility</a>
    </div>
</div>

<!-- Score Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <?php $perf = $metrics['performance'] ?? 0; $perfColor = $perf >= 90 ? 'success' : ($perf >= 50 ? 'warning' : 'danger'); ?>
        <div class="card h-100 shadow-sm border-0 border-top border-4 border-<?= $perfColor ?>">
            <div class="card-body text-center d-flex flex-column justify-content-center py-4">
                <h6 class="card-title text-muted text-uppercase small mb-2">Performance</h6>
                <div class="display-4 fw-bold mb-0 text-<?= $perfColor ?>"><?= $perf ?: '-' ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <?php $bp = $metrics['bestPractices'] ?? 0; $bpColor = $bp >= 90 ? 'success' : ($bp >= 50 ? 'warning' : 'danger'); ?>
        <div class="card h-100 shadow-sm border-0 border-top border-4 border-<?= $bpColor ?>">
            <div class="card-body text-center d-flex flex-column justify-content-center py-4">
                <h6 class="card-title text-muted text-uppercase small mb-2">Best Practices</h6>
                <div class="display-4 fw-bold mb-0 text-<?= $bpColor ?>"><?= $bp ?: '-' ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <?php $seo = $metrics['seo'] ?? 0; $seoColor = $seo >= 90 ? 'success' : ($seo >= 50 ? 'warning' : 'danger'); ?>
        <div class="card h-100 shadow-sm border-0 border-top border-4 border-<?= $seoColor ?>">
            <div class="card-body text-center d-flex flex-column justify-content-center py-4">
                <h6 class="card-title text-muted text-uppercase small mb-2">SEO</h6>
                <div class="display-4 fw-bold mb-0 text-<?= $seoColor ?>"><?= $seo ?: '-' ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Detailed Audits -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3">
        <h5 class="mb-0">Failed Audits & Opportunities</h5>
    </div>
    <div class="card-body p-0">
        <?php if (empty($audits)): ?>
            <div class="text-center py-5">
                <i class="bi bi-check-circle text-success display-4"></i>
                <p class="mt-3 fs-5">All Lighthouse audits passed!</p>
            </div>
        <?php else: ?>
            <div class="list-group list-group-flush">
                <?php foreach ($audits as $a): ?>
                    <div class="list-group-item p-4">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                             <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-<?= $a['type'] === 'error' ? 'danger' : 'warning text-dark' ?>">
                                    <?= $a['type'] === 'error' ? 'High Impact' : 'Medium Impact' ?>
                                </span>
                                <h6 class="mb-0 fw-bold"><?= htmlspecialchars($a['message']) ?></h6>
                             </div>
                             <small class="text-muted font-monospace"><?= htmlspecialchars($a['code']) ?></small>
                        </div>
                        <p class="text-muted mb-3 small"><?= htmlspecialchars($a['context']) ?></p>
                        
                        <div class="d-flex gap-3">
                            <a href="https://developer.chrome.com/docs/lighthouse/overview/" target="_blank" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-info-circle me-1"></i> Documentation
                            </a>
                            <!-- If we had specific audit URLs, we'd link them here, but for now generic is better than nothing -->
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="mt-4 mb-5 text-center">
    <p class="text-muted small">
        <i class="bi bi-lightning-charge-fill text-warning"></i>
        Lighthouse data is updated every time a full site scan is performed.
    </p>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
