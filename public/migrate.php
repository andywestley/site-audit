<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;
use App\Auth;

// Auth Check
$db = new Database(__DIR__ . '/../db/database.sqlite');
$auth = new Auth($db);
$auth->requireLogin();

$pdo = $db->getPdo();
$schemaFile = __DIR__ . '/../db/schema.sql';

$message = "";
$messageType = "info";

// Handle Migration
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['migrate'])) {
    if (file_exists($schemaFile)) {
        $sql = file_get_contents($schemaFile);
        if ($sql) {
            try {
                // Execute schema (sqlite handles multiple statements if PDO allows, 
                // but usually better to split or use exec())
                $pdo->exec($sql);
                $message = "Database schema updated successfully from schema.sql!";
                $messageType = "success";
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
