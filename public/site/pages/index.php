<?php
require_once __DIR__ . '/../boot.php';

// POST Actions for Pages
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $pageIds = $_POST['page_ids'] ?? [];
    if (!empty($pageIds)) {
        $idsStr = implode(',', array_map('intval', $pageIds));
        if ($_POST['action'] === 'approve_pages') {
            $db->getPdo()->exec("UPDATE pages SET status = 'queued' WHERE id IN ($idsStr)");
            header("Location: ./?msg=approved"); exit;
        } elseif ($_POST['action'] === 'delete_pages') {
            $db->getPdo()->exec("DELETE FROM pages WHERE id IN ($idsStr)");
            header("Location: ./?filter=discovered&msg=deleted"); exit;
        }
    }
}

$view = 'pages';
$filter = $_GET['filter'] ?? 'scannable'; 
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 25;
$currentPage = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$sort = $_GET['sort'] ?? 'url';
$dir = $_GET['dir'] ?? 'ASC';
$search = $_GET['search'] ?? null;
$offset = ($currentPage - 1) * $limit;

$pages = $repo->getSitePages($site_id, $filter, $limit, $offset, $sort, $dir, $search, false);
$totalFilteredPages = $repo->getSitePageCount($site_id, $filter, $search, false);
$totalPagesCount = ceil($totalFilteredPages / $limit);
$allStats = $repo->getSiteViolations($site_id, null);
$siteScanHistory = $repo->getSiteScanDurationHistory((int)$site_id, 'pages');

// Dashboard data (Static/General)
// Dashboard data (Static/General)
$currentStats = $staticStats;
$score = $staticStats['score'];

// Fix: Use $allStats (calculated from DB) instead of potentially empty $staticSnapshot
$dashUnique = count($allStats);
$dashInstances = array_sum(array_column($allStats, 'total_count'));

$countValue = $staticSnapshot['total_pages'] ?? 0; 
$countValue = $staticSnapshot['total_pages'] ?? 0;
$countLabel = "Static Pages";
$historyData = $repo->getSiteHistory($site_id);

// Chart Data (Static)
$chartLabels = []; $dataTotal = []; $dataSiteWide = []; $dataA = []; $dataAA = []; $dataAAA = [];
$dataBP = []; $data508 = []; $dataReview = []; $dataScore = []; $dataUnique = []; $dataPages = [];
foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataTotal[] = (int)$h['total_issues']; $dataPages[] = $h['total_pages'] ?? 0; $dataSiteWide[] = $h['site_wide_issues'] ?? 0;
    $histStats = $repo->calculateScore($h);
    $dataScore[] = $histStats['score']; $c = $histStats['counts'];
    $dataA[] = $c['A']; $dataAA[] = $c['AA']; $dataAAA[] = $c['AAA'];
    $dataBP[] = $c['BP']; $data508[] = $c['508']; $dataReview[] = $c['Review'];
    $bd = json_decode($h['issue_breakdown'] ?? '{}', true);
    $dataUnique[] = is_array($bd) ? count($bd) : 0;
}
$chartPageLabel = 'Total Pages';
if (!empty($historyData)) {
    $chartDatasets = [
        ['label' => 'Accessibility Score', 'data' => $dataScore, 'borderColor' => '#20c997', 'backgroundColor' => 'rgba(32, 201, 151, 0.1)', 'tension' => 0.4, 'yAxisID' => 'y1', 'borderWidth' => 3, 'pointRadius' => 0, 'pointHoverRadius' => 6],
        ['label' => $chartPageLabel, 'data' => $dataPages, 'borderColor' => '#212529', 'backgroundColor' => '#212529', 'borderWidth' => 2, 'tension' => 0.1, 'yAxisID' => 'y1', 'pointStyle' => 'circle'],
        ['label' => 'Total Issues', 'data' => $dataTotal, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(33, 37, 41, 0.05)', 'tension' => 0.4, 'yAxisID' => 'y', 'fill' => true],
        ['label' => 'Level A', 'data' => $dataA, 'borderColor' => '#dc3545', 'tension' => 0.4, 'yAxisID' => 'y'],
        ['label' => 'Level AA', 'data' => $dataAA, 'borderColor' => '#ffc107', 'tension' => 0.4, 'yAxisID' => 'y'],
        ['label' => 'Unique Issues', 'data' => $dataUnique, 'borderColor' => '#fd7e14', 'borderDash' => [5, 5], 'tension' => 0.1, 'yAxisID' => 'y1', 'pointStyle' => 'rectRot']
    ];
}

$breadcrumbs[] = ['label' => 'Page Accessibility'];

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm bg-success text-white">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center">
                        <div class="bg-white bg-opacity-25 rounded-circle p-2 me-3">
                            <i class="bi bi-collection fs-3"></i>
                        </div>
                        <div>
                            <h1 class="h3 mb-0"><?= htmlspecialchars($site['name']) ?></h1>
                            <div class="small opacity-75 mb-1"><?= htmlspecialchars(preg_replace('/^https?:\/\//', '', rtrim($site['base_url'], '/'))) ?></div>
                            <span class="badge bg-white bg-opacity-25 fw-normal">
                                Target: WCAG <?= htmlspecialchars($site['target_version'] ?? '2.2') ?> <?= htmlspecialchars($site['target_level'] ?? 'AA') ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="d-flex gap-2">
                        <!-- Actions Dropdown -->
                        <div class="btn-group">
                            <button type="button" class="btn btn-light dropdown-toggle" data-bs-toggle="dropdown">
                                Actions
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                <li><a class="dropdown-item" href="/site/<?= $site_id ?>/settings.php"><i class="bi bi-gear me-2"></i>Settings</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><button class="dropdown-item text-warning" id="queueScan"><i class="bi bi-arrow-clockwise me-2"></i>Request Manual Scan</button></li>
                            </ul>
                        </div>

                        <!-- Export Dropdown -->
                        <div class="btn-group">
                            <button type="button" class="btn btn-outline-light dropdown-toggle" data-bs-toggle="dropdown">
                                Export
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                <li><h6 class="dropdown-header">Reports</h6></li>
                                <li><a class="dropdown-item" href="/api/export_report.php?id=<?= $site_id ?>&format=html" target="_blank">Executive Summary</a></li>
                                <li><a class="dropdown-item" href="/api/export_report.php?id=<?= $site_id ?>&format=md">Criteria Report</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><h6 class="dropdown-header">Statement</h6></li>
                                <li><a class="dropdown-item" href="/api/export_statement.php?id=<?= $site_id ?>" target="_blank">Web Statement</a></li>
                                <li><a class="dropdown-item" href="/api/export_statement.php?id=<?= $site_id ?>&format=pdf" target="_blank">PDF Export</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><h6 class="dropdown-header">Data</h6></li>
                                <li><a class="dropdown-item" href="/api/export_report.php?id=<?= $site_id ?>&format=csv">Developer CSV</a></li>
                            </ul>
                        </div>
                    </div>
                </div>
                
                <div class="mt-2">
                    <h5 class="mb-1">Site Catalog</h5>
                    <p class="mb-0 opacity-75">A comprehensive list of all scanned pages and their multi-lens issue breakdown.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/site_header.php'; ?>

<div class="card shadow-sm mb-4">
    <?php require __DIR__ . '/../../views/site_pages.php'; ?>
</div>
<?php require __DIR__ . '/../shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
