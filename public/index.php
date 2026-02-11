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

$breadcrumbs = [
    ['label' => 'Home']
];

// Handle Site Addition
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_site') {
    $name = $_POST['name'];
    $url = $_POST['url'];
    $frequency = $_POST['frequency'] ?? 'hourly';
    $scan_time = $_POST['scan_time'] ?? '00:00';

    if ($name && $url) {
        if (!class_exists('\App\SitemapParser')) die("Error: SitemapParser class not found. Run 'composer dump-autoload'.");

        try {

            // Auto-detect mode
            $isSitemap = str_ends_with(strtolower($url), '.xml');
            $discovery_mode = $isSitemap ? 'sitemap' : 'crawl';
            
            // Flags
            $run_crawl_on_import = isset($_POST['run_crawl_on_import']) ? 1 : 0;
            $initial_scan = isset($_POST['initial_scan']) ? 1 : 0;
            
            $target_version = $_POST['target_version'] ?? '2.2';
            $target_level = $_POST['target_level'] ?? 'AA';

            // Insert Site
            $stmt = $pdo->prepare("INSERT INTO sites (name, base_url, frequency, scan_time, last_scan_date, enabled, discovery_mode, run_crawl_on_import, target_version, target_level) VALUES (?, ?, ?, ?, NULL, 1, ?, ?, ?, ?)");
            $stmt->execute([$name, $url, $frequency, $scan_time, $discovery_mode, $run_crawl_on_import, $target_version, $target_level]);
            $site_id = $pdo->lastInsertId();
            
            // Import Pages (Only if Sitemap)
            if ($isSitemap) {
                // Sitemap logic remains same for synchronous first load to show pages immediately
                $parser = new \App\SitemapParser($db);
                try {
                    $urls = $parser->parse($url);
                    $stmt = $pdo->prepare("INSERT OR IGNORE INTO pages (site_id, url, status) VALUES (?, ?, ?)");
                    foreach ($urls as $pageUrl) {
                        $status = $parser->isExcluded($pageUrl) ? 'excluded' : 'new';
                        $stmt->execute([$site_id, $pageUrl, $status]);
                    }
                } catch (Exception $e) {
                    error_log("Sitemap parse error: " . $e->getMessage());
                }
            } 
            
            // Initial Scan Trigger
            if ($initial_scan) {
                // Trigger CLI Import in Background
                $script = __DIR__ . '/cli_import.php';
                $logFile = __DIR__ . '/../logs/cli_debug.txt';
                
                // Determine PHP Path (Copy-Pasta from edit_site.php basically)
                $phpBin = 'php'; 
                if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
                    $detected = @exec("which php");
                    if ($detected) $phpBin = $detected;
                }
                
                $cmd = "\"$phpBin\" \"$script\" $site_id";
                
                if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                    pclose(popen("start /B $cmd", "r")); 
                } else {
                    exec("$cmd >> \"$logFile\" 2>&1 &");
                }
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
                        <div class="d-flex flex-column gap-3">
                            <?php 
                            $repo = new \App\ReportRepository($db);
                            $journeyRepo = new \App\JourneyRepository($pdo);
                            foreach ($sites as $site): 
                                $sSnap = $repo->getLiveSnapshot($site['id']);
                                $hSnap = $repo->getLiveHeuristicSnapshot($site['id']);
                                $jSnap = $repo->getLiveJourneySnapshot($site['id']);
                                
                                $sStats = $repo->calculateScore($sSnap);
                                $hStats = $repo->calculateScore($hSnap);
                                $jStats = $repo->calculateScore($jSnap);
                                
                                $uStats = $repo->calculateUnifiedScore($sStats, $hStats, $jStats);
                                
                                $lastScan = $repo->getLastScanTime($site['id']);
                                $score = $uStats['score'];
                                $scoreLabel = $uStats['label'];
                                
                                $snapshot = $sSnap; // For "Pages Scanned" detail
                                
                                // Fetch Violations for Details
                                $violations = $repo->getSiteViolations($site['id']);
                                
                                // Initialize Breakdown
                                $cats = ['A' => ['u'=>0, 'i'=>0], 'AA' => ['u'=>0, 'i'=>0], 'AAA' => ['u'=>0, 'i'=>0], '508' => ['u'=>0, 'i'=>0], 'BP' => ['u'=>0, 'i'=>0], 'Review' => ['u'=>0, 'i'=>0]];
                                
                                foreach ($violations as $v) {
                                    $tags = explode(',', $v['wcag_criteria'] ?? '');
                                    $is_a = $is_aa = $is_aaa = $is_508 = $is_bp = $is_rev = false;
                                    
                                    // Tag Analysis
                                    foreach($tags as $t) {
                                        $t = trim($t);
                                        if (preg_match('/wcag2\d?a$/', $t)) $is_a = true;
                                        if (preg_match('/wcag2\d?aa$/', $t)) $is_aa = true;
                                        if (preg_match('/wcag2\d?aaa$/', $t)) $is_aaa = true;
                                        if (str_starts_with($t, 'section508')) $is_508 = true;
                                        if ($t === 'best-practice') $is_bp = true;
                                        if ($t === 'review-item') $is_rev = true;
                                    }
                                    
                                    // Increment Counts
                                    $instances = $v['total_count'];
                                    if ($is_a) { $cats['A']['u']++; $cats['A']['i'] += $instances; }
                                    if ($is_aa) { $cats['AA']['u']++; $cats['AA']['i'] += $instances; }
                                    if ($is_aaa) { $cats['AAA']['u']++; $cats['AAA']['i'] += $instances; }
                                    if ($is_508) { $cats['508']['u']++; $cats['508']['i'] += $instances; }
                                    if ($is_bp) { $cats['BP']['u']++; $cats['BP']['i'] += $instances; }
                                    if ($is_rev) { $cats['Review']['u']++; $cats['Review']['i'] += $instances; }
                                }

                                // Interactive Stats
                                $journeys = $journeyRepo->getAllForSite($site['id']);
                                $jCount = count($journeys);
                                $jViolations = $repo->getJourneyViolations($site['id']);
                                $jIssuesTotal = 0;
                                foreach ($jViolations as $jv) $jIssuesTotal += $jv['total_count'];
                                $jIssuesUnique = count($jViolations);
                                
                                $badgeClass = $score >= 80 ? 'bg-success' : ($score >= 50 ? 'bg-warning' : 'bg-danger');
                            ?>
                            <div class="card shadow-sm border-0">
                                <div class="card-body p-4">
                                    <div class="row g-4 align-items-center">
                                        <!-- Header: Name & Score -->
                                        <div class="col-md-3 border-end">
                                            <div class="d-flex align-items-center justify-content-between mb-2">
                                                <h5 class="mb-0 text-truncate" style="max-width: 90%;">
                                                    <a href="site.php?id=<?= $site['id'] ?>" class="text-dark text-decoration-none fw-bold stretched-link">
                                                        <?= htmlspecialchars($site['name']) ?>
                                                    </a>
                                                    <i class="bi bi-info-circle text-muted ms-1" 
                                                       style="font-size: 0.7em; position: relative; z-index: 5;" 
                                                       data-bs-toggle="tooltip" 
                                                       title="<?= htmlspecialchars($site['base_url']) ?>"></i>
                                                    <?php if (isset($site['enabled']) && !$site['enabled']): ?>
                                                        <span class="badge bg-secondary ms-1" style="font-size: 0.5em; vertical-align: text-top;">Disabled</span>
                                                    <?php endif; ?>
                                                </h5>
                                            </div>
                                            
                                            <div class="mb-3">
                                                <div class="d-flex align-items-baseline gap-2">
                                                    <?php if($snapshot['total_pages'] > 0 || $jSnap['total_pages'] > 0): ?>
                                                        <div class="text-center">
                                                            <span class="display-6 fw-bold <?= $score >= 80 ? 'text-success' : ($score >= 50 ? 'text-warning' : 'text-danger') ?>"
                                                                  data-bs-toggle="tooltip" 
                                                                  data-bs-html="true"
                                                                  title="Stat: <?= $uStats['static_score'] ?> | Int: <?= $uStats['interactive_score'] ?? 'N/A' ?>">
                                                                <?= $score ?>
                                                            </span>
                                                            <?php if(str_contains($scoreLabel, 'Capped')): ?>
                                                                <i class="bi bi-exclamation-triangle-fill text-danger small" title="<?= $scoreLabel ?>"></i>
                                                            <?php endif; ?>
                                                        </div>
                                                        <span class="badge rounded-pill <?= $badgeClass ?> small">
                                                            <?= $score >= 90 ? 'Excellent' : ($score >= 80 ? 'Good' : ($score >= 50 ? 'Needs Work' : 'Critical')) ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-light text-muted border">Pending Scan</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-muted small mt-1">
                                                    <?= number_format($snapshot['total_pages'] ?? 0) ?> Pages Scanned
                                                </div>
                                            </div>

                                            <div class="text-muted small mt-1">
                                                Updated: <?= $lastScan ? date('M d, H:i', strtotime($lastScan)) : 'Never' ?>
                                            </div>
                                        </div>

                                        <!-- Body: Stats Grid -->
                                        <div class="col-md-7">
                                            <div class="row g-3">
                                                <!-- Row 1: High Impact -->
                                                <div class="col-4">
                                                    <div class="p-2 bg-light rounded border text-center h-100">
                                                        <div class="small fw-bold text-danger mb-1">Level A</div>
                                                        <div class="d-flex justify-content-center gap-3 small">
                                                            <div><span class="fw-bold"><?= $cats['A']['u'] ?></span> <span class="text-muted" style="font-size:0.75em">UNIQ</span></div>
                                                            <div class="border-start ps-3"><span class="fw-bold"><?= $cats['A']['i'] ?></span> <span class="text-muted" style="font-size:0.75em">INST</span></div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-4">
                                                    <div class="p-2 bg-light rounded border text-center h-100">
                                                        <div class="small fw-bold text-warning text-dark mb-1">Level AA</div>
                                                        <div class="d-flex justify-content-center gap-3 small">
                                                            <div><span class="fw-bold"><?= $cats['AA']['u'] ?></span> <span class="text-muted" style="font-size:0.75em">UNIQ</span></div>
                                                            <div class="border-start ps-3"><span class="fw-bold"><?= $cats['AA']['i'] ?></span> <span class="text-muted" style="font-size:0.75em">INST</span></div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-4">
                                                    <div class="p-2 bg-light rounded border text-center h-100">
                                                        <div class="small fw-bold text-primary mb-1">Level AAA</div>
                                                        <div class="d-flex justify-content-center gap-3 small">
                                                            <div><span class="fw-bold"><?= $cats['AAA']['u'] ?></span> <span class="text-muted" style="font-size:0.75em">UNIQ</span></div>
                                                            <div class="border-start ps-3"><span class="fw-bold"><?= $cats['AAA']['i'] ?></span> <span class="text-muted" style="font-size:0.75em">INST</span></div>
                                                        </div>
                                                    </div>
                                                </div>
                                                
                                                <!-- Row 2: Secondary -->
                                                <div class="col-4">
                                                    <div class="p-2 bg-light rounded border text-center h-100">
                                                        <div class="small fw-bold text-success mb-1">Best Practice</div>
                                                        <div class="d-flex justify-content-center gap-3 small">
                                                            <div><span class="fw-bold"><?= $cats['BP']['u'] ?></span> <span class="text-muted" style="font-size:0.75em">UNIQ</span></div>
                                                            <div class="border-start ps-3"><span class="fw-bold"><?= $cats['BP']['i'] ?></span> <span class="text-muted" style="font-size:0.75em">INST</span></div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-4">
                                                    <div class="p-2 bg-light rounded border text-center h-100">
                                                        <div class="small fw-bold text-secondary mb-1">Section 508</div>
                                                        <div class="d-flex justify-content-center gap-3 small">
                                                            <div><span class="fw-bold"><?= $cats['508']['u'] ?></span> <span class="text-muted" style="font-size:0.75em">UNIQ</span></div>
                                                            <div class="border-start ps-3"><span class="fw-bold"><?= $cats['508']['i'] ?></span> <span class="text-muted" style="font-size:0.75em">INST</span></div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-4">
                                                    <div class="p-2 bg-warning bg-opacity-10 rounded border text-center h-100">
                                                        <div class="small fw-bold text-dark mb-1">Needs Review</div>
                                                        <div class="d-flex justify-content-center gap-3 small">
                                                            <div><span class="fw-bold"><?= $cats['Review']['u'] ?></span> <span class="text-muted" style="font-size:0.75em">UNIQ</span></div>
                                                            <div class="border-start ps-3"><span class="fw-bold"><?= $cats['Review']['i'] ?></span> <span class="text-muted" style="font-size:0.75em">INST</span></div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Interactive Column -->
                                        <div class="col-md-2 border-start">
                                            <div class="text-center h-100 d-flex flex-column justify-content-center">
                                                <div class="small text-muted text-uppercase fw-bold mb-2" style="font-size: 0.7rem; letter-spacing: 0.5px;">Interactive</div>
                                                <div class="mb-3">
                                                    <span class="h4 fw-bold"><?= $jCount ?></span>
                                                    <div class="small text-muted">Journeys</div>
                                                </div>
                                                <?php if ($jIssuesTotal > 0): ?>
                                                    <div class="p-2 bg-light rounded border">
                                                        <div class="small fw-bold text-danger mb-1">Issues</div>
                                                        <div class="d-flex justify-content-center gap-2 small">
                                                            <div><span class="fw-bold"><?= $jIssuesUnique ?></span> <span class="text-muted" style="font-size:0.7em">UNIQ</span></div>
                                                            <div class="border-start ps-2"><span class="fw-bold"><?= $jIssuesTotal ?></span> <span class="text-muted" style="font-size:0.7em">INST</span></div>
                                                        </div>
                                                    </div>
                                                <?php elseif ($jCount > 0): ?>
                                                    <div class="badge bg-success text-wrap text-start w-100 d-flex align-items-center justify-content-center gap-2 p-2">
                                                        <i class="bi bi-check-circle-fill"></i>
                                                        <span>Clean</span>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="text-muted small">-</div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-light text-center py-5">
                            <p class="mb-0 text-muted">No sites monitored yet.</p>
                        </div>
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
                            <label class="form-label">Site URL or Sitemap XML</label>
                            <input type="url" name="url" class="form-control" placeholder="https://example.com/ or https://example.com/sitemap.xml" required>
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

                        <div class="mb-3 p-3 bg-light rounded border border-warning-subtle">
                            <h6 class="small fw-bold text-muted mb-2 text-uppercase"><i class="bi bi-bullseye me-2"></i>Audit Mandate & Compliance Target</h6>
                            <p class="small text-muted mb-3">Define your target mandate. Failing grades within this target will penalize your <strong>primary score</strong>. Issues outside this target are tracked as recommendations.</p>
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold">Target WCAG Version</label>
                                    <select name="target_version" class="form-select form-select-sm">
                                        <option value="2.2" selected>WCAG 2.2 (Current Standard)</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold">Compliance Level</label>
                                    <select name="target_level" class="form-select form-select-sm">
                                        <option value="A">Level A (Minimum)</option>
                                        <option value="AA" selected>Level AA (Standard)</option>
                                        <option value="AAA">Level AAA (Optimal)</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3 p-3 bg-light rounded border">
                            <h6 class="small fw-bold text-muted mb-2">Discovery Options</h6>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="run_crawl_on_import" id="add_run_crawl_on_import">
                                <label class="form-check-label small" for="add_run_crawl_on_import">Auto-Run Discovery on Import (before every scan)</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="initial_scan" id="add_initial_scan" checked>
                                <label class="form-check-label small" for="add_initial_scan">Run Initial Scan/Crawl Immediately</label>
                            </div>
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
