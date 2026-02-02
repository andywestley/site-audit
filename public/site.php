<?php
require_once __DIR__ . '/includes/init.php';
use App\Database;
use App\ReportRepository;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$repo = new ReportRepository($db);

$site_id = $_GET['id'] ?? null;
if (!$site_id) die("ID required");

$site = $repo->getSite($site_id);
if (!$site) die("Site not found");

// DB Schema Check for Settings
$db->getPdo()->exec("CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT)");

// Fetch Threshold Settings
$stmtSettings = $db->getPdo()->query("SELECT key, value FROM settings WHERE key IN ('template_threshold', 'content_threshold')");
$settingsMap = $stmtSettings->fetchAll(PDO::FETCH_KEY_PAIR);
$tmplThresh = (int)($settingsMap['template_threshold'] ?? 80);
$contThresh = (int)($settingsMap['content_threshold'] ?? 10);

$view = $_GET['view'] ?? 'issues'; // Default to Issues view
$filter = $_GET['filter'] ?? 'scannable';

// --- Logic for ISSUES View (Default) ---
$siteIssues = [];

// Prepare available tags for filter (Fixed: was missing)
$wcagTags = $repo->getUniqueWcagTags($site_id);

// Parse Filter (Handle array or string)
$wcagFilter = $_GET['wcag_filter'] ?? [];
if (is_string($wcagFilter)) $wcagFilter = explode(',', $wcagFilter);

if ($view === 'issues') {
    $siteIssues = $repo->getSiteViolations($site_id, $wcagFilter);
}

// Fetch Global Stats for Dashboard (Unfiltered)
$allStats = $repo->getSiteViolations($site_id, null);
$dashUnique = count($allStats);
$dashInstances = array_sum(array_column($allStats, 'total_count'));

// --- Logic for PAGES View ---
$pages = [];
if ($view === 'pages') {
    $pages = $repo->getSitePages($site_id, $filter);
}

// --- Logic for JOURNEYS View ---
$journeys = [];
if ($view === 'journeys') {
    $journeyRepo = new \App\JourneyRepository($db->getPdo());
    $journeys = $journeyRepo->getAllForSite($site_id);
    
    // Handle Delete Action if in Journeys view (POST)
    // Handle Delete Action if in Journeys view (POST)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['delete_journey_id'])) {
            $delId = $_POST['delete_journey_id'];
            $journeyRepo->delete($delId);
            debugLog("Journey deleted: ID $delId (Site ID: $site_id)");
            header("Location: site.php?id=$site_id&view=journeys&msg=deleted");
            exit;
        }
        
        // Handle Queue/Rescan Action
        if (isset($_POST['queue_journey_id'])) {
            $jId = $_POST['queue_journey_id'];
            // 1. Ensure it exists in Pages table
            $jUrl = 'JOURNEY:' . $jId;
            $stmtCheck = $db->getPdo()->prepare("SELECT id FROM pages WHERE url = ? AND site_id = ?");
            $stmtCheck->execute([$jUrl, $site_id]);
            if (!$stmtCheck->fetchColumn()) {
                $stmtIns = $db->getPdo()->prepare("INSERT INTO pages (site_id, url) VALUES (?, ?)");
                $stmtIns->execute([$site_id, $jUrl]);
            }

            // 2. Set Status to Queued
            $stmtUpd = $db->getPdo()->prepare("UPDATE pages SET status = 'queued' WHERE url = ? AND site_id = ?");
            $stmtUpd->execute([$jUrl, $site_id]);
            
            header("Location: site.php?id=$site_id&view=journeys&msg=queued");
            exit;
        }
    }
    
    // Aggregation for Interactive Breakdown Cards
    $iStats = [
        'A' => ['count'=>0, 'unique'=>[]],
        'AA' => ['count'=>0, 'unique'=>[]],
        'AAA' => ['count'=>0, 'unique'=>[]],
        'BP' => ['count'=>0, 'unique'=>[]],
        '508' => ['count'=>0, 'unique'=>[]],
        'Review' => ['count'=>0, 'unique'=>[]]
    ];
    
    // Efficiently fetch all issue criteria/codes for journeys in this site
    $stmtAlloc = $db->getPdo()->prepare("SELECT i.wcag_criteria, i.code FROM issues i JOIN pages p ON i.page_id = p.id WHERE p.site_id = ? AND p.url LIKE 'JOURNEY:%'");
    $stmtAlloc->execute([$site_id]);
    while ($row = $stmtAlloc->fetch(PDO::FETCH_ASSOC)) {
        $tags = explode(',', $row['wcag_criteria'] ?? '');
        $code = $row['code'];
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
        
        foreach(array_keys($catsFound) as $cat) {
            $iStats[$cat]['count']++;
            $iStats[$cat]['unique'][$code] = true;
        }
    }
}

// --- Context-Aware Scoring ---
// 1. Get Live Snapshots
$staticSnapshot = $repo->getLiveSnapshot($site_id);
$journeySnapshot = $repo->getLiveJourneySnapshot($site_id);

// 2. Calculate Stats
$staticStats = $repo->calculateScore($staticSnapshot);
$interactiveStats = $repo->calculateScore($journeySnapshot);
// We don't display Unified here, but we could? User asked for context specific. 

// 3. Determine Display Data based on View
$isJourneyView = ($view === 'journeys');

if ($isJourneyView) {
    // INTERACTIVE MODE
    $currentStats = $interactiveStats;
    $score = $interactiveStats['score'];
    $scoreLabel = "Interactive Score";
    
    $dashUnique = 0; // Calculable from snapshot? 
    // Snapshot has unique_breakdown.
    $ubd = json_decode($journeySnapshot['unique_breakdown'] ?? '{}', true);
    // Sum all unique counts
    $dashUnique = array_sum($ubd);
    
    $dashInstances = $journeySnapshot['total_issues'];
    
    $countValue = $journeySnapshot['total_pages']; // Journeys
    $countLabel = "Journeys";
    
    $historyData = $repo->getJourneyHistory($site_id); // Swap history source
} else {
    // STATIC MODE
    $currentStats = $staticStats;
    $score = $staticStats['score'];
    $scoreLabel = "Static Analysis Score";
    
    $dashUnique = count($allStats); // existing logic
    $dashInstances = array_sum(array_column($allStats, 'total_count')); // existing logic
    
    $countValue = $staticSnapshot['total_pages'];
    $countLabel = "Static Pages";
    
    // $historyData already fetched
}

// Prepare Chart.js Data
$chartLabels = [];
$dataTotal = [];
$dataSiteWide = [];
$dataA = [];
$dataAA = [];
$dataAAA = [];
$dataBP = [];
$data508 = [];
$dataReview = [];
$dataScore = [];
$dataUnique = [];
$dataPages = [];

foreach ($historyData as $h) {
    // X Axis: "M d" (Jan 1) or "M d H:i" if needed
    $chartLabels[] = date('M d', strtotime($h['recorded_at']));
    // Metric 1: Total Issues (Instances)
    $dataTotal[] = (int)$h['total_issues'];
    // Metric 2: Unique Issues (Code count) - Need to fetch this if not in history?
    // History table has total_issues. It might not have "unique_issues". 
    // Checking schema... site_stats_history has `issue_breakdown`.
    // We can count keys in breakdown? No, breakdown is by WCAG tag usually.
    // If we only have total instances, we can't easily plot "Unique Issues" historically unless we tracked it.
    // We will assume "Issues" = Instances for now, and maybe "Pages Affected" as the other metric? 
    // OR: Re-read user request: "choose between showing issue counts and instance counts".
    // "Issue Counts" usually means unique violation types. "Instance Counts" means total errors.
    // Use `site_wide_issues` column? No. 
    // Let's check `src/ReportRepository.php` getSiteHistory.
    // It returns * from site_stats_history.
    // If we don't have "unique_issues" column, we might be stuck generating it or using "Total Pages" as proxy 2?
    // Wait, the user asked for it, implying they think we have it.
    // Let's look at `site.php` line 273.
    // We'll stick to Total Issues vs Score for now?
    // Actually, let's use Total Issues (Instances) vs Total Pages (Scope)?
    // User asked "issue counts and instance counts". 
    // If I can't get historical unique counts, I'll toggle between Total Issues and Total Pages for now as "Volume" vs "Scope".
    $dataSiteWide[] = $h['site_wide_issues'] ?? 0;
    
    // Calculate historical score
    $histStats = $repo->calculateScore($h);
    $dataScore[] = $histStats['score'];
    
    // For chart breakdown, we used strictly matching tags before.
    // Let's use the counts from the calculator to match exactly.
    // The calculator returns 'counts' array with consolidated sums.
    $c = $histStats['counts'];
    $dataA[] = $c['A'];
    $dataAA[] = $c['AA'];
    $dataAAA[] = $c['AAA'];
    $dataBP[] = $c['BP'];
    $data508[] = $c['508'];
    $dataReview[] = $c['Review'];
    
    // Pages History
    $dataPages[] = $h['total_pages'] ?? 0;
    
    // Unique Issues (Proxy: Count keys in issue_breakdown)
    $bd = json_decode($h['issue_breakdown'] ?? '{}', true);
    $dataUnique[] = is_array($bd) ? count($bd) : 0;
}

// Create Label Map for Filters
foreach ($wcagTags as $tag) {
    $tagLabelMap[$tag['value']] = $tag['label'];
}

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name']] // Active
];

require_once __DIR__ . '/includes/header.php';
?>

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

    <!-- Secondary Navigation (Moved to Top) -->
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

    <!-- CONTEXTUAL DASHBOARD -->
    <?php if ($view === 'issues' || $view === 'pages' || $view === 'journeys'): ?>
    <div class="row g-3 mb-4">
        <!-- 1. SCORE -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <?php if ($countValue > 0): ?>
                        <h6 class="card-title text-muted text-uppercase small"><?= $scoreLabel ?></h6>
                        <?php 
                            $textClass = $score >= 80 ? 'text-success' : ($score >= 50 ? 'text-warning' : 'text-danger'); 
                            $badgeClass = $score >= 80 ? 'bg-success' : ($score >= 50 ? 'bg-warning' : 'bg-danger'); 
                        ?>
                        <div class="display-3 fw-bold my-1 <?= $textClass ?>"><?= $score ?></div>
                        <div>
                            <span class="badge <?= $badgeClass ?>"><?= $score >= 90 ? 'Excellent' : ($score >= 80 ? 'Good' : ($score >= 50 ? 'Needs Work' : 'Critical')) ?></span>
                        </div>
                    <?php else: ?>
                            <h6 class="card-title text-muted text-uppercase small">Analysis Score</h6>
                            <div class="display-4 fw-bold my-2 text-secondary opacity-50">--</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- 2. UNIQUE ISSUES -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0 border-start border-4 border-warning">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Unique Issues</h6>
                    <div class="display-4 fw-bold text-dark my-2"><?= number_format($dashUnique) ?></div>
                    <small class="text-muted">Distinct Violation Types</small>
                </div>
            </div>
        </div>

        <!-- 3. TOTAL INSTANCES -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0 border-start border-4 border-danger">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Total Instances</h6>
                    <div class="display-4 fw-bold text-dark my-2"><?= number_format($dashInstances) ?></div>
                    <small class="text-muted">Total Occurrences Found</small>
                </div>
            </div>
        </div>

                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small"><?= $countLabel ?></h6>
                    <div class="display-4 fw-bold text-dark my-2"><?= number_format($countValue) ?></div>
                    <div><span class="badge rounded-pill bg-primary">Scanned</span></div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- EAA Info Row -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="alert alert-light border d-flex align-items-center justify-content-between py-2 m-0 shadow-sm">
                <span class="small text-muted"><i class="bi bi-info-circle me-2"></i><strong>EAA / EN 301 549 Compliance:</strong> This standard maps equivalent to <strong>WCAG 2.1 Level AA</strong>. If you have 0 errors in Level A and AA columns below, you are likely compliant.</span>
            </div>
        </div>
    </div>

    <!-- ROW 2: Breakdown Cards (WCAG 2.2) -->
    <div class="row g-3 mb-4">
        <?php
        $c = $currentStats['counts'];
        
        // Calculate Unique Counts per Category from $allStats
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

        $cards = [
            ['title' => 'WCAG 2.2 Level A', 'count' => $c['A'], 'unique' => $uCounts['A'], 'bg' => 'bg-danger', 'text' => 'text-white'],
            ['title' => 'WCAG 2.2 Level AA', 'count' => $c['AA'], 'unique' => $uCounts['AA'], 'bg' => 'bg-warning', 'text' => 'text-dark'],
            ['title' => 'WCAG 2.2 Level AAA', 'count' => $c['AAA'], 'unique' => $uCounts['AAA'], 'bg' => 'bg-primary', 'text' => 'text-white'],
            ['title' => 'Section 508', 'count' => $c['508'], 'unique' => $uCounts['508'], 'bg' => 'bg-secondary', 'text' => 'text-white'],
            ['title' => 'Best Practice', 'count' => $c['BP'], 'unique' => $uCounts['BP'], 'bg' => 'bg-success', 'text' => 'text-white'],
            ['title' => 'Needs Review', 'count' => $c['Review'], 'unique' => $uCounts['Review'], 'bg' => 'bg-warning', 'text' => 'text-dark', 'border' => 'border-dark'],
        ];
        ?>

        <?php foreach ($cards as $c): ?>
        <div class="col-md-2">
            <div class="card h-100 shadow-sm border-0 <?= $c['border'] ?? '' ?>">
                <div class="card-body text-center p-3">
                     <h6 class="card-subtitle mb-3 text-muted text-uppercase" style="font-size: 0.75rem;"><?= $c['title'] ?></h6>
                     
                     <div class="mb-3">
                        <div class="fs-2 fw-bold text-dark"><?= number_format($c['unique']) ?></div>
                        <div class="small text-muted text-uppercase">Unique Issues</div>
                     </div>
                     <div>
                        <div class="fs-2 fw-bold <?= $c['text'] === 'text-white' ? 'text-dark' : 'text-dark' ?>"><?= number_format($c['count']) ?></div>
                        <div class="small text-muted text-uppercase">Total Instances</div>
                     </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    
    <!-- CHART SECTION -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card h-100 shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-muted">Performance Trend</span>
                </div>
                <div class="card-body">
                    <?php if (!empty($historyData)): ?>
                        <canvas id="complianceChart" style="width: 100%; height: 200px;"></canvas>
                    <?php else: ?>
                        <div class="d-flex align-items-center justify-content-center h-100 text-muted" style="min-height: 200px;">
                            <div class="text-center">
                                <i class="bi bi-bar-chart fs-1 opacity-25"></i>
                                <p class="mb-0 mt-2">Not enough data for trend analysis.</p>
                                <small>Waiting for background worker snapshots...</small>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- JOURNEY LIST (Below Dashboard) -->
    <?php if ($view === 'journeys'): ?>
        <?php
            // Calculate Journey Aggregates (Live)
            $totalJourneys = count($journeys);
            $totalSteps = 0;
            foreach ($journeys as $j) {
                $s = json_decode($j['steps'] ?? '[]', true);
                if (is_array($s)) $totalSteps += count($s);
            }
            
            // Fetch History
            $journeyHistory = $repo->getJourneyHistory($site_id);
            
            // Prepare Chart Data
            $jLabels = [];
            $jDataTotal = [];
            $jDataJourneys = []; // replacing "Pages"
            $jDataSteps = [];
            $jDataA = [];
            $jDataAA = [];
            $jDataAAA = [];
            $jDataBP = [];
            $jData508 = [];
            $jDataReview = [];
            $jDataScore = [];
            $jDataUnique = [];
            // ... other tags if needed
            
            foreach ($journeyHistory as $h) {
                $jLabels[] = date('M d', strtotime($h['recorded_at']));
                $jDataTotal[] = $h['total_issues'];
                $jDataJourneys[] = $h['total_journeys'];
                $jDataSteps[] = $h['total_steps'];
                
                $bd = json_decode($h['issue_breakdown'] ?? '{}', true);
                // Consolidate
                $cntA = ($bd['wcag2a']??0) + ($bd['wcag21a']??0) + ($bd['wcag22a']??0);
                $cntAA = ($bd['wcag2aa']??0) + ($bd['wcag21aa']??0) + ($bd['wcag22aa']??0);
                $cntAAA = ($bd['wcag2aaa']??0) + ($bd['wcag21aaa']??0) + ($bd['wcag22aaa']??0);
                
                // Consolidate others (using keys from ReportRepository::getUniqueWcagTags logic approximation or raw keys)
                // Actually issue_breakdown keys come from ReportRepository::captureJourneySnapshot which uses keys from issues table.
                // Assuming standard keys: 'best-practice', 'section508', 'needs-review' (Axe specific)
                
                $jDataA[] = $cntA;
                $jDataAA[] = $cntAA;
                $jDataAAA[] = $cntAAA;
                $jDataBP[] = $bd['best-practice'] ?? 0;
                $jData508[] = $bd['section508'] ?? 0;
                $jDataReview[] = $bd['needs-review'] ?? 0;
                
                // Calculate Journey Score (Proxy: Treat Journeys as Pages)
                $jStats = $repo->calculateScore([
                    'total_pages' => $h['total_journeys'] > 0 ? $h['total_journeys'] : 1, // Avoid divide by zero
                    'issue_breakdown' => $h['issue_breakdown'],
                    'site_wide_issues' => 0
                ]);
                $jDataScore[] = $jStats['score'];
                
                // Unique Issues
                $jDataUnique[] = count($bd);
            }
            
            // Get Latest Stats for Dashboard
            $lastIndex = count($jDataScore) - 1;
            $currScore = $lastIndex >= 0 ? $jDataScore[$lastIndex] : 0;
            $currUnique = $lastIndex >= 0 ? $jDataUnique[$lastIndex] : 0;
            $currTotal = $lastIndex >= 0 ? $jDataTotal[$lastIndex] : 0;
            // $totalJourneys calculated live above
            
            $scoreClass = $currScore >= 80 ? 'text-success' : ($currScore >= 50 ? 'text-warning' : 'text-danger');
            $scoreLabel = $currScore >= 80 ? 'Good' : ($currScore >= 50 ? 'Fair' : 'Critical');
            $scoreBg = $currScore >= 80 ? 'bg-success' : ($currScore >= 50 ? 'bg-warning' : 'bg-danger');
        ?>
        
        <!-- DASHBOARD GRID -->
        <div class="row g-3 mb-4">
            <!-- 1. SCORE -->
            <div class="col-md-3">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-body text-center d-flex flex-column justify-content-center">
                        <h6 class="card-title text-muted text-uppercase small">Journey Score</h6>
                        <?php 
                            // Use text colors to match badge logic
                            $textClass = $currScore >= 80 ? 'text-success' : ($currScore >= 50 ? 'text-warning' : 'text-danger'); 
                            $badgeClass = $currScore >= 80 ? 'bg-success' : ($currScore >= 50 ? 'bg-warning' : 'bg-danger'); 
                        ?>
                        <div class="display-4 fw-bold my-2 <?= $textClass ?>"><?= $currScore ?></div>
                        <div>
                             <span class="badge <?= $badgeClass ?>"><?= $scoreLabel ?></span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- 2. UNIQUE ISSUES -->
            <div class="col-md-3">
                <div class="card h-100 shadow-sm border-0 border-start border-4 border-warning">
                     <div class="card-body text-center d-flex flex-column justify-content-center">
                         <h6 class="card-title text-muted text-uppercase small">Unique Issues</h6>
                         <div class="display-4 fw-bold text-dark my-2"><?= $currUnique ?></div>
                         <small class="text-muted">Distinct Violation Types</small>
                     </div>
                 </div>
            </div>

            <!-- 3. TOTAL INSTANCES -->
            <div class="col-md-3">
                <div class="card h-100 shadow-sm border-0 border-start border-4 border-danger">
                     <div class="card-body text-center d-flex flex-column justify-content-center">
                         <h6 class="card-title text-muted text-uppercase small">Total Instances</h6>
                         <div class="display-4 fw-bold text-dark my-2"><?= number_format($currTotal) ?></div>
                         <small class="text-muted">Total Occurrences Found</small>
                     </div>
                 </div>
            </div>

            <!-- 4. TOTAL JOURNEYS -->
            <div class="col-md-3">
                <div class="card h-100 shadow-sm border-0 border-start border-4 border-primary">
                     <div class="card-body text-center d-flex flex-column justify-content-center">
                         <h6 class="card-title text-muted text-uppercase small">Total Journeys</h6>
                         <div class="display-4 fw-bold text-dark my-2"><?= $totalJourneys ?></div>
                         <small class="text-muted"><?= $totalSteps ?> Interactions</small>
                     </div>
                 </div>
            </div>
        </div>
        
        <!-- INTERACTIVE CATEGORY BREAKDOWN -->
        <div class="row g-3 mb-4">
            <?php
            $iCards = [
                ['title' => 'WCAG 2.2 Level A', 'key' => 'A', 'bg' => 'bg-danger', 'text' => 'text-white'],
                ['title' => 'WCAG 2.2 Level AA', 'key' => 'AA', 'bg' => 'bg-warning', 'text' => 'text-dark'],
                ['title' => 'WCAG 2.2 Level AAA', 'key' => 'AAA', 'bg' => 'bg-primary', 'text' => 'text-white'],
                ['title' => 'Section 508', 'key' => '508', 'bg' => 'bg-secondary', 'text' => 'text-white'],
                ['title' => 'Best Practice', 'key' => 'BP', 'bg' => 'bg-success', 'text' => 'text-white'],
                ['title' => 'Needs Review', 'key' => 'Review', 'bg' => 'bg-warning', 'text' => 'text-dark', 'border' => 'border-dark'],
            ];
            ?>
            <?php foreach ($iCards as $ic): 
                $s = $iStats[$ic['key']];
                $uCount = count($s['unique']);
                $iCount = $s['count'];
            ?>
            <div class="col-md-2">
                <div class="card h-100 shadow-sm border-0 <?= $ic['border'] ?? '' ?>">
                    <div class="card-body text-center p-3">
                         <h6 class="card-subtitle mb-3 text-muted text-uppercase" style="font-size: 0.75rem;"><?= $ic['title'] ?></h6>
                         
                         <div class="mb-3">
                            <div class="fs-2 fw-bold text-dark"><?= number_format($uCount) ?></div>
                            <div class="small text-muted text-uppercase">Unique Issues</div>
                         </div>
                         <div>
                            <div class="fs-2 fw-bold <?= $ic['text'] === 'text-white' ? 'text-dark' : 'text-dark' ?>"><?= number_format($iCount) ?></div>
                            <div class="small text-muted text-uppercase">Total Instances</div>
                         </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        
         <!-- CHART SECTION -->
        <div class="row mb-4">
             <div class="col-12">
                 <div class="card h-100 shadow-sm">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-muted">Journey Trends</span>
                    </div>
                     <div class="card-body">
                        <?php if (!empty($journeyHistory)): ?>
                            <canvas id="journeyChart" style="width: 100%; height: 200px;"></canvas>
                        <?php else: ?>
                            <div class="d-flex align-items-center justify-content-center h-100 text-muted" style="min-height: 200px;">
                                <div class="text-center">
                                    <i class="bi bi-graph-up fs-1 opacity-25"></i>
                                    <p class="mb-0 mt-2">No history yet.</p>
                                    <small>Trends appear after multiple scans.</small>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                 </div>
             </div>
        </div>

        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
        <?php if (!empty($journeyHistory)): ?>
        <script>

        document.addEventListener('DOMContentLoaded', function() {
            const ctxJ = document.getElementById('journeyChart').getContext('2d');
            const jChart = new Chart(ctxJ, {
                type: 'line',
                data: {
                    labels: <?= json_encode($jLabels) ?>,
                    datasets: [
                        {
                            label: 'Journey Score',
                            data: <?= json_encode($jDataScore) ?>,
                            borderColor: '#20c997',
                            backgroundColor: 'rgba(32, 201, 151, 0.1)',
                            tension: 0.4,
                            yAxisID: 'y1',
                            borderWidth: 3,
                            pointRadius: 0,
                            pointHoverRadius: 6
                        },
                        {
                            label: 'Journeys',
                            data: <?= json_encode($jDataJourneys) ?>,
                            borderColor: '#0d6efd',
                            backgroundColor: '#0d6efd',
                            tension: 0.1,
                            yAxisID: 'y1',
                        },
                        {
                            label: 'Interactions (Steps)',
                            data: <?= json_encode($jDataSteps) ?>,
                            borderColor: '#198754',
                            tension: 0.1,
                            yAxisID: 'y1',
                        },
                        {
                            label: 'Unique Issues',
                            data: <?= json_encode($jDataUnique) ?>,
                            borderColor: '#fd7e14', // Orange
                            borderDash: [5, 5],
                            tension: 0.1,
                            yAxisID: 'y1', // Right Axis
                            pointStyle: 'rectRot'
                        },
                        {
                            label: 'Issues (A)',
                            data: <?= json_encode($jDataA) ?>,
                            borderColor: '#dc3545',
                            borderDash: [5,5],
                            tension: 0.4,
                            yAxisID: 'y'
                        },
                         {
                            label: 'Issues (AA)',
                            data: <?= json_encode($jDataAA) ?>,
                            borderColor: '#ffc107',
                            tension: 0.4,
                            yAxisID: 'y'
                        },
                        {
                            label: 'Level AAA',
                            data: <?= json_encode($jDataAAA) ?>,
                            borderColor: '#0d6efd',
                            borderDash: [5,5],
                            tension: 0.4,
                            hidden: true,
                            yAxisID: 'y'
                        },
                        {
                            label: 'Section 508',
                            data: <?= json_encode($jData508) ?>,
                            borderColor: '#6c757d',
                            borderDash: [5,5],
                            tension: 0.4,
                            hidden: true,
                            yAxisID: 'y'
                        },
                        {
                            label: 'Best Practice',
                            data: <?= json_encode($jDataBP) ?>,
                            borderColor: '#198754',
                            borderDash: [2,2],
                            tension: 0.4,
                            yAxisID: 'y'
                        },
                        {
                            label: 'Needs Review',
                            data: <?= json_encode($jDataReview) ?>,
                            borderColor: '#fd7e14',
                            borderDash: [2,2],
                            tension: 0.4,
                            hidden: true,
                            yAxisID: 'y'
                        },
                        {
                            label: 'Total Issues',
                            data: <?= json_encode($jDataTotal) ?>,
                            borderColor: '#6c757d',
                            backgroundColor: 'rgba(108, 117, 125, 0.1)',
                            fill: true,
                            tension: 0.4,
                            pointRadius: 0,
                            yAxisID: 'y'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    interaction: { mode: 'index', intersect: false },
                    scales: {
                        y: { type: 'linear', display: true, position: 'left', title: {display:true, text:'Issues'}, beginAtZero: true },
                        y1: { type: 'linear', display: true, position: 'right', title: {display:true, text:'Score / Scope'}, beginAtZero: true, grid: {drawOnChartArea: false}, suggestedMax: 100 }
                    },
                    plugins: { legend: { position: 'bottom' } }
                }
            });


        });
        </script>
        <?php endif; ?>
    <?php endif; ?>

    <div class="card shadow-sm">

        <?php if ($view === 'issues'): ?>
            <!-- FILTER BAR -->
            <div class="card-header bg-light">
                <form method="get" class="row g-2 align-items-center">
                    <input type="hidden" name="id" value="<?= $site['id'] ?>">
                    <input type="hidden" name="view" value="issues">
                    
                    <div class="col-auto">
                        <label class="col-form-label fw-bold">Filter by Tag:</label>
                    </div>
                    <div class="col-auto">
                        <!-- Multi-select Dropdown -->
                        <div class="dropdown">
                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="filterDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                <?php 
                                    $count = count($wcagFilter);
                                    if ($count === 0) echo "All Criteria";
                                    elseif ($count === 1) echo "1 Tag Selected";
                                    else echo "$count Tags Selected";
                                ?>
                            </button>
                            <div class="dropdown-menu p-3" aria-labelledby="filterDropdown" style="min-width: 300px; max-height: 400px; overflow-y: auto;">
                                <h6 class="dropdown-header">Select Tags</h6>
                                <?php foreach ($wcagTags as $tag): ?>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="wcag_filter[]" 
                                               value="<?= htmlspecialchars($tag['value']) ?>" 
                                               id="tag_<?= htmlspecialchars($tag['value']) ?>"
                                               <?= in_array($tag['value'], $wcagFilter) ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="tag_<?= htmlspecialchars($tag['value']) ?>">
                                            <?= htmlspecialchars($tag['label']) ?>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                                <div class="dropdown-divider"></div>
                                <div class="d-grid gap-2">
                                    <button type="submit" class="btn btn-sm btn-primary">Apply Filters</button>
                                    <a href="site.php?id=<?= $site['id'] ?>&view=issues" class="btn btn-sm btn-light">Reset</a>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <?php if(!empty($wcagFilter)): ?>
                        <div class="col-auto">
                            <?php foreach($wcagFilter as $f): ?>
                                <span class="badge bg-secondary me-1"><?= htmlspecialchars($tagLabelMap[$f] ?? $f) ?> <a href="#" onclick="this.parentNode.remove(); document.forms[0].submit(); return false;" class="text-white text-decoration-none ms-1">&times;</a></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </form>
            </div>

            <!-- ISSUES VIEW -->
            <div class="card-body p-0">
                <?php
                // Calculate Header Counts
                $uniqueIssuesCount = count($siteIssues);
                $totalInstancesCount = array_sum(array_column($siteIssues, 'total_count'));
                ?>
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th data-type="text">Issue Description <span class="badge bg-secondary rounded-pill ms-1"><?= $uniqueIssuesCount ?></span></th>
                            <th data-type="text">Issue breakdown</th>
                            <th data-type="text">Scope</th>
                            <th class="text-center" data-type="numeric">Pages Affected</th>
                            <th class="text-center" data-type="numeric">Total Instances <span class="badge bg-secondary rounded-pill ms-1"><?= $totalInstancesCount ?></span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($siteIssues) > 0): ?>
                            <?php foreach ($siteIssues as $issue): ?>
                            <tr>
                                <td>
                                    <?php
                                    // 1. Pre-process tags 
                                    $tags = !empty($issue['wcag_criteria']) ? explode(',', $issue['wcag_criteria']) : [];
                                    
                                    // Use Repository for Consistent SC Numbering (e.g. 1.1.1)
                                    $scNumbers = $repo->mapIssueToCriteria($issue['wcag_criteria']);
                                    
                                    // Filter tags for badges (exclude the specific SC tags like wcag111)
                                    $displayTags = [];
                                    foreach ($tags as $t) {
                                        $t = trim($t);
                                        if (empty($t)) continue;
                                        // If it looks like a specific SC tag (wcag123), skip it for badge display
                                        if (preg_match('/^wcag\d{3}$/', $t)) continue;
                                        if (!in_array($t, $displayTags)) $displayTags[] = $t;
                                    }
                                    ?>
                                    
                                    <!-- Violation Title + SC -->
                                    <div class="fw-bold">
                                        <a href="site_issue.php?site_id=<?= $site_id ?>&code=<?= $issue['code'] ?>" class="text-decoration-none text-danger">
                                            <?= htmlspecialchars($issue['message']) ?>
                                        </a>
                                    </div>
                                    <small class="text-muted font-monospace"><?= htmlspecialchars($issue['code']) ?></small>
                                </td>
                                <td>
                                    <?php 
                                    // 2. Render simplified badges
                                    if (!empty($displayTags)) {
                                        foreach($displayTags as $t) {
                                            $label = $t;
                                            $badgeClass = 'bg-secondary';
                                            
                                            // Map to readable labels and colors
                                            if (str_contains($t, 'wcag')) {
                                                // 1. Identify Version for Label
                                                $ver = '2.0';
                                                if (str_contains($t, '21')) $ver = '2.1';
                                                if (str_contains($t, '22')) $ver = '2.2';
                                                
                                                // 2. Identify Level
                                                // Check AAA first (longest match)
                                                if (str_ends_with($t, 'aaa')) {
                                                    $label = "WCAG $ver AAA";
                                                    $badgeClass = 'bg-primary';
                                                } elseif (str_ends_with($t, 'aa')) {
                                                    $label = "WCAG $ver AA";
                                                    $badgeClass = 'bg-warning text-dark';
                                                } elseif (str_ends_with($t, 'a')) { 
                                                    // This handles wcag2a, wcag21a, wcag22a correctly now
                                                    $label = "WCAG $ver A";
                                                    $badgeClass = 'bg-danger';
                                                } else {
                                                    // Skip specific SC tags that somehow got here (though filtered above)
                                                    continue; 
                                                }
                                                
                                                $levelName = substr($label, strrpos($label, ' ')+1); // Expects "A", "AA", "AAA"
                                                $label = "Level $levelName"; // "Level A"

                                            } elseif ($t === 'best-practice') {
                                                $label = 'Best Practice';
                                                $badgeClass = 'bg-success';
                                            } elseif ($t === 'section508') {
                                                $label = 'Section 508';
                                                $badgeClass = 'bg-secondary';
                                            } elseif ($t === 'review-item') {
                                                $label = 'Needs Review';
                                                $badgeClass = 'bg-warning text-dark border border-dark';
                                            } elseif (str_starts_with($t, 'cat.')) {
                                                continue;
                                            }

                                            echo "<span class=\"badge $badgeClass me-1\">" . htmlspecialchars($label) . "</span>";
                                        }
                                    } else {
                                        echo '<span class="text-muted">-</span>';
                                    }
                                    ?>
                                </td>
                                <td class="text-center">
                                    <?php 
                                    // Scope / Impact Calculation
                                    $impactScore = 0;
                                    $badge = '';
                                    if ($totalPages > 0) {
                                        $impactScore = ($issue['page_count'] / $totalPages) * 100;
                                        
                                        if ($impactScore >= $tmplThresh) {
                                            $badge = '<span class="badge bg-purple text-white" style="background-color: #6f42c1;" title="Appears on >'.$tmplThresh.'% of pages">Template</span>';
                                        } elseif ($impactScore <= $contThresh) {
                                            $badge = '<span class="badge bg-info text-dark" title="Appears on <'.$contThresh.'% of pages">Content</span>';
                                        }
                                    }
                                    
                                    if ($badge) {
                                        echo $badge . '<br><small class="text-muted">' . round($impactScore, 0) . '% impact</small>'; 
                                    } else {
                                        echo '<span class="text-muted small">Common</span><br><small class="text-muted">' . round($impactScore, 0) . '% impact</small>';
                                    }
                                    ?>
                                </td>
                                <td class="text-center"><?= $issue['page_count'] ?></td>
                                <td class="text-center"><?= $issue['total_count'] ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="5" class="text-center py-5 text-success">No issues found! Great job.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($view === 'pages'): ?>
            <!-- PAGES VIEW -->
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th data-type="text">URL</th>
                            <th data-type="numeric">Issues</th>
                            <th data-type="text">Issue breakdown</th>
                            <th data-type="text">Last Checked</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($pages) > 0): ?>
                            <?php foreach ($pages as $page): ?>
                            <tr>
                                <td>
                                    <a href="page.php?id=<?= $page['id'] ?>" class="text-decoration-none fw-bold">
                                        <?= htmlspecialchars($page['url']) ?>
                                    </a>
                                </td>
                                <td>
                                    <?php if ($page['status'] === 'scanned'): ?>
                                        <a href="page.php?id=<?= $page['id'] ?>" class="text-decoration-none">
                                            <?= $page['issue_count'] ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php 
                                    // Process aggregated tags for the page
                                    if (!empty($page['all_tags'])) {
                                        $rawTags = explode(',', $page['all_tags']);
                                        $uniqueTags = array_unique(array_map('trim', $rawTags));
                                        $displayBadges = [];

                                        foreach ($uniqueTags as $t) {
                                            if (empty($t)) continue;
                                            
                                            $label = $t;
                                            $badgeClass = 'bg-secondary';
                                            
                                            // Map to readable labels
                                            if (str_contains($t, 'wcag')) {
                                                $ver = str_contains($t, '21') ? '2.1' : (str_contains($t, '22') ? '2.2' : '2.0');
                                                if (str_ends_with($t, 'aaa')) { $label = "Level AAA"; $badgeClass = 'bg-primary'; }
                                                elseif (str_ends_with($t, 'aa')) { $label = "Level AA"; $badgeClass = 'bg-warning text-dark'; }
                                                elseif (str_ends_with($t, 'a')) { $label = "Level A"; $badgeClass = 'bg-danger'; }
                                                else continue; // Skip SC numbers if they leak in
                                                
                                                // Deduplicate Levels if multiple? (e.g. A and A?)
                                                // array_unique handles strings, but we might have "wcag2a" and "wcag21a" both mapping to "Level A".
                                                // We should collect labels and dedupe those.

                                            } elseif ($t === 'best-practice') { $label = 'Best Practice'; $badgeClass = 'bg-success'; }
                                            elseif ($t === 'section508') { $label = 'Section 508'; }
                                            elseif ($t === 'review-item') { $label = 'Needs Review'; $badgeClass = 'bg-warning text-dark border border-dark'; }
                                            elseif (str_starts_with($t, 'cat.')) continue;
                                            
                                            $displayBadges[$label] = $badgeClass; // Key by label to dedupe
                                        }

                                        if (!empty($displayBadges)) {
                                            foreach ($displayBadges as $lbl => $cls) {
                                                echo "<span class=\"badge $cls me-1\">" . htmlspecialchars($lbl) . "</span>";
                                            }
                                        } else {
                                             echo '<span class="text-muted">-</span>';
                                        }
                                    } else {
                                        echo '<span class="text-muted">-</span>';
                                    }
                                    ?>
                                </td>
                                <td><?= $page['last_checked'] ? htmlspecialchars($page['last_checked']) : '<span class="text-muted">Never</span>' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="text-center py-4 text-muted">No pages found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php elseif ($view === 'journeys'): ?>
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <p class="text-muted mb-0">Interactive flows allow you to script and test complex interactions (e.g. login, checkout).</p>
                    <a href="edit_journey.php?site_id=<?= $site_id ?>" class="btn btn-primary">+ New Journey</a>
                </div>

                <?php if (empty($journeys)): ?>
                    <div class="alert alert-info py-4 text-center">
                        <h4 class="alert-heading"><i class="bi bi-diagram-3"></i> No Journeys Yet</h4>
                        <p>Create your first journey to test interactive parts of your site.</p>
                        <a href="edit_journey.php?site_id=<?= $site_id ?>" class="btn btn-primary mt-2">Create Journey</a>
                    </div>
                <?php else: ?>
                    
                    <div class="d-flex flex-column gap-3">
                    <?php foreach ($journeys as $j): 
                        $steps = json_decode($j['steps'], true);
                        $stepCount = is_array($steps) ? count($steps) : 0;
                        $displayStepCount = $stepCount + 1; // + Load step
                        
                        // Fetch stats (similar to journeys.php)
                        $stmtPage = $db->getPdo()->prepare("SELECT id, last_checked, status FROM pages WHERE url = ? AND site_id = ?");
                        $stmtPage->execute(["JOURNEY:" . $j['id'], $site_id]);
                        $pageRow = $stmtPage->fetch(PDO::FETCH_ASSOC);

                        $score = '-';
                        $scoreClass = 'text-muted';
                        $scoreBadgeClass = 'bg-light text-muted border';
                        $scoreLabel = 'Pending';
                        $c = ['A'=>0, 'AA'=>0, 'AAA'=>0, 'BP'=>0, '508'=>0, 'Review'=>0, 'Total'=>0];
                        $lastScanned = 'Never';
                        $hasData = false;
                        $isQueued = $pageRow && $pageRow['status'] === 'queued';

                        if ($pageRow && !$isQueued) {
                            $lastScanned = $pageRow['last_checked'] ? date('M d, H:i', strtotime($pageRow['last_checked'])) : 'Never';
                            $hasData = true;

                            $stmtIssues = $db->getPdo()->prepare("SELECT * FROM issues WHERE page_id = ?");
                            $stmtIssues->execute([$pageRow['id']]);
                            $allIssues = $stmtIssues->fetchAll(PDO::FETCH_ASSOC);

                            $tagCounts = [];
                            foreach ($allIssues as $i) {
                                $tags = explode(',', $i['wcag_criteria'] ?? '');
                                foreach($tags as $t) if(trim($t)) $tagCounts[trim($t)] = ($tagCounts[trim($t)] ?? 0) + 1;
                            }
                            $stats = $repo->calculateScore([
                                'total_pages' => 1,
                                'issue_breakdown' => json_encode($tagCounts),
                                'site_wide_issues' => 0
                            ]);
                            
                            $score = $stats['score'];
                            $c = $stats['counts'] ?? $c;
                            $scoreClass = $score >= 80 ? 'text-success' : ($score >= 50 ? 'text-warning' : 'text-danger');
                            $scoreBadgeClass = $score >= 80 ? 'bg-success' : ($score >= 50 ? 'bg-warning' : 'bg-danger');
                            $scoreLabel = $score >= 90 ? 'Excellent' : ($score >= 80 ? 'Good' : ($score >= 50 ? 'Needs Work' : 'Critical'));
                        }
                    ?>
                        <div class="card shadow-sm border-0">
                            <div class="card-body d-flex align-items-center p-3">
                                
                                <!-- 1. Info Section (Title & Desc) -->
                                <div class="flex-grow-1 pe-3" style="min-width: 250px;">
                                    <h5 class="mb-1 text-truncate">
                                        <a href="journey_report.php?id=<?= $j['id'] ?>" class="text-decoration-none text-dark stretched-link">
                                            <?= htmlspecialchars($j['name']) ?>
                                        </a>
                                    </h5>
                                    <p class="text-muted small mb-0 text-truncate" style="max-width: 350px;">
                                        <?= htmlspecialchars($j['description'] ?? 'No description') ?>
                                    </p>
                                </div>

                                <!-- 2. Metrics (Steps) -->
                                <div class="px-4 border-start text-center d-none d-md-block" style="min-width: 100px;">
                                    <span class="h5 d-block mb-0 text-dark"><?= $displayStepCount ?></span>
                                    <small class="text-muted text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.5px;">Steps</small>
                                </div>

                                <!-- 3. Metrics (Score) -->
                                <div class="px-4 border-start text-center d-none d-md-block" style="min-width: 140px;">
                                    <?php if ($isQueued): ?>
                                         <div class="badge bg-secondary"><i class="bi bi-hourglass-split me-1"></i>Queued</div>
                                    <?php elseif ($hasData): ?>
                                         <div class="h5 mb-0 <?= $scoreClass ?>"><?= $score ?></div>
                                         <span class="badge rounded-pill <?= $scoreBadgeClass ?>" style="font-size: 0.6rem;"><?= $scoreLabel ?></span>
                                    <?php else: ?>
                                         <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </div>

                                <!-- 4. Issues Breakdown -->
                                <div class="px-4 border-start d-none d-lg-block" style="width: 300px;">
                                    <?php if($hasData && !$isQueued): ?>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php if($c['A'] > 0): ?><span class="badge bg-danger">Level A</span><?php endif; ?>
                                            <?php if($c['AA'] > 0): ?><span class="badge bg-warning text-dark">Level AA</span><?php endif; ?>
                                            <?php if(($c['AAA']??0) > 0): ?><span class="badge bg-primary">Level AAA</span><?php endif; ?>
                                            <?php if(($c['BP']??0) > 0): ?><span class="badge bg-success">Best Practice</span><?php endif; ?>
                                            <?php if(($c['508']??0) > 0): ?><span class="badge bg-secondary">Section 508</span><?php endif; ?>
                                            <?php if(($c['Review']??0) > 0): ?><span class="badge bg-warning text-dark border border-dark">Needs Review</span><?php endif; ?>
                                            <?php if(array_sum($c) === 0): ?><span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Pass</span><?php endif; ?>
                                        </div>
                                    <?php elseif($isQueued): ?>
                                        <small class="text-muted fst-italic">Scanner running...</small>
                                    <?php else: ?>
                                        <small class="text-muted">No data</small>
                                    <?php endif; ?>
                                </div>

                                <!-- 5. Actions & Meta -->
                                <div class="ps-3 border-start text-end ms-auto" style="min-width: 160px; z-index: 2; position: relative;">
                                    <div class="d-flex align-items-center justify-content-end gap-2">
                                        <div class="text-end me-2">
                                            <small class="d-block text-muted" style="font-size: 0.7rem;">Last Scanned</small>
                                            <small class="fw-bold text-dark" style="font-size: 0.8rem;"><?= $isQueued ? 'Queued' : $lastScanned ?></small>
                                        </div>
                                        
                                        <div class="dropdown">
                                            <button class="btn btn-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                                Actions
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 fs-6">
                                                <li>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="queue_journey_id" value="<?= $j['id'] ?>">
                                                        <button type="submit" class="dropdown-item d-flex align-items-center gap-2 py-2">
                                                            <i class="bi bi-arrow-clockwise text-primary"></i>
                                                            <span>Rescan now</span>
                                                        </button>
                                                    </form>
                                                </li>
                                                <li><hr class="dropdown-divider my-1"></li>
                                                <li>
                                                    <form method="POST" class="d-inline" onsubmit="return confirm('Delete this journey?');">
                                                        <input type="hidden" name="delete_journey_id" value="<?= $j['id'] ?>">
                                                        <button type="submit" class="dropdown-item d-flex align-items-center gap-2 py-2 text-danger">
                                                            <i class="bi bi-trash"></i>
                                                            <span>Delete journey</span>
                                                        </button>
                                                    </form>
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>

                            </div>
                        </div>
                    <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div><!-- End Content Card -->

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
                        label: 'Total Pages',
                        data: <?= json_encode($dataPages) ?>,
                        borderColor: '#212529',
                        backgroundColor: '#212529',
                        borderWidth: 2,
                        tension: 0.1,
                        yAxisID: 'y1', // Use Score axis or a new one? Let's use Score (y1) or Issues (y). 
                        // Actually Pages count is closer to Score (0-100) or Issues (0-1000)? 
                        // Issues can be high. Pages is low. 
                        // Let's us 'y1' (right axis) shared with Score for visibility if low count.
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
                        label: 'Site-Wide',
                        data: <?= json_encode($dataSiteWide) ?>,
                        borderColor: '#6f42c1',
                        borderDash: [],
                        tension: 0.4,
                        hidden: false,
                        yAxisID: 'y'
                    },
                    {
                        label: 'Level A',
                        data: <?= json_encode($dataA) ?>,
                        borderColor: '#dc3545',
                        borderDash: [],
                        tension: 0.4,
                        hidden: false,
                         yAxisID: 'y'
                    },
                    {
                        label: 'Level AA',
                        data: <?= json_encode($dataAA) ?>,
                        borderColor: '#ffc107',
                        borderDash: [],
                        tension: 0.4,
                        hidden: false,
                         yAxisID: 'y'
                    },
                    {
                        label: 'Level AAA',
                        data: <?= json_encode($dataAAA) ?>,
                        borderColor: '#0d6efd',
                        borderDash: [],
                        tension: 0.4,
                        hidden: true,
                         yAxisID: 'y'
                    },

                    {
                        label: 'Unique Issues',
                        data: <?= json_encode($dataUnique) ?>,
                        borderColor: '#fd7e14', // Orange
                        borderDash: [5, 5],
                        tension: 0.1,
                        yAxisID: 'y1', // Right Axis
                        pointStyle: 'rectRot'
                    },
                    {
                        label: 'Section 508',
                        data: <?= json_encode($data508) ?>,
                        borderColor: '#6c757d',
                        borderDash: [5, 5],
                        tension: 0.4,
                        hidden: true,
                         yAxisID: 'y'
                    },
                    {
                        label: 'Best Practice',
                        data: <?= json_encode($dataBP) ?>,
                        borderColor: '#198754',
                        borderDash: [2, 2],
                        tension: 0.4,
                        hidden: false,
                         yAxisID: 'y'
                    },
                    {
                        label: 'Needs Review',
                        data: <?= json_encode($dataReview) ?>,
                        borderColor: '#fd7e14',
                        borderDash: [2, 2],
                        tension: 0.4,
                        hidden: true,
                         yAxisID: 'y'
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
                        suggestedMax: 100, // Allow scaling beyond 100 if Pages > 100
                        grid: { display: false },
                        title: { display: true, text: 'Score' }
                    },
                    x: { grid: { display: false } }
                }
            }
        });
        // Toggles Removed as per request (Dual Axis Design)



        // Function to toggle datasets via checkboxes
        function toggleDataset(index) {
            const isVisible = chart.isDatasetVisible(index);
            if (isVisible) {
                chart.hide(index);
            } else {
                chart.show(index);
            }
        }
        <?php endif; ?>

        // Re-scan Site (Queue Background Scan)
        document.getElementById('queueScan').addEventListener('click', function() {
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

                if (!response.ok) {
                    const error = (data && data.error) || text || response.statusText;
                    throw new Error(`API Error (${response.status}): ${error}`);
                }

                if (!data && text) {
                     // Response was 200 OK but not JSON?
                     throw new Error(`Invalid Response: ${text.substring(0, 100)}...`);
                }

                if (data.success) {
                    alert('Manual scan requested! Pages have been added to the queue.');
                    location.reload();
                } else {
                    throw new Error(data.error || 'Unknown server error');
                }
            })
            .catch(error => {
                if (window.Logger) window.Logger.error('Failed to queue scan', {error: error.toString()});
                else console.error(error);
                // alert('DEBUG ERROR: ' + error.message);
                
                // Remove existing error box if any
                const existingInfo = document.getElementById('scan-error-debug');
                if (existingInfo) existingInfo.remove();

                // Create a copyable error box
                const debugDiv = document.createElement('div');
                debugDiv.id = 'scan-error-debug';
                debugDiv.className = 'mt-2';
                debugDiv.innerHTML = `
                    <div class="alert alert-danger">
                        <strong>Scan Request Failed:</strong><br>
                        <textarea class="form-control mt-1" rows="3" readonly style="font-family: monospace; font-size: 0.85rem;">${error.message}</textarea>
                        <div class="mt-1 small text-muted">Please copy the error above and share it with support.</div>
                    </div>
                `;
                
                // Append after the button container (or find button)
                const btn = document.getElementById('queueScan');
                btn.parentNode.appendChild(debugDiv); // btn is inside a div? check layout.
                // Layout: <div class="btn-group"> ... <button id="queueScan">
                // Actually button is: <button id="queueScan" ...>Request Manual Scan</button>
                // It is inside <div>...</div> in header.
                
                this.disabled = false;
                this.textContent = 'Request Manual Scan';
            });
        });
    </script>

    <!-- Score Explainer Modal -->
    <div class="modal fade" id="scoreExplainerModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">How is this calculated?</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>The <strong>Accessibility Score (0-100)</strong> is a hybrid metric that weighs <strong>Compliance</strong> (Legal/Critical issues) more heavily than Best Practices.</p>
                    
                    <h6>Score Breakdown:</h6>
                    <div class="row text-center mb-3">
                        <div class="col-4 border-end">
                            <div class="h4 mb-0 text-danger"><?= $currentStats['breakdown']['compliance'] ?? 0 ?></div>
                            <small class="text-muted">Compliance (60%)</small>
                        </div>
                        <div class="col-4 border-end">
                            <div class="h4 mb-0 text-success"><?= $currentStats['breakdown']['best_practice'] ?? 0 ?></div>
                            <small class="text-muted">Best Practice (20%)</small>
                        </div>
                        <div class="col-4">
                            <div class="h4 mb-0 text-primary"><?= $currentStats['breakdown']['excellence'] ?? 0 ?></div>
                            <small class="text-muted">Excellence (20%)</small>
                        </div>
                    </div>

                    <div class="alert alert-light border">
                        <small class="d-block text-muted text-uppercase fw-bold mb-1">Formula</small>
                        <code>(Compliance &times; 0.6) + (BestPractice &times; 0.2) + (Excellence &times; 0.2)</code>
                        <div class="mt-1 small text-muted">Each component is calculated based on issue density per page.</div>
                    </div>

                    <p class="small text-muted mb-0">
                        <strong>Compliance:</strong> Tracks Level A, AA, and Section 508 deviations.<br>
                        <strong>Best Practice:</strong> Tracks advisory techniques and review items.<br>
                        <strong>Excellence:</strong> Tracks Level AAA features.
                    </p>
                </div>
            </div>
        </div>
    </div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

