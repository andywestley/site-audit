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

$view = $_GET['view'] ?? 'issues';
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
        $delId = $_POST['delete_journey_id'];
        $journeyRepo->delete($delId);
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
}


// --- 2. FETCH DATA ---

// Live Snapshots
$staticSnapshot = $repo->getLiveSnapshot($site_id);
$journeySnapshot = $repo->getLiveJourneySnapshot($site_id);

// Computed Stats
$staticStats = $repo->calculateScore($staticSnapshot);
$interactiveStats = $repo->calculateScore($journeySnapshot);
$unifiedStats = $repo->calculateUnifiedScore($staticStats, $interactiveStats);

// Fetch Lists based on View
$siteIssues = [];
$pages = [];
$journeys = [];
$allStats = []; // For Static Dashboard Calculation

if ($view === 'issues') {
    $siteIssues = $repo->getSiteViolations($site_id, $wcagFilter);
    // Unfiltered for Dashboard
    $allStats = $repo->getSiteViolations($site_id, null);
}
elseif ($view === 'pages') {
    $filter = $_GET['filter'] ?? 'scannable'; 
    $pages = $repo->getSitePages($site_id, $filter);
    $allStats = $repo->getSiteViolations($site_id, null); // Needed for Dash
}
elseif ($view === 'journeys') {
    $journeys = $journeyRepo->getAllForSite($site_id);
    // $allStats NOT needed for Journey Dashboard, handled differently
}


// --- 3. PREPARE DASHBOARD DATA ---
// Decide which Context to show
$isJourneyView = ($view === 'journeys');
$chartLabels = [];
$historyData = [];
$cardsData = []; // The breakdown cards

if ($isJourneyView) {
    // -- INTERACTIVE DASHBOARD --
    $currentStats = $interactiveStats;
    $score = $interactiveStats['score'];
    $scoreLabel = "Interactive Score";
    $scoreTooltip = "interactiveScoreModal";

    // Unique Issues (Sum from Snapshot Breakdown)
    $ubd = json_decode($journeySnapshot['unique_breakdown'] ?? '{}', true);
    $dashUnique = array_sum($ubd);
    
    $dashInstances = $journeySnapshot['total_issues'];
    
    $historyData = $repo->getJourneyHistory($site_id);
    
    // BREAKDOWN CARDS (Interactive)
    $jStatsUnique = json_decode($journeySnapshot['unique_breakdown'] ?? '{}', true);
    $jStatsTotal = json_decode($journeySnapshot['issue_breakdown'] ?? '{}', true);
    
    $sumTags = function($arr, $tags) {
        $s = 0;
        foreach($tags as $t) $s += ($arr[$t]??0);
        return $s;
    };
    
    $cardsData = [
        ['title' => 'WCAG 2.2 Level A',   'unique' => $sumTags($jStatsUnique, ['wcag2a','wcag21a','wcag22a']), 'count' => $sumTags($jStatsTotal, ['wcag2a','wcag21a','wcag22a']), 'bg' => 'bg-danger', 'text' => 'text-white'],
        ['title' => 'WCAG 2.2 Level AA',  'unique' => $sumTags($jStatsUnique, ['wcag2aa','wcag21aa','wcag22aa']), 'count' => $sumTags($jStatsTotal, ['wcag2aa','wcag21aa','wcag22aa']), 'bg' => 'bg-warning', 'text' => 'text-dark'],
        ['title' => 'WCAG 2.2 Level AAA', 'unique' => $sumTags($jStatsUnique, ['wcag2aaa','wcag21aaa','wcag22aaa']), 'count' => $sumTags($jStatsTotal, ['wcag2aaa','wcag21aaa','wcag22aaa']), 'bg' => 'bg-primary', 'text' => 'text-white'],
        ['title' => 'Section 508',        'unique' => $jStatsUnique['section508']??0, 'count' => $jStatsTotal['section508']??0, 'bg' => 'bg-secondary', 'text' => 'text-white'],
        ['title' => 'Best Practice',      'unique' => $jStatsUnique['best-practice']??0, 'count' => $jStatsTotal['best-practice']??0, 'bg' => 'bg-success', 'text' => 'text-white'],
        ['title' => 'Needs Review',       'unique' => $jStatsUnique['review-item']??0, 'count' => $jStatsTotal['review-item']??0, 'bg' => 'bg-warning', 'text' => 'text-dark', 'border' => 'border-dark'],
    ];

} else {
    // -- STATIC DASHBOARD --
    $currentStats = $staticStats;
    $score = $staticStats['score'];
    $scoreLabel = "Static Analysis Score";
    $scoreTooltip = "staticScoreModal";
    
    $dashUnique = count($allStats); 
    $dashInstances = array_sum(array_column($allStats, 'total_count')); 
    
    $historyData = $repo->getSiteHistory($site_id);
    
    // BREAKDOWN CARDS (Static)
    $uCounts = ['A'=>0, 'AA'=>0, 'AAA'=>0, 'BP'=>0, '508'=>0, 'Review'=>0];
    foreach ($allStats as $issue) {
        $tags = explode(',', $issue['wcag_criteria'] ?? '');
        $catsFound = [];
        foreach ($tags as $t) {
            $t = trim($t);
            if (str_contains($t, 'wcag')) {
                if (str_ends_with($t, 'aaa')) $catsFound['AAA'] = true;
                elseif (str_ends_with($t, 'aa')) $catsFound['AA'] = true;
                elseif (str_ends_with($t, 'a')) $catsFound['A'] = true;
            } elseif ($t === 'best-practice') $catsFound['BP'] = true;
            elseif ($t === 'section508') $catsFound['508'] = true;
            elseif ($t === 'review-item') $catsFound['Review'] = true;
        }
        foreach(array_keys($catsFound) as $cat) $uCounts[$cat]++;
    }
    
    $c = $currentStats['counts']; 
    $cardsData = [
        ['title' => 'WCAG 2.2 Level A', 'count' => $c['A'], 'unique' => $uCounts['A'], 'bg' => 'bg-danger', 'text' => 'text-white'],
        ['title' => 'WCAG 2.2 Level AA', 'count' => $c['AA'], 'unique' => $uCounts['AA'], 'bg' => 'bg-warning', 'text' => 'text-dark'],
        ['title' => 'WCAG 2.2 Level AAA', 'count' => $c['AAA'], 'unique' => $uCounts['AAA'], 'bg' => 'bg-primary', 'text' => 'text-white'],
        ['title' => 'Section 508', 'count' => $c['508'], 'unique' => $uCounts['508'], 'bg' => 'bg-secondary', 'text' => 'text-white'],
        ['title' => 'Best Practice', 'count' => $c['BP'], 'unique' => $uCounts['BP'], 'bg' => 'bg-success', 'text' => 'text-white'],
        ['title' => 'Needs Review', 'count' => $c['Review'], 'unique' => $uCounts['Review'], 'bg' => 'bg-warning', 'text' => 'text-dark', 'border' => 'border-dark'],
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
    
    if ($isJourneyView) {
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

$chartPageLabel = $isJourneyView ? 'Total Journeys' : 'Total Pages';
?>

<!-- SITE OVERVIEW HEADER (Shared) -->
<div class="row g-3 mb-4">
    <!-- Combined Score -->
    <div class="col-md-4">
        <div class="card h-100 shadow-sm border-0 bg-light">
            <div class="card-body text-center d-flex flex-column justify-content-center">
                <h6 class="card-title text-muted text-uppercase small">Site Composite Score
                    <i class="bi bi-info-circle ms-1" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#compositeScoreModal"></i>
                </h6>
                <?php 
                    $uScore = $unifiedStats['score'];
                    $uClass = $uScore >= 80 ? 'text-success' : ($uScore >= 50 ? 'text-warning' : 'text-danger');
                ?>
                <div class="display-3 fw-bold my-1 <?= $uClass ?>"><?= $uScore ?></div>
                <div><span class="badge bg-secondary"><?= $unifiedStats['label'] ?></span></div>
            </div>
        </div>
    </div>
    
    <!-- Total Pages -->
    <div class="col-md-4">
        <div class="card h-100 shadow-sm border-0">
             <div class="card-body text-center d-flex flex-column justify-content-center">
                <h6 class="card-title text-muted text-uppercase small">Total Pages</h6>
                <div class="display-4 fw-bold text-dark my-2"><?= $staticSnapshot['total_pages'] ?? 0 ?></div>
                <small class="text-muted">Static crawl depth</small>
             </div>
        </div>
    </div>

    <!-- Total Journeys -->
    <div class="col-md-4">
        <div class="card h-100 shadow-sm border-0">
             <div class="card-body text-center d-flex flex-column justify-content-center">
                <h6 class="card-title text-muted text-uppercase small">Total Journeys</h6>
                <div class="display-4 fw-bold text-dark my-2"><?= $journeySnapshot['total_pages'] ?? 0 ?></div>
                <small class="text-muted">Interactive flows</small>
             </div>
        </div>
    </div>
</div>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1><?= htmlspecialchars($site['name']) ?></h1>
    
    <div>
        <!-- Actions Dropdown -->
        <div class="btn-group">
            <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                Actions
            </button>
            <ul class="dropdown-menu">
                <li><a class="dropdown-item" href="edit_site.php?id=<?= $site_id ?>"><i class="bi bi-gear me-2"></i>Settings</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><button class="dropdown-item text-warning" id="queueScan"><i class="bi bi-arrow-clockwise me-2"></i>Request Manual Scan</button></li>
            </ul>
        </div>

        <!-- Export Dropdown -->
        <div class="btn-group ms-2">
            <button type="button" class="btn btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                Export
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li><h6 class="dropdown-header">Reports</h6></li>
                <li><a class="dropdown-menu-item dropdown-item" href="api/export_report.php?id=<?= $site_id ?>&format=html" target="_blank">Executive Summary (Web)</a></li>
                <li><a class="dropdown-menu-item dropdown-item" href="api/export_report.php?id=<?= $site_id ?>&format=md">Criteria Report (Markdown)</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><h6 class="dropdown-header">Statement</h6></li>
                <li><a class="dropdown-menu-item dropdown-item" href="api/export_statement.php?id=<?= $site_id ?>" target="_blank"><i class="bi bi-eye me-2"></i>View Web Statement</a></li>
                <li><a class="dropdown-menu-item dropdown-item" href="api/export_statement.php?id=<?= $site_id ?>&format=pdf" target="_blank"><i class="bi bi-file-earmark-pdf me-2"></i>Export as PDF</a></li>
                <li><a class="dropdown-menu-item dropdown-item" href="api/export_statement.php?id=<?= $site_id ?>&format=word"><i class="bi bi-file-earmark-word me-2"></i>Export as Word</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><h6 class="dropdown-header">Data</h6></li>
                <li><a class="dropdown-menu-item dropdown-item" href="api/export_report.php?id=<?= $site_id ?>&format=csv"><i class="bi bi-file-earmark-spreadsheet me-2"></i>Developer Data (CSV)</a></li>
            </ul>
        </div>
        
        <a href="/" class="btn btn-secondary ms-2">Back</a>
    </div>
</div>

<!-- Navigation -->
<ul class="nav nav-pills mb-4">
    <li class="nav-item">
        <a class="nav-link <?= $view === 'issues' ? 'active' : '' ?>" href="site.php?id=<?= $site_id ?>&view=issues">Static Issues</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $view === 'pages' ? 'active' : '' ?>" href="site.php?id=<?= $site_id ?>&view=pages">Static Pages</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $view === 'journeys' ? 'active' : '' ?>" href="site.php?id=<?= $site_id ?>&view=journeys"><i class="bi bi-diagram-3 me-2"></i>Interactive Journeys</a>
    </li>
</ul>

<!-- SHARED DASHBOARD -->
<?php require __DIR__ . '/includes/site_dashboard.php'; ?>


<!-- VIEW CONTENT -->
<div class="card shadow-sm">
    <?php 
    if ($view === 'issues') {
        require __DIR__ . '/views/site_issues.php';
    }
    elseif ($view === 'pages') {
        require __DIR__ . '/views/site_pages.php';
    }
    elseif ($view === 'journeys') {
        require __DIR__ . '/views/site_journeys.php';
    }
    ?>
</div>

<!-- MODALS -->
<!-- Composite Score Modal -->
<div class="modal fade" id="compositeScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Composite Score Algorithm</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p>The Site Composite Score is a weighted average of:</p>
        <ul>
            <li><strong>80% Static Analysis</strong> (Breadth of compliance)</li>
            <li><strong>20% Interactive Journeys</strong> (Depth of user experience)</li>
        </ul>
        <div class="alert alert-warning">
            <strong>Critical Safety Valve:</strong> If the Interactive Score falls below 40 (indicating a broken user journey), the Overall Score is capped at 60 regardless of static compliance.
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Static Score Modal -->
<div class="modal fade" id="staticScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Static Analysis Score</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p>This score measures technical compliance across all scanned pages.</p>
        <h6>Weighting:</h6>
        <ul>
            <li><strong>60% Issue Density</strong>: Weighted by unique violation types (80%) vs total instances (20%).</li>
            <li><strong>20% Criteria Breadth</strong>: Penalizes failing a large number of distinct WCAG Success Criteria.</li>
            <li><strong>20% Excellence</strong>: Bonus for AAA compliance and Best Practices.</li>
        </ul>
      </div>
    </div>
  </div>
</div>

<!-- Interactive Score Modal -->
<div class="modal fade" id="interactiveScoreModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Interactive Score</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p>This score measures the accessibility of critical user journeys (e.g. Checkout, Login).</p>
        <p>It includes checks for focus management, silent updates, and ghost states that static analysis cannot find.</p>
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
                body: JSON.stringify({ site_id: <?= $site_id ?> })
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
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
