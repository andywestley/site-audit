<?php
/**
 * System Migration Controller.
 *
 * Manages database schema versioning and executes update scripts.
 * 
 * @package Site Audit\UI\Admin
 * @author  Site Audit
 */
require_once __DIR__ . '/includes/init.php';
use App\Database;
use App\Auth;

// Auth Check
$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

// Check if DB is initialized (has tables)
$driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
if ($driver === 'mysql') {
    $tables = $pdo->query("SELECT count(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
} else {
    $tables = $pdo->query("SELECT count(*) FROM sqlite_master WHERE type='table'")->fetchColumn();
}
$isFreshInstall = ($tables == 0);

if (!$isFreshInstall) {
    $auth = new Auth($db);
    $auth->requireLogin();
}

// Ensure migrations table exists directly to gracefully handle upgrades
if ($driver === 'mysql') {
    $pdo->exec("CREATE TABLE IF NOT EXISTS migrations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        filename VARCHAR(255) UNIQUE NOT NULL,
        executed_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
} else {
    $pdo->exec("CREATE TABLE IF NOT EXISTS migrations (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        filename TEXT UNIQUE NOT NULL,
        executed_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
}

// Locate Migration Scripts
$rootDir = realpath(__DIR__ . '/../');
$files = glob($rootDir . '/db/updates/update_db_v*.php');
natsort($files); // Sort by natural order (v2, v10, v11...)

// Fetch Executed
$executedFiles = $pdo->query("SELECT filename, executed_at FROM migrations")->fetchAll(PDO::FETCH_ASSOC);
$executedMap = [];
foreach ($executedFiles as $row) {
    $executedMap[$row['filename']] = $row['executed_at'];
}

$pendingMigrations = [];
$executedMigrations = [];

foreach ($files as $f) {
    $basename = basename($f);
    $migration = [
        'filename' => $basename,
        'path' => $f,
        'executed_at' => $executedMap[$basename] ?? null
    ];
    if (isset($executedMap[$basename])) {
        $executedMigrations[] = $migration;
    } else {
        $pendingMigrations[] = $migration;
    }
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
        $allMigrations = array_merge($pendingMigrations, $executedMigrations);
        foreach ($allMigrations as $m) {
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
            
            // Check output for success/info/danger
            if (!$status) {
                $lowerOutput = strtolower($output);
                
                // Idempotency check: If it's just a "duplicate column" or "already exists" error, it's actually a success/info
                if (str_contains($lowerOutput, 'duplicate column name') || str_contains($lowerOutput, 'already exists')) {
                    $status = "info";
                } elseif (str_contains($lowerOutput, 'complete') || str_contains($lowerOutput, 'success')) {
                    $status = "success";
                } elseif (str_contains($lowerOutput, 'error') || str_contains($lowerOutput, 'fail')) {
                    $status = "danger";
                } else {
                    $status = "info";
                }
            }

            // Record execution on success
            if ($status === "success" || $status === "info") {
                $insertCmd = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
                $stmt = $pdo->prepare("$insertCmd INTO migrations (filename) VALUES (?)");
                $stmt->execute([$script]);
                
                // Move from pending to executed in the current request cycle so UI updates immediately
                foreach ($pendingMigrations as $k => $m) {
                    if ($m['filename'] === $script) {
                        $m['executed_at'] = date('Y-m-d H:i:s');
                        $executedMigrations[] = $m;
                        unset($pendingMigrations[$k]);
                        break;
                    }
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

                <div class="row">
                    <div class="col-md-6 border-end">
                        <h6 class="border-bottom pb-2 mb-3 text-primary"><i class="bi bi-cloud-arrow-down me-2"></i>Pending Migrations (<?= count($pendingMigrations) ?>)</h6>
                        
                        <?php if (empty($pendingMigrations)): ?>
                            <div class="text-muted small"><i class="bi bi-check-circle me-1"></i> No pending updates. System is up to date.</div>
                        <?php else: ?>
                            <div class="list-group">
                                <?php foreach ($pendingMigrations as $m): ?>
                                    <div class="list-group-item d-flex justify-content-between align-items-center mb-1">
                                        <div class="text-truncate me-2" style="max-width: 200px;">
                                            <code class="small"><?= htmlspecialchars($m['filename']) ?></code>
                                        </div>
                                        <form method="post" onsubmit="return confirm('Execute <?= htmlspecialchars($m['filename']) ?>?');">
                                            <input type="hidden" name="script" value="<?= htmlspecialchars($m['filename']) ?>">
                                            <button class="btn btn-primary btn-sm rounded-pill"><i class="bi bi-play-fill"></i> Run</button>
                                        </form>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="col-md-6">
                        <h6 class="border-bottom pb-2 mb-3 text-success"><i class="bi bi-check-circle-fill me-2"></i>Executed Scripts (<?= count($executedMigrations) ?>)</h6>
                        
                        <?php if (empty($executedMigrations)): ?>
                            <div class="text-muted small">No scripts have been recorded as executed.</div>
                        <?php else: ?>
                            <div class="list-group">
                                <?php foreach (array_reverse($executedMigrations) as $m): ?>
                                    <div class="list-group-item d-flex justify-content-between align-items-center bg-light mb-1 border-0">
                                        <div class="text-truncate" style="max-width: 250px;">
                                            <code class="small text-muted"><?= htmlspecialchars($m['filename']) ?></code>
                                            <div class="small text-muted" style="font-size: 0.7em;">Ran: <?= $m['executed_at'] ?></div>
                                        </div>
                                        <i class="bi bi-check-lg text-success fs-5"></i>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
            </div>
        </div>
        
        <div class="alert alert-info small">
            <i class="bi bi-info-circle me-1"></i> <strong>Note:</strong> Update scripts are executed via PHP CLI in the root directory. Ensure <code>php</code> is in the system PATH.
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
