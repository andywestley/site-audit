<?php
/**
 * Issues Detail Page.
 *
 * Detailed view for a specific accessibility violation, showing 
 * affected pages and historical trends.
 * 
 * @package FourCore\UI\Site
 * @author  FourCore
 */
require_once __DIR__ . '/../../includes/init.php';
use App\Database;
use App\ReportRepository;

$db = new Database(__DIR__ . '/../../../db/database.sqlite');
$repo = new ReportRepository($db);

$id = $_GET['site_id'] ?? $_GET['id'] ?? null;
$code = $_GET['code'] ?? null;
$engine = $_GET['engine'] ?? $_GET['lens'] ?? 'issues';

if (!$id || !$code) die("ID and Issue Code required");

// Fetch Site Info
$site = $repo->getSite($id);

if (!$site) die("Site not found");

// Fetch Pages with this Issue
$pages = $repo->getPagesWithViolation($id, $code, true);

// Get Issue Name
$issueName = $repo->getIssueMessage($code);
$issueDesc = '';
$issueHelp = '';

// Load metadata configuration if engine is metadata
if ($engine === 'metadata') {
    $metadataConfigPath = __DIR__ . '/../../../config/metadata.json';
    if (file_exists($metadataConfigPath)) {
        $metadataGroups = json_decode(file_get_contents($metadataConfigPath), true);
        if (is_array($metadataGroups)) {
            foreach ($metadataGroups as $group => $items) {
                if (isset($items[$code])) {
                    $issueName = $items[$code]['label'] ?? $issueName;
                    $issueDesc = $items[$code]['desc'] ?? '';
                    $issueHelp = $items[$code]['help'] ?? '';
                    break;
                }
            }
        }
    }
}

// Load heuristic configuration if engine is heuristics
if ($engine === 'heuristics') {
    $heuristicConfigPath = __DIR__ . '/../../includes/heuristics_config.php';
    if (file_exists($heuristicConfigPath)) {
        $heuristicGroups = require $heuristicConfigPath;
        if (is_array($heuristicGroups)) {
            foreach ($heuristicGroups as $group => $items) {
                if (isset($items[$code])) {
                    $issueName = $items[$code]['label'] ?? $issueName;
                    $issueDesc = $items[$code]['desc'] ?? '';
                    $issueHelp = $items[$code]['help'] ?? ''; // Some heuristics might have help
                    break;
                }
            }
        }
    }
}

// Get Issue Metadata (type and wcag) from any instance
$stmtMeta = $db->getPdo()->prepare("SELECT type, wcag_criteria, match_hash FROM issues WHERE code = ? AND page_id IN (SELECT id FROM pages WHERE site_id = ?) AND match_hash IS NOT NULL AND match_hash != '' LIMIT 1");
$stmtMeta->execute([$code, $id]);
$meta = $stmtMeta->fetch(PDO::FETCH_ASSOC);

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

$lensLabel = 'Issues';
if ($engine === 'insights') $engineLabel = 'Lighthouse insights';
elseif ($engine === 'heuristics') $engineLabel = 'Heuristic accessibility';
elseif ($engine === 'content') $engineLabel = 'Content insights';
elseif ($engine === 'static') $engineLabel = 'Static accessibility';
elseif ($engine === 'metadata') $engineLabel = 'Metadata and social insights';

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name'], 'url' => "/site/" . $site['id'] . "/"],
    ['label' => $engineLabel, 'url' => "/site/" . $site['id'] . "/" . $engine . "/"],
    ['label' => 'Issue Detail']
];

require_once __DIR__ . '/../../includes/header.php';
?>

<?php 
$view = $engine;
$title = $issueName;
$subtitle = "Issue Code: " . htmlspecialchars($code);
require __DIR__ . '/../../views/section_header.php'; 
?>

    <?php if ($issueDesc || $issueHelp): ?>
    <!-- ISSUE REFERENCE CARD -->
    <div class="card shadow-sm border-0 mb-4 bg-light">
        <div class="card-body">
            <h6 class="text-uppercase text-muted small fw-bold mb-2">Issue Reference</h6>
            <?php if ($issueDesc): ?>
                <p class="mb-3 fs-5"><?= htmlspecialchars($issueDesc) ?></p>
            <?php endif; ?>
            <?php if ($issueHelp): ?>
                <div class="alert alert-info border-0 d-flex align-items-start mb-0">
                    <i class="bi bi-lightbulb text-info fs-3 me-3 mt-1"></i>
                    <div>
                        <strong>Recommended Solution:</strong><br>
                        <?php 
                        $safeHelp = htmlspecialchars($issueHelp);
                        echo preg_replace('/`(.*?)`/', '<code>$1</code>', $safeHelp);
                        ?>
                    </div>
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
                    <h6 class="card-title text-muted text-uppercase small">Pages Affected</h6>
                    <div class="display-4 fw-bold text-dark my-2"><?= count($pages) ?></div>
                    <small class="text-muted">Unique URLs</small>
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

    <!-- REMEDIATION ACTION BAR -->
    <div class="card shadow-sm border-0 mb-4 bg-white">
        <div class="card-body d-flex justify-content-between align-items-center">
            <div>
                <h6 class="mb-0 fw-bold">Remediation Status</h6>
                <p class="text-muted small mb-0">Is this issue a false positive or part of a shared template?</p>
            </div>
            <div>
                <button type="button" class="btn btn-outline-primary" 
                        onclick="openRemediationModal('<?= $site['id'] ?>', '<?= addslashes($code) ?>', '<?= addslashes($meta['match_hash'] ?? '') ?>', '', 'site')">
                    <i class="bi bi-shield-check me-1"></i> Remediate Site-wide
                </button>
            </div>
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
                            <a href="/site/<?= $id ?>/<?= $engine ?>/<?= urlencode($code) ?>/<?= $p['id'] ?>/" class="text-decoration-none fw-bold text-break">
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
            $chartTitle = 'Issue Occurrence History';
            require __DIR__ . '/../../includes/compliance_history_chart.php'; 
            ?>
        </div>
    </div>

<?php require_once __DIR__ . '/../../includes/remediation_modal.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
