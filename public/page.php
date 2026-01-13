<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

$page_id = $_GET['id'] ?? null;
if (!$page_id) die("Page ID required");

// Fetch Page Details
$stmt = $pdo->prepare("SELECT p.*, s.name as site_name FROM pages p JOIN sites s ON p.site_id = s.id WHERE p.id = ?");
$stmt->execute([$page_id]);
$page = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$page) die("Page not found");

// Fetch Scan History
$stmt = $pdo->prepare("SELECT * FROM scan_history WHERE page_id = ? ORDER BY created_at DESC");
$stmt->execute([$page_id]);
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch Current Issues
$stmt = $pdo->prepare("SELECT * FROM issues WHERE page_id = ?");
$stmt->execute([$page_id]);
$issues = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/">Dashboard</a></li>
            <li class="breadcrumb-item"><a href="site.php?id=<?= $page['site_id'] ?>"><?= htmlspecialchars($page['site_name']) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page">Page Report</li>
        </ol>
    </nav>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 text-break"><?= htmlspecialchars($page['url']) ?></h1>
            <p class="mb-0">
                Current Status: 
                <span class="badge bg-<?= $page['status'] === 'scanned' ? 'success' : ($page['status'] === 'error' ? 'danger' : 'secondary') ?>">
                    <?= $page['status'] ?>
                </span>
            </p>
        </div>
        <div>
            <a href="page_history.php?id=<?= $page['id'] ?>" class="btn btn-outline-secondary">View Scan History</a>
        </div>
    </div>

    <div class="card">
        <div class="card-header bg-white">
            <h5 class="mb-0">Accessibility Issues</h5>
        </div>
        <div class="card-body">
             <?php if (count($issues) > 0): ?>
            <div class="list-group list-group-flush">
                <?php foreach ($issues as $issue): ?>
                <div class="list-group-item list-group-item-action">
                    <div class="d-flex w-100 justify-content-between">
                        <h6 class="mb-1 text-danger"><?= htmlspecialchars($issue['message']) ?></h6>
                        
                        <?php 
                        $badgeClass = ($issue['type'] === 'error') ? 'bg-danger' : 'bg-warning text-dark';
                        ?>
                        <div>
                            <?php if (!empty($issue['wcag_criteria'])): ?>
                                <span class="badge bg-secondary me-1" title="WCAG Criteria"><?= htmlspecialchars($issue['wcag_criteria']) ?></span>
                            <?php endif; ?>
                            <small class="badge <?= $badgeClass ?>"><?= htmlspecialchars($issue['code']) ?></small>
                        </div>
                    </div>
                    <?php if ($issue['context']): ?>
                        <p class="mb-1 font-monospace small bg-light p-2 border rounded text-wrap" style="max-height: 150px; overflow-y: auto;">
                            <?= htmlspecialchars($issue['context']) ?>
                        </p>
                    <?php endif; ?>
                    <small class="text-muted">Selector: <code><?= htmlspecialchars($issue['selector']) ?></code></small>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
                <div class="text-center py-4">
                    <p class="text-success fs-5">No accessibility issues found!</p>
                    <p class="text-muted">If the status is "Scanned", this page passed all checks.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

