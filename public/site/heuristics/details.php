<?php
require_once __DIR__ . '/../../includes/init.php';
use App\Database;
use App\ReportRepository;

$db = new Database(__DIR__ . '/../../../db/database.sqlite');
$repo = new ReportRepository($db);

$id = $_GET['site_id'] ?? $_GET['id'] ?? null;
$code = $_GET['code'] ?? null;
$lens = $_GET['lens'] ?? 'heuristics';

if (!$id || !$code) die("ID and Issue Code required");

// Load Shared Heuristic Definitions
$heuristicMasterFlat = [];
$heuristicGroups = require __DIR__ . '/../../includes/heuristics_config.php';
foreach ($heuristicGroups as $group => $items) {
    foreach ($items as $c => $data) {
        $heuristicMasterFlat[$c] = array_merge($data, ['group' => $group]);
    }
}

// Fetch Site Info
$site = $repo->getSite($id);

if (!$site) die("Site not found");

// Fetch Pages with this Issue (Including Journeys for Heuristics)
$pages = $repo->getPagesWithViolation($id, $code, true);


// Get Issue Info from Master or DB fallback
$heuristicInfo = $heuristicMasterFlat[$code] ?? null;
$issueName = $heuristicInfo ? $heuristicInfo['label'] : $repo->getIssueMessage($code);
$issueDesc = $heuristicInfo ? $heuristicInfo['desc'] : '';

// Get Issue Metadata (type and wcag)
$stmtMeta = $db->getPdo()->prepare("SELECT type, wcag_criteria, source_type FROM issues WHERE code = ? LIMIT 1");
$stmtMeta->execute([$code]);
$meta = $stmtMeta->fetch(PDO::FETCH_ASSOC);

$isHeuristic = ($meta['source_type'] === 'heuristic' || $heuristicInfo !== null);

$totalSiteInstances = array_sum(array_column($pages, 'instance_count'));

// Issue History
$historyData = $repo->getIssueHistory((int)$id, $code);
$chartLabels = [];
$dataInstances = [];

foreach ($historyData as $h) {
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataInstances[] = (int)$h['instance_count'];
}

if (!empty($historyData)) {
    $chartDatasets = [
        ['label' => 'Total Instances', 'data' => $dataInstances, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(220, 53, 69, 0.05)', 'tension' => 0.4, 'fill' => true]
    ];
}

$lensLabel = 'Heuristics';
if ($lens === 'insights') $lensLabel = 'Best Practice Insights';
elseif ($lens === 'issues') $lensLabel = 'Issues';

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name'], 'url' => "/site/" . $site['id'] . "/"],
    ['label' => $lensLabel, 'url' => "/site/" . $site['id'] . "/" . $lens . "/"],
    ['label' => $issueName]
];

require_once __DIR__ . '/../../includes/header.php';
?>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="mb-0 text-break h3"><?= htmlspecialchars($issueName) ?></h1>
            <div class="text-muted mb-1 small">
                Site: <a href="/site/<?= $site['id'] ?>/" class="text-decoration-none fw-bold"><?= htmlspecialchars($site['name']) ?></a>
                <span class="mx-1">&bull;</span> <?= htmlspecialchars(getDisplayHostname($site['base_url'])) ?>
            </div>
            <p class="text-muted mb-0 small">
                Issue Code: <span class="font-monospace fw-bold"><?= htmlspecialchars($code) ?></span>
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="/site/<?= $id ?>/<?= $lens ?>/" class="btn btn-secondary shadow-sm">Back to <?= $lensLabel ?></a>
            <div class="btn-group">
                <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown">
                   Actions
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><h6 class="dropdown-header">External Resources</h6></li>
                    <?php if (!$isHeuristic): ?>
                    <li>
                        <a href="https://dequeuniversity.com/rules/axe/4.8/<?= htmlspecialchars($code) ?>" target="_blank" class="dropdown-item">
                           <i class="bi bi-info-circle me-1"></i> Fix Advice (Deque)
                        </a>
                    </li>
                    <?php else: ?>
                    <li>
                        <a href="https://www.w3.org/WAI/WCAG22/Understanding/<?= str_replace('wcag', '', strtolower($meta['wcag_criteria'] ?? '')) ?>" target="_blank" class="dropdown-item">
                           <i class="bi bi-book me-1"></i> WCAG Understanding Doc
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </div>

    <?php if ($issueDesc): ?>
    <!-- HEURISTIC REFERENCE CARD -->
    <div class="card shadow-sm border-0 mb-4 bg-light">
        <div class="card-body">
            <h6 class="text-uppercase text-muted small fw-bold mb-2">Heuristic Reference</h6>
            <p class="mb-0 fs-5"><?= htmlspecialchars($issueDesc) ?></p>
            <?php if (!empty($meta['wcag_criteria'])): ?>
                <div class="mt-2">
                    <span class="badge bg-secondary">WCAG Reference: <?= htmlspecialchars($meta['wcag_criteria']) ?></span>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Dashboard Cards -->
    <div class="row g-3 mb-4">
        <!-- 1. PAGES AFFECTED -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0 border-start border-4 border-warning">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Pages/Journeys Affected</h6>
                    <div class="display-4 fw-bold text-dark my-2"><?= count($pages) ?></div>
                    <small class="text-muted">Unique URLs/Journeys</small>
                </div>
            </div>
        </div>

        <!-- 2. TOTAL INSTANCES -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0 border-start border-4 border-danger">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Total Instances</h6>
                    <div class="display-4 fw-bold text-dark my-2"><?= $totalSiteInstances ?></div>
                    <small class="text-muted">Domain-wide total</small>
                </div>
            </div>
        </div>

        <!-- 3. SEVERITY / TYPE -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Severity</h6>
                    <?php 
                        $isError = (($meta['type'] ?? 'error') === 'error');
                        $badgeClass = $isError ? 'bg-danger' : 'bg-warning text-dark';
                    ?>
                    <div class="display-4 fw-bold my-2 <?= $isError ? 'text-danger' : 'text-warning' ?>">
                        <?= ucfirst($meta['type'] ?? 'error') ?>
                    </div>
                    <div>
                        <span class="badge <?= $badgeClass ?>"><?= $isError ? 'Critical Fix' : 'Recommended' ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. WCAG LEVEL -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">WCAG Level</h6>
                    <?php
                        $level = 'N/A';
                        $levelClass = 'bg-secondary';
                        $tags = explode(',', $meta['wcag_criteria'] ?? '');
                        foreach($tags as $t) {
                            $t = trim($t);
                            if (str_ends_with($t, 'aaa')) { $level = 'AAA'; $levelClass = 'bg-primary'; break; }
                            elseif (str_ends_with($t, 'aa')) { $level = 'AA'; $levelClass = 'bg-warning text-dark'; break; }
                            elseif (str_ends_with($t, 'a')) { $level = 'A'; $levelClass = 'bg-danger'; break; }
                        }
                    ?>
                    <div class="display-4 fw-bold text-dark my-2"><?= $level ?></div>
                    <div><span class="badge <?= $levelClass ?>">Global Standard</span></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white">
            <h5 class="mb-0">Pages/Journeys with this Issue</h5>
        </div>
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th data-type="text">Page or Journey</th>
                        <th class="text-center" data-type="numeric">Instances on Page</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pages as $p): ?>
                    <tr>
                        <td>
                            <a href="/site/<?= $id ?>/pages/<?= $p['id'] ?>/issue/<?= urlencode($code) ?>/?lens=<?= urlencode($lens) ?>" class="text-decoration-none fw-bold">
                                <?= htmlspecialchars(formatUrlPath($p['url'], $site['base_url'])) ?>
                            </a>
                            <a href="/site/<?= $id ?>/pages/<?= $p['id'] ?>/" class="text-muted ms-2" title="View Page Report">
                                <i class="bi bi-box-arrow-up-right small"></i>
                            </a>
                        </td>
                        <td class="text-center">
                            <?= $p['instance_count'] ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
    </div>

    <div class="row mt-4">
        <div class="col-12">
            <?php 
            $chartTitle = 'Heuristic Occurrence History';
            require __DIR__ . '/../../includes/compliance_history_chart.php'; 
            ?>
        </div>
    </div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
