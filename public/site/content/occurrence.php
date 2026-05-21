<?php
/**
 * @file occurrence.php
 * @description View for a specific instance of a content insight (NLP) on a page.
 * 
 * @package Site Audit\Site\Content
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
    $redirect = "/site/" . $site['id'] . "/content/" . urlencode($code) . "/";
    header("Location: $redirect");
    exit;
}

$historyData = $repo->getIssueHistory((int)$page['site_id'], $code);
$chartLabels = []; $dataInstances = [];
foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataInstances[] = (int)$h['instance_count'];
}

if (!empty($historyData)) {
    $chartDatasets = [['label' => 'Total Instances (Site Wide)', 'data' => $dataInstances, 'borderColor' => '#0d6efd', 'backgroundColor' => 'rgba(13, 110, 253, 0.05)', 'tension' => 0.4, 'fill' => true]];
}

$view = 'content';
$lensLabel = 'Content Insights';
$backUrl = "/site/" . $site['id'] . "/content/" . urlencode($code) . "/";

$breadcrumbs[] = ['label' => 'Content Insights', 'url' => "/site/" . $site['id'] . "/content/"];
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
                <i class="bi bi-geo-alt fs-2 text-primary"></i>
            </div>
            <div class="col-md-11">
                <div class="text-muted small text-uppercase fw-bold mb-1">Target Page</div>
                <div class="h6 mb-3 text-break">
                    <a href="<?= htmlspecialchars($page['url']) ?>" target="_blank" class="text-decoration-none">
                        <?= htmlspecialchars($page['url']) ?> <i class="bi bi-box-arrow-up-right small ms-1"></i>
                    </a>
                </div>
                
                <div class="text-muted small text-uppercase fw-bold mb-1">Insight match</div>
                <div class="h6 mb-0">
                    <i class="bi bi-lightbulb-fill text-primary me-2"></i>
                    Identified in Content Insight: <span class="text-primary fw-bold"><?= htmlspecialchars($lensLabel) ?> (<?= htmlspecialchars($code) ?>)</span>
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
