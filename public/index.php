<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;

$dbPath = __DIR__ . '/../db/database.sqlite';
$dbDir = dirname($dbPath);

if (!is_writable($dbPath)) {
    die("Error: Database file is not writable: $dbPath. Check permissions.");
}
if (!is_writable($dbDir)) {
    die("Error: Database directory is not writable: $dbDir. Check permissions.");
}

$db = new Database($dbPath);
$pdo = $db->getPdo();

// Handle Site Addition
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_site') {
    die("DEBUG_POINT_0: Entered POST Block. Params: " . print_r($_POST, true));

    $name = $_POST['name'];
    $url = $_POST['url'];
    $frequency = $_POST['frequency'] ?? 'hourly';
    $scan_time = $_POST['scan_time'] ?? '00:00';

    if ($name && $url) {
        if (!class_exists('\App\SitemapParser')) die("Error: SitemapParser class not found. Run 'composer dump-autoload'.");

        // DEBUG CHECKPOINT
        die("DEBUG_POINT_1: Reached Add Logic. Database is connected. Readiness to Insert.");

        try {
            // Insert Site
            $stmt = $pdo->prepare("INSERT INTO sites (name, base_url, frequency, scan_time, last_scan_date, enabled) VALUES (?, ?, ?, ?, NULL, 1)");
            $stmt->execute([$name, $url, $frequency, $scan_time]);
            $site_id = $pdo->lastInsertId();
            
            // Import Pages Immediately
            /* DISABLED FOR DEBUGGING
            $parser = new \App\SitemapParser($db);
            try {
                $urls = $parser->parse($url);
                $stmt = $pdo->prepare("INSERT OR IGNORE INTO pages (site_id, url, status) VALUES (?, ?, ?)");
                foreach ($urls as $pageUrl) {
                    $status = $parser->isExcluded($pageUrl) ? 'excluded' : 'new';
                    $stmt->execute([$site_id, $pageUrl, $status]);
                }
            } catch (Exception $e) {
                // Log error but continue
                error_log("Sitemap parse error: " . $e->getMessage());
            }
            */

            header("Location: /"); // Restart to show
            exit;
        } catch (\Throwable $e) {
            die("Error adding site: " . htmlspecialchars($e->getMessage()));
        }
    }
}

// Fetch Sites
// Fetch Sites
try {
    $sites = $pdo->query("SELECT * FROM sites")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // If table doesn't exist, redirect to migration
    header("Location: migrate.php");
    exit;
}

require_once __DIR__ . '/includes/header.php'; ?>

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
                                    <a href="site.php?id=<?= $site['id'] ?>" class="btn btn-sm btn-primary">Details</a>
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
                        <div class="mb-3">
                            <label class="form-label">Scan Frequency</label>
                            <select name="frequency" class="form-select">
                                <option value="hourly">Hourly</option>
                                <option value="daily">Nightly (Daily)</option>
                                <option value="weekly">Weekly</option>
                                <option value="cron">Continuous (Every CRON)</option>
                            </select>
                            <div class="form-text">Pages will be queued automatically based on this schedule.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Preferred Scan Time (for Nightly/Weekly)</label>
                            <input type="time" name="scan_time" class="form-control" value="00:00">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary">Add Site & Import Pages</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

