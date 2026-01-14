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
            <h5 class="mb-0">Violations by Rule</h5>
        </div>
        <div class="card-body p-0">
             <?php if (count($issues) > 0): ?>
                <?php
                // Group By Code manually (SQLite GROUP BY might pick arbitrary values for non-grouped columns)
                // Doing it in PHP ensures we get cleaner data structure
                $grouped = [];
                foreach ($issues as $i) {
                    $code = $i['code'];
                    if (!isset($grouped[$code])) {
                        $grouped[$code] = [
                            'code' => $code,
                            'message' => $i['message'],
                            'type' => $i['type'],
                            'wcag' => $i['wcag_criteria'],
                            'count' => 0
                        ];
                    }
                    $grouped[$code]['count']++;
                }
                ?>

                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Issue</th>
                            <th>WCAG</th>
                            <th>Count</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($grouped as $group): ?>
                        <tr>
                            <td>
                                <div class="fw-bold text-danger"><?= htmlspecialchars($group['message']) ?></div>
                                <small class="text-muted"><?= htmlspecialchars($group['code']) ?></small>
                            </td>
                            <td>
                                <?php if (!empty($group['wcag'])): ?>
                                    <span class="badge bg-secondary"><?= htmlspecialchars($group['wcag']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border"><?= $group['count'] ?></span>
                            </td>
                            <td>
                                <a href="issue_details.php?page_id=<?= $page['id'] ?>&code=<?= $group['code'] ?>" class="btn btn-sm btn-outline-primary">
                                    View Instances
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            <?php else: ?>
                <div class="text-center py-5">
                    <p class="text-success fs-5">No accessibility issues found!</p>
                    <p class="text-muted">This page passed all configured checks.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

