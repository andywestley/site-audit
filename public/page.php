<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;
use App\ReportRepository;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$repo = new ReportRepository($db);

$page_id = $_GET['id'] ?? null;
if (!$page_id) die("Page ID required");

// Fetch Page Details
$page = $repo->getPage($page_id);

if (!$page) die("Page not found");

$wcagFilter = $_GET['wcag_filter'] ?? '';

// Fetch Issues Summary (Grouped)
$groupedIssues = $repo->getPageIssuesSummary($page_id, $wcagFilter);

// Get tags for dropdown (from the whole site, so users know what's available globally, or just this page? 
// Probably best to show tags relevant to the site or just unique tags on this page. 
// Let's reuse getUniqueWcagTags from site, which is technically broader but fine.)
$wcagTags = $repo->getUniqueWcagTags($page['site_id']);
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

    <!-- FILTER BAR -->
    <div class="card mb-3 bg-light">
        <div class="card-body py-2">
            <form method="get" class="row g-2 align-items-center">
                <input type="hidden" name="id" value="<?= $page['id'] ?>">
                <div class="col-auto">
                    <label class="col-form-label fw-bold">Filter by Tag:</label>
                </div>
                <div class="col-auto">
                    <select name="wcag_filter" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All Criteria</option>
                        <?php foreach ($wcagTags as $tag): ?>
                            <option value="<?= htmlspecialchars($tag['value']) ?>" <?= $wcagFilter === $tag['value'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($tag['label']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header bg-white">
            <h5 class="mb-0">Violations by Rule</h5>
        </div>
        <div class="card-body p-0">
             <?php if (count($groupedIssues) > 0): ?>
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
                        <?php foreach ($groupedIssues as $group): ?>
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

