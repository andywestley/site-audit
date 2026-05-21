<?php
/**
 * Page Scan History.
 *
 * Comprehensive scan history for a specific page. Displays a timeline 
 * of previous audits and their outcomes.
 * 
 * @package Site Audit\UI
 * @author  Site Audit
 */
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

// Resolve Journey Name if applicable
if (str_starts_with($page['url'], 'JOURNEY:')) {
    $parts = explode(':', $page['url']);
    if (isset($parts[1])) {
        $stmtJ = $pdo->prepare("SELECT name FROM user_journeys WHERE id = ?");
        $stmtJ->execute([$parts[1]]);
        if ($jName = $stmtJ->fetchColumn()) {
            $page['url'] = "Journey: " . $jName;
        }
    }
}

// Fetch Scan History
$stmt = $pdo->prepare("SELECT * FROM scan_history WHERE page_id = ? ORDER BY created_at DESC");
$stmt->execute([$page_id]);
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);
$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $page['site_name'], 'url' => "site.php?id=" . $page['site_id']],
    ['label' => 'Page Details', 'url' => "page.php?id=" . $page['id']],
    ['label' => 'Scan History']
];

require_once __DIR__ . '/includes/header.php';
?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 text-break">Scan History: <?= htmlspecialchars($page['url']) ?></h1>
        <a href="page.php?id=<?= $page['id'] ?>" class="btn btn-outline-primary">Back to Report</a>
    </div>

    <div class="card">
        <div class="card-body">
            <?php if (count($history) > 0): ?>
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Status Code</th>
                        <th>Result</th>
                        <th>Errors</th>
                        <th>Warnings</th>
                        <th>Duration</th>
                        <th>Message</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $log): ?>
                    <tr>
                        <td><?= $log['created_at'] ?></td>
                        <td>
                            <?php if ($log['status_code'] >= 200 && $log['status_code'] < 300): ?>
                                <span class="badge bg-success"><?= $log['status_code'] ?></span>
                            <?php elseif ($log['status_code'] >= 400): ?>
                                <span class="badge bg-danger"><?= $log['status_code'] ?></span>
                            <?php else: ?>
                                <span class="badge bg-secondary"><?= $log['status_code'] ?: 'N/A' ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($log['success']): ?>
                                <span class="text-success">Success</span>
                            <?php else: ?>
                                <span class="text-danger">Failed</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge bg-danger"><?= $log['error_count'] ?? 0 ?></span></td>
                        <td><span class="badge bg-warning text-dark"><?= $log['warning_count'] ?? 0 ?></span></td>
                        <td><?= number_format($log['duration_ms'] / 1000, 2) ?> s</td>
                        <td><?= htmlspecialchars($log['message']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="text-muted">No scan history recorded yet.</p>
            <?php endif; ?>
        </div>
    </div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
