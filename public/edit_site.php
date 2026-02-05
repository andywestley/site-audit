<?php
require_once __DIR__ . '/includes/init.php';

debugLog("Loading edit_site.php...");

use App\Database;

try {
    require_once __DIR__ . '/../vendor/autoload.php';
    
    $db = new Database(__DIR__ . '/../db/database.sqlite');
    $pdo = $db->getPdo();
    debugLog("DB connected.");

    $id = $_GET['id'] ?? null;
    if (!$id) {
        debugLog("No ID provided, redirecting.");
        header('Location: index.php');
        exit;
    }

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update') {
        $name = $_POST['name'] ?? '';
        $enabled = isset($_POST['enabled']) ? 1 : 0;
        $frequency = $_POST['frequency'] ?? 'hourly';
        $scan_time = $_POST['scan_time'] ?? '00:00';
        
        $discovery_mode = $_POST['discovery_mode'] ?? 'sitemap';
        $max_pages = (int)($_POST['max_pages'] ?? 100);
        $crawl_throttle = (int)($_POST['crawl_throttle'] ?? 2000);
        
        // Statement Details
        $org_name = $_POST['org_name'] ?? '';
        $statement_contact_email = $_POST['statement_contact_email'] ?? '';
        $statement_contact_phone = $_POST['statement_contact_phone'] ?? '';
        $statement_response_days = $_POST['statement_response_days'] ?? '';
        $statement_feedback_contact = $_POST['statement_feedback_contact'] ?? '';
        $statement_fix_date = $_POST['statement_fix_date'] ?? '';
        
        $cookie_selector = $_POST['cookie_selector'] ?? null;
        $extra_css = $_POST['extra_css'] ?? null;
        
        $sql = "UPDATE sites SET 
                name = ?, enabled = ?, frequency = ?, scan_time = ?,
                org_name = ?, statement_contact_email = ?, statement_contact_phone = ?,
                statement_response_days = ?, statement_feedback_contact = ?, statement_fix_date = ?,
                cookie_selector = ?, extra_css = ?,
                discovery_mode = ?, max_pages = ?, crawl_throttle = ?
                WHERE id = ?";
                
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $name, $enabled, $frequency, $scan_time,
            $org_name, $statement_contact_email, $statement_contact_phone,
            $statement_response_days, $statement_feedback_contact, $statement_fix_date,
            $cookie_selector, $extra_css,
            $discovery_mode, $max_pages, $crawl_throttle,
            $id
        ]);
        
        $message = "Site updated successfully.";
    } elseif ($action === 'rescan_sitemap') {
        $parser = new \App\SitemapParser($db);
        try {
            // 1. Fetch current DB pages
            $stmt = $pdo->prepare("SELECT url FROM pages WHERE site_id = ?");
            $stmt->execute([$id]);
            $existingRead = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            // Normalize existing URLs (trim, lowercase if needed, though URLs are case sensitive usually)
            $existingMap = array_flip($existingRead); 

            // 2. Parse Sitemap
            $stmt = $pdo->prepare("SELECT base_url FROM sites WHERE id = ?");
            $stmt->execute([$id]);
            $sitemapUrl = $stmt->fetchColumn(); // Actually base_url might not be the sitemap url if user entered sitemap as url. 
            // Wait, base_url in 'add_site' was the SITEMAP url.
            
            $newUrls = $parser->parse($sitemapUrl);
            
            $addedCount = 0;
            $removedCount = 0;

            // 3. Add New
            $insertStmt = $pdo->prepare("INSERT INTO pages (site_id, url, status) VALUES (?, ?, ?)");
            foreach ($newUrls as $url) {
                if (!isset($existingMap[$url])) {
                    $status = $parser->isExcluded($url) ? 'excluded' : 'new';
                    $insertStmt->execute([$id, $url, $status]);
                    $addedCount++;
                }
                // Mark as found in sitemap
                unset($existingMap[$url]); 
            }

            // 4. Remove Missing
            // Remaining items in $existingMap are those NOT in the new sitemap
            if (!empty($existingMap)) {
                $deleteStmt = $pdo->prepare("DELETE FROM pages WHERE site_id = ? AND url = ?");
                foreach (array_keys($existingMap) as $missingUrl) {
                    $deleteStmt->execute([$id, $missingUrl]);
                    $removedCount++;
                }
            }

            $message = "Sitemap synced. Added $addedCount new pages, removed $removedCount missing pages.";

        } catch (Exception $e) {
            $error = "Failed to rescan sitemap: " . $e->getMessage();
        }

    } elseif ($action === 'delete') {
        $stmt = $pdo->prepare("DELETE FROM sites WHERE id = ?");
        $stmt->execute([$id]);
        header('Location: index.php');
        exit;
    }
}

// Fetch Site
$stmt = $pdo->prepare("SELECT * FROM sites WHERE id = ?");
$stmt->execute([$id]);
$site = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$site) {
        debugLog("Site not found in DB.");
        die("Site not found");
    }

} catch (Throwable $e) {
    debugLog("FATAL ERROR: " . $e->getMessage());
    echo "<h1>500 Internal Server Error</h1>";
    echo "<p>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p>Check logs/application.log for details.</p>";
    exit;
}
$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name'], 'url' => "site.php?id=$id"],
    ['label' => 'Settings']
];

require_once __DIR__ . '/includes/header.php';
?>
    <div class="row">
        <div class="col-md-8">
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0">Edit Site Settings</h4>
                </div>
                <div class="card-body">
                    <?php if (isset($message)): ?>
                        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
                    <?php endif; ?>

                    <form method="post" action="edit_site.php?id=<?= $id ?>">
                        <input type="hidden" name="action" value="update">
                        
                        <div class="mb-3">
                            <label for="name" class="form-label">Site Name</label>
                            <input type="text" class="form-control" id="name" name="name" value="<?= htmlspecialchars($site['name']) ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="base_url" class="form-label">Base URL (Read-only)</label>
                            <input type="text" class="form-control" id="base_url" value="<?= htmlspecialchars($site['base_url']) ?>" readonly disabled>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Discovery Method</label>
                                <select name="discovery_mode" class="form-select" id="discoveryModeSelect">
                                    <option value="sitemap" <?= ($site['discovery_mode'] ?? 'sitemap') === 'sitemap' ? 'selected' : '' ?>>Sitemap XML</option>
                                    <option value="crawl" <?= ($site['discovery_mode'] ?? 'sitemap') === 'crawl' ? 'selected' : '' ?>>Web Crawler</option>
                                </select>
                            </div>
                             <div class="col-md-3 crawl-settings" style="display:none;">
                                <label class="form-label">Max Pages</label>
                                <input type="number" class="form-control" name="max_pages" value="<?= $site['max_pages'] ?? 100 ?>">
                            </div>
                            <div class="col-md-3 crawl-settings" style="display:none;">
                                <label class="form-label">Throttle (ms)</label>
                                <input type="number" class="form-control" name="crawl_throttle" value="<?= $site['crawl_throttle'] ?? 2000 ?>">
                            </div>
                        </div>
                        
                        <script>
                            document.getElementById('discoveryModeSelect').addEventListener('change', function() {
                                const mode = this.value;
                                document.querySelectorAll('.crawl-settings').forEach(el => {
                                    el.style.display = (mode === 'crawl') ? 'block' : 'none';
                                });
                            });
                            // Init
                            document.getElementById('discoveryModeSelect').dispatchEvent(new Event('change'));
                        </script>

                        <div class="mb-3">
                            <label class="form-label">Scan Frequency</label>
                            <select name="frequency" class="form-select">
                                <option value="hourly" <?= ($site['frequency'] ?? '') === 'hourly' ? 'selected' : '' ?>>Hourly</option>
                                <option value="daily" <?= ($site['frequency'] ?? '') === 'daily' ? 'selected' : '' ?>>Nightly (Daily)</option>
                                <option value="weekly" <?= ($site['frequency'] ?? '') === 'weekly' ? 'selected' : '' ?>>Weekly</option>
                                <option value="cron" <?= ($site['frequency'] ?? '') === 'cron' ? 'selected' : '' ?>>Continuous (Every CRON)</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Preferred Scan Time (for Nightly/Weekly)</label>
                            <input type="time" name="scan_time" class="form-control" value="<?= htmlspecialchars($site['scan_time'] ?? '00:00') ?>">
                        </div>

                        <div class="mb-3 form-check">
                            <input type="checkbox" class="form-check-input" id="enabled" name="enabled" <?= $site['enabled'] ? 'checked' : '' ?>>
                            <label class="form-check-label" for="enabled">Enable Scanning</label>
                            <div class="form-text">Disable to prevent this site from being scanned by the background worker.</div>
                        </div>

                        <hr>
                        <h5 class="mt-4 mb-3">Accessibility Statement Defaults</h5>
                        <p class="text-muted small">Fill these in to pre-populate the Accessibility Statement. Leave blank to use placeholders.</p>
                        
                        <div class="mb-3">
                            <label class="form-label">Organisation Name</label>
                            <input type="text" class="form-control" name="org_name" value="<?= htmlspecialchars($site['org_name'] ?? '') ?>" placeholder="e.g. My Company Ltd">
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Status Contact Email</label>
                                <input type="email" class="form-control" name="statement_contact_email" value="<?= htmlspecialchars($site['statement_contact_email'] ?? '') ?>" placeholder="accessibility@example.com">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Status Contact Phone</label>
                                <input type="text" class="form-control" name="statement_contact_phone" value="<?= htmlspecialchars($site['statement_contact_phone'] ?? '') ?>" placeholder="+44 123 456 789">
                            </div>
                        </div>
                        <div class="mb-3">
                             <label class="form-label">Response Time (Days)</label>
                             <input type="text" class="form-control" name="statement_response_days" value="<?= htmlspecialchars($site['statement_response_days'] ?? '') ?>" placeholder="e.g. 7">
                        </div>
                        <div class="mb-3">
                             <label class="form-label">Feedback Contact (Dept/Role)</label>
                             <input type="text" class="form-control" name="statement_feedback_contact" value="<?= htmlspecialchars($site['statement_feedback_contact'] ?? '') ?>" placeholder="e.g. The Digital Team">
                             <div class="form-text">Or leave blank if same as email/phone above.</div>
                        </div>
                        <div class="mb-3">
                             <label class="form-label">Planned Issue Fix Date</label>
                             <input type="text" class="form-control" name="statement_fix_date" value="<?= htmlspecialchars($site['statement_fix_date'] ?? '') ?>" placeholder="e.g. 31st December 2024">
                        </div>

                        <hr>
                        <h5 class="mt-4 mb-3">Scanner Configuration</h5>
                        <div class="mb-3">
                            <label class="form-label">Cookie Consent Selector</label>
                            <input type="text" class="form-control" name="cookie_selector" value="<?= htmlspecialchars($site['cookie_selector'] ?? '') ?>" placeholder="e.g. #accept-cookies-btn">
                            <div class="form-text">
                                CSS selector for the "Accept" button (e.g., <code>button#accept</code> or <code>.cookie-banner .btn-primary</code>).
                                <br>
                                <small class="text-muted"><i class="bi bi-info-circle"></i> Tip: Right-click the button in your browser, select <strong>Inspect</strong>, and copy its ID or class.</small>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Extra CSS (Hide Elements)</label>
                            <textarea class="form-control font-monospace" name="extra_css" rows="3" placeholder="#cookie-banner { display: none !important; }"><?= htmlspecialchars($site['extra_css'] ?? '') ?></textarea>
                            <div class="form-text">Inject generic CSS to hide sticky headers, chats, or overlays that might block tests (e.g., <code>.chat-widget { display: none !important; }</code>).</div>
                        </div>

                        <div class="d-flex justify-content-end">
                            <button type="submit" class="btn btn-success">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0">Content & Crawling</h5>
                </div>
                <div class="card-body">
                    <?php if (($site['discovery_mode'] ?? 'sitemap') === 'crawl'): ?>
                        <p class="text-muted">The Crawler will automatically run during scheduled scans. You can also manually trigger a crawl here.</p>
                        <form method="post" action="edit_site.php?id=<?= $id ?>" onsubmit="return confirm('Start Crawler now?');">
                             <input type="hidden" name="action" value="rescan_sitemap"> <!-- Reuse same action hook for now, worker handles mode -->
                             <button type="submit" class="btn btn-outline-primary">
                                <i class="bi bi-robot"></i> Run Crawler Now
                             </button>
                        </form>
                    <?php else: ?>
                        <p class="text-muted">If you have added, removed, or renamed files on your site, use this to sync the analyzer's database with your current <code>sitemap.xml</code>.</p>
                        <form method="post" action="edit_site.php?id=<?= $id ?>" onsubmit="return confirm('This will SYNC your database with the sitemap.\n\n- New pages will be added.\n- Pages missing from the sitemap will be DELETED from the database.\n\nContinue?');">
                            <input type="hidden" name="action" value="rescan_sitemap">
                            <button type="submit" class="btn btn-outline-primary">
                                <i class="bi bi-arrow-repeat"></i> Import & Sync Pages from Sitemap
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Maintenance Card -->
            <div class="card mb-4 border-warning">
                <div class="card-header bg-warning bg-opacity-10 text-dark">
                    <h5 class="mb-0">Maintenance & Repair</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted">Use these tools to repair database inconsistencies if you notice issues like duplicate pages or broken stats.</p>
                    <a href="cleanup_duplicates.php?site_id=<?= $id ?>" class="btn btn-outline-warning text-dark" onclick="return confirm('This will check for and remove duplicate pages. Continue?');">
                        <i class="bi bi-tools"></i> Fix Duplicate Pages
                    </a>
                </div>
            </div>

            <div class="card border-danger">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0">Danger Zone</h5>
                </div>
                <div class="card-body">
                    <p>Deleting this site will remove all pages, scan history, and accessibility issues associated with it. This action cannot be undone.</p>
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteModal">
                        Delete Site
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Deletion</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-danger"><strong>Warning:</strong> This will permanently delete the site <strong><?= htmlspecialchars($site['name']) ?></strong> and all its pages, issues, and scan history.</p>
                    <p>Are you sure you want to proceed?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <form method="post" action="edit_site.php?id=<?= $id ?>">
                        <input type="hidden" name="action" value="delete">
                        <button type="submit" class="btn btn-danger">Yes, Delete Everything</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
