<?php
/**
 * Application Dashboard.
 *
 * Displays a summary of all monitored sites, their accessibility scores, 
 * and recent scan activity. Aggregates data from core repositories.
 * 
 * @package Site Audit\UI
 * @author  Site Audit
 */

require_once __DIR__ . '/includes/init.php';
use App\Database;

$dbPath = __DIR__ . '/../db/database.sqlite';
$dbDir = dirname($dbPath);

if (!is_writable($dbPath)) {
    die("Error: Database file is not writable: $dbPath. Check permissions.");
}
if (!is_writable($dbDir)) {
    die("Error: Database directory is not writable: $dbDir. Check permissions.");
}

$db = new Database($dbPath);
$pdo = $db->getPdo();

$breadcrumbs = [
    ['label' => 'Home']
];

// Handle Site Addition Logic Removed - Moved to edit_site.php

// Fetch Sites
try {
    $reportRepo = new \App\ReportRepository($db);
    $sites = $reportRepo->getAllSites();
} catch (PDOException $e) {
    // If table doesn't exist, redirect to migration
    header("Location: migrate.php");
    exit;
}

$repo = new \App\ReportRepository($db);
$journeyRepo = new \App\JourneyRepository($pdo);

// 1. Fetch and calculate all data before rendering
$siteDataList = [];
foreach ($sites as $site) {
    // Fetch Snapshots for all engines based on configuration
    $eStatic = !isset($site['engines_static']) || $site['engines_static'] == 1;
    $sSnap = $eStatic ? $repo->getLiveSnapshot($site['id'], 'static') : [];

    $eHeuristics = !isset($site['engines_heuristics']) || $site['engines_heuristics'] == 1;
    $hSnap = $eHeuristics ? $repo->getLiveHeuristicSnapshot($site['id']) : [];

    $eJourney = !isset($site['engines_journey']) || $site['engines_journey'] == 1;
    $jSnap = $eJourney ? $repo->getLiveJourneySnapshot($site['id']) : [];

    $eLighthouse = !isset($site['engines_lighthouse']) || $site['engines_lighthouse'] == 1;
    $iSnap = $eLighthouse ? $repo->getLiveSnapshot($site['id'], 'insights') : [];

    $eMetadata = !isset($site['engines_metadata']) || $site['engines_metadata'] == 1;
    $mSnap = $eMetadata ? $repo->getLiveMetadataSnapshot($site['id']) : [];

    $eContent = !isset($site['engines_content']) || $site['engines_content'] == 1;
    $cSnap = $eContent ? $repo->getLiveContentSnapshot($site['id']) : [];

    $vEnabled = !isset($site['values_enabled']) || $site['values_enabled'] == 1;
    $vSnap = $vEnabled ? $repo->getLiveValuesSnapshot($site['id']) : [];
    
    $includeNeuroGlobal = $repo->getGlobalSetting('include_neurodivergence_checks') ?? 1;
    $eNeuro = ($includeNeuroGlobal == 1) && (!isset($site['engines_neurodivergence']) || $site['engines_neurodivergence'] == 1);
    $nSnap = $eNeuro ? $repo->getLiveNeurodivergenceSnapshot($site['id']) : [];

    $eCoga = !isset($site['engines_coga']) || $site['engines_coga'] == 1;
    $cogaSnap = $eCoga ? $repo->getLiveSnapshot($site['id'], 'coga') : [];
    
    // Calculate Scores conditionally
    $sStats = $eStatic && !empty($sSnap) ? $repo->calculateScore($sSnap) : [];
    $hStats = $eHeuristics && !empty($hSnap) ? $repo->calculateScore($hSnap) : [];
    $jStats = $eJourney && !empty($jSnap) ? $repo->calculateScore($jSnap) : [];
    $iStats = $eLighthouse && !empty($iSnap) ? $repo->calculateScore($iSnap) : [];
    $mStats = $eMetadata && !empty($mSnap) ? $repo->calculateScore($mSnap) : [];
    $cStats = $eContent && !empty($cSnap) ? $repo->calculateScore($cSnap) : [];
    $vStats = $vEnabled && !empty($vSnap) ? $repo->scoringService->calculateValuesScore($vSnap) : [];
    $nStats = $eNeuro && !empty($nSnap) ? $repo->calculateScore($nSnap) : [];
    $cogaStats = $eCoga && !empty($cogaSnap) ? $repo->calculateScore($cogaSnap) : [];
    
    // Unified Score
    $uStats = $repo->calculateUnifiedScore($sStats ?: [], $hStats ?: [], $jStats ?: [], $mStats ?: [], $cStats ?: [], $iStats ?: [], $vStats ?: [], $nStats ?: [], $cogaStats ?: []);
    
    // WCAG 3.0 Preview
    $wcag3Data = $repo->scoringService->calculateWcag3Preview($sSnap ?: []);
    
    $lastScan = $repo->getLastScanTime($site['id']);
    $score = $uStats['score'];
    $scoreLabel = $uStats['label'];
    
    // Resolve scannable pages count for site across all snapshots or direct query
    $totalPages = $repo->getSitePageCount($site['id'], 'scannable', null, false);
    if ($totalPages === 0) {
        $totalPages = max(
            $sSnap['total_pages'] ?? 0,
            $hSnap['total_pages'] ?? 0,
            $mSnap['total_pages'] ?? 0,
            $cSnap['total_pages'] ?? 0,
            $iSnap['total_pages'] ?? 0,
            $nSnap['total_pages'] ?? 0,
            $cogaSnap['total_pages'] ?? 0
        );
    }
    
    $hasScannedData = ($totalPages > 0) || (($jSnap['total_pages'] ?? 0) > 0) || (!empty($lastScan) && $uStats['label'] !== 'No Data Available');
    
    $badgeClass = $score >= 80 ? 'bg-success' : ($score >= 50 ? 'bg-warning' : 'bg-danger');

    // Define engines for grid
    $engines = [
        ['label' => 'Static accessibility', 'stats' => $sStats, 'color' => 'text-primary', 'icon' => 'bi-code-square', 'type' => 'wcag'],
        ['label' => 'Journey accessibility', 'stats' => $jStats, 'color' => 'text-indigo', 'icon' => 'bi-cursor-fill', 'type' => 'wcag'],
        ['label' => 'Heuristic accessibility', 'stats' => $hStats, 'color' => 'text-purple', 'icon' => 'bi-search', 'type' => 'wcag'],
        ['label' => 'Lighthouse insights', 'stats' => $iStats, 'color' => 'text-orange', 'icon' => 'bi-lightning-fill', 'type' => 'other'],
        ['label' => 'Metadata insights', 'stats' => $mStats, 'color' => 'text-teal', 'icon' => 'bi-share-fill', 'type' => 'other'],
        ['label' => 'Content insights', 'stats' => $cStats, 'color' => 'text-success', 'icon' => 'bi-chat-left-text-fill', 'type' => 'other'],
        ['label' => 'Neurodivergent', 'stats' => $nStats, 'color' => 'text-info', 'icon' => 'bi-brain', 'type' => 'wcag'],
        ['label' => 'Brand resonance', 'stats' => $vStats, 'color' => 'text-danger', 'icon' => 'bi-heart-fill', 'type' => 'values'],
        ['label' => 'Cognitive (COGA)', 'stats' => $cogaStats, 'color' => 'text-primary', 'icon' => 'bi-person-check', 'type' => 'wcag']
    ];

    $siteDataList[] = [
        'site' => $site,
        'sSnap' => $sSnap,
        'jSnap' => $jSnap,
        'uStats' => $uStats,
        'wcag3Data' => $wcag3Data,
        'lastScan' => $lastScan,
        'totalPages' => $totalPages,
        'hasScannedData' => $hasScannedData,
        'engines' => $engines,
        'score' => $score,
        'scoreLabel' => $scoreLabel,
        'badgeClass' => $badgeClass
    ];
}

// 2. Sorting Logic
if (isset($_GET['sort'])) {
    $sort = $_GET['sort'];
    setcookie('dashboard_sort', $sort, time() + (86400 * 30), "/");
} else {
    $sort = $_COOKIE['dashboard_sort'] ?? 'name';
}

if (isset($_GET['dir'])) {
    $dir = strtoupper($_GET['dir']);
    setcookie('dashboard_dir', $dir, time() + (86400 * 30), "/");
} else {
    $dir = strtoupper($_COOKIE['dashboard_dir'] ?? 'ASC');
}

usort($siteDataList, function($a, $b) use ($sort, $dir) {
    $valA = null;
    $valB = null;

    if ($sort === 'name') {
        $valA = strtolower($a['site']['name']);
        $valB = strtolower($b['site']['name']);
    } elseif ($sort === 'pages') {
        $valA = $a['totalPages'];
        $valB = $b['totalPages'];
    } elseif ($sort === 'last_scan') {
        $valA = $a['lastScan'] ? strtotime($a['lastScan']) : 0;
        $valB = $b['lastScan'] ? strtotime($b['lastScan']) : 0;
    } elseif ($sort === 'omni_score') {
        $valA = $a['score'];
        $valB = $b['score'];
    } elseif ($sort === 'static_score') {
        $valA = $a['engines'][0]['stats']['score'] ?? -1;
        $valB = $b['engines'][0]['stats']['score'] ?? -1;
    } elseif ($sort === 'journey_score') {
        $valA = $a['engines'][1]['stats']['score'] ?? -1;
        $valB = $b['engines'][1]['stats']['score'] ?? -1;
    } elseif ($sort === 'heuristic_score') {
        $valA = $a['engines'][2]['stats']['score'] ?? -1;
        $valB = $b['engines'][2]['stats']['score'] ?? -1;
    } elseif ($sort === 'lighthouse_score') {
        $valA = $a['engines'][3]['stats']['score'] ?? -1;
        $valB = $b['engines'][3]['stats']['score'] ?? -1;
    } elseif ($sort === 'metadata_score') {
        $valA = $a['engines'][4]['stats']['score'] ?? -1;
        $valB = $b['engines'][4]['stats']['score'] ?? -1;
    } elseif ($sort === 'content_score') {
        $valA = $a['engines'][5]['stats']['score'] ?? -1;
        $valB = $b['engines'][5]['stats']['score'] ?? -1;
    } elseif ($sort === 'neurodivergent_score') {
        $valA = $a['engines'][6]['stats']['score'] ?? -1;
        $valB = $b['engines'][6]['stats']['score'] ?? -1;
    } elseif ($sort === 'values_score') {
        $valA = $a['engines'][7]['stats']['score'] ?? -1;
        $valB = $b['engines'][7]['stats']['score'] ?? -1;
    } elseif ($sort === 'coga_score') {
        $valA = $a['engines'][8]['stats']['score'] ?? -1;
        $valB = $b['engines'][8]['stats']['score'] ?? -1;
    }

    if ($valA === $valB) return 0;
    
    if ($dir === 'ASC') {
        return ($valA < $valB) ? -1 : 1;
    } else {
        return ($valA > $valB) ? -1 : 1;
    }
});

require_once __DIR__ . '/includes/header.php'; ?>

    <div class="row">
        <div class="col-md-12">
            <?php
            // Find suspended sites
            $suspendedSites = [];
            foreach ($siteDataList as $data) {
                if (isset($data['site']['rate_limited']) && $data['site']['rate_limited'] == 1) {
                    $suspendedSites[] = $data['site'];
                }
            }
            if (!empty($suspendedSites)): ?>
                <div class="alert alert-danger shadow-sm mb-4" role="alert">
                    <h2 class="h6 fw-bold mb-2"><i class="bi bi-exclamation-triangle-fill me-2"></i> Automated Scanning Suspended</h2>
                    <ul class="mb-0 ps-3">
                        <?php foreach ($suspendedSites as $sSite): 
                            $reason = $sSite['suspension_reason'] ?? 'Unknown error';
                            $advice = '';
                            if (strpos($reason, '429') !== false) {
                                $advice = 'The host is rate-limiting requests. Try increasing the <strong>Crawl Throttle</strong> delay in Discovery settings or wait for the host\'s limit to reset before reactivating.';
                            } elseif (strpos($reason, '403') !== false) {
                                $advice = 'Access was forbidden (HTTP 403). This may be due to protected routes requiring elevated user permissions/roles, missing or expired authentication credentials, missing authorization headers, or server firewall/WAF restrictions. Check Site Authentication settings or use the <strong>Test Authentication</strong> tool.';
                            } else {
                                $advice = 'The host could not be resolved or refused the connection. Please verify the URL is correct and the site is online.';
                            }
                        ?>
                            <li class="mb-2">
                                <strong><?= htmlspecialchars($sSite['name']) ?></strong>: <?= htmlspecialchars($reason) ?>.
                                <div class="small text-muted mt-1"><?= $advice ?></div>
                                <div class="mt-2">
                                    <a href="/site/<?= $sSite['id'] ?>/settings.php" class="btn btn-sm btn-outline-danger me-2 py-1 px-2" style="font-size: 0.85em;">Go to Settings</a>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h1 class="h5 mb-0">Monitored Sites</h1>
                    <div class="d-flex gap-2">
                        <form method="GET" class="d-flex gap-2 align-items-center m-0">
                            <select name="sort" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()" aria-label="Sort sites by">
                                <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Site Name</option>
                                <option value="pages" <?= $sort === 'pages' ? 'selected' : '' ?>>Number of Pages</option>
                                <option value="last_scan" <?= $sort === 'last_scan' ? 'selected' : '' ?>>Last Scanned</option>
                                <option value="omni_score" <?= $sort === 'omni_score' ? 'selected' : '' ?>>Omni-Score</option>
                                <option value="static_score" <?= $sort === 'static_score' ? 'selected' : '' ?>>Static Score</option>
                                <option value="journey_score" <?= $sort === 'journey_score' ? 'selected' : '' ?>>Journey Score</option>
                                <option value="heuristic_score" <?= $sort === 'heuristic_score' ? 'selected' : '' ?>>Heuristic Score</option>
                                <option value="lighthouse_score" <?= $sort === 'lighthouse_score' ? 'selected' : '' ?>>Lighthouse Score</option>
                                <option value="metadata_score" <?= $sort === 'metadata_score' ? 'selected' : '' ?>>Metadata Score</option>
                                <option value="content_score" <?= $sort === 'content_score' ? 'selected' : '' ?>>Content Score</option>
                                <option value="neurodivergent_score" <?= $sort === 'neurodivergent_score' ? 'selected' : '' ?>>Neurodivergent Score</option>
                                <option value="values_score" <?= $sort === 'values_score' ? 'selected' : '' ?>>Brand Resonance Score</option>
                                <option value="coga_score" <?= $sort === 'coga_score' ? 'selected' : '' ?>>COGA Score</option>
                            </select>
                            <select name="dir" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()" aria-label="Sort order direction">
                                <option value="ASC" <?= $dir === 'ASC' ? 'selected' : '' ?>>Ascending</option>
                                <option value="DESC" <?= $dir === 'DESC' ? 'selected' : '' ?>>Descending</option>
                            </select>
                        </form>
                        <a href="/add_site.php" class="btn btn-primary btn-sm text-nowrap">Add New Site</a>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (count($siteDataList) > 0): ?>
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($siteDataList as $data): 
                                $site = $data['site'];
                                $totalPages = $data['totalPages'];
                                $jSnap = $data['jSnap'];
                                $score = $data['score'];
                                $scoreLabel = $data['scoreLabel'];
                                $badgeClass = $data['badgeClass'];
                                $wcag3Data = $data['wcag3Data'];
                                $lastScan = $data['lastScan'];
                                $engines = $data['engines'];
                                $hasScannedData = $data['hasScannedData'];
                            ?>
                            <div class="card shadow-sm border-0 mb-3">
                                <div class="card-body p-4">
                                    <div class="row g-4 align-items-center">
                                         <!-- Header: Name & Score -->
                                         <div class="col-md-3 border-md-end border-bottom border-md-bottom-0 pb-3 pb-md-0 text-center text-md-start">
                                             <div class="d-flex align-items-center justify-content-center justify-content-md-start mb-2">
                                                 <h2 class="h5 mb-0 fw-bold">
                                                     <a href="/site/<?= $site['id'] ?>/" class="text-dark text-decoration-none stretched-link">
                                                         <?= htmlspecialchars($site['name']) ?>
                                                     </a>
                                                     <i class="bi bi-info-circle text-muted ms-1" 
                                                        style="font-size: 0.7em; position: relative; z-index: 5;" 
                                                        role="img"
                                                        aria-label="Site URL: <?= htmlspecialchars($site['base_url']) ?>"
                                                        data-bs-toggle="tooltip" 
                                                        title="<?= htmlspecialchars($site['base_url']) ?>"></i>
                                                     <?php if (isset($site['rate_limited']) && $site['rate_limited'] == 1): ?>
                                                         <span class="badge bg-danger ms-1" style="font-size: 0.5em; vertical-align: text-top;"><i class="bi bi-pause-circle-fill me-1"></i>Suspended</span>
                                                     <?php elseif (isset($site['enabled']) && !$site['enabled']): ?>
                                                         <span class="badge bg-secondary ms-1" style="font-size: 0.5em; vertical-align: text-top;">Disabled</span>
                                                     <?php endif; ?>
                                                 </h2>
                                             </div>
                                             
                                             <div class="mb-3">
                                                 <div class="d-flex align-items-center justify-content-center justify-content-md-start gap-3">
                                                     <?php if ($hasScannedData): ?>
                                                         <div class="display-5 fw-bold <?= $score >= 80 ? 'text-success' : ($score >= 50 ? 'text-warning' : 'text-danger') ?>"
                                                               data-bs-toggle="tooltip" 
                                                               data-bs-html="true"
                                                               title="Unified Health Score">
                                                             <?= $score ?>
                                                         </div>
                                                         <div>
                                                             <span class="badge rounded-pill <?= $badgeClass ?> d-block mb-1">
                                                                 <?= $score >= 90 ? 'Excellent' : ($score >= 80 ? 'Good' : ($score >= 50 ? 'Needs Work' : 'Critical')) ?>
                                                             </span>
                                                             <div class="text-muted small"><?= $scoreLabel ?></div>
                                                             <?php if ($wcag3Data['bronze_eligible']): ?>
                                                                 <span class="badge rounded-pill mt-1" style="background-color: #cd7f32; font-size: 0.6em;" 
                                                                       data-bs-toggle="tooltip" title="Experimental WCAG 3.0 Bronze Eligible">
                                                                     <i class="bi bi-award-fill me-1"></i>WCAG 3 Bronze
                                                                 </span>
                                                             <?php endif; ?>
                                                         </div>
                                                     <?php else: ?>
                                                         <span class="badge bg-light text-muted border">Pending Scan</span>
                                                     <?php endif; ?>
                                                 </div>
                                             </div>
 
                                             <div class="text-muted small mt-1">
                                                 <strong><?= number_format($totalPages) ?></strong> Pages Scanned<br>
                                                 Updated: <?= $lastScan ? date('M d, H:i', strtotime($lastScan)) : 'Never' ?>
                                             </div>
                                         </div>
 
                                         <!-- Body: Engines Grid -->
                                         <div class="col-md-9">
                                             <div class="row g-2">
                                                 <?php foreach ($engines as $eng): 
                                                     $eScore = $eng['stats']['score'] ?? 0;
                                                     $eUnique = array_sum($eng['stats']['unique_counts'] ?? []);
                                                     $eTotal = array_sum($eng['stats']['counts'] ?? []);
                                                     $ePages = $eng['stats']['total_pages'] ?? 0;
                                                     $eBadgeClass = $eScore >= 80 ? 'bg-success' : ($eScore >= 50 ? 'bg-warning' : 'bg-danger');
                                                 ?>
                                                 <div class="col-12 col-sm-6 col-lg-3">
                                                     <div class="p-2 border rounded bg-white h-100 shadow-none hover-shadow" style="transition: all 0.2s ease;">
                                                         <div class="d-flex align-items-center gap-2 mb-2">
                                                             <i class="bi <?= $eng['icon'] ?> <?= $eng['color'] ?>"></i>
                                                             <div class="small fw-bold text-truncate" title="<?= $eng['label'] ?>"><?= $eng['label'] ?></div>
                                                         </div>
                                                         <div class="d-flex justify-content-between align-items-center">
                                                             <?php 
                                                             $hasData = ($eng['type'] === 'values') ? (($eng['stats']['total_values'] ?? 0) > 0) : (($eng['stats']['total_pages'] ?? 0) > 0);
                                                             if ($hasData): 
                                                                 $scoreValue = $eng['stats']['score'] ?? 0;
                                                                 $uVal = ($eng['type'] === 'values') ? ($eng['stats']['total_matches'] ?? 0) : array_sum($eng['stats']['unique_counts'] ?? []);
                                                                 $iVal = ($eng['type'] === 'values') ? ($eng['stats']['total_occurrences'] ?? 0) : array_sum($eng['stats']['counts'] ?? []);
                                                             ?>
                                                                 <div class="h5 mb-0 fw-bold <?= $scoreValue >= 80 ? 'text-success' : ($scoreValue >= 50 ? 'text-warning' : 'text-danger') ?>">
                                                                     <?= $scoreValue ?>
                                                                 </div>
                                                                 <div class="d-flex gap-2">
                                                                     <div class="text-center" style="min-width: 45px;">
                                                                         <div class="fw-bold small"><?= $uVal ?></div>
                                                                         <div class="text-muted" style="font-size: 0.65rem; text-transform: uppercase;"><?= $eng['type'] === 'values' ? 'Match' : 'Uniq' ?></div>
                                                                     </div>
                                                                     <div class="text-center border-start ps-2" style="min-width: 45px;">
                                                                         <div class="fw-bold small"><?= $iVal ?></div>
                                                                         <div class="text-muted" style="font-size: 0.65rem; text-transform: uppercase;">Inst</div>
                                                                     </div>
                                                                 </div>
                                                             <?php else: ?>
                                                                 <div class="text-muted small py-1">No data</div>
                                                             <?php endif; ?>
                                                         </div>
                                                     </div>
                                                 </div>
                                                 <?php endforeach; ?>
                                             </div>
                                         </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-light text-center py-5">
                            <p class="mb-0 text-muted">No sites monitored yet.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Site Modal Removed -->


<?php require_once __DIR__ . '/includes/footer.php'; ?>
