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

if (!$page_id || !$code) {
    abort404("Page ID and Issue Code are required.", "Occurrence Not Specified", "bi-bug");
}

$page = $repo->getPage($page_id);
if (!$page) {
    abort404("The page record with ID #{$page_id} could not be found.", "Page Not Found", "bi-file-earmark-x");
}

$issues = $repo->getIssueInstances($page_id, $code);
if (count($issues) === 0) {
    $otherPages = $repo->getPagesWithViolation((int)$site['id'], $code, true);
    $view = $_GET['lens'] ?? 'issues';
    
    if (count($otherPages) > 0) {
        $redirectUrl = "/site/" . $site['id'] . "/" . $view . "/" . urlencode($code) . "/";
        $message = "There are no longer any instances of this issue on this page, but it still exists on other pages.";
    } else {
        $redirectUrl = "/site/" . $site['id'] . "/" . $view . "/";
        $message = "Great news! There are no longer any instances of this issue anywhere on the site.";
    }

    require_once __DIR__ . '/../../includes/header.php';
    require __DIR__ . '/../../views/section_header.php';
    ?>
    <div class="container mt-5 text-center">
        <div class="card shadow-sm border-0 mx-auto" style="max-width: 600px;">
            <div class="card-body py-5">
                <i class="bi bi-check-circle-fill text-success" style="font-size: 4rem;"></i>
                <h3 class="mt-4 mb-3">Issue Addressed</h3>
                <p class="lead text-muted"><?= htmlspecialchars($message) ?></p>
                <p class="small text-muted mb-4">Redirecting you in <span id="countdown">5</span> seconds...</p>
                <a href="<?= htmlspecialchars($redirectUrl) ?>" class="btn btn-primary px-4">Continue Now</a>
            </div>
        </div>
    </div>
    <script>
        let count = 5;
        const timer = setInterval(() => {
            count--;
            document.getElementById('countdown').innerText = count;
            if (count <= 0) {
                clearInterval(timer);
                window.location.href = "<?= addslashes($redirectUrl) ?>";
            }
        }, 1000);
    </script>
    <?php
    require_once __DIR__ . '/../../includes/footer.php';
    exit;
}

$historyData = $repo->getPageIssueHistory((int)$page['id'], $code);
$chartLabels = []; $dataInstances = [];
foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataInstances[] = (int)$h['instance_count'];
}

$currentInstanceCount = count($issues);
if (!empty($historyData)) {
    $lastH = end($historyData);
    $lastCount = (int)$lastH['instance_count'];
    if ($currentInstanceCount !== $lastCount) {
        $chartLabels[] = 'Live';
        $dataInstances[] = (int)$currentInstanceCount;
    }
} elseif ($currentInstanceCount > 0) {
    $chartLabels[] = 'Live';
    $dataInstances[] = (int)$currentInstanceCount;
}

$view = $_GET['lens'] ?? $_GET['engine'] ?? 'issues';

$lensConfigMap = [
    'static'          => ['label' => 'Static accessibility', 'color' => 'text-danger', 'borderColor' => '#dc3545', 'engine' => 'Static Accessibility Engine'],
    'heuristics'      => ['label' => 'Heuristic accessibility', 'color' => 'text-warning', 'borderColor' => '#ffc107', 'engine' => 'Heuristic Accessibility Engine'],
    'heuristic'       => ['label' => 'Heuristic accessibility', 'color' => 'text-warning', 'borderColor' => '#ffc107', 'engine' => 'Heuristic Accessibility Engine'],
    'insights'        => ['label' => 'Lighthouse insights', 'color' => 'text-dark', 'borderColor' => '#212529', 'engine' => 'Lighthouse Insights Engine'],
    'metadata'        => ['label' => 'Metadata and social insights', 'color' => 'text-info', 'borderColor' => '#0dc5d8', 'engine' => 'Metadata Engine'],
    'content'         => ['label' => 'Content insights', 'color' => 'text-purple', 'borderColor' => '#6f42c1', 'engine' => 'Content Insights Engine'],
    'values'          => ['label' => 'Brand Values', 'color' => 'text-pink', 'borderColor' => '#d63384', 'engine' => 'Brand Values Engine'],
    'neurodivergence' => ['label' => 'Neurodivergent accessibility', 'color' => 'text-info', 'borderColor' => '#0dcaf0', 'engine' => 'Neurodivergent Accessibility Engine'],
    'coga'            => ['label' => 'Cognitive & COGA', 'color' => 'text-purple', 'borderColor' => '#6f42c1', 'engine' => 'Cognitive & COGA Engine'],
    'ux'              => ['label' => 'UX & Usability', 'color' => 'text-secondary', 'borderColor' => '#6c757d', 'engine' => 'UX & Usability Heuristics Engine'],
    'issues'          => ['label' => 'Issues', 'color' => 'text-orange', 'borderColor' => '#fd7e14', 'engine' => 'Compliance Engine']
];

$cfg = $lensConfigMap[$view] ?? $lensConfigMap['issues'];
$lensLabel = $cfg['label'];
$themeColorClass = $cfg['color'];
$engineName = $cfg['engine'];
$borderColor = $cfg['borderColor'] ?? '#dc3545';

if (!empty($chartLabels)) {
    $chartDatasets = [['label' => 'Total Instances (Page-Level)', 'data' => $dataInstances, 'borderColor' => $borderColor, 'backgroundColor' => 'rgba(220, 53, 69, 0.05)', 'tension' => 0.4, 'fill' => true]];
}

$backUrl = "/site/" . $site['id'] . "/" . $view . "/" . urlencode($code) . "/";

$breadcrumbs[] = ['label' => $lensLabel, 'url' => "/site/" . $site['id'] . "/" . $view . "/"];
$breadcrumbs[] = ['label' => 'Issue Detail', 'url' => $backUrl];
$breadcrumbs[] = ['label' => 'Occurrence'];

$isJourney = false;
$journeyId = null;

$issueName = $repo->getIssueTitle($code, $view);
$title = $issueName ?: $code;

$subtitleParts = [];
$subtitleParts[] = "Engine: " . $lensLabel;
$subtitleParts[] = "Rule: " . $code;
$firstWcag = $issues[0]['wcag_criteria'] ?? '';
if (!empty($firstWcag)) {
    $wcagRefs = $repo->mapIssueToCriteria($firstWcag);
    if (!empty($wcagRefs)) {
        $subtitleParts[] = "WCAG " . implode(', ', $wcagRefs);
    }
}
$subtitle = implode('  •  ', $subtitleParts);

require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../views/section_header.php';

// Prepare variables for the shared header component
$iconClass = 'bi-link-45deg';
$targetLabel = 'Target Page';
$targetHtml = '<a href="' . htmlspecialchars($page['url']) . '" target="_blank" class="text-decoration-none fw-semibold">' . htmlspecialchars($page['url']) . ' <i class="bi bi-box-arrow-up-right small ms-1" style="font-size: 0.75rem;"></i></a>';

require __DIR__ . '/../../views/issue_occurrence_header.php';

$hideTitle = true;
require __DIR__ . '/../../views/issue_occurrence_view.php';
require_once __DIR__ . '/../../includes/remediation_modal.php';
require_once __DIR__ . '/../../includes/footer.php';

