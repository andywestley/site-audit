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
    $action = $_POST['action'] ?? 'run';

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

    if ($action === 'reset' && $script) {
        // Reset migration status: remove from migrations table so it becomes pending
        $delStmt = $pdo->prepare("DELETE FROM migrations WHERE filename = ?");
        $delStmt->execute([$script]);
        $output = "Migration '{$script}' has been reset to Pending status.";
        $status = "info";
    } elseif ($script === 'schema') {
        // Run Base Schema
        $schemaFile = $rootDir . '/db/schema.sql';
        if (file_exists($schemaFile)) {
            $sql = file_get_contents($schemaFile);
            try {
                // Execute schema safely (split by semicolon if needed, or just exec)
                $pdo->exec($sql);
                $output = $backupStatus . "Base schema applied successfully.";
                $status = "success";
            } catch (Throwable $e) {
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
            // Execute via include() within output buffering
            ob_start();
            $caughtException = null;
            try {
                echo $backupStatus;
                echo "Executing $script ...\n\n";
                
                include $targetScript;
            } catch (Throwable $e) {
                $caughtException = $e;
                echo "\nError: " . $e->getMessage();
                echo "\nTrace: " . $e->getTraceAsString();
            }
            $output = ob_get_clean();
            
            $lowerOutput = strtolower($output ?? '');
            
            // Smart error detection:
            // Check for explicit error patterns in output or caught exception
            $hasExplicitError = (
                preg_match('/(sqlstate\[|syntax error|uncaught exception|fatal error|\berror:|\bfailed:)/i', $output) ||
                preg_match('/migration\s+v?\d+\s+error/i', $output)
            );
            
            // Harmless idempotency notices (e.g. column already added)
            $isIdempotentNotice = (
                str_contains($lowerOutput, 'duplicate column') || 
                str_contains($lowerOutput, 'already exists')
            );

            if ($caughtException !== null || ($hasExplicitError && !$isIdempotentNotice)) {
                $status = "danger";
                // CRITICAL: A failed migration MUST NOT remain or be recorded as executed!
                $delStmt = $pdo->prepare("DELETE FROM migrations WHERE filename = ?");
                $delStmt->execute([$script]);
            } elseif ($isIdempotentNotice) {
                $status = "info";
            } else {
                $status = "success";
            }

            // Only record execution in migrations table if it genuinely succeeded or was an idempotent notice
            if ($status === "success" || $status === "info") {
                if ($driver === 'mysql') {
                    $stmt = $pdo->prepare("INSERT INTO migrations (filename, executed_at) VALUES (?, NOW()) ON DUPLICATE KEY UPDATE executed_at = NOW()");
                } else {
                    $stmt = $pdo->prepare("INSERT OR REPLACE INTO migrations (filename, executed_at) VALUES (?, CURRENT_TIMESTAMP)");
                }
                $stmt->execute([$script]);
            }

        } else {
            $output = $backupStatus . "Invalid or missing script selected.";
            $status = "danger";
        }
    }

    // Refresh migration states after POST processing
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
                                            <input type="hidden" name="action" value="run">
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
                                    <div class="list-group-item d-flex justify-content-between align-items-center bg-light mb-1">
                                        <div class="text-truncate me-2" style="max-width: 190px;">
                                            <code class="small text-dark fw-semibold"><?= htmlspecialchars($m['filename']) ?></code>
                                            <div class="text-muted" style="font-size: 0.72rem;"><i class="bi bi-clock me-1"></i><?= $m['executed_at'] ?></div>
                                        </div>
                                        <div class="d-flex gap-1">
                                            <form method="post" class="d-inline" onsubmit="return confirm('Re-run <?= htmlspecialchars($m['filename']) ?>?');">
                                                <input type="hidden" name="script" value="<?= htmlspecialchars($m['filename']) ?>">
                                                <input type="hidden" name="action" value="run">
                                                <button type="submit" class="btn btn-outline-secondary btn-sm rounded-pill px-2 py-0" title="Re-run this migration" style="font-size: 0.75rem; line-height: 1.5;">
                                                    <i class="bi bi-arrow-repeat"></i> Re-run
                                                </button>
                                            </form>
                                            <form method="post" class="d-inline" onsubmit="return confirm('Reset <?= htmlspecialchars($m['filename']) ?> back to Pending list?');">
                                                <input type="hidden" name="script" value="<?= htmlspecialchars($m['filename']) ?>">
                                                <input type="hidden" name="action" value="reset">
                                                <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-2 py-0" title="Unmark as executed (Move to Pending)" style="font-size: 0.75rem; line-height: 1.5;">
                                                    <i class="bi bi-arrow-counterclockwise"></i> Reset
                                                </button>
                                            </form>
                                        </div>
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
