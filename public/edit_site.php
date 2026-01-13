<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

$id = $_GET['id'] ?? null;
if (!$id) {
    header('Location: index.php');
    exit;
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update') {
        $name = $_POST['name'] ?? '';
        $enabled = isset($_POST['enabled']) ? 1 : 0;
        $frequency = $_POST['frequency'] ?? 'hourly';
        
        $stmt = $pdo->prepare("UPDATE sites SET name = ?, enabled = ?, frequency = ? WHERE id = ?");
        $stmt->execute([$name, $enabled, $frequency, $id]);
        
        $message = "Site updated successfully.";
    } elseif ($action === 'delete') {
        // Delete site (cascade will delete pages and issues if DB supports it, 
        // but we should manually cleanup just in case or rely on FKs if enabled)
        // SQLite FKs are enabled in Database.php so cascade should work if defined.
        // schema.sql defines ON DELETE CASCADE.
        
        $stmt = $pdo->prepare("DELETE FROM sites WHERE id = ?");
        $stmt->execute([$id]);
        
        header('Location: index.php');
        exit;
    }
}

// Fetch Site
$stmt = $pdo->prepare("SELECT * FROM sites WHERE id = ?");
$stmt->execute([$id]);
$site = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$site) {
    die("Site not found");
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="index.php">Dashboard</a></li>
            <li class="breadcrumb-item active" aria-current="page">Edit Site</li>
        </ol>
    </nav>

    <div class="card">
        <div class="card-header bg-primary text-white">
            <h4 class="mb-0">Edit Site Settings</h4>
        </div>
        <div class="card-body">
            <?php if (isset($message)): ?>
                <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>

            <form method="post" action="edit_site.php?id=<?= $id ?>">
                <input type="hidden" name="action" value="update">
                
                <div class="mb-3">
                    <label for="name" class="form-label">Site Name</label>
                    <input type="text" class="form-control" id="name" name="name" value="<?= htmlspecialchars($site['name']) ?>" required>
                </div>
                
                <div class="mb-3">
                    <label for="base_url" class="form-label">Base URL (Read-only)</label>
                    <input type="text" class="form-control" id="base_url" value="<?= htmlspecialchars($site['base_url']) ?>" readonly disabled>
                </div>

                <div class="mb-3">
                    <label class="form-label">Scan Frequency</label>
                    <select name="frequency" class="form-select">
                        <option value="hourly" <?= ($site['frequency'] ?? '') === 'hourly' ? 'selected' : '' ?>>Hourly</option>
                        <option value="daily" <?= ($site['frequency'] ?? '') === 'daily' ? 'selected' : '' ?>>Nightly (Daily)</option>
                        <option value="weekly" <?= ($site['frequency'] ?? '') === 'weekly' ? 'selected' : '' ?>>Weekly</option>
                        <option value="cron" <?= ($site['frequency'] ?? '') === 'cron' ? 'selected' : '' ?>>Continuous (Every CRON)</option>
                    </select>
                </div>

                <div class="mb-3 form-check">
                    <input type="checkbox" class="form-check-input" id="enabled" name="enabled" <?= $site['enabled'] ? 'checked' : '' ?>>
                    <label class="form-check-label" for="enabled">Enable Scanning</label>
                    <div class="form-text">Disable to prevent this site from being scanned by the background worker.</div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-4">
                    <button type="submit" class="btn btn-success">Save Changes</button>
                    
                    <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#deleteModal">
                        Delete Site
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Deletion</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-danger"><strong>Warning:</strong> This will permanently delete the site <strong><?= htmlspecialchars($site['name']) ?></strong> and all its pages, issues, and scan history.</p>
                    <p>Are you sure you want to proceed?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <form method="post" action="edit_site.php?id=<?= $id ?>">
                        <input type="hidden" name="action" value="delete">
                        <button type="submit" class="btn btn-danger">Yes, Delete Everything</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
