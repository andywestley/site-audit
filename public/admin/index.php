<?php
/**
 * @file index.php
 * @description Global administrative dashboard. Manages site inventory, worker health, and system-wide settings.
 * 
 * @package FourCore\Admin
 * @author  FourCore
 */
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'config') {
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
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('excluded_extensions', ?)")->execute([$exclusionString]);

        // Heuristic Thresholds
        $tmplThresh = (int) ($_POST['template_threshold'] ?? 80);
        $contThresh = (int) ($_POST['content_threshold'] ?? 10);
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('template_threshold', ?)")->execute([$tmplThresh]);
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('content_threshold', ?)")->execute([$contThresh]);

        // Scan Criteria
        $wcagLevel = $_POST['wcag_level'] ?? 'AA';
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('wcag_level', ?)")->execute([$wcagLevel]);

        $success = "General configuration saved.";
    } elseif ($action === 'workers') {
        $limit = (int) ($_POST['worker_limit'] ?? 10);
        $maxScanner = (int) ($_POST['max_scanner_workers'] ?? 3);
        $maxExporter = (int) ($_POST['max_exporter_workers'] ?? 1);
        $delay = (int) ($_POST['scan_delay'] ?? 1);
        $logSize = (int) ($_POST['log_max_size'] ?? 5);

        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('worker_limit', ?)")->execute([$limit]);
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('max_scanner_workers', ?)")->execute([$maxScanner]);
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('max_exporter_workers', ?)")->execute([$maxExporter]);
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('scan_delay', ?)")->execute([$delay]);
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('log_max_size', ?)")->execute([$logSize]);
        
        $nodePath = trim($_POST['node_binary_path'] ?? '');
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('node_binary_path', ?)")->execute([$nodePath]);
        
        $phpPath = trim($_POST['php_binary_path'] ?? '');
        $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('php_binary_path', ?)")->execute([$phpPath]);
        $success = "Worker settings updated.";
    } elseif ($action === 'validate_template') {
        $templateName = $_POST['template_name'] ?? '';
        $type = $_POST['template_type'] ?? 'overview';
        $path = __DIR__ . '/../../templates/' . $templateName;
        
        if (file_exists($path)) {
            try {
                $processor = new \PhpOffice\PhpWord\TemplateProcessor($path);
                $found = $processor->getVariables();
                
                // Master list of required placeholders from DOCX_TEMPLATE_GUIDE.md
                $required = [
                    'site_name', 'date', 'audit_target', 'health_score', 'total_issues', 
                    'total_unique_issues', 'pages_scanned', 'count_a', 'count_aa', 'count_aaa',
                    'unique_a', 'unique_aa', 'unique_aaa', 'wcag22a_total', 'wcag22aa_total', 
                    'wcag22aaa_total', 'wcag22a_unique', 'wcag22aa_unique', 'wcag22aaa_unique',
                    'wcag3_avg_score', 'wcag3_status', 'wcag3_is_bronze'
                ];
                
                if ($type === 'overview') {
                    $required = array_merge($required, ['i_message', 'i_code', 'i_level', 'i_pages', 'i_total', 'p_url', 'p_issues', 'p_resonance', 'e_label', 'e_unique', 'e_total', 'e_coverage', 'e_score']);
                }

                $missing = array_diff($required, $found);
                $extra = array_diff($found, $required);
                
                $validationResult = [
                    'name' => $templateName,
                    'found' => count($found),
                    'missing' => $missing,
                    'extra' => $extra
                ];
                $success = "Template '$templateName' validated. Results shown below.";
            } catch (\Exception $e) {
                $error = "Failed to load template: " . $e->getMessage();
            }
        } else {
            $error = "Template file not found.";
        }
    } elseif ($action === 'password') {
        // Password Update
        $pw = $_POST['new_password'] ?? '';
        $cpw = $_POST['confirm_password'] ?? '';
        if (!empty($pw)) {
            if ($pw === $cpw) {
                $auth = new \App\Auth($db);
                $username = $_SESSION['username'] ?? 'admin';
                if ($auth->changePassword($username, $pw)) {
                    $success = "Password updated successfully.";
                } else {
                    $error = "Failed to update password.";
                }
            } else {
                $error = "Passwords do not match.";
            }
        }
    } elseif ($action === 'repair_worker') {
        set_time_limit(300);
        $root = realpath(__DIR__ . '/../../');
        $nodeBinPath = '/opt/plesk/node/24/bin';
        $pathEnv = "export PATH=$nodeBinPath:\$PATH;";
        $cmd = "cd $root && $pathEnv rm -rf node_modules package-lock.json && $pathEnv npm install 2>&1";
        $repairOutput = shell_exec($cmd);
        $success = "Worker repair command executed.";
    }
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
        // Broad kill including full command line matching
        exec("pkill -9 -f node 2>&1", $output); 
        exec("killall -9 node 2>&1", $output); // Secondary fallback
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
        $migrationScript = __DIR__ . '/../../db/updates/update_db_v26_normalize_tags.php';
        if (file_exists($migrationScript)) {
            ob_start();
            include $migrationScript;
            $migrationOutput = ob_get_clean();
            $success = "Tag normalization complete. Check output below.";
        } else {
            $error = "Migration script not found.";
        }
    }

    if ($_POST['action'] === 'normalize_tags') {
        $migrationScript = __DIR__ . '/../../db/updates/update_db_v26_normalize_tags.php';
        if (file_exists($migrationScript)) {
            ob_start();
            include $migrationScript;
            $migrationOutput = ob_get_clean();
            $success = "Tag normalization complete. Check output below.";
        } else {
            $error = "Migration script not found.";
        }
    }


    if ($_POST['action'] === 'fix_brand_values') {
        $migrationScript = __DIR__ . '/../../db/updates/update_db_v49_brand_values_fix.php';
        if (file_exists($migrationScript)) {
            ob_start();
            include $migrationScript;
            $migrationOutput = ob_get_clean();
            $success = "Brand Values data fix complete. Check output below.";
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
$settings = array_merge([
    'worker_limit' => 10, 
    'max_scanner_workers' => 3, 
    'max_exporter_workers' => 1,
    'scan_delay' => 1, 
    'wcag_level' => 'AA', 
    'include_best_practices' => 1, 
    'log_max_size' => 5
], $rows);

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

$dbPathReal = realpath(__DIR__ . '/../../db/database.sqlite');
$pageStats = $pdo->query("SELECT status, count(*) as c FROM pages GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$queueSample = $pdo->query("SELECT id, url FROM pages WHERE status='queued' LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Admin Settings', 'url' => '/admin/index.php']
];

require_once __DIR__ . '/../includes/header.php'; ?>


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
                        <li class="nav-item">
                            <button class="nav-link" id="workers-tab" data-bs-toggle="tab" data-bs-target="#workers" type="button" role="tab">Workers</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="schedule-tab" data-bs-toggle="tab" data-bs-target="#schedule" type="button" role="tab">Schedule Manager</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="storage-tab" data-bs-toggle="tab" data-bs-target="#storage" type="button" role="tab"><i class="bi bi-hdd-fill me-1"></i> Storage</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="templates-tab" data-bs-toggle="tab" data-bs-target="#templates" type="button" role="tab"><i class="bi bi-file-earmark-word-fill me-1"></i> Audit Templates</button>
                        </li>
                    </ul>
                </div>
                <div class="card-body">
                    <div class="tab-content" id="adminTabsContent">
                        
                        <!-- TAB 1: CONFIGURATION (As Is) -->
                        <div class="tab-pane fade show active" id="config" role="tabpanel">
                            <form method="post">
                                <input type="hidden" name="action" value="config">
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
                                     <label class="form-label fw-bold small text-uppercase">Additional Extensions</label>
                                     <input type="text" name="custom_exclusions" class="form-control form-control-sm" placeholder="e.g. xml, css, js" value="<?= htmlspecialchars($settings['excluded_extensions'] ?? '') ?>">
                                     <div class="form-text extra-small">Comma-separated list of file extensions to always ignore.</div>
                                 </div>
                                
                                <hr>
                                <h5>Reporting Thresholds</h5>
                                <p class="text-muted small">Define when an issue is flagged as "Systemic / Template" vs "Isolated / Content".</p>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label fw-bold small text-uppercase">Template Threshold (%)</label>
                                        <div class="input-group input-group-sm">
                                            <input type="number" name="template_threshold" class="form-control" value="<?= $settings['template_threshold'] ?? 80 ?>" min="1" max="100">
                                            <span class="input-group-text px-2">%</span>
                                        </div>
                                        <div class="form-text extra-small">Issues appearing on more than this % of pages.</div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label fw-bold small text-uppercase">Content Threshold (%)</label>
                                        <div class="input-group input-group-sm">
                                            <input type="number" name="content_threshold" class="form-control" value="<?= $settings['content_threshold'] ?? 10 ?>" min="1" max="100">
                                            <span class="input-group-text px-2">%</span>
                                        </div>
                                        <div class="form-text extra-small">Issues appearing on fewer than this % of pages.</div>
                                    </div>
                                </div>

                                <hr>
                                <h5>Scan Criteria</h5>
                                <p class="text-muted small">Global defaults for all scans.</p>
                                <div class="mb-3">
                                    <label class="form-label fw-bold small text-uppercase">WCAG Level</label>
                                    <select name="wcag_level" class="form-select form-select-sm">
                                        <option value="AA" <?= ($settings['wcag_level'] ?? 'AA') === 'AA' ? 'selected' : '' ?>>Level AA (Standard)</option>
                                        <option value="AAA" <?= ($settings['wcag_level'] ?? 'AA') === 'AAA' ? 'selected' : '' ?>>Level AAA (Strict)</option>
                                    </select>
                                </div>
                                
                                <button type="submit" class="btn btn-primary mt-2">Save Configuration</button>
                            </form>
                        </div>

                        <!-- TAB: WORKERS -->
                        <div class="tab-pane fade" id="workers" role="tabpanel">
                            <form method="post">
                                <input type="hidden" name="action" value="workers">
                                <h5>Worker Orchestration</h5>
                                <p class="text-muted small">Configure concurrency limits for scanners and exporters. These are global limits across the system.</p>

                                <div class="row mb-4">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label fw-bold small text-uppercase">Node Executable Path</label>
                                        <input type="text" name="node_binary_path" class="form-control" placeholder="e.g. /usr/bin/node" value="<?= htmlspecialchars($settings['node_binary_path'] ?? '') ?>">
                                        <div class="form-text extra-small">Specify full path if 'node' command is not in path.</div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label fw-bold small text-uppercase">PHP Executable Path</label>
                                        <input type="text" name="php_binary_path" class="form-control" placeholder="e.g. /usr/bin/php" value="<?= htmlspecialchars($settings['php_binary_path'] ?? '') ?>">
                                        <div class="form-text extra-small">Required if background scripts fail to launch.</div>
                                    </div>
                                </div>
                                
                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <div class="card bg-light border-0 shadow-sm mb-3">
                                            <div class="card-body">
                                                <h6 class="fw-bold"><i class="bi bi-search me-2"></i>Scanner Workers</h6>
                                                <p class="text-muted extra-small">Handles accessibility and insight scans.</p>
                                                <div class="input-group">
                                                    <span class="input-group-text">Max Instances</span>
                                                    <input type="number" name="max_scanner_workers" class="form-control" value="<?= $settings['max_scanner_workers'] ?>" min="1" max="20">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="card bg-light border-0 shadow-sm mb-3">
                                            <div class="card-body">
                                                <h6 class="fw-bold"><i class="bi bi-file-earmark-pdf me-2"></i>Exporter Workers</h6>
                                                <p class="text-muted extra-small">Handles report generation and PDF conversion.</p>
                                                <div class="input-group">
                                                    <span class="input-group-text">Max Instances</span>
                                                    <input type="number" name="max_exporter_workers" class="form-control" value="<?= $settings['max_exporter_workers'] ?>" min="1" max="5">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label fw-bold small text-uppercase">Batch Limit</label>
                                        <input type="number" name="worker_limit" class="form-control" value="<?= $settings['worker_limit'] ?>" min="1" max="100">
                                        <div class="form-text extra-small">Pages per scanner instance.</div>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label fw-bold small text-uppercase">Scan Delay (sec)</label>
                                        <input type="number" name="scan_delay" class="form-control" value="<?= $settings['scan_delay'] ?>" min="0" max="10">
                                        <div class="form-text extra-small">Pause between pages.</div>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label fw-bold small text-uppercase">Max Log Size</label>
                                        <div class="input-group input-group-sm">
                                            <input type="number" name="log_max_size" class="form-control" value="<?= $settings['log_max_size'] ?>" min="1" max="100">
                                            <span class="input-group-text px-2">MB</span>
                                        </div>
                                        <div class="form-text extra-small">Auto-rotate logs at this size.</div>
                                    </div>
                                </div>

                                <div class="alert alert-info small d-flex align-items-center">
                                    <i class="bi bi-info-circle-fill fs-4 me-3"></i>
                                    <div>
                                        <strong>Note on Parallelism:</strong> Scanners and Exporters run in separate pools. Increasing these limits requires sufficient server RAM (approx 500MB+ per active scanner).
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-primary">Save Worker Settings</button>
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
                                <a href="/admin_logs.php" class="btn btn-outline-dark"><i class="bi bi-journal-text me-2"></i> View Logs</a>
                                <a href="/verify_db.php" class="btn btn-outline-info"><i class="bi bi-shield-check me-2"></i> Verify DB Schema</a>
                                <form method="post" style="display:inline;" onsubmit="return confirm('Remove all orphaned issues (Ghost Data)?');">
                                    <input type="hidden" name="action" value="prune_orphans">
                                    <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-2"></i> Prune Ghost Data</button>
                                </form>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="action" value="normalize_tags">
                                    <button type="submit" class="btn btn-outline-primary mb-2"><i class="bi bi-tag-fill me-2"></i> Normalize Score Tags</button>
                                </form>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="action" value="fix_brand_values">
                                    <button type="submit" class="btn btn-outline-warning mb-2"><i class="bi bi-magic me-2"></i> Fix Legacy Brand Value IDs</button>
                                </form>
                                <a href="/migrate.php" class="btn btn-warning mb-2 fw-bold"><i class="bi bi-cloud-arrow-down-fill me-2"></i> Manage DB Migrations</a>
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
                                    // Use pgrep -f for full process matching (more robust for Plesk/containers)
                                    $nodeOut = shell_exec('pgrep -a -f node') ?? '';
                                    
                                    // Fallback: If pgrep returns nothing, check ps aux as a safety net
                                    if (!trim($nodeOut)) {
                                        $psOut = shell_exec('ps aux | grep node | grep -v grep') ?? '';
                                        if (trim($psOut)) {
                                            $nodeOut = $psOut;
                                        }
                                    }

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

                        <!-- TAB 4: SCHEDULE MANAGER -->
                        <div class="tab-pane fade" id="schedule" role="tabpanel">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div>
                                    <h5>Visual Schedule Manager</h5>
                                    <p class="text-muted small mb-0">Drag and drop or click slots to reorganize site scan schedules. Only Weekly and Daily scans are shown.</p>
                                </div>
                                <div class="small d-flex align-items-center flex-wrap">
                                    <span class="badge bg-light text-dark border me-1">0 Jobs</span>
                                    <span class="badge bg-success-subtle text-dark border me-1">1-2 Jobs</span>
                                    <span class="badge bg-warning text-dark border me-1">3-5 Jobs</span>
                                    <span class="badge bg-danger text-white border me-1">6+ Jobs</span>
                                </div>
                            </div>

                            <div class="card border shadow-sm">
                                <div class="card-body p-2">
                                    <div id="adminScheduleGrid" style="display: grid; grid-template-columns: 60px repeat(7, 1fr); gap: 2px; font-size: 0.75rem; min-height: 400px; background: #f8f9fa;">
                                        <!-- Grid Generated by JS -->
                                        <div class="text-center p-5 w-100" style="grid-column: 1 / -1;">
                                            <div class="spinner-border spinner-border-sm text-primary me-2"></div> Loading global schedule...
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mt-3 text-end">
                                <small class="text-muted" id="scheduleStatus">Showing all active schedules.</small>
                            </div>
                        </div>

                        <!-- TAB 5: STORAGE MANAGER -->
                        <div class="tab-pane fade" id="storage" role="tabpanel">
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <div>
                                    <h5>Visual Asset Storage</h5>
                                    <p class="text-muted small mb-0">Monitor and manage screenshot storage across all sites.</p>
                                </div>
                                <button class="btn btn-danger btn-sm" onclick="clearAllScreenshots()"><i class="bi bi-trash3-fill me-1"></i> Kill Switch: Delete All</button>
                            </div>

                            <div class="row g-3 mb-4">
                                <div class="col-md-4">
                                    <div class="card bg-light border shadow-sm h-100">
                                        <div class="card-body text-center">
                                            <h6 class="text-muted small text-uppercase fw-bold">Total Screenshots</h6>
                                            <div class="h2 mb-0" id="globalFileCount">-</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="card bg-light border shadow-sm h-100">
                                        <div class="card-body text-center">
                                            <h6 class="text-muted small text-uppercase fw-bold">Disk Usage</h6>
                                            <div class="h2 mb-0" id="globalDiskUsage">-</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="card bg-light border shadow-sm h-100">
                                        <div class="card-body">
                                            <h6 class="text-muted small text-uppercase fw-bold text-center">System Capacity</h6>
                                            <div class="progress mb-2" style="height: 10px;">
                                                <div id="diskUsageBar" class="progress-bar bg-primary" role="progressbar" style="width: 0%"></div>
                                            </div>
                                            <div class="d-flex justify-content-between small text-muted">
                                                <span id="diskFree">- free</span>
                                                <span id="diskTotal">of -</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card border shadow-sm">
                                <div class="card-header bg-white">
                                    <h6 class="mb-0 small fw-bold text-muted text-uppercase">Storage Breakdown by Site</h6>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table table-hover mb-0 align-middle">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Site Name</th>
                                                    <th class="text-center">Journeys</th>
                                                    <th class="text-center">Pages</th>
                                                    <th class="text-center">Total Files</th>
                                                    <th class="text-end">Storage Used</th>
                                                    <th class="text-end">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody id="storageTableBody">
                                                <tr><td colspan="6" class="text-center py-4 text-muted">Loading stats...</td></tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- TAB: AUDIT TEMPLATES -->
                        <div class="tab-pane fade" id="templates" role="tabpanel">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div>
                                    <h5>Audit Report Templates</h5>
                                    <p class="text-muted small mb-0">Manage and validate DOCX templates used for Word export jobs. Templates are located in <code>/templates/*.docx</code>.</p>
                                </div>
                                <a href="/DOCX_TEMPLATE_GUIDE.md" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="bi bi-book me-1"></i> View Template Guide</a>
                            </div>
                            
                            <?php if (isset($validationResult)): ?>
                                <div class="card mb-4 border-<?= empty($validationResult['missing']) ? 'success' : 'warning' ?> shadow-sm">
                                    <div class="card-header bg-<?= empty($validationResult['missing']) ? 'success' : 'warning' ?> text-white py-2">
                                        <h6 class="mb-0 small fw-bold"><i class="bi bi-check-circle-fill me-2"></i> Validation Results: <?= htmlspecialchars($validationResult['name']) ?></h6>
                                    </div>
                                    <div class="card-body py-3">
                                        <div class="row text-center mb-3">
                                            <div class="col-4">
                                                <div class="h4 mb-0 text-success"><?= $validationResult['found'] ?></div>
                                                <div class="extra-small text-muted text-uppercase">Placeholders Found</div>
                                            </div>
                                            <div class="col-4">
                                                <div class="h4 mb-0 text-<?= empty($validationResult['missing']) ? 'dark' : 'danger' ?>"><?= count($validationResult['missing']) ?></div>
                                                <div class="extra-small text-muted text-uppercase">Missing Required</div>
                                            </div>
                                            <div class="col-4">
                                                <div class="h4 mb-0 text-info"><?= count($validationResult['extra']) ?></div>
                                                <div class="extra-small text-muted text-uppercase">Extra / Custom</div>
                                            </div>
                                        </div>

                                        <?php if (!empty($validationResult['missing'])): ?>
                                            <div class="alert alert-warning py-2 mb-2">
                                                <h6 class="mb-1 small fw-bold text-dark"><i class="bi bi-exclamation-triangle-fill me-2"></i> Missing Required Placeholders:</h6>
                                                <div class="extra-small">
                                                    <?php foreach($validationResult['missing'] as $m) echo "<span class='badge bg-white text-danger border me-1 mb-1' title='This placeholder was not found in the file.'>\${{$m}}</span>"; ?>
                                                </div>
                                                <div class="extra-small mt-2 text-muted">Note: Dynamic table rows (e.g. <code>\${i_message}</code>) MUST be inside a table row and correctly formatted as a single string to enable cloning.</div>
                                            </div>
                                        <?php else: ?>
                                            <div class="alert alert-success py-2 mb-2">
                                                <h6 class="mb-0 small fw-bold text-success"><i class="bi bi-check-all me-2"></i> All required placeholders are present!</h6>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!empty($validationResult['extra'])): ?>
                                            <div class="mt-2">
                                                <h6 class="mb-1 small fw-bold text-muted">Extra Placeholders / Unrecognized:</h6>
                                                <div class="extra-small">
                                                    <?php foreach($validationResult['extra'] as $e) echo "<span class='badge bg-light text-dark border me-1 mb-1'>\${{$e}}</span>"; ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        <div class="mt-2 text-end">
                                            <button class="btn btn-sm btn-outline-secondary" onclick="this.closest('.card').remove()">Dismiss</button>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Template Name</th>
                                            <th>Type Hint</th>
                                            <th>Size</th>
                                            <th class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                            // Using an absolute path to ensure we find the templates correctly
                                            $tplDir = realpath(__DIR__ . '/../../templates');
                                            $files = glob("$tplDir/*.docx");
                                            if (empty($files)):
                                        ?>
                                            <tr><td colspan="4" class="text-center py-4 text-muted">No .docx templates found in /templates/.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($files as $f): 
                                                $name = basename($f);
                                                $type = str_contains($name, 'overview') ? 'overview' : (str_contains($name, 'engine') ? 'engine' : 'page');
                                            ?>
                                                <tr>
                                                    <td>
                                                        <div class="fw-bold"><i class="bi bi-file-earmark-word me-2 text-primary"></i><?= htmlspecialchars($name) ?></div>
                                                    </td>
                                                    <td><span class="badge bg-light text-dark border"><?= ucfirst($type) ?></span></td>
                                                    <td class="small text-muted"><?= round(filesize($f) / 1024, 1) ?> KB</td>
                                                    <td class="text-end">
                                                        <form method="post" style="display:inline;">
                                                            <input type="hidden" name="action" value="validate_template">
                                                            <input type="hidden" name="template_name" value="<?= htmlspecialchars($name) ?>">
                                                            <input type="hidden" name="template_type" value="<?= $type ?>">
                                                            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search me-1"></i> Validate</button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <style>
                            #adminScheduleGrid .slot {
                                min-height: 40px;
                                border: 1px solid #eee;
                                border-radius: 4px;
                                padding: 2px;
                                position: relative;
                                cursor: pointer;
                                transition: background 0.2s;
                            }
                            #adminScheduleGrid .slot:hover { background-color: rgba(0,123,255,0.05); border-color: #007bff; }
                            #adminScheduleGrid .slot.drag-over { background-color: #e3f2fd; border: 2px dashed #007bff; }
                            #adminScheduleGrid .job-pill {
                                font-size: 0.65rem;
                                padding: 1px 4px;
                                margin-bottom: 2px;
                                border-radius: 3px;
                                white-space: nowrap;
                                overflow: hidden;
                                text-overflow: ellipsis;
                                display: block;
                                background: #fff;
                                border: 1px solid #ddd;
                                cursor: grab;
                            }
                            #adminScheduleGrid .job-pill:active { cursor: grabbing; }
                            #adminScheduleGrid .job-pill.dragging { opacity: 0.5; }
                        </style>

                        <script>
                            document.addEventListener('DOMContentLoaded', function() {
                                const daysShort = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                                const daysFull = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
                                
                                // --- SCHEDULE MANAGER LOGIC ---
                                const scheduleGrid = document.getElementById('adminScheduleGrid');
                                const scheduleStatus = document.getElementById('scheduleStatus');
                                let allSchedules = [];

                                function loadAdminSchedules() {
                                    fetch('/api/schedules.php')
                                        .then(r => r.json())
                                        .then(data => {
                                            if(data.success) {
                                                allSchedules = data.schedules;
                                                renderAdminGrid();
                                            }
                                        });
                                }

                                function renderAdminGrid() {
                                    let html = '';
                                    html += '<div class="bg-white"></div>';
                                    daysShort.forEach(d => html += `<div class="text-center fw-bold py-2 bg-white border-bottom">${d}</div>`);

                                    for (let h = 0; h < 24; h++) {
                                        const timeLabel = `${h.toString().padStart(2, '0')}:00`;
                                        html += `<div class="text-end pe-2 text-muted fw-bold bg-white d-flex align-items-center justify-content-end" style="font-size:0.7em; height: 100%;">${timeLabel}</div>`;

                                        for (let d = 0; d < 7; d++) {
                                            const jobs = allSchedules.filter(s => {
                                                const sHour = parseInt(s.time.split(':')[0]);
                                                if (s.frequency === 'daily') return sHour === h;
                                                if (s.frequency === 'weekly') return s.day === d && sHour === h;
                                                return false;
                                            });

                                            let bgClass = 'bg-white';
                                            if (jobs.length > 0) bgClass = 'bg-success-subtle';
                                            if (jobs.length > 2) bgClass = 'bg-warning-subtle';
                                            if (jobs.length > 5) bgClass = 'bg-danger-subtle';

                                            html += `
                                                <div class="slot ${bgClass}" 
                                                     data-day="${d}" 
                                                     data-hour="${h}"
                                                     ondragover="event.preventDefault(); this.classList.add('drag-over')"
                                                     ondragleave="this.classList.remove('drag-over')"
                                                     ondrop="handleDrop(event, ${d}, ${h})">
                                                    ${jobs.map(j => `
                                                        <div class="job-pill" 
                                                             draggable="true" 
                                                             ondragstart="handleDragStart(event, ${j.id})"
                                                             title="${j.name} (${j.mode})">
                                                            ${j.name}
                                                        </div>
                                                    `).join('')}
                                                </div>
                                            `;
                                        }
                                    }
                                    scheduleGrid.innerHTML = html;
                                }

                                window.handleDragStart = function(e, id) {
                                    e.dataTransfer.setData('text/plain', id);
                                    e.target.classList.add('dragging');
                                };

                                window.handleDrop = function(e, day, hour) {
                                    e.preventDefault();
                                    e.currentTarget.classList.remove('drag-over');
                                    
                                    const siteId = e.dataTransfer.getData('text/plain');
                                    const site = allSchedules.find(s => s.id == siteId);
                                    if (!site) return;

                                    const timeStr = `${hour.toString().padStart(2, '0')}:00`;
                                    const oldDay = site.day;
                                    const oldTime = site.time;

                                    site.day = day;
                                    site.time = timeStr;
                                    renderAdminGrid();
                                    scheduleStatus.innerText = `Updating schedule for ${site.name}...`;

                                    fetch('/api/schedules.php?action=update', {
                                        method: 'POST',
                                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                                        body: `id=${site.id}&day=${day}&time=${encodeURIComponent(timeStr)}`
                                    })
                                    .then(r => r.json())
                                    .then(res => {
                                        if(res.success) {
                                            scheduleStatus.innerText = `Updated ${site.name} to ${daysFull[day]} at ${timeStr}.`;
                                            setTimeout(() => scheduleStatus.innerText = 'Showing all active schedules.', 3000);
                                        } else {
                                            alert("Failed to update schedule: " + res.message);
                                            site.day = oldDay;
                                            site.time = oldTime;
                                            renderAdminGrid();
                                        }
                                    })
                                    .catch(err => {
                                        site.day = oldDay;
                                        site.time = oldTime;
                                        renderAdminGrid();
                                        alert('Network error: ' + err);
                                    });
                                };

                                // --- STORAGE MANAGER LOGIC ---
                                function loadStorageStats() {
                                    fetch('/api/storage.php?action=stats')
                                        .then(r => r.json())
                                        .then(data => {
                                            if (data.success) {
                                                document.getElementById('globalFileCount').innerText = data.global.count.toLocaleString();
                                                document.getElementById('globalDiskUsage').innerText = data.global.size_fmt;
                                                
                                                const bar = document.getElementById('diskUsageBar');
                                                bar.style.width = data.global.usage_pct + '%';
                                                bar.classList.remove('bg-primary', 'bg-warning', 'bg-danger');
                                                if (data.global.usage_pct > 90) bar.classList.add('bg-danger');
                                                else if (data.global.usage_pct > 70) bar.classList.add('bg-warning');
                                                else bar.classList.add('bg-primary');

                                                document.getElementById('diskFree').innerText = data.global.disk_free_fmt + ' free';
                                                document.getElementById('diskTotal').innerText = 'of ' + data.global.disk_total_fmt;

                                                const tbody = document.getElementById('storageTableBody');
                                                if (data.sites.length === 0) {
                                                    tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">No site data found.</td></tr>';
                                                    return;
                                                }

                                                let html = '';
                                                data.sites.sort((a, b) => b.total_size - a.total_size);
                                                data.sites.forEach(site => {
                                                    html += `
                                                        <tr>
                                                            <td>
                                                                <div class="fw-bold">${site.name}</div>
                                                                <div class="small text-muted">ID: ${site.id}</div>
                                                            </td>
                                                            <td class="text-center">
                                                                <span class="badge bg-light text-dark border">${site.journey_count} files</span>
                                                            </td>
                                                            <td class="text-center">
                                                                <span class="badge bg-light text-dark border">${site.page_count} files</span>
                                                            </td>
                                                            <td class="text-center"><div class="fw-bold">${site.total_count}</div></td>
                                                            <td class="text-end"><div class="fw-bold text-primary">${site.total_size_fmt}</div></td>
                                                            <td class="text-end">
                                                                <button class="btn btn-outline-danger btn-sm" onclick="clearSiteScreenshots(${site.id}, '${site.name}')">
                                                                    <i class="bi bi-eraser"></i> Purge
                                                                </button>
                                                            </td>
                                                        </tr>`;
                                                });
                                                tbody.innerHTML = html;
                                            }
                                        });
                                }

                                window.clearAllScreenshots = function() {
                                    if (confirm("CRITICAL WARNING: This will delete EVERY screenshot captured across ALL sites. This action cannot be undone.\n\nAre you absolutely sure?")) {
                                        fetch('/api/storage.php?action=clear_all')
                                            .then(r => r.json())
                                            .then(res => {
                                                if (res.success) {
                                                    loadStorageStats();
                                                    alert("All screenshots have been deleted.");
                                                }
                                            });
                                    }
                                };

                                window.clearSiteScreenshots = function(id, name) {
                                    if (confirm(`Delete all screenshots for site "${name}"?`)) {
                                        fetch(`/api/storage.php?action=clear_site&site_id=${id}`)
                                            .then(r => r.json())
                                            .then(res => {
                                                if (res.success) loadStorageStats();
                                            });
                                    }
                                };

                                // Event Listeners for Tab Show
                                document.getElementById('schedule-tab').addEventListener('shown.bs.tab', loadAdminSchedules);
                                document.getElementById('storage-tab').addEventListener('shown.bs.tab', loadStorageStats);

                                // Initial Load
                                loadAdminSchedules();
                            });
                        </script>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
