<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

$site_id = $_GET['id'] ?? null;
if (!$site_id) die("ID required");

$site = $pdo->prepare("SELECT * FROM sites WHERE id = ?");
$site->execute([$site_id]);
$site = $site->fetch();

$pages = $pdo->prepare("SELECT * FROM pages WHERE site_id = ?");
$pages->execute([$site_id]);
$pages = $pages->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Site Report - <?= htmlspecialchars($site['name']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container mt-4">
        <h1><?= htmlspecialchars($site['name']) ?></h1>
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <a href="/" class="btn btn-secondary">Back to Dashboard</a>
            </div>
            <div>
                <button id="startScan" class="btn btn-primary">Start Scan (Unchecked)</button>
                <div class="btn-group ms-2">
                    <button type="button" class="btn btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        Export
                    </button>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-menu-item dropdown-item" href="api/export_report.php?id=<?= $site_id ?>">Export Criteria Report (Markdown)</a></li>
                        <li><a class="dropdown-menu-item dropdown-item" href="api/export_statement.php?id=<?= $site_id ?>">Generated Statement (Markdown)</a></li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="progress mb-3" style="height: 25px;">
            <div id="scanProgress" class="progress-bar" role="progressbar" style="width: 0%;">0%</div>
        </div>

        <table class="table table-bordered bg-white">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>URL</th>
                    <th>Status</th>
                    <th>Issues</th>
                    <th>Last Checked</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pages as $page): ?>
                <tr class="page-row" data-id="<?= $page['id'] ?>" data-url="<?= htmlspecialchars($page['url']) ?>" data-status="<?= $page['status'] ?>">
                    <td><?= $page['id'] ?></td>
                    <td><a href="<?= htmlspecialchars($page['url']) ?>" target="_blank"><?= htmlspecialchars($page['url']) ?></a></td>
                    <td class="status-cell"><?= $page['status'] ?></td>
                    <td class="issues-cell">-</td>
                    <td><?= $page['last_checked'] ?></td>
                    <td>
                        <button class="btn btn-sm btn-outline-primary scan-single-btn">Scan</button>
                        <a href="page.php?id=<?= $page['id'] ?>" class="btn btn-sm btn-outline-secondary">Details</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <script>
    document.getElementById('startScan').addEventListener('click', async () => {
        const rows = document.querySelectorAll('tr[data-status="queued"]');
        if (rows.length === 0) {
            alert("No queued pages to scan.");
            return;
        }
        
        // Process sequentially
        let count = 0;
        for (const row of rows) {
            const id = row.dataset.id;
            row.querySelector('.status-cell').innerText = 'Scanning...';
            
            try {
                const res = await fetch(`api/scan_page.php?id=${id}`);
                const data = await res.json();
                row.querySelector('.status-cell').innerText = data.status;
                row.querySelector('.issues-cell').innerText = data.issue_count + " issues";
                row.dataset.status = 'scanned';
            } catch (e) {
                row.querySelector('.status-cell').innerText = 'Error';
            }
            count++;
            const pct = Math.round((count / rows.length) * 100);
            document.getElementById('scanProgress').style.width = pct + '%';
            document.getElementById('scanProgress').innerText = pct + '%';
        }
    });

    // Single scan button handlers
    document.querySelectorAll('.scan-single-btn').forEach(btn => {
        btn.addEventListener('click', async (e) => {
            const row = e.target.closest('tr');
            const id = row.dataset.id;
            e.target.innerText = '...';
            const res = await fetch(`api/scan_page.php?id=${id}`);
            const data = await res.json();
            row.querySelector('.status-cell').innerText = data.status;
            row.querySelector('.issues-cell').innerText = data.issue_count + " issues";
            e.target.innerText = 'Scan';
        });
    });
    </script>
</body>
</html>
