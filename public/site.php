<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

$site_id = $_GET['id'] ?? null;
if (!$site_id) die("ID required");

$site = $pdo->prepare("SELECT * FROM sites WHERE id = ?");
$site->execute([$site_id]);
$site = $site->fetch();

$filter = $_GET['filter'] ?? 'scannable';

// Build Query
$sql = "SELECT p.*, COUNT(i.id) as issue_count 
        FROM pages p 
        LEFT JOIN issues i ON p.id = i.page_id 
        WHERE p.site_id = ? ";

if ($filter === 'scannable') {
    $sql .= " AND p.status != 'excluded' AND p.status != 'error'";
} elseif ($filter === 'issues') {
    $sql .= " AND p.status = 'scanned' HAVING issue_count > 0";
}

// Group By is needed for Count
if ($filter !== 'issues') {
    $sql .= " GROUP BY p.id";
}

$stmt = $pdo->prepare($sql);
$stmt->execute([$site_id]);
$pages = $stmt->fetchAll(PDO::FETCH_ASSOC);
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
        <div class="card-header bg-light d-flex justify-content-between align-items-center">
            <ul class="nav nav-tabs card-header-tabs">
                <li class="nav-item">
                    <a class="nav-link <?= $filter === 'scannable' ? 'active' : '' ?>" href="site.php?id=<?= $site_id ?>&filter=scannable">Scannable</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $filter === 'all' ? 'active' : '' ?>" href="site.php?id=<?= $site_id ?>&filter=all">All Pages</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $filter === 'issues' ? 'active' : '' ?>" href="site.php?id=<?= $site_id ?>&filter=issues">Has Issues</a>
                </li>
            </ul>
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

