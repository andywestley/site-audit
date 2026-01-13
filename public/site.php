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

$pages = $pdo->prepare("SELECT * FROM pages WHERE site_id = ?");
$pages->execute([$site_id]);
$pages = $pages->fetchAll(PDO::FETCH_ASSOC);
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
    <div class="alert alert-light border">
        <small class="text-muted"><strong>Tip:</strong> New sites are automatically queued. Use "Re-scan Site" to reset all pages to 'queued' for a fresh scan.</small>
    </div>

    <table class="table table-bordered bg-white">
        <thead>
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
            <?php foreach ($pages as $page): ?>
            <tr>
                <td><?= $page['id'] ?></td>
                <td><a href="<?= htmlspecialchars($page['url']) ?>" target="_blank"><?= htmlspecialchars($page['url']) ?></a></td>
                <td>
                    <?php if ($page['status'] === 'scanned'): ?>
                        <span class="badge bg-success">Scanned</span>
                    <?php elseif($page['status'] === 'queued'): ?>
                        <span class="badge bg-primary">Queued</span>
                    <?php elseif($page['status'] === 'processing'): ?>
                        <span class="badge bg-info blink">Processing</span>
                    <?php elseif($page['status'] === 'error'): ?>
                        <span class="badge bg-danger">Error</span>
                    <?php else: ?>
                        <span class="badge bg-secondary"><?= htmlspecialchars($page['status']) ?></span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($page['status'] === 'scanned'): ?>
                        <?= $page['issue_count'] ?? 0 ?> issues
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </td>
                <td><?= $page['last_checked'] ?: 'Never' ?></td>
                <td>
                    <a href="page.php?id=<?= $page['id'] ?>" class="btn btn-sm btn-outline-primary">Details</a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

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

