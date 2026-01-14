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
if ($view === 'issues') {
    $siteIssues = $repo->getSiteViolations($site_id);
}

// --- Logic for PAGES View ---
$pages = [];
if ($view === 'pages') {
    $pages = $repo->getSitePages($site_id, $filter);
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><?= htmlspecialchars($site['name']) ?></h1>
        
        <div>
            <a href="edit_site.php?id=<?= $site_id ?>" class="btn btn-outline-secondary me-1">Settings</a>
            <a href="scan.php?site_id=<?= $site_id ?>" class="btn btn-outline-info me-1" title="Find new pages from Sitemap">Refresh Pages</a>
            <button id="queueScan" class="btn btn-warning">Re-scan Site</button>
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

    <div class="card mb-4">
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
                        <select name="wcag_filter" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">All Criteria</option>
                            <?php foreach ($wcagTags as $tag): ?>
                                <option value="<?= htmlspecialchars($tag['value']) ?>" <?= $wcagFilter === $tag['value'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($tag['label']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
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
                                    <div class="fw-bold text-danger"><?= htmlspecialchars($issue['message']) ?></div>
                                    <small class="text-muted font-monospace"><?= htmlspecialchars($issue['code']) ?></small>
                                </td>
                                <td>
                                    <?php 
                                    if (!empty($issue['wcag_criteria'])) {
                                        $tags = explode(',', $issue['wcag_criteria']);
                                        foreach($tags as $t) echo '<span class="badge bg-secondary me-1">'.htmlspecialchars(trim($t)).'</span>';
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

    <script>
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
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Re-scan queued! Pages will be processed by the background worker.');
                    location.reload();
                } else {
                    alert('Error: ' + data.error);
                    this.disabled = false;
                    this.textContent = 'Re-scan Site';
                }
            })
            .catch(error => {
                if (window.Logger) window.Logger.error('Failed to queue scan', {error: error.toString()});
                alert('An error occurred.');
                this.disabled = false;
                this.textContent = 'Re-scan Site';
            });
        });
    </script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

