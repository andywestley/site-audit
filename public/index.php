<?php
require_once __DIR__ . '/includes/init.php';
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
    $name = $_POST['name'];
    $url = $_POST['url'];
    $frequency = $_POST['frequency'] ?? 'hourly';
    $scan_time = $_POST['scan_time'] ?? '00:00';

    if ($name && $url) {
        if (!class_exists('\App\SitemapParser')) die("Error: SitemapParser class not found. Run 'composer dump-autoload'.");

        try {
            // Insert Site
            $stmt = $pdo->prepare("INSERT INTO sites (name, base_url, frequency, scan_time, last_scan_date, enabled) VALUES (?, ?, ?, ?, NULL, 1)");
            $stmt->execute([$name, $url, $frequency, $scan_time]);
            $site_id = $pdo->lastInsertId();
            
            // Import Pages Immediately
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

            header("Location: /"); // Restart to show
            exit;
        } catch (\Throwable $e) {
            die("Error adding site: " . htmlspecialchars($e->getMessage()));
        }
    }
}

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
                                <th>Site</th>
                                <th class="text-center">Pages</th>
                                <th class="text-center">Score</th>
                                <th>Static Analysis</th>
                                <th>Interactive</th>
                                <th>Last Updated</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $repo = new \App\ReportRepository($db);
                            $journeyRepo = new \App\JourneyRepository($pdo);
                            foreach ($sites as $site): 
                                $snapshot = $repo->getLiveSnapshot($site['id']);
                                $stats = $repo->calculateScore($snapshot);
                                $lastScan = $repo->getLastScanTime($site['id']);
                                
                                $score = $stats['score'];
                                $badgeClass = $score >= 80 ? 'bg-success' : ($score >= 50 ? 'bg-warning' : 'bg-danger');
                                $c = $stats['counts'] ?? [];
                            ?>
                            <tr>
                                <td style="width: 25%;">
                                    <h5 class="mb-0">
                                        <a href="site.php?id=<?= $site['id'] ?>" class="text-decoration-none">
                                            <?= htmlspecialchars($site['name']) ?>
                                        </a>
                                        <?php if (isset($site['enabled']) && !$site['enabled']): ?>
                                            <span class="badge bg-secondary ms-2" style="font-size: 0.6em;">Disabled</span>
                                        <?php endif; ?>
                                    </h5>
                                    <small class="text-muted d-block text-truncate" style="max-width: 300px;">
                                        <a href="<?= htmlspecialchars($site['base_url']) ?>" target="_blank" class="text-muted text-decoration-none">
                                            <?= htmlspecialchars($site['base_url']) ?> <i class="bi bi-box-arrow-up-right small"></i>
                                        </a>
                                    </small>
                                </td>
                                <td class="text-center align-middle">
                                    <span class="fw-bold"><?= number_format($snapshot['total_pages'] ?? 0) ?></span>
                                </td>
                                <td class="text-center align-middle">
                                    <?php if($snapshot['total_pages'] > 0): ?>
                                        <div class="d-flex flex-column align-items-center">
                                            <span class="h4 mb-0 fw-bold <?= $score >= 80 ? 'text-success' : ($score >= 50 ? 'text-warning' : 'text-danger') ?>"><?= $score ?></span>
                                            <span class="badge rounded-pill <?= $badgeClass ?>" style="font-size: 0.6rem;">
                                                <?= $score >= 90 ? 'Excellent' : ($score >= 80 ? 'Good' : ($score >= 50 ? 'Needs Work' : 'Critical')) ?>
                                            </span>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td class="align-middle">
                                    <?php 
                                        $uniqueStatic = count($repo->getSiteViolations($site['id']));
                                        $totalStatic = $snapshot['total_issues'] ?? 0;
                                    ?>
                                    <div class="mb-2" style="font-size: 0.85rem;">
                                        <span class="fw-bold"><?= number_format($uniqueStatic) ?></span> Unique Issue<?= $uniqueStatic !== 1 ? 's' : '' ?>
                                        <span class="text-muted mx-1">|</span>
                                        <span class="fw-bold"><?= number_format($totalStatic) ?></span> Total
                                    </div>
                                    <?php if($snapshot['total_pages'] > 0): ?>
                                        <div class="d-flex flex-wrap gap-2">
                                            <!-- A -->
                                            <div class="text-center border rounded px-2 py-1 bg-light">
                                                <div class="small text-muted" style="font-size: 0.65rem;">Level A</div>
                                                <div class="fw-bold text-danger" style="font-size: 0.9rem;"><?= $c['A'] ?></div>
                                            </div>
                                            <!-- AA -->
                                            <div class="text-center border rounded px-2 py-1 bg-light">
                                                <div class="small text-muted" style="font-size: 0.65rem;">Level AA</div>
                                                <div class="fw-bold text-warning text-dark" style="font-size: 0.9rem;"><?= $c['AA'] ?></div>
                                            </div>
                                            <!-- AAA -->
                                            <div class="text-center border rounded px-2 py-1 bg-light">
                                                <div class="small text-muted" style="font-size: 0.65rem;">AAA</div>
                                                <div class="fw-bold text-primary" style="font-size: 0.9rem;"><?= $c['AAA'] ?></div>
                                            </div>
                                            <!-- 508 -->
                                            <div class="text-center border rounded px-2 py-1 bg-light">
                                                <div class="small text-muted" style="font-size: 0.65rem;">508</div>
                                                <div class="fw-bold text-secondary" style="font-size: 0.9rem;"><?= $c['508'] ?></div>
                                            </div>
                                            <!-- BP -->
                                            <div class="text-center border rounded px-2 py-1 bg-light">
                                                <div class="small text-muted" style="font-size: 0.65rem;">Best Prac</div>
                                                <div class="fw-bold text-success" style="font-size: 0.9rem;"><?= $c['BP'] ?></div>
                                            </div>
                                            <!-- Review -->
                                            <div class="text-center border rounded px-2 py-1 bg-warning bg-opacity-10">
                                                <div class="small text-muted" style="font-size: 0.65rem;">Review</div>
                                                <div class="fw-bold text-dark" style="font-size: 0.9rem;"><?= $c['Review'] ?></div>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted small">No data yet</span>
                                    <?php endif; ?>
                                </td>
                                <td class="align-middle">
                                    <?php 
                                        $journeys = $journeyRepo->getAllForSite($site['id']);
                                        $jCount = count($journeys);
                                        $jViolations = $repo->getJourneyViolations($site['id']);
                                        $jIssues = 0;
                                        foreach ($jViolations as $jv) $jIssues += $jv['total_count'];
                                    ?>
                                    <div style="font-size: 0.9rem;">
                                        <div class="mb-1"><span class="fw-bold"><?= $jCount ?></span> Journey<?= $jCount !== 1 ? 's' : '' ?></div>
                                        <?php if ($jIssues > 0): ?>
                                            <div class="text-danger fw-bold"><i class="bi bi-exclamation-triangle-fill me-1"></i><?= $jIssues ?> Issue<?= $jIssues !== 1 ? 's' : '' ?></div>
                                        <?php elseif ($jCount > 0): ?>
                                            <div class="text-success small"><i class="bi bi-check-circle-fill me-1"></i>0 Issues</div>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="align-middle text-muted small">
                                    <?= $lastScan ? date('M d, H:i', strtotime($lastScan)) : 'Never' ?>
                                </td>
                                <td class="align-middle">
                                    <div class="btn-group">
                                        <a href="site.php?id=<?= $site['id'] ?>" class="btn btn-sm btn-outline-primary">Reports</a>
                                        <a href="edit_site.php?id=<?= $site['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-gear"></i></a>
                                    </div>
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
