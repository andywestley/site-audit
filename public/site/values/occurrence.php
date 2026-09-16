<?php
/**
 * @file occurrence.php
 * @description View for a specific instance of a Brand Value insight on a page.
 * 
 * @package Site Audit\Site\Values
 */
require_once __DIR__ . '/../boot.php';

$page_id = $_GET['page_id'] ?? null;
$valueTarget = $_GET['v'] ?? null;
$fallbackCode = 'brand-value-' . preg_replace('/\s+/', '-', strtolower(trim((string)$valueTarget)));
$code = $_GET['code'] ?? $fallbackCode;

if (!$page_id || (!$valueTarget && !$code)) die("Page ID and Issue Code required");

$page = $repo->getPage($page_id);
if (!$page) die("Page not found");

use App\ValuesRepository;

$valuesRepo = new ValuesRepository($db);

// 1. Resolve Issues (Modern Hyphenated -> Legacy Generic -> Any Values)
$issues = [];
if (isset($_GET['code'])) {
    $issues = $repo->getIssueInstances($page_id, $_GET['code']);
} else {
    $issues = $valuesRepo->getOccurrenceIssues($page_id, $valueTarget, $fallbackCode);
}

// Get page metrics to check if this is "contextual only"
$metricsJson = $valuesRepo->getPageValuesMetrics($page_id);
$metrics = json_decode($metricsJson ?? '{}', true);
$valMetrics = $metrics[$valueTarget] ?? null;

$isContextualOnly = false;
if (empty($issues) && is_array($valMetrics) && ($valMetrics['score'] ?? 0) > 0) {
    $isContextualOnly = true;
}

// We no longer redirect to avoid "black hole" navigation.
if (empty($issues)) {
    $issues = [];
} else {
    $code = (string)$issues[0]['code'];
}

$filter = $_GET['filter'] ?? 'all';
// Removed server-side filtering so all instances are loaded for client-side toggling.

$historyData = [];
$chartDatasets = [];
$chartLabels = [];
$dataInstances = [];

if (!empty($issues)) {
    $historyData = $repo->getPageIssueHistory((int)$page['id'], $issues[0]['code']);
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

    if (!empty($chartLabels)) {
        $chartDatasets = [['label' => 'Total Instances (Page-Level)', 'data' => $dataInstances, 'borderColor' => '#e83e8c', 'backgroundColor' => 'rgba(232, 62, 140, 0.05)', 'tension' => 0.4, 'fill' => true]];
    }
}

$view = 'values';
$lensLabel = 'Brand Values';
$backUrl = "/site/" . $site['id'] . "/values/";
if ($valueTarget) {
    $backUrl .= rawurlencode($valueTarget) . "/";
}

$breadcrumbs[] = ['label' => 'Brand Values', 'url' => "/site/" . $site['id'] . "/values/"];
if ($valueTarget) {
    $breadcrumbs[] = ['label' => "Value: " . htmlspecialchars($valueTarget), 'url' => $backUrl];
}
$breadcrumbs[] = ['label' => 'Occurrence Detail'];

$isJourney = false;
$journeyId = null;

require_once __DIR__ . '/../../includes/header.php';
require __DIR__ . '/../../views/section_header.php';

// Prepare variables for the shared header component
$themeColorClass = 'text-pink';
$iconClass = 'bi-geo-alt';
$badgeLabel = $valueTarget;
$targetLabel = 'Target Page';
$targetHtml = '<a href="' . htmlspecialchars($page['url']) . '" target="_blank" class="text-decoration-none">' . htmlspecialchars($page['url']) . ' <i class="bi bi-box-arrow-up-right small ms-1"></i></a>';
$matchLabel = 'Resonance match';
$matchIconClass = 'bi-heart-fill';

ob_start();
if (!empty($issues)) {
    $coreCount = $valMetrics['occurrences_core'] ?? 0;
    $recCount = $valMetrics['occurrences_expanded'] ?? 0;
    $totalInstances = count($issues);
    ?>
    Brand Value Target: <span class="text-pink fw-bold"><?= htmlspecialchars($valueTarget) ?></span>
    <span class="ms-2 text-muted fw-normal">
        (<?= $coreCount ?> core match<?= $coreCount !== 1 ? 'es' : '' ?><?= $recCount > 0 ? ", $recCount upgrade opportunit" . ($recCount !== 1 ? 'ies' : 'y') : '' ?>)
    </span>
    <?php
} else {
    ?>
    Brand Value Target: <span class="text-pink fw-bold"><?= htmlspecialchars($valueTarget) ?></span>
    <span class="ms-2 text-muted fw-normal">(Contextual match via related terms and synonyms)</span>
    <?php
}
$matchHtml = ob_get_clean();

require __DIR__ . '/../../views/issue_occurrence_header.php';

if ($isContextualOnly): ?>
    <div class="alert alert-info border-0 shadow-sm mt-3 d-flex align-items-center">
        <i class="bi bi-magic fs-4 me-3 text-info"></i>
        <div>
            <strong>Contextual Resonance Highlights</strong><br>
            This page aligns with your brand value via related terms and synonyms. While specific keywords weren't highlighted, the overall language contributes to the resonance score.
        </div>
    </div>
<?php endif; ?>

<div class="d-flex justify-content-end mb-3 mt-3">
    <div class="btn-group shadow-sm" role="group" aria-label="Filter instances" id="js-filter-group">
        <button type="button" class="btn btn-primary" data-filter="all">Both</button>
        <button type="button" class="btn btn-outline-primary bg-white" data-filter="resonance">Resonance</button>
        <button type="button" class="btn btn-outline-primary bg-white" data-filter="opportunities">Opportunities</button>
    </div>
</div>

<?php
$hideTitle = true;
require __DIR__ . '/../../views/issue_occurrence_view.php';
?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const filterButtons = document.querySelectorAll('#js-filter-group .btn');
    const instanceNavs = document.querySelectorAll('.js-instance-nav');
    const instanceCards = document.querySelectorAll('.js-instance-card');
    const totalCount = document.getElementById('js-total-count');
    const distinctCount = document.getElementById('js-distinct-count');
    
    const urlParams = new URLSearchParams(window.location.search);
    const initialFilter = urlParams.get('filter') || 'all';

    function applyFilter(filter) {
        let visibleCount = 0;
        
        for (let i = 0; i < instanceNavs.length; i++) {
            const nav = instanceNavs[i];
            const card = instanceCards[i];
            
            if (!nav || !card) continue;
            
            const issueType = nav.getAttribute('data-issue-type');
            
            let show = false;
            if (filter === 'all') {
                show = true;
            } else if (filter === 'resonance') {
                show = issueType !== 'recommendation';
            } else if (filter === 'opportunities') {
                show = issueType === 'recommendation';
            }
            
            if (show) {
                nav.style.display = '';
                if (card) card.style.display = '';
                visibleCount++;
            } else {
                nav.style.display = 'none';
                if (card) card.style.display = 'none';
            }
        }
        
        if (totalCount) totalCount.textContent = visibleCount;
        if (distinctCount) distinctCount.textContent = visibleCount;
        
        filterButtons.forEach(btn => {
            if (btn.getAttribute('data-filter') === filter) {
                btn.className = 'btn btn-primary';
            } else {
                btn.className = 'btn btn-outline-primary bg-white';
            }
        });
        
        const newUrl = new URL(window.location.href);
        if (filter === 'all') {
            newUrl.searchParams.delete('filter');
        } else {
            newUrl.searchParams.set('filter', filter);
        }
        window.history.replaceState({}, '', newUrl);
    }
    
    filterButtons.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            applyFilter(this.getAttribute('data-filter'));
        });
    });
    
    applyFilter(initialFilter);
});
</script>

<?php
require_once __DIR__ . '/../../includes/remediation_modal.php';
require_once __DIR__ . '/../../includes/footer.php';
