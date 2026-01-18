<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;
use App\Auth;

// Auth Check
$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

// Check if DB is initialized (has tables)
$tables = $pdo->query("SELECT count(*) FROM sqlite_master WHERE type='table'")->fetchColumn();
$isFreshInstall = ($tables == 0);

if (!$isFreshInstall) {
    $auth = new Auth($db);
    $auth->requireLogin();
}

// Locate Migration Scripts
$rootDir = realpath(__DIR__ . '/../');
$files = glob($rootDir . '/update_db_v*.php');
natsort($files); // Sort by natural order (v2, v10, v11...)

$migrations = [];
foreach ($files as $f) {
    $migrations[] = [
        'filename' => basename($f),
        'path' => $f
    ];
}

$output = "";
$status = "";

// Handle Execution
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $script = $_POST['script'] ?? '';
    if ($script === 'schema') {
        // Run Base Schema
        $schemaFile = $rootDir . '/db/schema.sql';
        if (file_exists($schemaFile)) {
            $sql = file_get_contents($schemaFile);
            try {
                // Execute schema safely (split by semicolon if needed, or just exec)
                // SQLite PDO exec supports multiple statements usually
                $pdo->exec($sql);
                $output = "Base schema applied successfully.";
                $status = "success";
            } catch (Exception $e) {
                $output = "Schema Error: " . $e->getMessage();
                $status = "danger";
            }
        } else {
            $output = "Schema file not found.";
            $status = "danger";
        }
    } elseif (!empty($script) && file_exists($rootDir . '/' . $script)) {
        // Run specific migration script
        // Security: Ensure script is one of the allowed files
        if (in_array($rootDir . DIRECTORY_SEPARATOR . $script, $files) || in_array($rootDir . '/' . $script, $files)) {

            // Resolve PHP Binary
            $phpBinary = 'php'; // Default fallback
            if (defined('PHP_BINARY') && PHP_BINARY) {
                $phpBinary = PHP_BINARY;
                // If running as FPM/CGI, try to find the CLI version
                if (strpos($phpBinary, 'fpm') !== false || strpos($phpBinary, 'cgi') !== false) {
                    $candidate = str_replace(['-fpm', '-cgi', 'sbin'], ['', '', 'bin'], $phpBinary);
                    if (file_exists($candidate) && is_executable($candidate)) {
                        $phpBinary = $candidate;
                    } else {
                        // Try common Plesk/cPanel paths if auto-detection fails
                        $common = [
                           '/opt/plesk/php/8.4/bin/php',
                           '/opt/plesk/php/8.3/bin/php', 
                           '/opt/plesk/php/8.2/bin/php', 
                           '/opt/plesk/php/8.1/bin/php',
                           '/usr/bin/php',
                           '/usr/local/bin/php'
                        ];
                        foreach ($common as $p) {
                            if (file_exists($p) && is_executable($p)) {
                                $phpBinary = $p;
                                break;
                            }
                        }
                    }
                }
            }

            // Execute via shell with resolved binary
            $cmd = "cd " . escapeshellarg($rootDir) . " && " . escapeshellarg($phpBinary) . " " . escapeshellarg($script) . " 2>&1";
            $output = shell_exec($cmd);
            $status = "info"; // Unknown success/fail from shell output alone, usually check text
            if (empty($output)) $output = "(No output returned)";
            
            if (str_contains(strtolower($output), 'complete') || str_contains(strtolower($output), 'success')) {
                $status = "success";
            } elseif (str_contains(strtolower($output), 'error') || str_contains(strtolower($output), 'fail')) {
                $status = "danger";
            }
        } else {
            $output = "Invalid script selected.";
            $status = "danger";
        }
    }
}

require_once __DIR__ . '/includes/header.php'; 
?>

<div class="row justify-content-center">
    <div class="col-md-9">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-warning text-dark d-flex justify-content-between align-items-center">
                <span><i class="bi bi-database-fill-gear me-2"></i> Database Migrations</span>
                <a href="settings.php" class="btn btn-sm btn-outline-dark">Back to Settings</a>
            </div>
            <div class="card-body">
                <p>Manage database schema updates. Run the <strong>Base Schema</strong> for new installs, or individual <strong>Update Scripts</strong> for upgrades.</p>

                <?php if ($output): ?>
                    <div class="alert alert-<?= $status ?> mb-4">
                        <strong>Result:</strong>
                        <pre class="mb-0 mt-2 p-2 bg-light border rounded" style="white-space: pre-wrap;"><?= htmlspecialchars($output) ?></pre>
                    </div>
                <?php endif; ?>

                <div class="list-group mb-4">
                    <div class="list-group-item d-flex justify-content-between align-items-center bg-light">
                        <div>
                            <strong>Base Schema</strong>
                            <div class="small text-muted">db/schema.sql (Safe to run multiple times)</div>
                        </div>
                        <form method="post" onsubmit="return confirm('Run base schema check?');">
                            <input type="hidden" name="script" value="schema">
                            <button class="btn btn-primary btn-sm">Run Schema Check</button>
                        </form>
                    </div>
                </div>

                <h6 class="border-bottom pb-2 mb-3">Available Update Scripts</h6>
                
                <?php if (empty($migrations)): ?>
                    <div class="text-muted">No update scripts found in root directory.</div>
                <?php else: ?>
                    <div class="list-group">
                        <?php foreach ($migrations as $m): ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <code><?= htmlspecialchars($m['filename']) ?></code>
                                </div>
                                <form method="post" onsubmit="return confirm('Execute <?= htmlspecialchars($m['filename']) ?>?');">
                                    <input type="hidden" name="script" value="<?= htmlspecialchars($m['filename']) ?>">
                                    <button class="btn btn-outline-primary btn-sm">Run Script</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                
            </div>
        </div>
        
        <div class="alert alert-info small">
            <i class="bi bi-info-circle me-1"></i> <strong>Note:</strong> Update scripts are executed via PHP CLI in the root directory. Ensure <code>php</code> is in the system PATH.
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
