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

// Only require login if NOT a fresh install
if (!$isFreshInstall) {
    $auth = new Auth($db);
    $auth->requireLogin();
}

$schemaFile = __DIR__ . '/../db/schema.sql';

$message = "";
$messageType = "info";

// Handle Migration
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['migrate'])) {
    if (file_exists($schemaFile)) {
        $sql = file_get_contents($schemaFile);
        if ($sql) {
            try {
                // Execute schema
                // Split schema by simple semicolon to try avoiding multi-query issues if any
                $commands = array_filter(array_map('trim', explode(';', $sql)));
                foreach ($commands as $cmd) {
                    if (!empty($cmd)) $pdo->exec($cmd);
                }

                // Manual Auto-Migration: check for new columns in existing tables
                // 1. issues.line_number
                try {
                    $pdo->query("SELECT line_number FROM issues LIMIT 1");
                } catch (Exception $e) {
                    // Column missing, add it
                    $pdo->exec("ALTER TABLE issues ADD COLUMN line_number INTEGER");
                    $message .= "<br>Added missing column: <code>issues.line_number</code>";
                }

                // 2. site_stats_history.site_wide_issues
                try {
                    $pdo->query("SELECT site_wide_issues FROM site_stats_history LIMIT 1");
                } catch (Exception $e) {
                    $pdo->exec("ALTER TABLE site_stats_history ADD COLUMN site_wide_issues INTEGER DEFAULT 0");
                    $message .= "<br>Added missing column: <code>site_stats_history.site_wide_issues</code>";
                }
                
                $message = "Database schema updated successfully!";
                $messageType = "success";

                // Post-Migration: Create Default User if needed
                $userCount = $pdo->query("SELECT count(*) FROM users")->fetchColumn();
                if ($userCount == 0) {
                    $auth = new Auth($db); // Use auth helper
                    $auth->createUser('admin', 'password');
                    $message .= "<br><strong>Default User Created:</strong><br>Username: <code>admin</code><br>Password: <code>password</code>";
                }

            } catch (Exception $e) {
                $message = "Migration Failed: " . $e->getMessage();
                $messageType = "danger";
            }
        } else {
            $message = "Schema file is empty.";
            $messageType = "warning";
        }
    } else {
        $message = "Schema file not found: " . $schemaFile;
        $messageType = "danger";
    }
}

require_once __DIR__ . '/includes/header.php'; 
?>

<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card shadow-sm">
            <div class="card-header bg-warning text-dark">
                <i class="bi bi-database-fill-gear me-2"></i> Database Migration
            </div>
            <div class="card-body">
                <p>Use this tool to apply the latest database structure (tables, columns) from <code>db/schema.sql</code> to your live database.</p>
                <p class="text-muted small">
                    Note: Your <code>schema.sql</code> uses <code>CREATE TABLE IF NOT EXISTS</code>, so this is safe to run multiple times. 
                    It will <strong>not</strong> delete existing data unless your SQL file explicitly contains DROP commands.
                </p>

                <?php if ($message): ?>
                    <div class="alert alert-<?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
                <?php endif; ?>

                <hr>

                <form method="post" onsubmit="return confirm('Are you sure you want to run the migration?');">
                    <input type="hidden" name="migrate" value="1">
                    <div class="d-grid gap-2">
                         <button type="submit" class="btn btn-primary btn-lg">
                            <i class="bi bi-play-circle me-2"></i> Run Migration
                         </button>
                         <a href="/" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
