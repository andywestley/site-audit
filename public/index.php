<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

// Handle Site Addition
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_site') {
    $name = $_POST['name'];
    $url = $_POST['url'];
    if ($name && $url) {
        $stmt = $pdo->prepare("INSERT INTO sites (name, base_url, last_scan_date) VALUES (?, ?, DATETIME('now'))");
        $stmt->execute([$name, $url]);
        
        // Initial parse
        // ideally queued in background, but for MVP doing inline or redirecting to scan
        header("Location: /"); // Restart to show
        exit;
    }
}

// Fetch Sites
$sites = $pdo->query("SELECT * FROM sites")->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accessibility Analyser</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="/">Accessibility Analyser</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="monitor.php">Monitor</a>
                <a class="nav-link" href="settings.php">Settings</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row">
            <div class="col-md-12">
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Monitored Sites</h5>
                        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addSiteModal">Add New Site</button>
                    </div>
                    <div class="card-body">
                        <?php if (count($sites) > 0): ?>
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>URL</th>
                                    <th>Last Scan</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($sites as $site): ?>
                                <tr>
                                    <td>
                                        <h5 class="mb-0">
                                            <a href="site.php?id=<?= $site['id'] ?>" class="text-decoration-none">
                                                <?= htmlspecialchars($site['name']) ?>
                                            </a>
                                            <?php if (isset($site['enabled']) && !$site['enabled']): ?>
                                                <span class="badge bg-secondary ms-2" style="font-size: 0.6em;">Disabled</span>
                                            <?php endif; ?>
                                        </h5>
                                        <small class="text-muted"><?= htmlspecialchars($site['base_url']) ?></small>
                                    </td>
                                    <td><a href="<?= htmlspecialchars($site['base_url']) ?>" target="_blank"><?= htmlspecialchars($site['base_url']) ?></a></td>
                                    <td><?= $site['last_scan_date'] ? htmlspecialchars($site['last_scan_date']) : 'Never' ?></td>
                                    <td>
                                        <a href="scan.php?site_id=<?= $site['id'] ?>" class="btn btn-sm btn-outline-success">Scan</a>
                                        <a href="report.php?site_id=<?= $site['id'] ?>" class="btn btn-sm btn-outline-primary">Report</a>
                                        <a href="edit_site.php?id=<?= $site['id'] ?>" class="btn btn-sm btn-outline-secondary">Settings</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                            <p class="text-center text-muted">No sites added yet.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Site Modal -->
    <div class="modal fade" id="addSiteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="post">
                    <input type="hidden" name="action" value="add_site">
                    <div class="modal-header">
                        <h5 class="modal-title">Add New Site</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Site Name</label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Sitemap URL</label>
                            <input type="url" name="url" class="form-control" placeholder="https://example.com/sitemap.xml" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary">Add Site</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
