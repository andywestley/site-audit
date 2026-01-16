<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $limit = (int) $_POST['worker_limit'];
    $delay = (int) $_POST['scan_delay'];
    $wcagLevel = $_POST['wcag_level'] ?? 'AA';
    $bestPractices = (int) ($_POST['include_best_practices'] ?? 0);

    // Exclusions
    $exclusions = [];
    if (isset($_POST['exclude_docs'])) $exclusions = array_merge($exclusions, ['pdf','doc','docx','xls','xlsx','ppt','pptx']);
    if (isset($_POST['exclude_images'])) $exclusions = array_merge($exclusions, ['jpg','jpeg','png','gif','svg','webp','ico','tif','tiff']);
    if (isset($_POST['exclude_media'])) $exclusions = array_merge($exclusions, ['mp3','mp4','wav','avi','mov']);
    if (isset($_POST['exclude_archives'])) $exclusions = array_merge($exclusions, ['zip','rar','7z','tar','gz']);
    
    // Custom
    if (!empty($_POST['custom_exclusions'])) {
        $custom = explode(',', $_POST['custom_exclusions']);
        $custom = array_map('trim', $custom);
        $custom = array_map('strtolower', $custom);
        $exclusions = array_merge($exclusions, $custom);
    }
    
    $exclusionString = implode(',', array_unique($exclusions));

    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('worker_limit', ?)")->execute([$limit]);
    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('scan_delay', ?)")->execute([$delay]);
    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('wcag_level', ?)")->execute([$wcagLevel]);
    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('include_best_practices', ?)")->execute([$bestPractices]);
    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('excluded_extensions', ?)")->execute([$exclusionString]);
    
    // Password Update
    $pw = $_POST['new_password'] ?? '';
    $cpw = $_POST['confirm_password'] ?? '';
    if (!empty($pw)) {
        if ($pw === $cpw) {
            $auth = new \App\Auth($db); // Re-instantiate or assume autoloaded
            // We assume session is active and username is set
            $username = $_SESSION['username'] ?? 'admin';
            if ($auth->changePassword($username, $pw)) {
                $success = "Settings and password saved successfully.";
            } else {
                $error = "Failed to update password.";
            }
        } else {
            $error = "Passwords do not match. Settings saved (except password).";
        }
    } else {
        $success = "Settings saved successfully.";
    }
}

// Handle Worker Repair
$repairOutput = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'repair_worker') {
    $root = realpath(__DIR__ . '/../');
    $nodePath = '/opt/plesk/node/24/bin'; // Adjust based on server
    $pathEnv = "export PATH=$nodePath:\$PATH;";
    
    $cmd = "cd $root && $pathEnv rm -rf node_modules package-lock.json && $pathEnv npm install 2>&1";
    $repairOutput = shell_exec($cmd);
    $success = "Worker repair command executed. Check output below.";
}

// Fetch current
$settings = [];
$rows = $pdo->query("SELECT * FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
$settings = array_merge(['worker_limit' => 10, 'scan_delay' => 1, 'wcag_level' => 'AA', 'include_best_practices' => 1], $rows);

require_once __DIR__ . '/includes/header.php'; ?>

    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>System Administration</h5>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2 mb-4">
                        <a href="admin_logs.php" class="btn btn-outline-dark"><i class="bi bi-journal-text me-2"></i> View System Logs</a>
                        <div class="btn-group">
                            <a href="verify_db.php" class="btn btn-outline-info"><i class="bi bi-shield-check me-2"></i> Verify Database</a>
                            <a href="migrate.php" class="btn btn-outline-warning"><i class="bi bi-database-fill-gear me-2"></i> Migrate Database</a>
                        </div>
                    </div>

                    <hr>

                    <h5>Worker Configuration</h5>
                    <?php if (isset($success) && $success): ?>
                        <div class="alert alert-success"><?= is_string($success) ? htmlspecialchars($success) : 'Settings saved successfully.' ?></div>
                    <?php endif; ?>
                    <?php if (isset($error)): ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>
                    
                    <form method="post">
                        <h5>Global Exclusions</h5>
                        <p class="text-muted small">Select file types to automatically exclude from all scans, even if they appear in sitemaps.</p>
                        
                        <?php 
                            $savedExclusions = explode(',', $settings['excluded_extensions'] ?? '');
                            $hasDocs = count(array_intersect(['pdf','doc'], $savedExclusions)) > 0;
                            $hasImages = count(array_intersect(['jpg','png'], $savedExclusions)) > 0;
                            $hasMedia = count(array_intersect(['mp4','mp3'], $savedExclusions)) > 0;
                            $hasArchives = count(array_intersect(['zip','rar'], $savedExclusions)) > 0;
                        ?>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="exclude_docs" id="exclude_docs" <?= $hasDocs ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="exclude_docs">Documents (PDF, Office)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="exclude_images" id="exclude_images" <?= $hasImages ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="exclude_images">Images (JPG, PNG, SVG)</label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="exclude_media" id="exclude_media" <?= $hasMedia ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="exclude_media">Media (MP3, MP4, AVI)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="exclude_archives" id="exclude_archives" <?= $hasArchives ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="exclude_archives">Archives (ZIP, RAR)</label>
                                </div>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">Additional Extensions</label>
                            <input type="text" name="custom_exclusions" class="form-control" placeholder="e.g. xml, css, js" value="<?= htmlspecialchars($settings['excluded_extensions'] ?? '') ?>">
                            <div class="form-text">Comma-separated list of extensions to exclude. Note: The checkboxes above are also saved here.</div>
                        </div>
                        
                        <hr>
                        <h5>Worker Configuration</h5>
                        <div class="mb-3">
                            <label class="form-label">Worker Batch Limit</label>
                            <input type="number" name="worker_limit" class="form-control" value="<?= $settings['worker_limit'] ?>" min="1" max="100">
                            <div class="form-text">Number of pages to process in one worker run (CLI).</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Scan Delay (seconds)</label>
                            <input type="number" name="scan_delay" class="form-control" value="<?= $settings['scan_delay'] ?>" min="0" max="10">
                            <div class="form-text">Pause between scans to prevent server overload.</div>
                        </div>
                        <hr>
                        <h5>Worker Maintenance</h5>
                        <p class="text-muted small">Run this if the worker fails with "Module not found" or "Invalid ELF header" (Linux/Windows mismatch).</p>
                        
                        <?php if ($repairOutput): ?>
                            <div class="alert alert-secondary font-monospace" style="max-height: 300px; overflow: auto; white-space: pre-wrap; font-size: 0.8em; background: #222; color: #eee;">
<strong>$ npm install (Clean)</strong>
<?= htmlspecialchars($repairOutput) ?>
                            </div>
                        <?php endif; ?>

                        <form method="post" class="mb-4" onsubmit="return confirm('This will delete and reinstall all Node modules. It takes about 2 minutes. Continue?');">
                            <input type="hidden" name="action" value="repair_worker">
                            <button type="submit" class="btn btn-warning"><i class="bi bi-tools me-2"></i> Re-Install Node Dependencies</button>
                        </form>

                        <hr>
                        <h5>Scan Criteria</h5>
                        <div class="mb-3">
                            <label class="form-label">WCAG Level</label>
                            <select name="wcag_level" class="form-select">
                                <option value="AA" <?= ($settings['wcag_level'] ?? 'AA') === 'AA' ? 'selected' : '' ?>>Level AA (Standard)</option>
                                <option value="AAA" <?= ($settings['wcag_level'] ?? 'AA') === 'AAA' ? 'selected' : '' ?>>Level AAA (Strict)</option>
                            </select>
                            <div class="form-text">Level AA is the standard for most public sector and commercial sites. Level AAA is the highest standard.</div>
                        </div>
                        
                        <div class="mb-3 form-check">
                            <input type="hidden" name="include_best_practices" value="0">
                            <input type="checkbox" name="include_best_practices" value="1" class="form-check-input" id="bpCheck" <?= ($settings['include_best_practices'] ?? 1) == 1 ? 'checked' : '' ?>>
                            <label class="form-check-label" for="bpCheck">Include Best Practice Checks</label>
                            <div class="form-text">Checks for common usability and SEO issues that aren't strict WCAG failures (e.g., broken links, suspicious link text).</div>
                        </div>

                        <hr>
                        <h5>Admin Security</h5>
                        <div class="mb-3">
                            <label class="form-label">New Password</label>
                            <input type="password" name="new_password" class="form-control" autocomplete="new-password">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Confirm Password</label>
                            <input type="password" name="confirm_password" class="form-control" autocomplete="new-password">
                        </div>

                        <button type="submit" class="btn btn-primary">Save Settings</button>
                        <a href="/" class="btn btn-link">Cancel</a>
                    </form>
                </div>
            </div>
        </div>
    </div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
