<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;
use App\ReportRepository;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$repo = new ReportRepository($db);

$site_id = $_GET['site_id'] ?? null;
$code = $_GET['code'] ?? null;

if (!$site_id || !$code) die("Site ID and Issue Code required");

// Fetch Site Info
$site = $repo->getSite($site_id);

if (!$site) die("Site not found");

// Fetch Pages with this Issue
$pages = $repo->getPagesWithViolation($site_id, $code);

// Get Issue Name
$issueName = $repo->getIssueMessage($code);
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/">Dashboard</a></li>
            <li class="breadcrumb-item"><a href="site.php?id=<?= $site['id'] ?>"><?= htmlspecialchars($site['name']) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page">Issue Details</li>
        </ol>
    </nav>

    <div class="mb-4">
        <h1 class="h3 mb-3"><?= htmlspecialchars($issueName) ?></h1>
        <span class="badge bg-danger fs-6 font-monospace mb-3"><?= htmlspecialchars($code) ?></span>
        
        <p class="text-muted">
            This issue was found on <strong><?= count($pages) ?></strong> pages.
        </p>

        <div class="mb-2">
            <a href="https://dequeuniversity.com/rules/axe/4.8/<?= htmlspecialchars($code) ?>" target="_blank" class="btn btn-info text-white">
                <i class="bi bi-info-circle"></i> Learn more at Deque University
            </a>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white">
            <h5 class="mb-0">Pages with this Issue</h5>
        </div>
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th data-type="text">Page URL</th>
                        <th class="text-center" data-type="numeric">Instances on Page</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pages as $p): ?>
                    <tr>
                        <td>
                            <a href="issue_details.php?page_id=<?= $p['id'] ?>&code=<?= htmlspecialchars($code) ?>" class="text-decoration-none fw-bold">
                                <?= htmlspecialchars($p['url']) ?>
                            </a>
                            <a href="page.php?id=<?= $p['id'] ?>" class="text-muted ms-2" title="View Page Report">
                                <i class="bi bi-box-arrow-up-right small"></i>
                            </a>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-light text-dark border"><?= $p['instance_count'] ?></span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
    </div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
