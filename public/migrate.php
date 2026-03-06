<?php
/**
 * System Migration Controller.
 *
 * Manages database schema versioning and executes update scripts.
 * 
 * @package FourCore\UI\Admin
 * @author  FourCore
 */
require_once __DIR__ . '/includes/init.php';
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
$files = glob($rootDir . '/db/updates/update_db_v*.php');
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

    // ALWAYS Backup before any migration action (schema or script)
    $dbPath = realpath(__DIR__ . '/../db/database.sqlite');
    $backupDir = dirname($dbPath) . '/backups';
    if (!is_dir($backupDir)) {
        mkdir($backupDir, 0777, true);
    }
    $timestamp = date('Ymd_His');
    $backupPath = $backupDir . "/database_$timestamp.sqlite";
    
    $backupStatus = "";
    if (file_exists($dbPath)) {
        if (copy($dbPath, $backupPath)) {
            $backupStatus = "Automatic backup created: " . basename($backupPath) . "\n\n";
        } else {
            $backupStatus = "WARNING: Automatic backup failed. Proceeding with caution...\n\n";
        }
    }

    if ($script === 'schema') {
        // Run Base Schema
        $schemaFile = $rootDir . '/db/schema.sql';
        if (file_exists($schemaFile)) {
            $sql = file_get_contents($schemaFile);
            try {
                // Execute schema safely (split by semicolon if needed, or just exec)
                // SQLite PDO exec supports multiple statements usually
                $pdo->exec($sql);
                $output = $backupStatus . "Base schema applied successfully.";
                $status = "success";
            } catch (Exception $e) {
                $output = $backupStatus . "Schema Error: " . $e->getMessage();
                $status = "danger";
            }
        } else {
            $output = $backupStatus . "Schema file not found.";
            $status = "danger";
        }
    } else {
        // Resolve script path from the allowed list
        $targetScript = null;
        foreach ($migrations as $m) {
            if ($m['filename'] === $script) {
                $targetScript = $m['path'];
                break;
            }
        }

        if ($targetScript && file_exists($targetScript)) {
            // Execute via include() to avoid environment/PATH issues
            // This runs the script within the current PHP process, ensuring database access works
            ob_start();
            try {
                echo $backupStatus;
                // Helper message to distinguish output
                echo "Executing $script ...\n\n";
                
                // Include the script
                // We assume the script uses top-level code or functions we can call.
                // update_db_v*.php are usually immediate execution scripts.
                include $targetScript;
                
                $status = "success";
            } catch (Throwable $e) {
                // Catch generic Errors and Exceptions
                echo "\nError: " . $e->getMessage();
                echo "\nTrace: " . $e->getTraceAsString();
                $status = "danger";
            }
            $output = ob_get_clean();
            
            // Check output for success keywords if not already caught
            if (!$status) {
                 if (str_contains(strtolower($output), 'complete') || str_contains(strtolower($output), 'success')) {
                    $status = "success";
                } elseif (str_contains(strtolower($output), 'error') || str_contains(strtolower($output), 'fail')) {
                    $status = "danger";
                } else {
                    $status = "info";
                }
            }
        } else {
            $output = $backupStatus . "Invalid or missing script selected.";
            $status = "danger";
        }
    }
}

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Admin Settings', 'url' => '/admin/index.php'],
    ['label' => 'Database Migrations']
];

require_once __DIR__ . '/includes/header.php'; 
?>

<div class="row justify-content-center">
    <div class="col-md-9">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-warning text-dark d-flex justify-content-between align-items-center">
                <span><i class="bi bi-database-fill-gear me-2"></i> Database Migrations</span>
                <a href="/admin/index.php" class="btn btn-sm btn-outline-dark">Back to Settings</a>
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
