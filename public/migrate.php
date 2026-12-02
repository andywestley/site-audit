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

// Use global database instance
$db = getDatabase();
$pdo = $db->getPdo();
$driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

// Check if DB is initialized (has tables)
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

// Fetch Executed Migrations
$executedFiles = $pdo->query("SELECT filename, executed_at FROM migrations")->fetchAll(PDO::FETCH_ASSOC);
$executedMap = [];
foreach ($executedFiles as $row) {
    $executedMap[$row['filename']] = $row['executed_at'];
}

$allMigrations = [];
$pendingMigrations = [];
$executedMigrations = [];

foreach ($files as $f) {
    $basename = basename($f);
    $isExecuted = isset($executedMap[$basename]);
    $item = [
        'filename' => $basename,
        'path' => $f,
        'is_executed' => $isExecuted,
        'executed_at' => $executedMap[$basename] ?? null
    ];
    $allMigrations[] = $item;
    if ($isExecuted) {
        $executedMigrations[] = $item;
    } else {
        $pendingMigrations[] = $item;
    }
}

$output = "";
$status = "";

// Helper: Safe SQLite file backup (only when using SQLite)
function createSafeSqliteBackup(string $driver): string {
    if ($driver !== 'sqlite') {
        return "";
    }
    $sqliteFile = __DIR__ . '/../db/database.sqlite';
    if (!file_exists($sqliteFile) || filesize($sqliteFile) === 0) {
        return "";
    }
    $backupDir = __DIR__ . '/../db/backups';
    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0777, true);
    }
    if (is_dir($backupDir)) {
        $timestamp = date('Ymd_His');
        $backupPath = $backupDir . "/database_$timestamp.sqlite";
        if (@copy($sqliteFile, $backupPath)) {
            return "Automatic SQLite backup created: " . basename($backupPath) . "\n\n";
        }
    }
    return "";
}

// Handle POST Execution Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $script = $_POST['script'] ?? '';
    $action = $_POST['action'] ?? 'run';
    $backupStatus = createSafeSqliteBackup($driver);

    if ($action === 'reset' && $script) {
        // Reset single migration status
        $delStmt = $pdo->prepare("DELETE FROM migrations WHERE filename = ?");
        $delStmt->execute([$script]);
        $output = "Migration '{$script}' has been reset to Pending status.";
        $status = "info";

    } elseif ($action === 'mark_executed' && $script) {
        // Mark single migration as executed without running (ideal for instances created with a modern schema)
        if ($driver === 'mysql') {
            $stmt = $pdo->prepare("INSERT INTO migrations (filename, executed_at) VALUES (?, NOW()) ON DUPLICATE KEY UPDATE executed_at = NOW()");
        } else {
            $stmt = $pdo->prepare("INSERT OR REPLACE INTO migrations (filename, executed_at) VALUES (?, CURRENT_TIMESTAMP)");
        }
        $stmt->execute([$script]);
        $output = "Migration '{$script}' has been marked as EXECUTED (script was not executed).";
        $status = "success";

    } elseif ($action === 'baseline_all') {
        // Mark all available migrations as executed without running (for databases initialized with a complete recent schema dump)
        $markedCount = 0;
        foreach ($allMigrations as $m) {
            $mFile = $m['filename'];
            if ($driver === 'mysql') {
                $stmt = $pdo->prepare("INSERT INTO migrations (filename, executed_at) VALUES (?, NOW()) ON DUPLICATE KEY UPDATE executed_at = NOW()");
            } else {
                $stmt = $pdo->prepare("INSERT OR REPLACE INTO migrations (filename, executed_at) VALUES (?, CURRENT_TIMESTAMP)");
            }
            $stmt->execute([$mFile]);
            $markedCount++;
        }
        $output = "Database Baselined: Marked all {$markedCount} migration scripts as EXECUTED.\nAll existing schema versions are now registered in the migrations tracker.";
        $status = "success";

    } elseif ($action === 'mark_prior' && $script) {
        // Mark all migrations up to and including the selected script as executed
        $markedCount = 0;
        foreach ($allMigrations as $m) {
            $mFile = $m['filename'];
            if ($driver === 'mysql') {
                $stmt = $pdo->prepare("INSERT INTO migrations (filename, executed_at) VALUES (?, NOW()) ON DUPLICATE KEY UPDATE executed_at = NOW()");
            } else {
                $stmt = $pdo->prepare("INSERT OR REPLACE INTO migrations (filename, executed_at) VALUES (?, CURRENT_TIMESTAMP)");
            }
            $stmt->execute([$mFile]);
            $markedCount++;
            if ($mFile === $script) {
                break;
            }
        }
        $output = "Marked {$markedCount} migration script(s) up to '{$script}' as EXECUTED.";
        $status = "success";

    } elseif ($action === 'run_all') {
        // Batch Run All Pending Migrations in Sequence
        $runLog = [];
        $runLog[] = $backupStatus . "Starting batch execution of " . count($pendingMigrations) . " pending migration(s)...\n";
        $successCount = 0;
        $failedCount = 0;

        foreach ($pendingMigrations as $m) {
            $mFile = $m['filename'];
            $mPath = $m['path'];
            $runLog[] = "------------------------------------------------------------";
            $runLog[] = "Running: $mFile ...";

            ob_start();
            $caughtException = null;
            try {
                include $mPath;
            } catch (Throwable $e) {
                $caughtException = $e;
                echo "\nNotice/Error: " . $e->getMessage() . "\n";
            }
            $scriptOut = ob_get_clean();
            $runLog[] = trim($scriptOut);

            $lowerOut = strtolower($scriptOut ?? '');
            $isIdempotentNotice = (
                str_contains($lowerOut, 'duplicate column') || 
                str_contains($lowerOut, 'already exists') ||
                str_contains($lowerOut, 'table already exists') ||
                str_contains($lowerOut, 'column already exists') ||
                str_contains($lowerOut, 'duplicate key') ||
                str_contains($lowerOut, 'successful or table already exists')
            );

            $hasFatalError = false;
            if ($caughtException !== null && !$isIdempotentNotice) {
                $hasFatalError = true;
            } elseif (preg_match('/(fatal error|\berror:\s*uncaught)/i', $scriptOut) && !$isIdempotentNotice) {
                $hasFatalError = true;
            }

            if ($hasFatalError) {
                $failedCount++;
                $runLog[] = "❌ FAILED: $mFile";
                $delStmt = $pdo->prepare("DELETE FROM migrations WHERE filename = ?");
                $delStmt->execute([$mFile]);
                $runLog[] = "\nStopping batch sequence due to fatal error in $mFile. You can run individual scripts or mark this migration as executed.";
                break; // Stop batch execution on hard failure
            } else {
                $successCount++;
                $runLog[] = "✅ SUCCESS: $mFile";
                if ($driver === 'mysql') {
                    $insStmt = $pdo->prepare("INSERT INTO migrations (filename, executed_at) VALUES (?, NOW()) ON DUPLICATE KEY UPDATE executed_at = NOW()");
                } else {
                    $insStmt = $pdo->prepare("INSERT OR REPLACE INTO migrations (filename, executed_at) VALUES (?, CURRENT_TIMESTAMP)");
                }
                $insStmt->execute([$mFile]);
            }
        }

        $runLog[] = "============================================================";
        $runLog[] = "Batch completed: $successCount succeeded, $failedCount failed.";
        $output = implode("\n", $runLog);
        $status = ($failedCount === 0) ? "success" : "warning";

    } elseif ($script === 'schema') {
        // Run Base Schema
        $schemaFile = $rootDir . '/db/schema.sql';
        if (file_exists($schemaFile)) {
            $sql = file_get_contents($schemaFile);
            try {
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
        // Execute single target script
        $targetScript = null;
        foreach ($allMigrations as $m) {
            if ($m['filename'] === $script) {
                $targetScript = $m['path'];
                break;
            }
        }

        if ($targetScript && file_exists($targetScript)) {
            ob_start();
            $caughtException = null;
            try {
                echo $backupStatus;
                echo "Executing $script ...\n\n";
                include $targetScript;
            } catch (Throwable $e) {
                $caughtException = $e;
                echo "\nNotice/Error: " . $e->getMessage();
                echo "\nTrace: " . $e->getTraceAsString();
            }
            $output = ob_get_clean();
            $lowerOutput = strtolower($output ?? '');

            $isIdempotentNotice = (
                str_contains($lowerOutput, 'duplicate column') || 
                str_contains($lowerOutput, 'already exists') ||
                str_contains($lowerOutput, 'table already exists') ||
                str_contains($lowerOutput, 'column already exists') ||
                str_contains($lowerOutput, 'duplicate key') ||
                str_contains($lowerOutput, 'successful or table already exists')
            );

            $hasFatalError = false;
            if ($caughtException !== null && !$isIdempotentNotice) {
                $hasFatalError = true;
            } elseif (preg_match('/(fatal error|\berror:\s*uncaught)/i', $output) && !$isIdempotentNotice) {
                $hasFatalError = true;
            }

            if ($hasFatalError) {
                $status = "danger";
                $delStmt = $pdo->prepare("DELETE FROM migrations WHERE filename = ?");
                $delStmt->execute([$script]);
            } elseif ($isIdempotentNotice) {
                $status = "info";
            } else {
                $status = "success";
            }

            if ($status === "success" || $status === "info") {
                if ($driver === 'mysql') {
                    $insStmt = $pdo->prepare("INSERT INTO migrations (filename, executed_at) VALUES (?, NOW()) ON DUPLICATE KEY UPDATE executed_at = NOW()");
                } else {
                    $insStmt = $pdo->prepare("INSERT OR REPLACE INTO migrations (filename, executed_at) VALUES (?, CURRENT_TIMESTAMP)");
                }
                $insStmt->execute([$script]);
            }
        } else {
            $output = $backupStatus . "Invalid or missing script selected: " . htmlspecialchars($script);
            $status = "danger";
        }
    }

    // Refresh migration states after POST processing
    $executedFiles = $pdo->query("SELECT filename, executed_at FROM migrations")->fetchAll(PDO::FETCH_ASSOC);
    $executedMap = [];
    foreach ($executedFiles as $row) {
        $executedMap[$row['filename']] = $row['executed_at'];
    }

    $allMigrations = [];
    $pendingMigrations = [];
    $executedMigrations = [];

    foreach ($files as $f) {
        $basename = basename($f);
        $isExecuted = isset($executedMap[$basename]);
        $item = [
            'filename' => $basename,
            'path' => $f,
            'is_executed' => $isExecuted,
            'executed_at' => $executedMap[$basename] ?? null
        ];
        $allMigrations[] = $item;
        if ($isExecuted) {
            $executedMigrations[] = $item;
        } else {
            $pendingMigrations[] = $item;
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

<div class="container-fluid py-2">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="h3 mb-1 fw-bold text-dark d-flex align-items-center gap-2">
                <i class="bi bi-database-fill-gear text-primary"></i>
                <span>Database Migrations &amp; Schema Registry</span>
            </h1>
            <p class="text-secondary small mb-0">Track and execute database schema upgrades, version updates, and integrity checks.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="/admin/index.php" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Admin Settings
            </a>
        </div>
    </div>

    <!-- DB Environment & Stats Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-body-tertiary h-100">
                <div class="card-body p-3">
                    <div class="text-secondary small fw-bold text-uppercase mb-1">Database Engine</div>
                    <div class="h5 mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                        <i class="bi bi-hdd-network text-primary"></i>
                        <span><?= strtoupper($driver) ?></span>
                    </div>
                    <div class="small text-muted mt-1">
                        <?= $driver === 'mysql' ? htmlspecialchars($_ENV['DB_DATABASE'] ?? 'site_audit') . ' @ ' . htmlspecialchars($_ENV['DB_HOST'] ?? '127.0.0.1') : 'db/database.sqlite' ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-body-tertiary h-100">
                <div class="card-body p-3">
                    <div class="text-secondary small fw-bold text-uppercase mb-1">Total Available Updates</div>
                    <div class="h4 mb-0 fw-bold text-dark">
                        <?= count($allMigrations) ?> <span class="fs-6 fw-normal text-muted">scripts</span>
                    </div>
                    <div class="small text-muted mt-1">Located in <code>db/updates/</code></div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-body-tertiary h-100">
                <div class="card-body p-3">
                    <div class="text-secondary small fw-bold text-uppercase mb-1">Executed Updates</div>
                    <div class="h4 mb-0 fw-bold text-success d-flex align-items-center gap-2">
                        <i class="bi bi-check-circle-fill"></i>
                        <span><?= count($executedMigrations) ?></span>
                    </div>
                    <div class="small text-muted mt-1">Recorded in <code>migrations</code> table</div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-body-tertiary h-100">
                <div class="card-body p-3">
                    <div class="text-secondary small fw-bold text-uppercase mb-1">Pending Updates</div>
                    <div class="h4 mb-0 fw-bold <?= count($pendingMigrations) > 0 ? 'text-danger' : 'text-success' ?> d-flex align-items-center gap-2">
                        <i class="bi <?= count($pendingMigrations) > 0 ? 'bi-exclamation-triangle-fill' : 'bi-check-all' ?>"></i>
                        <span><?= count($pendingMigrations) ?></span>
                    </div>
                    <div class="small text-muted mt-1"><?= count($pendingMigrations) > 0 ? 'Action required to sync schema' : 'Database is fully up to date' ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Execution Output Log Alert -->
    <?php if ($output): ?>
        <div class="alert alert-<?= $status ?> shadow-sm mb-4">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <strong><i class="bi bi-terminal-fill me-1"></i> Execution Console Output:</strong>
                <span class="badge bg-<?= $status ?> text-white text-uppercase"><?= $status ?></span>
            </div>
            <pre class="mb-0 p-3 bg-dark text-light rounded border font-monospace" style="white-space: pre-wrap; font-size: 0.85rem; max-height: 280px; overflow-y: auto;"><?= htmlspecialchars($output) ?></pre>
        </div>
    <?php endif; ?>

    <!-- Migration Control Toolbar -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <?php if (count($pendingMigrations) > 0): ?>
                    <form method="post" onsubmit="return confirm('Execute all <?= count($pendingMigrations) ?> pending migration(s) in sequential order?');" class="d-inline">
                        <input type="hidden" name="action" value="run_all">
                        <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">
                            <i class="bi bi-play-circle-fill me-1"></i> Run All Pending Migrations (<?= count($pendingMigrations) ?>)
                        </button>
                    </form>

                    <form method="post" onsubmit="return confirm('Baseline Database: Mark all <?= count($allMigrations) ?> migrations as EXECUTED without running scripts?\n\nUse this if your instance was initialized with a complete recent database schema dump.');" class="d-inline">
                        <input type="hidden" name="action" value="baseline_all">
                        <button type="submit" class="btn btn-outline-success btn-sm" title="Mark all migrations as executed (useful for schema imports)">
                            <i class="bi bi-bookmark-check-fill me-1"></i> Baseline (Mark All Executed)
                        </button>
                    </form>
                <?php else: ?>
                    <button class="btn btn-success btn-sm px-3 disabled" disabled>
                        <i class="bi bi-check2-all me-1"></i> All Migrations Up To Date
                    </button>
                <?php endif; ?>

                <form method="post" onsubmit="return confirm('Run base schema check from db/schema.sql? (Safe to run multiple times)');" class="d-inline">
                    <input type="hidden" name="script" value="schema">
                    <button type="submit" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-file-earmark-code me-1"></i> Run Base Schema Check
                    </button>
                </form>
            </div>

            <!-- Search & Quick Filter Controls -->
            <div class="d-flex align-items-center gap-2">
                <div class="btn-group btn-group-sm" role="group" aria-label="Status filter">
                    <button type="button" class="btn btn-outline-primary active" id="btnFilterAll" onclick="filterTable('all')">
                        All (<?= count($allMigrations) ?>)
                    </button>
                    <button type="button" class="btn btn-outline-primary" id="btnFilterPending" onclick="filterTable('pending')">
                        Pending (<?= count($pendingMigrations) ?>)
                    </button>
                    <button type="button" class="btn btn-outline-primary" id="btnFilterExecuted" onclick="filterTable('executed')">
                        Executed (<?= count($executedMigrations) ?>)
                    </button>
                </div>
                <input type="text" id="migrationSearch" class="form-control form-control-sm" placeholder="Filter scripts (e.g. v70, sitemap)..." style="width: 220px;" onkeyup="filterSearch()">
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="migrationsTable">
                    <thead class="table-light small text-uppercase text-secondary">
                        <tr>
                            <th style="width: 70px;" class="text-center">#</th>
                            <th>Migration Script Filename</th>
                            <th style="width: 190px;">Status</th>
                            <th style="width: 190px;">Executed Date</th>
                            <th style="width: 260px;" class="text-end pe-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $idx = 1;
                        foreach ($allMigrations as $m): 
                            $isExec = $m['is_executed'];
                            $rowClass = $isExec ? 'row-executed' : 'row-pending bg-warning-subtle';
                        ?>
                            <tr class="migration-row <?= $rowClass ?>" data-status="<?= $isExec ? 'executed' : 'pending' ?>" data-filename="<?= strtolower(htmlspecialchars($m['filename'])) ?>">
                                <td class="text-center text-muted small font-monospace"><?= $idx++ ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="bi <?= $isExec ? 'bi-file-earmark-check text-success' : 'bi-file-earmark-arrow-up text-warning' ?> fs-5"></i>
                                        <div>
                                            <code class="fw-bold <?= $isExec ? 'text-dark' : 'text-primary' ?>" style="font-size: 0.9rem;">
                                                <?= htmlspecialchars($m['filename']) ?>
                                            </code>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($isExec): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                            <i class="bi bi-check-circle-fill me-1"></i> Executed
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">
                                            <i class="bi bi-hourglass-split me-1"></i> Pending
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted font-monospace">
                                    <?= $m['executed_at'] ? htmlspecialchars($m['executed_at']) : '<span class="text-muted fst-italic">—</span>' ?>
                                </td>
                                <td class="text-end pe-3">
                                    <?php if (!$isExec): ?>
                                        <div class="d-flex justify-content-end gap-1 flex-wrap">
                                            <form method="post" class="d-inline" onsubmit="return confirm('Execute <?= htmlspecialchars($m['filename']) ?>?');">
                                                <input type="hidden" name="script" value="<?= htmlspecialchars($m['filename']) ?>">
                                                <input type="hidden" name="action" value="run">
                                                <button type="submit" class="btn btn-primary btn-sm rounded-pill px-2 py-0.5" style="font-size: 0.78rem;">
                                                    <i class="bi bi-play-fill"></i> Run
                                                </button>
                                            </form>
                                            <form method="post" class="d-inline" onsubmit="return confirm('Mark <?= htmlspecialchars($m['filename']) ?> as Executed without running the script?');">
                                                <input type="hidden" name="script" value="<?= htmlspecialchars($m['filename']) ?>">
                                                <input type="hidden" name="action" value="mark_executed">
                                                <button type="submit" class="btn btn-outline-success btn-sm rounded-pill px-2 py-0.5" title="Mark as executed without running (e.g. if column already exists)" style="font-size: 0.78rem;">
                                                    <i class="bi bi-check-lg"></i> Mark Done
                                                </button>
                                            </form>
                                            <form method="post" class="d-inline" onsubmit="return confirm('Mark all migrations up to and including <?= htmlspecialchars($m['filename']) ?> as Executed?');">
                                                <input type="hidden" name="script" value="<?= htmlspecialchars($m['filename']) ?>">
                                                <input type="hidden" name="action" value="mark_prior">
                                                <button type="submit" class="btn btn-outline-secondary btn-sm rounded-pill px-2 py-0.5" title="Mark all scripts up to here as executed" style="font-size: 0.78rem;">
                                                    <i class="bi bi-chevron-double-right"></i> Up to Here
                                                </button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <div class="d-flex justify-content-end gap-1">
                                            <form method="post" class="d-inline" onsubmit="return confirm('Re-run <?= htmlspecialchars($m['filename']) ?>?');">
                                                <input type="hidden" name="script" value="<?= htmlspecialchars($m['filename']) ?>">
                                                <input type="hidden" name="action" value="run">
                                                <button type="submit" class="btn btn-outline-secondary btn-sm rounded-pill px-2 py-0.5" title="Re-run this migration" style="font-size: 0.75rem;">
                                                    <i class="bi bi-arrow-repeat"></i> Re-run
                                                </button>
                                            </form>
                                            <form method="post" class="d-inline" onsubmit="return confirm('Reset <?= htmlspecialchars($m['filename']) ?> back to Pending status?');">
                                                <input type="hidden" name="script" value="<?= htmlspecialchars($m['filename']) ?>">
                                                <input type="hidden" name="action" value="reset">
                                                <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-2 py-0.5" title="Unmark as executed (Move to Pending)" style="font-size: 0.75rem;">
                                                    <i class="bi bi-arrow-counterclockwise"></i> Reset
                                                </button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
let currentFilter = 'all';

function filterTable(status) {
    currentFilter = status;
    document.querySelectorAll('#btnFilterAll, #btnFilterPending, #btnFilterExecuted').forEach(btn => btn.classList.remove('active'));
    if (status === 'all') document.getElementById('btnFilterAll').classList.add('active');
    if (status === 'pending') document.getElementById('btnFilterPending').classList.add('active');
    if (status === 'executed') document.getElementById('btnFilterExecuted').classList.add('active');
    applyFilters();
}

function filterSearch() {
    applyFilters();
}

function applyFilters() {
    const searchVal = document.getElementById('migrationSearch').value.toLowerCase().trim();
    const rows = document.querySelectorAll('#migrationsTable tbody tr.migration-row');

    rows.forEach(row => {
        const rowStatus = row.getAttribute('data-status');
        const rowFilename = row.getAttribute('data-filename');

        const matchesStatus = (currentFilter === 'all' || rowStatus === currentFilter);
        const matchesSearch = (!searchVal || rowFilename.includes(searchVal));

        if (matchesStatus && matchesSearch) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
