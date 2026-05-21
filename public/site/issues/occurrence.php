<?php
/**
 * @file occurrence.php
 * @description View for a specific instance of an accessibility issue on a page, including visual overlays and remediation code.
 * 
 * @package Site Audit\Site\Issues
 * @author  Site Audit
 */
require_once __DIR__ . '/../boot.php';

$page_id = $_GET['page_id'] ?? null;
$code = $_GET['code'] ?? null;

if (!$page_id || !$code) die("Page ID and Issue Code required");

$page = $repo->getPage($page_id);
if (!$page) die("Page not found");

$issues = $repo->getIssueInstances($page_id, $code);
if (count($issues) === 0) {
    header("Location: $backUrl");
    exit;
}

$historyData = $repo->getIssueHistory((int)$page['site_id'], $code);
$chartLabels = []; $dataInstances = [];
foreach ($historyData as $h) {
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataInstances[] = (int)$h['instance_count'];
}

if (!empty($historyData)) {
    $chartDatasets = [['label' => 'Total Instances (Site Wide)', 'data' => $dataInstances, 'borderColor' => '#dc3545', 'backgroundColor' => 'rgba(220, 53, 69, 0.05)', 'tension' => 0.4, 'fill' => true]];
}

$view = $_GET['lens'] ?? 'issues';
$lensLabel = 'Issues';
if ($view === 'static') $lensLabel = 'Static accessibility';
elseif ($view === 'metadata') $lensLabel = 'Metadata and social insights';
elseif ($view === 'insights') $lensLabel = 'Lighthouse insights';
elseif ($view === 'heuristics') $lensLabel = 'Heuristic accessibility';
elseif ($view === 'content') $lensLabel = 'Content insights';

$backUrl = "/site/" . $site['id'] . "/" . $view . "/" . urlencode($code) . "/";

$breadcrumbs[] = ['label' => $lensLabel, 'url' => "/site/" . $site['id'] . "/" . $view . "/"];
$breadcrumbs[] = ['label' => 'Issue Detail', 'url' => $backUrl];
$breadcrumbs[] = ['label' => 'Occurrence'];

$isJourney = false;
$journeyId = null;

require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../views/section_header.php';
?>
<div class="card shadow-sm border-0 mb-4 overflow-hidden">
    <div class="card-header bg-white py-3">
        <div class="d-flex align-items-center justify-content-between">
            <h5 class="mb-0 fw-bold">Issue occurrence context</h5>
            <span class="badge bg-light text-dark border fw-normal"><?= htmlspecialchars($code) ?></span>
        </div>
    </div>
    <div class="card-body bg-light bg-opacity-50">
        <div class="row align-items-center">
            <div class="col-md-1 text-center d-none d-md-block">
                <i class="bi bi-geo-alt fs-2 text-orange"></i>
            </div>
            <div class="col-md-11">
                <div class="text-muted small text-uppercase fw-bold mb-1">Target Page</div>
                <div class="h6 mb-3 text-break">
                    <a href="<?= htmlspecialchars($page['url']) ?>" target="_blank" class="text-decoration-none">
                        <?= htmlspecialchars($page['url']) ?> <i class="bi bi-box-arrow-up-right small ms-1"></i>
                    </a>
                </div>
                
                <div class="text-muted small text-uppercase fw-bold mb-1">Accessibility Match</div>
                <div class="h6 mb-0">
                    <i class="bi bi-exclamation-triangle-fill text-orange me-2"></i>
                    Identified in Compliance Engine: <span class="text-orange fw-bold"><?= htmlspecialchars($lensLabel) ?> (<?= htmlspecialchars($code) ?>)</span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$hideTitle = true;
require __DIR__ . '/../../views/issue_occurrence_view.php';
require_once __DIR__ . '/../../includes/remediation_modal.php';
require_once __DIR__ . '/../../includes/footer.php';
