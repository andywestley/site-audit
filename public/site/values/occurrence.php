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

// 1. Resolve Issues (Modern Hyphenated -> Legacy Generic -> Any Values)
$issues = [];
if (isset($_GET['code'])) {
    $issues = $repo->getIssueInstances($page_id, $_GET['code']);
} else {
    // Stage A: Try exact hyphenated match (modern format)
    $formattedValue = preg_replace('/\s+/', '-', strtolower(trim((string)$valueTarget)));
    $stmt = $db->getPdo()->prepare("SELECT * FROM issues WHERE page_id = ? AND source_type = 'values' AND (code LIKE ? OR code = ?)");
    $stmt->execute([$page_id, 'brand-value-' . $formattedValue . '%', $fallbackCode]);
    $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Stage B: Fallback to matching generic 'brand-value-value' if migration missed it
    if (empty($issues)) {
        $stmt = $db->getPdo()->prepare("SELECT * FROM issues WHERE page_id = ? AND source_type = 'values' AND (code = 'brand-value-value' OR message LIKE ?)");
        $stmt->execute([$page_id, '%(' . trim((string)$valueTarget) . ')%']);
        $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Stage C: Last Resort - Any brand-value issue on this page
    if (empty($issues)) {
        $stmt = $db->getPdo()->prepare("SELECT * FROM issues WHERE page_id = ? AND source_type = 'values' LIMIT 50");
        $stmt->execute([$page_id]);
        $issues = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Get page metrics to check if this is "contextual only"
$stmt = $db->getPdo()->prepare("SELECT values_metrics FROM pages WHERE id = ?");
$stmt->execute([$page_id]);
$pageData = $stmt->fetch(PDO::FETCH_ASSOC);
$metrics = json_decode($pageData['values_metrics'] ?? '{}', true);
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
    $historyData = $repo->getIssueHistory((int)$page['site_id'], $issues[0]['code']);
    foreach ($historyData as $h) {
        if (!$h['recorded_at']) continue;
        $chartLabels[] = date('M d', strtotime($h['recorded_at']));
        $dataInstances[] = (int)$h['instance_count'];
    }

    if (!empty($historyData)) {
        $chartDatasets = [['label' => 'Total Instances (Site Wide)', 'data' => $dataInstances, 'borderColor' => '#e83e8c', 'backgroundColor' => 'rgba(232, 62, 140, 0.05)', 'tension' => 0.4, 'fill' => true]];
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
?>
<div class="card shadow-sm border-0 mb-4 overflow-hidden">
    <div class="card-header bg-white py-3">
        <div class="d-flex align-items-center justify-content-between">
            <h5 class="mb-0 fw-bold">Issue occurrence context</h5>
            <span class="badge bg-light text-dark border fw-normal"><?= htmlspecialchars($valueTarget) ?></span>
        </div>
    </div>
    <div class="card-body bg-light bg-opacity-50">
        <div class="row align-items-center">
            <div class="col-md-1 text-center d-none d-md-block">
                <i class="bi bi-geo-alt fs-2 text-pink"></i>
            </div>
            <div class="col-md-11">
                <div class="text-muted small text-uppercase fw-bold mb-1">Target Page</div>
                <div class="h6 mb-3 text-break">
                    <a href="<?= htmlspecialchars($page['url']) ?>" target="_blank" class="text-decoration-none">
                        <?= htmlspecialchars($page['url']) ?> <i class="bi bi-box-arrow-up-right small ms-1"></i>
                    </a>
                </div>
                
                <div class="text-muted small text-uppercase fw-bold mb-1">Resonance match</div>
                <div class="h6 mb-0">
                    <i class="bi bi-heart-fill text-pink me-2"></i>
                    <?php if (!empty($issues)): 
                        $coreCount = $valMetrics['occurrences_core'] ?? 0;
                        $recCount = $valMetrics['occurrences_expanded'] ?? 0;
                        $totalInstances = count($issues);
                    ?>
                        Brand Value Target: <span class="text-pink fw-bold"><?= htmlspecialchars($valueTarget) ?></span>
                        <span class="ms-2 text-muted fw-normal">
                            (<?= $coreCount ?> core match<?= $coreCount !== 1 ? 'es' : '' ?><?= $recCount > 0 ? ", $recCount upgrade opportunit" . ($recCount !== 1 ? 'ies' : 'y') : '' ?>)
                        </span>
                    <?php else: ?>
                        Brand Value Target: <span class="text-pink fw-bold"><?= htmlspecialchars($valueTarget) ?></span>
                        <span class="ms-2 text-muted fw-normal">(Contextual match via related terms and synonyms)</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($isContextualOnly): ?>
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
