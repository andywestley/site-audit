<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    $limit = (int) ($_POST['worker_limit'] ?? 10);
    $delay = (int) ($_POST['scan_delay'] ?? 1);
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
    
    $logSize = (int) ($_POST['log_max_size'] ?? 5);
    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('log_max_size', ?)")->execute([$logSize]);
    
    $nodePath = trim($_POST['node_binary_path'] ?? '');
    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('node_binary_path', ?)")->execute([$nodePath]);
    
    $phpPath = trim($_POST['php_binary_path'] ?? '');
    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('php_binary_path', ?)")->execute([$phpPath]);
    
    // Heuristic Thresholds
    $tmplThresh = (int) ($_POST['template_threshold'] ?? 80);
    $contThresh = (int) ($_POST['content_threshold'] ?? 10);
    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('template_threshold', ?)")->execute([$tmplThresh]);
    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('content_threshold', ?)")->execute([$contThresh]);
    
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
    set_time_limit(300); // Allow 5 minutes for NPM Install
    $root = realpath(__DIR__ . '/../');
    $nodePath = '/opt/plesk/node/24/bin'; // Adjust based on server
    $pathEnv = "export PATH=$nodePath:\$PATH;";
    
    $cmd = "cd $root && $pathEnv rm -rf node_modules package-lock.json && $pathEnv npm install 2>&1";
    $repairOutput = shell_exec($cmd);
    $success = "Worker repair command executed. Check output below.";
}

// Handle Worker Debug Test
$debugOutput = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'test_worker') {
    $nodePath = '/opt/plesk/node/24/bin/node'; // Default Fallback, user can verify
    // Optional: Try to detect via "which node" but unreliable on restricted hosting
    
    $workerDir = realpath(__DIR__ . '/../worker');
    $schedulerPath = $workerDir . '/scheduler.js';
    $indexPath = $workerDir . '/index.js';
    
    $out = [];
    $out[] = "=== Node Configuration Test ===";
    $out[] = "Node Path: " . $nodePath;
    $out[] = "Worker Dir: " . $workerDir;
    
    // 1. Syntax Check
    if (file_exists($schedulerPath)) {
        $check = shell_exec("$nodePath -c \"$schedulerPath\" 2>&1");
        $out[] = "Syntax Check (scheduler.js): " . ($check ?: "OK");
    } else {
        $out[] = "Error: scheduler.js not found!";
    }
    
    if (file_exists($indexPath)) {
        $check = shell_exec("$nodePath -c \"$indexPath\" 2>&1");
        $out[] = "Syntax Check (index.js): " . ($check ?: "OK");
    } else {
         $out[] = "Error: index.js not found!";
    }
    
    // 2. Dry Run
    $out[] = "\n=== Dry Run (5s Timeout) ===";
    // We use 'timeout' command if available, or just rely on PHP execution time limit?
    // Actually, worker.js runs forever, so we can't just run it. 
    // We'll run it with a timeout wrapper or just trust it exits if we pass a flag? 
    // Wait, the worker logic loops. 
    // We can't easily "dry run" a daemon from PHP without hanging the page.
    // BUT user said "Nothing in worker.log".
    // Let's run it with a hack: "node -e 'require(\"./worker/index.js\")'" but that still runs it.
    // Let's just run it and kill it after 1 second?
    // Or just run it and let PHP kill it.
    // Better: Run "node index.js" via shell_exec but append "&" to bg? No we want output.
    // Let's just try to run it for a split second. Use `timeout` command.
    $cmd = "cd \"$workerDir\" && timeout 2s $nodePath index.js 2>&1";
    $runOut = shell_exec($cmd);
    $out[] = $runOut ?: "(No Output captured or Timed Out)";
    
    $debugOutput = implode("\n", $out);
    $success = "Worker configuration test completed.";
}

// Handle Kill Node Processes
$killOutput = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'kill_node') {
    $output = [];
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        exec("taskkill /F /IM node.exe /T 2>&1", $output);
    } else {
        exec("pkill -f node 2>&1", $output);
        exec("pkill -9 -f node 2>&1", $output); // Force if needed
    }
    $killOutput = implode("\n", $output) ?: "Command executed (no output).";
    $success = "Sent kill signal to all Node processes.";
}

// Handle User Management
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $auth = new \App\Auth($db);
    
    if ($_POST['action'] === 'create_user') {
        $newJson = $_POST['new_username'] ?? '';
        $newPw = $_POST['new_password'] ?? '';
        if ($newJson && $newPw) {
            $auth->createUser($newJson, $newPw);
            $success = "User '$newJson' created.";
        }
    }
    
    if ($_POST['action'] === 'delete_user') {
        $delUser = $_POST['username'] ?? '';
        if ($delUser && $delUser !== $_SESSION['username']) {
            $auth->deleteUser($delUser);
            $success = "User '$delUser' deleted.";
        } else {
            $error = "Cannot delete yourself or empty user.";
        }
    }
    
    if ($_POST['action'] === 'change_password') {
         $pw = $_POST['new_password'] ?? '';
         $cpw = $_POST['confirm_password'] ?? '';
         if ($pw === $cpw && !empty($pw)) {
             $auth->changePassword($_SESSION['username'], $pw);
             $success = "Your password has been updated.";
         } else {
             $error = "Passwords do not match.";
         }
    }

    if ($_POST['action'] === 'normalize_tags') {
        $migrationScript = __DIR__ . '/../db/updates/update_db_v26_normalize_tags.php';
        if (file_exists($migrationScript)) {
            ob_start();
            include $migrationScript;
            $migrationOutput = ob_get_clean();
            $success = "Tag normalization complete. Check output below.";
        } else {
            $error = "Migration script not found.";
        }
    }

    if ($_POST['action'] === 'run_v29_migration') {
        $migrationScript = __DIR__ . '/../db/updates/update_db_v29_interactivity_metrics.php';
        if (file_exists($migrationScript)) {
            ob_start();
            include $migrationScript;
            $migrationOutput = ob_get_clean();
            $success = "Interactivity metrics migration complete. Check output below.";
        } else {
            $error = "Migration script not found.";
        }
    }

    if ($_POST['action'] === 'prune_orphans') {
        $orphans = $pdo->query("SELECT COUNT(*) FROM issues WHERE page_id NOT IN (SELECT id FROM pages)")->fetchColumn();
        if ($orphans > 0) {
            $pdo->exec("DELETE FROM issues WHERE page_id NOT IN (SELECT id FROM pages)");
            $success = "Successfully removed $orphans orphaned issues (Ghost Data).";
        } else {
            $success = "No orphaned issues found.";
        }
    }
}

// Fetch current
$settings = [];
$rows = $pdo->query("SELECT * FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
$settings = array_merge(['worker_limit' => 10, 'scan_delay' => 1, 'wcag_level' => 'AA', 'include_best_practices' => 1, 'log_max_size' => 5], $rows);

// Fetch Users
$users = $pdo->query("SELECT username, created_at FROM users ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

// DIAGNOSTICS (For Maintenance Tab)
// Issue Diagnostics
$issueCount = $pdo->query("SELECT COUNT(*) FROM issues")->fetchColumn();
$topCodes = $pdo->query("SELECT code, COUNT(*) as c FROM issues GROUP BY code ORDER BY c DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
$topCriteria = $pdo->query("SELECT wcag_criteria, COUNT(*) as c FROM issues GROUP BY wcag_criteria ORDER BY c DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);

// Advanced Diagnostics
$sourceDistrib = $pdo->query("SELECT source_type, COUNT(*) as c FROM issues GROUP BY source_type")->fetchAll(PDO::FETCH_KEY_PAIR);
$statusDistrib = $pdo->query("SELECT status, COUNT(*) as c FROM issues GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$pageStatusMismatch = $pdo->query("
    SELECT p.status, COUNT(i.id) as c 
    FROM issues i 
    JOIN pages p ON i.page_id = p.id 
    GROUP BY p.status
")->fetchAll(PDO::FETCH_KEY_PAIR);

$dbPathReal = realpath(__DIR__ . '/../db/database.sqlite');
$pageStats = $pdo->query("SELECT status, count(*) as c FROM pages GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$queueSample = $pdo->query("SELECT id, url FROM pages WHERE status='queued' LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Admin Settings']
];

require_once __DIR__ . '/includes/header.php'; ?>


    <div class="row justify-content-center">
        <div class="col-md-8">
            <h4 class="mb-3">Administration</h4>
            
            <?php if (isset($success) && $success): ?>
                <div class="alert alert-success"><?= is_string($success) ? htmlspecialchars($success) : 'Settings saved successfully.' ?></div>
            <?php endif; ?>
            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs" id="adminTabs" role="tablist">
                        <li class="nav-item">
                            <button class="nav-link active" id="config-tab" data-bs-toggle="tab" data-bs-target="#config" type="button" role="tab">Configuration</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="maintenance-tab" data-bs-toggle="tab" data-bs-target="#maintenance" type="button" role="tab">Maintenance</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="users-tab" data-bs-toggle="tab" data-bs-target="#users" type="button" role="tab">Access Control</button>
                        </li>
                    </ul>
                </div>
                <div class="card-body">
                    <div class="tab-content" id="adminTabsContent">
                        
                        <!-- TAB 1: CONFIGURATION (As Is) -->
                        <div class="tab-pane fade show active" id="config" role="tabpanel">
                            <form method="post">
                                <h5>Global Exclusions</h5>
                                <p class="text-muted small">Select file types to automatically exclude from all scans.</p>
                                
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
                                </div>
                                
                                <hr>
                                <h5>Worker Settings</h5>
                                <div class="mb-3">
                                    <label class="form-label">Node Executable Path (Optional)</label>
                                    <input type="text" name="node_binary_path" class="form-control" placeholder="e.g. /opt/plesk/node/24/bin/node" value="<?= htmlspecialchars($settings['node_binary_path'] ?? '') ?>">
                                    <div class="form-text">Leave blank to attempt auto-detection. Specify full path if export fails.</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">PHP Executable Path (Optional)</label>
                                    <input type="text" name="php_binary_path" class="form-control" placeholder="e.g. /usr/bin/php" value="<?= htmlspecialchars($settings['php_binary_path'] ?? '') ?>">
                                    <div class="form-text">Required if 'php' command is not found by web server.</div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Batch Limit</label>
                                        <input type="number" name="worker_limit" class="form-control" value="<?= $settings['worker_limit'] ?>" min="1" max="100">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Scan Delay (sec)</label>
                                        <input type="number" name="scan_delay" class="form-control" value="<?= $settings['scan_delay'] ?>" min="0" max="10">
                                    </div>
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label">Max Log Size (MB)</label>
                                        <div class="input-group">
                                            <input type="number" name="log_max_size" class="form-control" value="<?= $settings['log_max_size'] ?>" min="1" max="100">
                                            <span class="input-group-text">MB</span>
                                        </div>
                                        <div class="form-text">Logs larger than this will be rotated (renamed to .bak) automatically.</div>
                                    </div>
                                </div>
                                
                                <hr>
                                <h5>Reporting Thresholds</h5>
                                <p class="text-muted small">Define when an issue is flagged as "Systemic / Template" vs "Isolated / Content".</p>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Template Threshold (%)</label>
                                        <div class="input-group">
                                            <input type="number" name="template_threshold" class="form-control" value="<?= $settings['template_threshold'] ?? 80 ?>" min="1" max="100">
                                            <span class="input-group-text">%</span>
                                        </div>
                                        <div class="form-text">Issues appearing on more than this % of pages/journeys.</div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Content Threshold (%)</label>
                                        <div class="input-group">
                                            <input type="number" name="content_threshold" class="form-control" value="<?= $settings['content_threshold'] ?? 10 ?>" min="1" max="100">
                                            <span class="input-group-text">%</span>
                                        </div>
                                        <div class="form-text">Issues appearing on fewer than this % of pages/journeys.</div>
                                    </div>
                                </div>

                                <hr>
                                <h5>Scan Criteria</h5>
                                <div class="mb-3">
                                    <label class="form-label">WCAG Level</label>
                                    <select name="wcag_level" class="form-select">
                                        <option value="AA" <?= ($settings['wcag_level'] ?? 'AA') === 'AA' ? 'selected' : '' ?>>Level AA (Standard)</option>
                                        <option value="AAA" <?= ($settings['wcag_level'] ?? 'AA') === 'AAA' ? 'selected' : '' ?>>Level AAA (Strict)</option>
                                    </select>
                                </div>
                                
                                <div class="mb-3 form-check">
                                    <input type="hidden" name="include_best_practices" value="0">
                                    <input type="checkbox" name="include_best_practices" value="1" class="form-check-input" id="bpCheck" <?= ($settings['include_best_practices'] ?? 1) == 1 ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="bpCheck">Include Best Practice Checks</label>
                                </div>

                                <button type="submit" class="btn btn-primary mt-2">Save Configuration</button>
                            </form>
                        </div>

                        <!-- TAB 2: MAINTENANCE -->
                        <div class="tab-pane fade" id="maintenance" role="tabpanel">
                            
                            <!-- DIAGNOSTICS -->
                            <div class="card card-body bg-light mb-4 border shadow-sm">
                                <h6 class="card-title text-primary"><i class="bi bi-activity me-2"></i>System Diagnostics</h6>
                                
                                <div class="row" style="font-size: 0.9em;">
                                    <div class="col-md-7">
                                        <strong>Database Path:</strong><br>
                                        <code class="text-dark bg-white border px-1"><?= htmlspecialchars($dbPathReal) ?></code>
                                    </div>
                                    <div class="col-md-5">
                                        <strong>Page Status Breakdown:</strong>
                                        <ul class="list-unstyled mb-0 mt-1">
                                            <?php if(empty($pageStats)): ?>
                                                <li class="text-muted fst-italic">No pages found.</li>
                                            <?php else: ?>
                                                <?php foreach($pageStats as $st => $cnt): ?>
                                                    <li>
                                                        <span class="badge bg-secondary" style="width: 80px;"><?= htmlspecialchars($st) ?></span>
                                                        <span class="fw-bold ms-2"><?= $cnt ?></span>
                                                    </li>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </ul>
                                    </div>
                                </div>
                                <?php if(!empty($queueSample)): ?>
                                    <div class="mt-2 pt-2 border-top small">
                                        <strong>Next in Queue:</strong>
                                        <?php foreach($queueSample as $qs) echo "<span class='d-block text-truncate text-muted'>- " . htmlspecialchars($qs['url']) . "</span>"; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <h5>Database Tools</h5>
                            <div class="d-grid gap-2 d-md-flex mb-4">
                                <a href="admin_logs.php" class="btn btn-outline-dark"><i class="bi bi-journal-text me-2"></i> View Logs</a>
                                <a href="verify_db.php" class="btn btn-outline-info"><i class="bi bi-shield-check me-2"></i> Verify DB Schema</a>
                                <form method="post" style="display:inline;" onsubmit="return confirm('Remove all orphaned issues (Ghost Data)?');">
                                    <input type="hidden" name="action" value="prune_orphans">
                                    <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-2"></i> Prune Ghost Data</button>
                                </form>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="action" value="normalize_tags">
                                    <button type="submit" class="btn btn-outline-primary"><i class="bi bi-tag-fill me-2"></i> Normalize Score Tags</button>
                                </form>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="action" value="run_v29_migration">
                                    <button type="submit" class="btn btn-outline-success"><i class="bi bi-diagram-3-fill me-2"></i> Migrate Interactivity Metrics</button>
                                </form>
                                <a href="migrate.php" class="btn btn-outline-warning"><i class="bi bi-database-fill-gear me-2"></i> Run Migrations</a>
                            </div>

                            <hr>
                            
                            <h5>Worker Health</h5>
                            <p class="text-muted small">Use this to repair the worker if it fails to start due to dependency errors.</p>
                            
                            <?php if ($repairOutput): ?>
                                <div class="alert alert-secondary font-monospace" style="max-height: 300px; overflow: auto; white-space: pre-wrap; font-size: 0.8em; background: #222; color: #eee;">
<strong>$ npm install (Clean)</strong>
<?= htmlspecialchars($repairOutput) ?>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (isset($debugOutput) && $debugOutput): ?>
                                <div class="alert alert-dark font-monospace" style="max-height: 300px; overflow: auto; white-space: pre-wrap; font-size: 0.8em; background: #111; color: #0f0;">
<?= htmlspecialchars($debugOutput) ?>
                                </div>
                            <?php endif; ?>

                            <?php if (isset($migrationOutput) && $migrationOutput): ?>
                                <div class="alert alert-primary font-monospace" style="max-height: 300px; overflow: auto; white-space: pre-wrap; font-size: 0.8em;">
<strong>Tag Normalization Output:</strong>
<?= htmlspecialchars($migrationOutput) ?>
                                </div>
                            <?php endif; ?>

                            <div class="d-flex gap-2">
                                <form method="post" onsubmit="return confirm('This will reinstall Node dependencies. Continue?');">
                                    <input type="hidden" name="action" value="repair_worker">
                                    <button type="submit" class="btn btn-warning"><i class="bi bi-tools me-2"></i> Re-Install Node Dependencies</button>
                                </form>
                                
                                <form method="post">
                                    <input type="hidden" name="action" value="test_worker">
                                    <button type="submit" class="btn btn-info"><i class="bi bi-bug me-2"></i> Test Worker Configuration</button>
                                </form>
                            </div>
                            
                            <hr>
                            <h5>Process Management</h5>
                            <p class="text-muted small">Manage server processes. Use cautiously.</p>
                            
                            <?php
                                // Get current process list for display
                                $procList = "";
                                $hasNodeProcesses = false;
                                $sysMem = "";

                                if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                                    $nodeOut = shell_exec('tasklist /FI "IMAGENAME eq node.exe"');
                                    $procList .= $nodeOut;
                                    $hasNodeProcesses = (strpos($nodeOut, 'No tasks are running') === false);
                                    
                                    $procList .= "\n" . shell_exec('tasklist /FI "IMAGENAME eq chrome.exe" /NH | find /c /v ""') . " Chrome processes active";
                                } else {
                                    $nodeOut = shell_exec('pgrep -a node') ?? '';
                                    if (trim($nodeOut)) {
                                        $procList .= "Node Processes:\n" . $nodeOut;
                                        $hasNodeProcesses = true;
                                    } else {
                                        $procList .= "Node Processes: None (Clean)\n";
                                    }
                                    
                                    $procList .= "\nChrome Process Count: " . shell_exec('pgrep -c chrome');
                                    
                                    // Add System Memory for context
                                    $freeOut = shell_exec('free -m');
                                    $sysMem = "\n\nSystem Memory (MB):\n" . $freeOut;
                                    
                                    // Parse free -m output for cleaner display
                                    if (preg_match('/Mem:\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)/', $freeOut, $matches)) {
                                        $total = $matches[1];
                                        $used = $matches[2]; // Active App Memory
                                        $free = $matches[3];
                                        $shared = $matches[4];
                                        $buffCache = $matches[5]; // File Cache (Healthy)
                                        $available = $matches[6]; // Real Available Memory
                                        
                                        $sysMem .= "\n--- Memory Breakdown ---\n";
                                        $sysMem .= "Total RAM: {$total} MB\n";
                                        $sysMem .= "Active Apps (Used): {$used} MB (This is your real load)\n";
                                        $sysMem .= "Disk Cache (Buff/Cache): {$buffCache} MB (This is healthy/reclaimable)\n";
                                        $sysMem .= "Available for New Apps: {$available} MB\n";
                                        
                                        if ($used > ($total * 0.85)) {
                                            $sysMem .= "\n[WARNING] Active Application Memory is high (>85%). Check top consumers below.";
                                        } else {
                                            $sysMem .= "\n[OK] Active Application Memory is within normal limits.";
                                        }
                                    }
                                    
                                    // Add Top Memory Consumers
                                    $sysMem .= "\n\nTop 10 Memory Consumers:\n" . shell_exec('ps -eo pid,ppid,cmd,%mem,%cpu --sort=-%mem | head -n 11');
                                }
                            ?>
                            
                            <div class="alert alert-light border font-monospace" style="max-height: 200px; overflow: auto; white-space: pre-wrap; font-size: 0.8em;">
<?= htmlspecialchars($procList . $sysMem) ?>
                            </div>

                            <?php if ($killOutput): ?>
                                <div class="alert alert-warning font-monospace" style="white-space: pre-wrap; font-size: 0.8em;">
<strong>Kill Output:</strong>
<?= htmlspecialchars($killOutput) ?>
                                </div>
                            <?php endif; ?>

                            <form method="post" onsubmit="return confirm('WARNING: This will stops ALL Node.js processes, including the active worker. The system should restart the worker automatically, but any current jobs will be interrupted. Continue?');">
                                <input type="hidden" name="action" value="kill_node">
                                <button type="submit" class="btn btn-danger" <?= $hasNodeProcesses ? '' : 'disabled' ?>>
                                    <i class="bi bi-power me-2"></i> Kill All Node Processes (Emergency Stop)
                                </button>
                                <?php if (!$hasNodeProcesses): ?>
                                    <div class="text-muted small mt-1"><i class="bi bi-check-circle"></i> No Node processes active. System is clean.</div>
                                <?php endif; ?>
                            </form>
                        </div>

                        <!-- TAB 3: ACCESS CONTROL -->
                        <div class="tab-pane fade" id="users" role="tabpanel">
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <h5>Existing Users</h5>
                                    <table class="table table-sm">
                                        <thead><tr><th>Username</th><th>Created</th><th>Action</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($users as $u): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($u['username']) ?> 
                                                    <?php if($u['username'] === $_SESSION['username']) echo '<span class="badge bg-info">You</span>'; ?>
                                                </td>
                                                <td><?= substr($u['created_at'], 0, 10) ?></td>
                                                <td>
                                                    <?php if($u['username'] !== $_SESSION['username']): ?>
                                                    <form method="post" style="display:inline;" onsubmit="return confirm('Delete user <?= $u['username'] ?>?');">
                                                        <input type="hidden" name="action" value="delete_user">
                                                        <input type="hidden" name="username" value="<?= htmlspecialchars($u['username']) ?>">
                                                        <button class="btn btn-danger btn-sm py-0">Del</button>
                                                    </form>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="col-md-6 border-start">
                                    <h5>Create New User</h5>
                                    <form method="post" class="mb-4">
                                        <input type="hidden" name="action" value="create_user">
                                        <div class="mb-2">
                                            <input type="text" name="new_username" class="form-control form-control-sm" placeholder="Username" required>
                                        </div>
                                        <div class="mb-2">
                                            <input type="password" name="new_password" class="form-control form-control-sm" placeholder="Password" required>
                                        </div>
                                        <button class="btn btn-success btn-sm w-100">Create User</button>
                                    </form>
                                    
                                    <hr>
                                    
                                    <h5>Change Your Password</h5>
                                    <form method="post">
                                        <input type="hidden" name="action" value="change_password">
                                        <div class="mb-2">
                                            <input type="password" name="new_password" class="form-control form-control-sm" placeholder="New Password" autocomplete="new-password">
                                        </div>
                                        <div class="mb-2">
                                            <input type="password" name="confirm_password" class="form-control form-control-sm" placeholder="Confirm" autocomplete="new-password">
                                        </div>
                                        <button type="submit" class="btn btn-secondary btn-sm w-100">Update My Password</button>
                                    </form>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS for Tabs -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
