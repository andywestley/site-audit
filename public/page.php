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
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Page Details - <?= htmlspecialchars($page['url']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container mt-4">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="/">Home</a></li>
                <li class="breadcrumb-item"><a href="site.php?id=<?= $page['site_id'] ?>"><?= htmlspecialchars($page['site_name']) ?></a></li>
                <li class="breadcrumb-item active" aria-current="page">Page Details</li>
            </ol>
        </nav>

        <h1 class="text-break"><?= htmlspecialchars($page['url']) ?></h1>
        <p>Current Status: <span class="badge bg-<?= $page['status'] === 'scanned' ? 'success' : ($page['status'] === 'error' ? 'danger' : 'secondary') ?>"><?= $page['status'] ?></span></p>

        <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
            <li class="nav-item">
                <button class="nav-link active" id="history-tab" data-bs-toggle="tab" data-bs-target="#history" type="button">Crawl History</button>
            </li>
            <li class="nav-item">
                <button class="nav-link" id="issues-tab" data-bs-toggle="tab" data-bs-target="#issues" type="button">Current Issues</button>
            </li>
        </ul>

        <div class="tab-content" id="myTabContent">
            <!-- History Tab -->
            <div class="tab-pane fade show active" id="history">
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
                                    <td><?= $log['duration_ms'] ?> ms</td>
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
            </div>

            <!-- Issues Tab -->
            <div class="tab-pane fade" id="issues">
                <div class="card">
                    <div class="card-body">
                         <?php if (count($issues) > 0): ?>
                        <div class="list-group">
                            <?php foreach ($issues as $issue): ?>
                            <div class="list-group-item list-group-item-action">
                                <div class="d-flex w-100 justify-content-between">
                                    <h6 class="mb-1 text-danger"><?= htmlspecialchars($issue['message']) ?></h6>
                                    <small><?= htmlspecialchars($issue['code']) ?></small>
                                </div>
                                <p class="mb-1 font-monospace small bg-light p-1"><?= htmlspecialchars($issue['context']) ?></p>
                                <small>Selector: <?= htmlspecialchars($issue['selector']) ?></small>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php else: ?>
                            <p class="text-success">No accessibility issues found!</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
