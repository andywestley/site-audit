<?php
require_once __DIR__ . '/includes/init.php';
use App\Database;
use App\ReportRepository;
use App\JourneyRepository;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$repo = new ReportRepository($db);
$journeyRepo = new JourneyRepository($db->getPdo());

$site_id = $_GET['id'] ?? null;
if (!$site_id) die("ID required");

// Fetch Site
$site = $repo->getSite($site_id);
if (!$site) die("Site not found");

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name']]
];

$view = $_GET['view'] ?? 'overview';
$wcagFilter = $_GET['wcag_filter'] ?? [];

// Helper: Map WCAG Filter to Tags
$wcagTags = [
    ['value' => 'wcag2a', 'label' => 'Level A'],
    ['value' => 'wcag2aa', 'label' => 'Level AA'],
    ['value' => 'wcag2aaa', 'label' => 'Level AAA'],
    ['value' => 'section508', 'label' => 'Section 508'],
    ['value' => 'best-practice', 'label' => 'Best Practice']
];
$tagLabelMap = [];
foreach ($wcagTags as $tag) $tagLabelMap[$tag['value']] = $tag['label'];


// --- 1. HANDLE ACTIONS (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Delete Journey
    if (isset($_POST['delete_journey_id'])) {
        $delId = (int)$_POST['delete_journey_id'];
        $journeyRepo->delete($delId, (int)$site_id);
        // Also delete associated page?
        // Logic handled in Repo usually, or just leave "Zombie" page which cleans up later.
        // For now, redirect.
        header("Location: site.php?id=$site_id&view=journeys&msg=deleted");
        exit;
    }

    // Queue Journey Scan
    if (isset($_POST['queue_journey_id'])) {
        $jid = (int)$_POST['queue_journey_id'];
        $repo->queueJourneyScan($site_id, $jid);
        
        header("Location: site.php?id=$site_id&view=journeys&msg=queued");
        exit;
    }

    // Bulk Actions for Journeys
    if (isset($_POST['bulk_journey_action'])) {
        $jIds = $_POST['journey_ids'] ?? [];
        if (!empty($jIds)) {
            if ($_POST['bulk_journey_action'] === 'queue_journeys') {
                foreach ($jIds as $jid) {
                    $repo->queueJourneyScan($site_id, (int)$jid);
                }
                header("Location: site.php?id=$site_id&view=journeys&msg=bulk_queued");
                exit;
            } elseif ($_POST['bulk_journey_action'] === 'delete_journeys') {
                $journeyRepo->deleteMultiple($jIds, (int)$site_id);
                header("Location: site.php?id=$site_id&view=journeys&msg=bulk_deleted");
                exit;
            }
        }
    }

    // Handle Page Actions (Approve/Delete)
    if (isset($_POST['action'])) {
        $pageIds = $_POST['page_ids'] ?? [];
        if (!empty($pageIds)) {
            $idsStr = implode(',', array_map('intval', $pageIds));
            
            if ($_POST['action'] === 'approve_pages') {
                $db->getPdo()->exec("UPDATE pages SET status = 'queued' WHERE id IN ($idsStr)");
                header("Location: site.php?id=$site_id&view=pages&filter=discovered&msg=approved");
                exit;
            }
            elseif ($_POST['action'] === 'delete_pages') {
                $db->getPdo()->exec("DELETE FROM pages WHERE id IN ($idsStr)");
                header("Location: site.php?id=$site_id&view=pages&filter=discovered&msg=deleted");
                exit;
            }
        }
    }
}


// --- 2. FETCH DATA ---

// Live Snapshots
$staticSnapshot = $repo->getLiveSnapshot($site_id);
$heuristicSnapshot = $repo->getLiveHeuristicSnapshot($site_id);
$journeySnapshot = $repo->getLiveJourneySnapshot($site_id);

// Computed Stats
$staticStats = $repo->calculateScore($staticSnapshot);
$heuristicStats = $repo->calculateScore($heuristicSnapshot);
$journeyStats = $repo->calculateScore($journeySnapshot);

$unifiedScore = $repo->calculateUnifiedScore($staticStats, $heuristicStats, $journeyStats);
$dashUnified = $unifiedScore['score'];

// Fetch Lists based on View
$siteIssues = [];
$pages = [];
$journeys = [];
$allStats = []; // For Static Dashboard Calculation

if ($view === 'issues') {
    $sort = $_GET['sort'] ?? 'total_count';
    $dir = $_GET['dir'] ?? 'DESC';
    $siteIssues = $repo->getAllViolations($site_id, $wcagFilter, $sort, $dir);
    // Unfiltered for Dashboard
    $allStats = $repo->getSiteViolations($site_id, null);
}
elseif ($view === 'pages') {
    $filter = $_GET['filter'] ?? 'scannable'; 
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 25;
    $currentPage = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $sort = $_GET['sort'] ?? 'url';
    $dir = $_GET['dir'] ?? 'ASC';
    $search = $_GET['search'] ?? null;
    $offset = ($currentPage - 1) * $limit;

    $pages = $repo->getSitePages($site_id, $filter, $limit, $offset, $sort, $dir, $search);
    $totalFilteredPages = $repo->getSitePageCount($site_id, $filter, $search);
    $totalPagesCount = ceil($totalFilteredPages / $limit);

    $allStats = $repo->getSiteViolations($site_id, null); // Needed for Dash
}
elseif ($view === 'journeys') {
    $journeys = $journeyRepo->getAllForSite($site_id);
    // $allStats NOT needed for Journey Dashboard, handled differently
}
elseif ($view === 'heuristics') {
    $siteIssues = $repo->getHeuristicViolations($site_id, $wcagFilter);
}
else {
    // Overview or other views
    $allStats = $repo->getSiteViolations($site_id, null);
}

// Fetch Site-Wide Scan Duration History
$siteScanHistory = [];
if ($view === 'pages') {
    $siteScanHistory = $repo->getSiteScanDurationHistory((int)$site_id, 'pages');
} elseif ($view === 'journeys') {
    $siteScanHistory = $repo->getSiteScanDurationHistory((int)$site_id, 'journeys');
}

// Global Site Metrics for Scope Calculation

$totalPages = $repo->getSitePageCount($site_id);


// --- 3. PREPARE DASHBOARD DATA ---
// Decide which Context to show
$isInteractiveView = ($view === 'journeys' || $view === 'heuristics');
$chartLabels = [];
$historyData = [];
$cardsData = []; // The breakdown cards

$targetV = $site['target_version'] ?? '2.2';
$targetL = $site['target_level'] ?? 'AA';

if ($isInteractiveView) {
    // -- INTERACTIVE/HEURISTIC DASHBOARD --
    if ($view === 'heuristics') {
        $currentStats = $heuristicStats;
        $score = $heuristicStats['score'];
        $scoreLabel = "Interactive Heuristic Analysis";
        $scoreTooltip = "heuristicScoreModal";
        $snapshot = $heuristicSnapshot;
    } else {
        $currentStats = $journeyStats;
        $score = $journeyStats['score'];
        $scoreLabel = "Interactive Journey Analysis";
        $scoreTooltip = "journeyScoreModal";
        $snapshot = $journeySnapshot;
    }

    // Unique Issues (Sum from Snapshot Breakdown)
    $ubd = json_decode($snapshot['unique_breakdown'] ?? '{}', true);
    $dashUnique = array_sum($ubd);
    
    $dashInstances = $snapshot['total_issues'];

    if ($view === 'heuristics') {
        $countValue = $snapshot['total_pages'];
        $countLabel = "Total Pages";
        $historyData = $repo->getSiteHistory($site_id); // Use site history for heuristics
    } else {
        $countValue = $snapshot['total_pages']; // Total Journeys
        $countLabel = "Journeys";
        $historyData = $repo->getJourneyHistory($site_id);
    }
    
    // BREAKDOWN CARDS (Interactive/Journey/Heuristic)
    $c = $currentStats['counts']; 
    $uc = $currentStats['unique_counts'];

    $cardsData = [
        [
            'title' => 'WCAG Level A', 
            'count' => $c['A'], 
            'unique' => $uc['A'], 
            'bg' => 'bg-danger', 
            'is_beyond' => $repo->scoringService->classifyTag('wcag2a', $targetV, $targetL) === 'BEYOND'
        ],
        [
            'title' => 'WCAG Level AA', 
            'count' => $c['AA'], 
            'unique' => $uc['AA'], 
            'bg' => 'bg-warning', 
            'is_beyond' => $repo->scoringService->classifyTag('wcag2aa', $targetV, $targetL) === 'BEYOND'
        ],
        [
            'title' => 'WCAG Level AAA', 
            'count' => $c['AAA'], 
            'unique' => $uc['AAA'], 
            'bg' => 'bg-primary', 
            'is_beyond' => $repo->scoringService->classifyTag('wcag2aaa', $targetV, $targetL) === 'BEYOND'
        ],
        [
            'title' => 'Section 508', 
            'count' => $c['508'], 
            'unique' => $uc['508'], 
            'bg' => 'bg-secondary', 
            'is_beyond' => $repo->scoringService->classifyTag('section508', $targetV, $targetL) === 'BEYOND'
        ],
        [
            'title' => 'Best Practice', 
            'count' => $c['BP'], 
            'unique' => $uc['BP'], 
            'bg' => 'bg-success', 
            'is_beyond' => $repo->scoringService->classifyTag('best-practice', $targetV, $targetL) === 'BEYOND'
        ],
        [
            'title' => 'Needs Review', 
            'count' => $c['Review'], 
            'unique' => $uc['Review'], 
            'bg' => 'bg-warning', 
            'border' => 'border-dark', 
            'is_beyond' => true
        ],
    ];

} else {
    // -- STATIC/GENERAL DASHBOARD --
    $currentStats = $staticStats;
    $score = $staticStats['score'];
    // dashUnique and dashInstances for Static view are filtered by scope
    $inScopeUnique = 0;
    $inScopeInstances = 0;
    
    $sStatsUnique = json_decode($staticSnapshot['unique_breakdown'] ?? '{}', true);
    $sStatsTotal = json_decode($staticSnapshot['issue_breakdown'] ?? '{}', true);
    
    foreach ($sStatsTotal as $tag => $count) {
        if ($repo->scoringService->classifyTag($tag, $targetV, $targetL) === 'IN_SCOPE') {
            $inScopeInstances += $count;
            $inScopeUnique += ($sStatsUnique[$tag] ?? 0);
        }
    }

    $dashUnique = $inScopeUnique; 
    $dashInstances = $inScopeInstances; 
    $countValue = $staticSnapshot['total_pages'];
    $countLabel = "Static Pages";
    $historyData = $repo->getSiteHistory($site_id);
    
    // BREAKDOWN CARDS (Static)
    $c = $staticStats['counts']; 
    $uc = $staticStats['unique_counts'];
    
    $cardsData = [
        [
            'title' => 'WCAG Level A', 
            'count' => $c['A'], 
            'unique' => $uc['A'], 
            'bg' => 'bg-danger', 
            'is_beyond' => $repo->scoringService->classifyTag('wcag2a', $targetV, $targetL) === 'BEYOND'
        ],
        [
            'title' => 'WCAG Level AA', 
            'count' => $c['AA'], 
            'unique' => $uc['AA'], 
            'bg' => 'bg-warning', 
            'is_beyond' => $repo->scoringService->classifyTag('wcag2aa', $targetV, $targetL) === 'BEYOND'
        ],
        [
            'title' => 'WCAG Level AAA', 
            'count' => $c['AAA'], 
            'unique' => $uc['AAA'], 
            'bg' => 'bg-primary', 
            'is_beyond' => $repo->scoringService->classifyTag('wcag2aaa', $targetV, $targetL) === 'BEYOND'
        ],
        [
            'title' => 'Section 508', 
            'count' => $c['508'], 
            'unique' => $uc['508'], 
            'bg' => 'bg-secondary', 
            'is_beyond' => $repo->scoringService->classifyTag('section508', $targetV, $targetL) === 'BEYOND'
        ],
        [
            'title' => 'Best Practice', 
            'count' => $c['BP'], 
            'unique' => $uc['BP'], 
            'bg' => 'bg-success', 
            'is_beyond' => $repo->scoringService->classifyTag('best-practice', $targetV, $targetL) === 'BEYOND'
        ],
        [
            'title' => 'Needs Review', 
            'count' => $c['Review'], 
            'unique' => $uc['Review'], 
            'bg' => 'bg-warning', 
            'border' => 'border-dark', 
            'is_beyond' => true // Review items are generally out of core score scope
        ],
    ];
}


// --- 4. PREPARE CHART JS DATA ---
// Initialize arrays
$dataTotal = []; $dataSiteWide = []; $dataA = []; $dataAA = []; $dataAAA = [];
$dataBP = []; $data508 = []; $dataReview = []; $dataScore = []; $dataUnique = []; $dataPages = [];

foreach ($historyData as $h) {
    if (!$h['recorded_at']) continue;
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    $dataTotal[] = (int)$h['total_issues'];
    
    if ($isJourneyView ?? false) {
        $dataPages[] = $h['total_journeys'] ?? 0;
        $dataSiteWide[] = 0;
    } else {
        $dataPages[] = $h['total_pages'] ?? 0;
        $dataSiteWide[] = $h['site_wide_issues'] ?? 0;
    }
    
    $histStats = $repo->calculateScore($h);
    $dataScore[] = $histStats['score'];
    
    $c = $histStats['counts'];
    $dataA[] = $c['A']; $dataAA[] = $c['AA']; $dataAAA[] = $c['AAA'];
    $dataBP[] = $c['BP']; $data508[] = $c['508']; $dataReview[] = $c['Review'];
    
    $bd = json_decode($h['issue_breakdown'] ?? '{}', true);
    $dataUnique[] = is_array($bd) ? count($bd) : 0;
}


// --- 5. RENDER VIEW ---
require_once __DIR__ . '/includes/header.php';

$chartPageLabel = ($view === 'journeys') ? 'Total Journeys' : 'Total Pages';
?>

<!-- HEADER COMPONENT -->
<?php require __DIR__ . '/includes/site_header.php'; ?>

<!-- SHARED DASHBOARD (Omit on Overview as it has its own summary cards) -->
<?php if ($view !== 'overview'): ?>
    <?php require __DIR__ . '/includes/site_dashboard.php'; ?>
<?php endif; ?>


<!-- VIEW CONTENT -->
<div class="card shadow-sm">
    <?php 
    if ($view === 'overview') {
        require __DIR__ . '/views/site_overview.php';
    }
    elseif ($view === 'issues') {
        require __DIR__ . '/views/site_issues.php';
    }
    elseif ($view === 'pages') {
        require __DIR__ . '/views/site_pages.php';
    }
    elseif ($view === 'heuristics') {
        require __DIR__ . '/views/site_heuristics.php';
    }
    ?>
</div>

<?php if (!empty($siteScanHistory)): ?>
<div class="card shadow-sm mt-4">
    <div class="card-body">
        <h6 class="text-muted text-uppercase small mb-3">
            Site-wide Average <?= $view === 'journeys' ? 'Journey ' : 'Page ' ?> Scan Duration (Last 30 Days)
        </h6>
        <div style="height: 150px;">
            <canvas id="siteDurationChart"></canvas>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    new Chart(document.getElementById('siteDurationChart'), {
        type: 'line',
        data: {
            labels: <?= json_encode(array_column($siteScanHistory, 'scan_date')) ?>,
            datasets: [{
                label: 'Avg Duration (s)',
                data: <?= json_encode(array_map(fn($v) => round($v / 1000, 2), array_column($siteScanHistory, 'avg_duration'))) ?>,
                borderColor: '<?= ($view === 'journeys' || $view === 'heuristics') ? '#0d6efd' : '#198754' ?>',
                backgroundColor: '<?= ($view === 'journeys' || $view === 'heuristics') ? 'rgba(13, 110, 253, 0.1)' : 'rgba(25, 135, 84, 0.1)' ?>',
                tension: 0.3,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, title: { display: true, text: 'seconds' } },
                x: { grid: { display: false } }
            }
        }
    });
});
</script>
<?php endif; ?>

<!-- MODALS -->
<!-- Composite Score Modal -->
<div class="modal fade" id="compositeScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-light">
        <h5 class="modal-title"><i class="bi bi-calculator me-2"></i>Trinity score analysis</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
        <div class="d-flex align-items-center justify-content-center mb-4">
             <div class="display-1 fw-bold text-dark"><?= $unifiedScore['score'] ?></div>
             <div class="ms-3 text-start border-start ps-3">
                 <div class="small fw-bold text-uppercase text-muted">Combined Score</div>
                 <div class="badge bg-secondary"><?= $unifiedScore['label'] ?></div>
             </div>
        </div>

        <h6 class="border-bottom pb-2 mb-3">Formula Breakdown</h6>
        <div class="row g-4 text-center">
            <!-- Tier 1: Static -->
            <div class="col-md-4">
                <div class="card bg-white border-success h-100">
                    <div class="card-header bg-success text-white fw-bold">Static Page Compliance (60%)</div>
                    <div class="card-body">
                        <div class="display-6"><?= $staticStats['score'] ?></div>
                        <small>Compliance Breadth</small>
                    </div>
                </div>
            </div>

            <!-- Tier 2: Heuristic -->
            <div class="col-md-4">
                <div class="card bg-white border-warning h-100">
                    <div class="card-header bg-warning text-dark fw-bold">Interaction heuristics (20%)</div>
                    <div class="card-body">
                        <?php if ($unifiedScore['heuristic_score'] !== null): ?>
                            <div class="display-6"><?= $unifiedScore['heuristic_score'] ?></div>
                            <small>Pattern Stability</small>
                        <?php else: ?>
                            <div class="text-muted italic py-2">Untested</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Tier 3: Journey -->
            <div class="col-md-4">
                <div class="card bg-white border-primary h-100">
                    <div class="card-header bg-primary text-white fw-bold">User journey analysis (20%)</div>
                    <div class="card-body">
                        <?php if ($unifiedScore['journey_score'] !== null): ?>
                            <div class="display-6"><?= $unifiedScore['journey_score'] ?></div>
                            <small>Critical Flow Depth</small>
                        <?php else: ?>
                            <div class="text-muted italic py-2">Untested</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($unifiedScore['heuristic_score'] !== null || $unifiedScore['journey_score'] !== null): ?>
            <div class="alert alert-warning mt-4 d-flex align-items-start border">
                <i class="bi bi-shield-lock-fill fs-4 me-3 text-warning"></i>
                <div>
                    <strong>Tiered Safety Valves:</strong><br>
                    <ul class="mb-0 small mt-1">
                        <li><strong>Critical Journey Fail:</strong> If Journey Score is <strong>< 40</strong>, Overall Score is capped at <strong>60</strong> (Logic: The site is functionally broken).</li>
                        <li><strong>Interaction heuristics:</strong> If Heuristic Score is <strong>< 50</strong>, Overall Score is capped at <strong>75</strong> (Logic: Interactive elements are unreliable).</li>
                    </ul>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-info mt-4 d-flex align-items-center border">
                <i class="bi bi-info-circle-fill fs-4 me-3 text-info"></i>
                <div class="small">
                    <strong>Static-Only Mode:</strong> This site has no Heuristic or Journey analysis. The score is derived 100% from Static Analysis.
                </div>
            </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Static Score Modal -->
<div class="modal fade" id="staticScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-success text-white">
        <h5 class="modal-title"><i class="bi bi-file-earmark-text me-2"></i>Static Page Compliance Score</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
          <div class="text-center mb-4">
             <div class="display-2 fw-bold text-success"><?= $staticStats['score'] ?></div>
             <p class="mb-0 text-muted">Measures target compliance (<strong>WCAG <?= htmlspecialchars($site['target_version'] ?? '2.2') ?> <?= htmlspecialchars($site['target_level'] ?? 'AA') ?></strong>) across <strong><?= number_format($staticStats['total_pages']) ?></strong> pages.</p>
         </div>

         <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card bg-light border-0 text-center p-3">
                    <div class="text-uppercase text-muted small fw-bold">The 80/20 Rule</div>
                    <div class="h5 mb-0">Weighted Variety</div>
                    <small class="text-muted mt-1">Unique violation types contribute **80%** to the penalty, while frequency contributes only **20%**.</small>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card bg-light border-0 text-center p-3">
                    <div class="text-uppercase text-muted small fw-bold">Weighted Impact</div>
                    <div class="h5 mb-0">Severity Multipliers</div>
                    <small class="text-muted mt-1">Level **A** (3x), Level **AA** (2x), Level **AAA** (1x), Best Practice (0.5x).</small>
                </div>
            </div>
         </div>

         <div class="table-responsive">
             <table class="table table-bordered align-middle">
                 <thead class="bg-light">
                     <tr>
                         <th>Component</th>
                         <th width="15%" class="text-center">Weight</th>
                         <th width="15%" class="text-center">Your Score</th>
                         <th>Description</th>
                     </tr>
                 </thead>
                 <tbody>
                     <tr>
                         <td><strong>1. Issue Density</strong></td>
                         <td class="text-center">60%</td>
                         <td class="text-center fw-bold text-primary"><?= $staticStats['breakdown']['compliance'] ?></td>
                         <td>
                             <small>Calculated using <strong>Smart Density</strong>. This rewards fixing template-level issues that affect many pages.</small>
                         </td>
                     </tr>
                     <tr>
                         <td><strong>2. Criteria Breadth</strong></td>
                         <td class="text-center">20%</td>
                         <td class="text-center fw-bold text-primary"><?= $staticStats['breakdown']['breadth'] ?></td>
                         <td>
                             <small>Penalizes the variety of WCAG criteria failed. Failing 10 different criteria is more severe than failing 1 criterion 10 times.</small>
                         </td>
                     </tr>
                     <tr>
                         <td><strong>3. Excellence</strong></td>
                         <td class="text-center">20%</td>
                         <td class="text-center fw-bold text-primary"><?= $staticStats['breakdown']['excellence'] ?></td>
                         <td>
                             <small>Bonus points for adhering to **WCAG AAA** standards and **Best Practices**.</small>
                         </td>
                     </tr>
                 </tbody>
             </table>
         </div>
      </div>
    </div>
  </div>
</div>

<!-- Interactive Score Modal -->
<div class="modal fade" id="interactiveScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title"><i class="bi bi-diagram-3 me-2"></i>Interactive Score</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
         <div class="text-center mb-4">
             <div class="display-2 fw-bold text-primary"><?= $journeyStats['score'] ?></div>
             <p class="mb-0 text-muted">Measures interaction quality against target <strong>WCAG <?= htmlspecialchars($site['target_version'] ?? '2.2') ?> <?= htmlspecialchars($site['target_level'] ?? 'AA') ?></strong>.</p>
         </div>

         <div class="row mb-4">
             <div class="col-12">
                 <div class="alert alert-info">
                     <strong>Why is this separate?</strong> Interactive issues (Focus Management, Silent Updates, Ghost States) cannot be detected by static scanners. They represent the "Depth" of user experience.
                 </div>
             </div>
         </div>

         <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card bg-light border-0 text-center p-3">
                    <div class="text-uppercase text-muted small fw-bold">Pillar Definition</div>
                    <div class="h5 mb-0">Interaction Depth</div>
                    <small class="text-muted mt-1">Measures the health of custom widgets, state changes, and functional reliability.</small>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card border-warning text-center p-3">
                    <div class="text-uppercase text-muted small fw-bold">Discovery Engine</div>
                    <div class="h5 mb-0">Passive Explorer</div>
                    <small class="text-muted mt-1">Uses exploratory interactions to discover latent issues without recorded journeys.</small>
                </div>
            </div>
         </div>

         <div class="table-responsive">
             <table class="table table-bordered align-middle">
                 <thead class="bg-light">
                     <tr>
                         <th>Component</th>
                         <th width="15%" class="text-center">Weight</th>
                         <th width="15%" class="text-center">Your Score</th>
                         <th>Description</th>
                     </tr>
                 </thead>
                 <tbody>
                     <tr>
                         <td><strong>1. Interaction Density</strong></td>
                         <td class="text-center">60%</td>
                         <td class="text-center fw-bold text-primary"><?= $journeyStats['breakdown']['compliance'] ?></td>
                         <td>
                             <small>Penalizes functional blockers like <strong>Keyboard Traps</strong>, <strong>Focus Loss</strong>, and <strong>Silent Updates</strong> discovered during exploration.</small>
                         </td>
                     </tr>
                     <tr>
                         <td><strong>2. Journey Health</strong></td>
                         <td class="text-center">20%</td>
                         <td class="text-center fw-bold text-primary"><?= $journeyStats['breakdown']['breadth'] ?></td>
                         <td>
                             <small>Success rate of critical manual flows (if any) or autonomous exploratory paths.</small>
                         </td>
                     </tr>
                     <tr>
                         <td><strong>3. Pattern Analysis</strong></td>
                         <td class="text-center">20%</td>
                         <td class="text-center fw-bold text-primary"><?= $journeyStats['breakdown']['excellence'] ?></td>
                         <td>
                             <small>Excellence score for passing advanced heuristics like Focus Occlusion and Layout Stability (CLS).</small>
                         </td>
                     </tr>
                 </tbody>
             </table>
         </div>
      </div>
    </div>
  </div>
</div>


<!-- Chart & Scripts (Keep in Controller or Helper?) -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script type="text/javascript">
    <?php if (!empty($historyData)): ?>
    const ctx = document.getElementById('complianceChart').getContext('2d');
    const chart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [
                {
                    label: 'Accessibility Score',
                    data: <?= json_encode($dataScore) ?>,
                    borderColor: '#20c997',
                    backgroundColor: 'rgba(32, 201, 151, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y1',
                    borderWidth: 3,
                    pointRadius: 0,
                    pointHoverRadius: 6
                },
                {
                    label: '<?= $chartPageLabel ?>',
                    data: <?= json_encode($dataPages) ?>,
                    borderColor: '#212529',
                    backgroundColor: '#212529',
                    borderWidth: 2,
                    tension: 0.1,
                    yAxisID: 'y1', 
                    pointStyle: 'circle'
                },
                {
                    label: 'Total Issues',
                    data: <?= json_encode($dataTotal) ?>,
                    borderColor: '#dc3545',
                    backgroundColor: 'rgba(33, 37, 41, 0.05)',
                    tension: 0.4,
                    yAxisID: 'y',
                    fill: true
                },
                {
                    // Level A
                    label: 'Level A',
                    data: <?= json_encode($dataA) ?>,
                    borderColor: '#dc3545',
                    tension: 0.4,
                    hidden: false,
                     yAxisID: 'y'
                },
                {
                    // Level AA
                    label: 'Level AA',
                    data: <?= json_encode($dataAA) ?>,
                    borderColor: '#ffc107',
                    tension: 0.4,
                    hidden: false,
                     yAxisID: 'y'
                },
                {
                    label: 'Unique Issues',
                    data: <?= json_encode($dataUnique) ?>,
                    borderColor: '#fd7e14', // Orange
                    borderDash: [5, 5],
                    tension: 0.1,
                    yAxisID: 'y1', 
                    pointStyle: 'rectRot'
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: true, position: 'bottom' },
                tooltip: { mode: 'index', intersect: false }
            },
            scales: {
                y: { 
                    type: 'linear',
                    display: true,
                    position: 'left',
                    beginAtZero: true, 
                    grid: { borderDash: [2, 2] },
                    title: { display: true, text: 'Issues' }
                },
                y1: {
                    type: 'linear',
                    display: true,
                    position: 'right',
                    min: 0,
                    suggestedMax: 100, 
                    grid: { display: false },
                    title: { display: true, text: 'Score' }
                },
                x: { grid: { display: false } }
            }
        }
    });
    <?php endif; ?>

    // Re-scan Site (Queue Background Scan)
    const queueBtn = document.getElementById('queueScan');
    if(queueBtn) {
        queueBtn.addEventListener('click', function() {
            if (!confirm('This will reset all pages to "queued" and the background worker will re-scan them. Continue?')) return;

            this.disabled = true;
            this.textContent = 'Queuing...';

            fetch('api/queue_scan.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ 
                    site_id: <?= $site_id ?>,
                    // Add support for granular scans if needed in future
                })
            })
            .then(async response => {
                const isJson = response.headers.get('content-type')?.includes('application/json');
                const data = isJson ? await response.json() : null;
                const text = !isJson ? await response.text() : '';

                if (!response.ok) throw new Error(`API Error (${response.status})`);

                if (data && data.success) {
                    alert('Manual scan requested! Pages have been added to the queue.');
                    location.reload();
                } else {
                    throw new Error(data.error || 'Unknown server error');
                }
            })
            .catch(error => {
                console.error(error);
                alert('Error queuing scan: ' + error.message);
                this.disabled = false;
                this.textContent = 'Request Manual Scan';
            });
        });
    }

    // Initialize Bootstrap Tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
      return new bootstrap.Tooltip(tooltipTriggerEl)
    })
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
