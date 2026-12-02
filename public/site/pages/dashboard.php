<?php
/**
 * Page Overview Dashboard.
 *
 * Summary dashboard for a specific page, showing score distribution 
 * and key findings from all analysis engines.
 * 
 * @package Site Audit\UI\Site
 * @author  Site Audit
 */
require_once __DIR__ . '/../boot.php';

$page_id = $_GET['page_id'] ?? null;
if (!$page_id) {
    abort404("A page identifier is required to view dashboard.", "Page Not Specified", "bi-file-earmark-x");
}

$page = $repo->getPage($page_id);
if (!$page) {
    abort404("The page record with ID #{$page_id} could not be found.", "Page Not Found", "bi-file-earmark-x");
}

$site_id = $page['site_id'];
$site = $repo->getSite($site_id);
if (!$site) {
    abort404("The site associated with page #{$page_id} could not be found.", "Site Not Found", "bi-globe");
}

// Fetch engine counts
$pages = $repo->getSitePages($site_id, 'all', 1, 0, 'url', 'ASC', $page['url']);
$pageData = $pages[0] ?? $page; // Use enriched data if found

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name'] ?? 'Site', 'url' => "/site/$site_id/"],
    ['label' => 'Pages', 'url' => "/site/$site_id/pages/"],
    ['label' => 'Page Dashboard']
];

require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../includes/site_header.php';
?>

<?php 
$view = 'pages';
$title = htmlspecialchars($page['display_url'] ?? $page['url']);
$subtitle = "Page Dashboard & Engine Selection";

ob_start();
?>
<div class="text-end">
    <button class="btn btn-light" id="rescanPage">
        <i class="bi bi-arrow-clockwise me-1"></i> Scan Now
    </button>
</div>
<?php
$rightContent = ob_get_clean();
require __DIR__ . '/../../views/section_header.php'; 
?>

<div class="row g-4 mb-4">
    <!-- Metadata Card -->
    <div class="col-md-4">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">
                <i class="bi bi-info-circle me-2"></i>Page Metadata
            </div>
            <div class="card-body">
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-muted">Status:</span>
                        <span class="badge bg-light text-dark border"><?= ucfirst($page['status']) ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-muted">Last Scanned:</span>
                        <span class="fw-bold"><?= !empty($page['last_checked']) ? '<span class="utc-time" data-format="friendly" data-utc="' . htmlspecialchars($page['last_checked']) . '">' . htmlspecialchars(date('M j, Y H:i', strtotime($page['last_checked']))) . '</span>' : 'Never' ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-muted">Duration:</span>
                        <span class="fw-bold"><?= !empty($page['last_scan_duration']) ? number_format($page['last_scan_duration'] / 1000, 2) . 's' : '-' ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-muted">Interactivity Score:</span>
                        <span class="badge bg-secondary"><?= $page['interactivity_score'] ?? 0 ?></span>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Total Issues Summary -->
    <div class="col-md-8">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">
                <i class="bi bi-grid-3x3-gap me-2"></i>Issue Engines
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <?php 
                    $engines = [
                        ['id' => 'static', 'label' => 'Static Accessibility', 'count' => $pageData['count_static'] ?? 0, 'icon' => 'bi-file-earmark-code', 'color' => 'danger', 'desc' => 'Core WCAG compliance (Axe results).', 'url' => "details.php?page_id=$page_id"],
                        ['id' => 'journey', 'label' => 'Journey Accessibility', 'count' => $pageData['count_journey'] ?? 0, 'icon' => 'bi-diagram-3', 'color' => 'info', 'desc' => 'Issues found during interactive record/replay.', 'url' => "../journeys/index.php"],
                        ['id' => 'heuristic', 'label' => 'Heuristic Accessibility', 'count' => $pageData['count_heuristic'] ?? 0, 'icon' => 'bi-fingerprint', 'color' => 'warning', 'desc' => 'Behavioral patterns and interaction hygiene.', 'url' => "../heuristics/index.php"],
                        ['id' => 'insights', 'label' => 'Best Practice Insights', 'count' => $pageData['count_insights'] ?? 0, 'icon' => 'bi-lightbulb', 'color' => 'dark', 'desc' => 'Lighthouse scores and best practice audits.', 'url' => "../insights/index.php"],
                    ];
                    foreach ($engines as $l): ?>
                        <div class="col-md-6">
                            <a href="<?= $l['url'] ?>" class="card h-100 text-decoration-none shadow-sm-hover border border-<?= $l['color'] ?> border-opacity-10">
                                <div class="card-body p-3">
                                    <div class="d-flex align-items-center mb-2">
                                        <div class="bg-<?= $l['color'] ?> bg-opacity-10 text-<?= $l['color'] ?> rounded p-2 me-3">
                                            <i class="bi <?= $l['icon'] ?> fs-4"></i>
                                        </div>
                                        <div class="flex-grow-1">
                                            <h6 class="mb-0 text-dark"><?= $l['label'] ?></h6>
                                        </div>
                                        <span class="badge <?= $l['count'] > 0 ? 'bg-'.$l['color'] : 'bg-light text-muted' ?> fs-6">
                                            <?= $l['count'] ?>
                                        </span>
                                    </div>
                                    <p class="small text-muted mb-0"><?= $l['desc'] ?></p>
                                </div>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('rescanPage')?.addEventListener('click', function() {
    if (!confirm('Queue this page for immediate re-scan?')) return;
    this.disabled = true;
    this.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Queuing...';

    fetch('/api/queue_scan.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ page_id: <?= $page_id ?> })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            if (typeof window.showToast !== 'undefined') window.showToast('Page queued successfully!', 'success');
            setTimeout(() => location.reload(), 1500);
        } else {
            if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + (data.error || 'Unknown error'), 'danger');
            this.disabled = false;
            this.innerHTML = '<i class="bi bi-arrow-clockwise me-1"></i> Scan Now';
        }
    })
    .catch(err => {
        if (typeof window.showToast !== 'undefined') window.showToast('Connection error', 'danger');
        this.disabled = false;
    });
});
</script>

<style>
.shadow-sm-hover { transition: transform 0.2s, box-shadow 0.2s; }
.shadow-sm-hover:hover { transform: translateY(-2px); box-shadow: 0 .5rem 1rem rgba(0,0,0,.15)!important; }
</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
