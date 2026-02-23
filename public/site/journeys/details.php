<?php
require_once __DIR__ . '/../../includes/init.php';

use App\JourneyRepository;
use App\ReportRepository;
use App\Database;
use App\Auth;

$db = new Database(__DIR__ . '/../../../db/database.sqlite');
$auth = new Auth($db);
$auth->requireLogin();

$pdo = $db->getPdo();
$repo = new JourneyRepository($pdo);
$reportRepo = new ReportRepository($db);

$journeyId = $_GET['journey_id'] ?? $_GET['id'] ?? null;
$site_id = $_GET['site_id'] ?? null;
if (!$journeyId) {
    debugLog("journey_report.php: Missing ID");
    die("Journey ID required");
}

$journey = $repo->getById($journeyId);
if (!$journey) {
    debugLog("journey_report.php: Journey not found ID: $journeyId");
    die("Journey not found");
}

$site_id = $journey['site_id']; // For context/back links
$site = $reportRepo->getSite($site_id);
if (!$site) die("Site not found");

$steps = json_decode($journey['steps'], true);
$stepCount = is_array($steps) ? count($steps) : 0;

// Find the "Page" record for this journey to get issues
$stmt = $pdo->prepare("SELECT id, last_checked FROM pages WHERE url = ? AND site_id = ?");
$stmt->execute(["JOURNEY:$journeyId", $site_id]);
$pageRow = $stmt->fetch(PDO::FETCH_ASSOC);

$issues = [];
if ($pageRow) {
    // We use the page ID to fetch issues
    // Note: getPageIssuesSummary returns grouped by code, but here we iterate and filter manually in the template.
    // The template expects a flat list of issues with 'type', 'wcag_criteria', 'context' etc.
    // getPageIssuesSummary groups them! 
    // We need RAW issues for the logic below (e.g. counting errors/warnings, grouping by step).
    // So we should use a simpler query or different generic method.
    // ReportRepository->getIssueInstances($pageId, $code) returns list for a code.
    // Let's just fetch all issues for this page manually to match the template expectation.
    $stmtIssues = $pdo->prepare("SELECT * FROM issues WHERE page_id = ? ORDER BY id ASC");
    $stmtIssues->execute([$pageRow['id']]);
    $issues = $stmtIssues->fetchAll(PDO::FETCH_ASSOC);

    // Fetch Scan History and Average
    $scanHistory = $reportRepo->getPageScanHistory($pageRow['id']);
    $avgDuration = $reportRepo->getAveragePageScanDuration($pageRow['id']);

    // Prepare Compliance History
    $journeyHistory = array_filter($scanHistory, fn($h) => isset($h['success']) && $h['success'] == 1);
    if (!empty($journeyHistory)) {
        $compLabels = array_map(fn($h) => date('M j', strtotime($h['created_at'])), array_reverse($journeyHistory));
        $errData = array_reverse(array_map(fn($h) => (int)($h['error_count'] ?? 0), $journeyHistory));
        $warnData = array_reverse(array_map(fn($h) => (int)($h['warning_count'] ?? 0), $journeyHistory));
        
        $compDatasets = [
            [
                'label' => 'Errors',
                'data' => $errData,
                'borderColor' => '#dc3545',
                'backgroundColor' => 'rgba(220, 53, 69, 0.1)',
                'tension' => 0.4,
                'fill' => true
            ],
            [
                'label' => 'Warnings',
                'data' => $warnData,
                'borderColor' => '#ffc107',
                'backgroundColor' => 'rgba(255, 193, 7, 0.1)',
                'tension' => 0.4,
                'fill' => true
            ]
        ];
    }
} else {
    // Journey never scanned
    $issues = [];
    $scanHistory = [];
    $avgDuration = 0;
}


// --- Calculate Statistics for Dashboard ---
$tagCounts = [];
foreach ($issues as $issue) {
    // 1. Tag Counts
    $tags = explode(',', $issue['wcag_criteria'] ?? '');
    foreach ($tags as $t) {
        $t = trim($t);
        if ($t) $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
    }
}

// 2. Construct pseudo-snapshot for score calculation (Matches ReportRepository::calculateScore logic)
// We need to ensure specific tag variants (wcag21aa, wcag2aa etc) are all captured in $tagCounts
$snapshot = [
    'total_pages' => $stepCount > 0 ? $stepCount : 1, // Avoid division by zero
    'issue_breakdown' => json_encode($tagCounts),
    'site_wide_issues' => 0 
];

$stats = $reportRepo->calculateScore($snapshot);
$score = $stats['score'];
$counts = $stats['counts']; // A, AA, AAA, etc.

// Labels for Breakdown
$breakdown = [
    ['label' => 'WCAG A', 'count' => $counts['A'], 'color' => 'danger', 'desc' => 'Must Fix'],
    ['label' => 'WCAG AA', 'count' => $counts['AA'], 'color' => 'warning', 'desc' => 'Should Fix'],
    ['label' => 'WCAG AAA', 'count' => $counts['AAA'], 'color' => 'info', 'desc' => 'Excellence'],
    ['label' => 'Best Practice', 'count' => $counts['BP'], 'color' => 'success', 'desc' => 'Recommended'],
    ['label' => 'Section 508', 'count' => $counts['508'], 'color' => 'secondary', 'desc' => 'US Federal'],
];

$totalIssues = count($issues);
$lastScan = ($pageRow && !empty($pageRow['last_checked'])) ? date('M j, Y H:i', strtotime($pageRow['last_checked'])) : 'Never';

// Group by Step
$issuesByStep = [];
foreach ($issues as $issue) {
    // Context starts with [Step X: Descr] OR [Step X] ...
    if (preg_match('/^\[Step (\d+)[:\]]/', $issue['context'], $m)) {
        $sNum = $m[1];
        $issuesByStep[$sNum] = $issuesByStep[$sNum] ?? [];
        $issuesByStep[$sNum][] = $issue;
    } else {
        $issuesByStep[0] = $issuesByStep[0] ?? [];
        $issuesByStep[0][] = $issue;
    }
}

// ... (skipping chrome json prep for brevity of context match, but we need to match surrounding lines if we don't include it. 
// Actually I can just target the block above and below if I include the middle unchanged or use multiple chunks.)
// Let's use the $lastScan variable which was line 90.

// Prepare Chrome JSON for download
$chromeJson = [
    'title' => $journey['name'],
    'steps' => []
];
if (is_array($steps)) {
    foreach ($steps as $s) {
        if ($s['type'] === 'navigate') {
            $chromeJson['steps'][] = ['type' => 'navigate', 'url' => $s['url'] ?? $s['value']];
        } elseif ($s['type'] === 'click') {
            $chromeJson['steps'][] = ['type' => 'click', 'selectors' => [[$s['selector']]]];
        } elseif ($s['type'] === 'type') {
             $chromeJson['steps'][] = ['type' => 'change', 'selectors' => [[$s['selector']]], 'value' => $s['value']];
        } elseif ($s['type'] === 'wait') {
             $chromeJson['steps'][] = ['type' => 'wait', 'duration' => (int)$s['value']];
        }
    }
}

$pageTitle = "Journey Report: " . htmlspecialchars($journey['name']);

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Site', 'url' => "/site/$site_id/"], 
    ['label' => 'Journeys', 'url' => "/site/$site_id/journeys/index.php"],
    ['label' => $journey['name']]
];

include __DIR__ . '/../../includes/header.php';
?>



    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="mb-0 text-break h3"><?= htmlspecialchars($journey['name']) ?></h1>
            <div class="text-muted mb-1 small">
                Site: <a href="/site/<?= $site_id ?>/" class="text-decoration-none fw-bold"><?= htmlspecialchars($site['name']) ?></a>
                <span class="mx-1">&bull;</span> <?= htmlspecialchars(preg_replace('/^https?:\/\//', '', rtrim($site['base_url'], '/'))) ?>
            </div>
            <p class="text-muted mb-0 small">
                Last Scanned: <?= $lastScan ?>
                <?php if ($pageRow && !empty($pageRow['last_scan_duration'])): ?>
                    <span class="ms-2 badge bg-light text-dark border">
                        <i class="bi bi-stopwatch-fill text-muted"></i> <?= number_format($pageRow['last_scan_duration'] / 1000, 2) ?>s
                    </span>
                <?php endif; ?>
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="/site/<?= $site_id ?>/journeys/index.php" class="btn btn-secondary">Back to Journeys</a>
            
            <button type="button" class="btn btn-success btn-scan-journey" data-id="<?= $journeyId ?>">
                Scan Now
            </button>

            <a href="/edit_journey.php?site_id=<?= $site_id ?>&id=<?= $journeyId ?>" class="btn btn-primary">
                <i class="bi bi-pencil"></i> Edit Journey
            </a>

            <div class="btn-group">
                <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown">
                   Actions
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><h6 class="dropdown-header">Export Replay Data</h6></li>
                    <li>
                        <a href="data:text/json;charset=utf-8,<?= rawurlencode(json_encode($chromeJson, JSON_PRETTY_PRINT)) ?>" 
                           download="<?= htmlspecialchars($journey['name']) ?>.json" 
                           class="dropdown-item">
                           <i class="bi bi-filetype-json me-1"></i> JSON (Chrome Recorder)
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Dashboard Cards (Replicating site.php style) -->
    <!-- Dashboard Cards (Refactored for Consistency) -->
    <div class="row g-3 mb-4">
        <!-- 1. SCORE -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Journey Score</h6>
                    <?php 
                        $textClass = $score >= 80 ? 'text-success' : ($score >= 50 ? 'text-warning' : 'text-danger'); 
                        $badgeClass = $score >= 80 ? 'bg-success' : ($score >= 50 ? 'bg-warning' : 'bg-danger'); 
                    ?>
                    <div class="display-3 fw-bold my-1 <?= $textClass ?>"><?= $score ?></div>
                    <div>
                        <span class="badge <?= $badgeClass ?>"><?= $score >= 90 ? 'Excellent' : ($score >= 80 ? 'Good' : ($score >= 50 ? 'Needs Work' : 'Critical')) ?></span>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- 2. UNIQUE ISSUES -->
        <?php $uniqueCodes = count(array_unique(array_column($issues, 'code'))); ?>
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0 border-start border-4 border-warning">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Unique Issues</h6>
                    <div class="display-4 fw-bold text-dark my-2"><?= number_format($uniqueCodes) ?></div>
                    <small class="text-muted">Distinct Violation Types</small>
                </div>
            </div>
        </div>

        <!-- 3. TOTAL INSTANCES -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-0 border-start border-4 border-danger">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Total Issues</h6>
                    <div class="display-4 fw-bold text-dark my-2"><?= number_format($totalIssues) ?></div>
                    <div class="small text-muted">
                        <?php 
                           $errCount = count(array_filter($issues, fn($i) => $i['type'] === 'error'));
                           $warnCount = count(array_filter($issues, fn($i) => $i['type'] !== 'error'));
                        ?>
                        <span class="text-danger fw-bold"><?= $errCount ?> Errors</span> / 
                        <span class="text-warning fw-bold"><?= $warnCount ?> Warnings</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. STEPS TESTED -->
        <div class="col-md-3">
            <div class="card h-100 shadow-sm border-primary border-2">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Steps Tested</h6>
                    <!-- We add +1 for the Initial Load step -->
                    <div class="display-4 fw-bold text-dark my-2"><?= $stepCount + 1 ?></div>
                    <div><span class="badge rounded-pill bg-primary">With Issues: <?= count($issuesByStep) ?></span></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabbed Overview -->
    <div class="card shadow-sm">
        <div class="card-header bg-white p-0 border-bottom-0">
             <ul class="nav nav-tabs card-header-tabs ps-3 pt-2" id="reportTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active fw-bold text-dark" id="steps-tab" data-bs-toggle="tab" data-bs-target="#steps-pane" type="button" role="tab" aria-selected="true">
                        Steps Overview
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold text-dark" id="issues-tab" data-bs-toggle="tab" data-bs-target="#issues-pane" type="button" role="tab" aria-selected="false">
                        Issue Description List
                    </button>
                </li>
            </ul>
        </div>
        <div class="card-body p-0">
             <div class="tab-content" id="reportTabsContent">
                
                <!-- STEPS TAB -->
                <div class="tab-pane fade show active" id="steps-pane" role="tabpanel" aria-labelledby="steps-tab">
                     <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Step</th>
                                    <th>Action</th>
                                    <th>Issue categories</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php for($i=0; $i <= $stepCount; $i++): 
                                     $stepDesc = $i === 0 ? "Initial Load" : ($steps[$i-1]['type'] . " " . ($steps[$i-1]['selector'] ?? ''));
                                     $localIssues = $issuesByStep[$i] ?? [];
                                     $errCount = count(array_filter($localIssues, fn($x) => $x['type'] === 'error'));
                                     $warnCount = count(array_filter($localIssues, fn($x) => $x['type'] !== 'error'));
                                     
                                     $thumb = "/data/screenshots/$journeyId/step_$i.webp";
                                ?>
                                <tr>
                                    <td class="ps-4">
                                        <div class="d-flex align-items-center">
                                            <a href="/site/<?= $site_id ?>/journeys/<?= $journeyId ?>/step/<?= $i ?>/index.php">
                                                <img src="<?= $thumb ?>" class="rounded border me-3" style="width: 60px; height: 40px; object-fit: cover;" onerror="this.src='https://placehold.co/60x40?text=...'">
                                            </a>
                                            <a href="/site/<?= $site_id ?>/journeys/<?= $journeyId ?>/step/<?= $i ?>/index.php" class="fw-bold text-dark text-decoration-none">
                                                Step <?= $i ?>
                                            </a>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($stepDesc) ?></div>
                                        <small class="text-muted">
                                            <?= $i === 0 ? 'Page Load' : 'Interaction' ?>
                                        </small>
                                    </td>
                                    <td>
                                        <?php if (empty($localIssues)): ?>
                                            <span class="text-success small"><i class="bi bi-check-circle-fill"></i> No Issues</span>
                                        <?php else: ?>
                                            <div class="d-flex flex-wrap gap-1">
                                                <?php 
                                                $stepCats = ['A'=>0, 'AA'=>0, 'AAA'=>0, 'BP'=>0, '508'=>0, 'Review'=>0];
                                                foreach($localIssues as $li) {
                                                    $tags = explode(',', $li['wcag_criteria'] ?? '');
                                                    foreach($tags as $t) {
                                                        $t = trim($t);
                                                        if (preg_match('/wcag2\d?a$/', $t)) $stepCats['A']++;
                                                        elseif (preg_match('/wcag2\d?aa$/', $t)) $stepCats['AA']++;
                                                        elseif (preg_match('/wcag2\d?aaa$/', $t)) $stepCats['AAA']++;
                                                        elseif ($t === 'best-practice') $stepCats['BP']++;
                                                        elseif (str_starts_with($t, 'section508')) $stepCats['508']++;
                                                        elseif ($t === 'review-item') $stepCats['Review']++;
                                                    }
                                                }
                                                ?>
                                                <?php if($stepCats['A'] > 0): ?><span class="badge bg-danger">Level A</span><?php endif; ?>
                                                <?php if($stepCats['AA'] > 0): ?><span class="badge bg-warning text-dark">Level AA</span><?php endif; ?>
                                                <?php if($stepCats['AAA'] > 0): ?><span class="badge bg-primary">Level AAA</span><?php endif; ?>
                                                <?php if($stepCats['BP'] > 0): ?><span class="badge bg-success">Best Practice</span><?php endif; ?>
                                                <?php if($stepCats['508'] > 0): ?><span class="badge bg-secondary">Section 508</span><?php endif; ?>
                                                <?php if($stepCats['Review'] > 0): ?><span class="badge bg-warning text-dark border border-dark">Needs Review</span><?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endfor; ?>
                            </tbody>
                        </table>
                     </div>
                </div>

                <!-- ISSUES TAB -->
                <div class="tab-pane fade" id="issues-pane" role="tabpanel" aria-labelledby="issues-tab">
                    <div class="p-3">
                        <?php 
                        // Group ALL issues by code
                        $groupedIssues = [];
                        foreach ($issues as $issue) {
                            $k = $issue['code'] . '_' . $issue['type']; // Differentiate same code with different severity? Usually code maps to type, but safe side.
                            if (!isset($groupedIssues[$k])) {
                                $groupedIssues[$k] = [
                                    'code' => $issue['code'],
                                    'message' => $issue['message'], // Use first message found (usually generic help text)
                                    'type' => $issue['type'],
                                    'instances' => []
                                ];
                            }
                            // Determine step info for this instance
                            $stepNum = 0;
                            if (preg_match('/^\[Step (\d+)[:\]]/', $issue['context'], $m)) {
                                $stepNum = (int)$m[1];
                            }
                            $issue['step_num'] = $stepNum; // Add step num to instance data
                            
                            $groupedIssues[$k]['instances'][] = $issue;
                        }
                        ksort($groupedIssues); // Sort by code key
                        ?>

                        <?php if (empty($groupedIssues)): ?>
                            <div class="alert alert-success text-center py-5">
                                <i class="bi bi-check-circle-fill display-1 text-success mb-3"></i>
                                <h4 class="alert-heading">No Issues Found</h4>
                                <p>This journey passed all accessibility checks.</p>
                            </div>
                        <?php else: ?>
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="mb-0 text-muted">Grouped by WCAG Criteria</h6>
                                <div class="btn-group">
                                    <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                        Sort by: <span id="currentSortLabel">Default (Code)</span>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item sort-action" href="#" data-sort="code" data-label="Default (Code)">Default (Code)</a></li>
                                        <li><a class="dropdown-item sort-action" href="#" data-sort="count" data-label="Total Instances (High to Low)">Total Instances (High to Low)</a></li>
                                        <li><a class="dropdown-item sort-action" href="#" data-sort="title" data-label="Issue Description (A-Z)">Issue Description (A-Z)</a></li>
                                    </ul>
                                </div>
                            </div>

                            <div class="accordion" id="issuesAccordion">
                            <?php foreach ($groupedIssues as $groupKey => $group): 
                                $uniqueGroupId = "group-" . md5($groupKey);
                                $badgeClass = $group['type'] === 'error' ? 'bg-danger' : 'bg-warning text-dark';
                                $count = count($group['instances']);
                                
                                // Use Centralized Logic for Title
                                $wcagRaw = $group['instances'][0]['wcag_criteria'] ?? '';
                                $displayTitle = $reportRepo->formatIssueTitle(
                                    $group['message'], 
                                    $wcagRaw, 
                                    $group['code']
                                );
                            ?>
                                <div class="accordion-item mb-2 border rounded shadow-sm" 
                                     data-code="<?= htmlspecialchars($group['code']) ?>"
                                     data-count="<?= $count ?>"
                                     data-title="<?= htmlspecialchars(strtolower($displayTitle)) ?>">
                                    <h2 class="accordion-header" id="heading-<?= $uniqueGroupId ?>">
                                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse-<?= $uniqueGroupId ?>" aria-expanded="false" aria-controls="collapse-<?= $uniqueGroupId ?>">
                                            <div class="d-flex align-items-center w-100 me-3">
                                                <span class="badge <?= $badgeClass ?> me-3 rounded-pill" style="width: 30px; height: 30px; display: flex; align-items: center; justify-content: center;"><?= $count ?></span>
                                                <div class="flex-grow-1">
                                                    <div class="fw-bold mb-0 text-dark"><?= htmlspecialchars($displayTitle) ?></div>
                                                    <small class="text-muted font-monospace"><?= htmlspecialchars($group['code']) ?></small>
                                                </div>
                                            </div>
                                        </button>
                                    </h2>
                                    <div id="collapse-<?= $uniqueGroupId ?>" class="accordion-collapse collapse" aria-labelledby="heading-<?= $uniqueGroupId ?>" data-bs-parent="#issuesAccordion">
                                        <div class="accordion-body bg-light">
                                            <div class="table-responsive">
                                                <table class="table table-sm table-borderless mb-0 small">
                                                    <thead class="text-muted text-uppercase">
                                                        <tr>
                                                            <th style="width: 100px;">Step</th>
                                                            <th>Selector / Detail</th>
                                                            <th class="text-end">Action</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($group['instances'] as $inst): 
                                                            $sNum = $inst['step_num'];
                                                            // Context cleanup
                                                            $cleanContext = preg_replace('/^\[Step \d+[:\]]\s*/', '', $inst['context']);
                                                            $cleanContext = explode('|||', $cleanContext)[0];
                                                        ?>
                                                        <tr class="border-bottom bg-white">
                                                            <td class="align-middle py-3">
                                                                 <a href="/site/<?= $site_id ?>/journeys/<?= $journeyId ?>/step/<?= $sNum ?>/index.php" class="badge bg-secondary text-decoration-none">Step <?= $sNum ?></a>
                                                            </td>
                                                            <td class="align-middle py-3">
                                                                <div class="font-monospace text-primary mb-1"><?= htmlspecialchars($inst['selector']) ?></div>
                                                                <div class="text-muted"><?= htmlspecialchars($cleanContext) ?></div>
                                                            </td>
                                                            <td class="align-middle text-end py-3">
                                                                 <a href="/site/<?= $site_id ?>/journeys/<?= $journeyId ?>/step/<?= $sNum ?>/index.php" class="btn btn-sm btn-outline-secondary">
                                                                    View
                                                                </a>
                                                            </td>
                                                        </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            </div>

                            <script>
                            document.querySelectorAll('.sort-action').forEach(item => {
                                item.addEventListener('click', function(e) {
                                    e.preventDefault();
                                    const sortType = this.getAttribute('data-sort');
                                    const label = this.getAttribute('data-label');
                                    document.getElementById('currentSortLabel').textContent = label;
                                    
                                    const container = document.getElementById('issuesAccordion');
                                    const items = Array.from(container.querySelectorAll('.accordion-item'));
                                    
                                    items.sort((a, b) => {
                                        if (sortType === 'count') {
                                            return parseInt(b.getAttribute('data-count')) - parseInt(a.getAttribute('data-count'));
                                        } else if (sortType === 'title') {
                                            return a.getAttribute('data-title').localeCompare(b.getAttribute('data-title'));
                                        } else {
                                            // Default: code a-z
                                            return a.getAttribute('data-code').localeCompare(b.getAttribute('data-code'));
                                        }
                                    });
                                    
                                    items.forEach(item => container.appendChild(item));
                                });
                            });
                            </script>
                        <?php endif; ?>
                    </div>
                </div>

             </div>
        </div>
    </div>

    <div class="row g-3 mt-4 mb-5">
    <div class="row g-3 mt-4">
        <div class="col-md-6">
            <div class="card h-100 shadow-sm border-0">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Last Scan Duration</h6>
                    <div class="display-6 fw-bold text-dark my-1">
                        <?= ($pageRow && !empty($pageRow['last_scan_duration'])) ? number_format($pageRow['last_scan_duration'] / 1000, 2) . 's' : '-' ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card h-100 shadow-sm border-0">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="card-title text-muted text-uppercase small">Average Scan Duration</h6>
                    <div class="display-6 fw-bold text-dark my-1">
                        <?= $avgDuration > 0 ? number_format($avgDuration / 1000, 2) . 's' : '-' ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mt-4">
        <div class="card-body">
            <h6 class="card-title text-muted text-uppercase small mb-3">Scan Duration Timeline (Seconds)</h6>
            <div style="height: 150px;">
                <canvas id="durationChart"></canvas>
            </div>
        </div>
    </div>

    <?php if (!empty($journeyHistory)): ?>
    <div class="card shadow-sm border-0 mt-4 mb-5">
        <div class="card-body">
            <?php 
            $chartId = 'journeyComplianceChart';
            $chartTitle = 'Compliance History';
            $chartLabels = $compLabels;
            $chartDatasets = $compDatasets;
            require __DIR__ . '/../../includes/compliance_history_chart.php';
            ?>
        </div>
    </div>
    <?php endif; ?>


    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
    const ctx = document.getElementById('durationChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode(array_map(fn($h) => date('M j, H:i', strtotime($h['created_at'])), $scanHistory)) ?>,
            datasets: [{
                label: 'Duration (s)',
                data: <?= json_encode(array_map(fn($v) => round($v / 1000, 2), array_column($scanHistory, 'duration_ms'))) ?>,

                borderColor: '#0d6efd',
                backgroundColor: 'rgba(13, 110, 253, 0.1)',
                tension: 0.3,
                fill: true,
                pointRadius: 3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, title: { display: true, text: 'seconds' } },

                x: { display: false }
            }
        }
    });
    </script>

    <script>
    document.querySelectorAll('.btn-scan-journey').forEach(btn => {
        btn.addEventListener('click', function() {
            if (!confirm('Queue this journey for immediate scanning?')) return;
            
            const id = this.getAttribute('data-id');
            const origText = this.innerHTML;
            this.disabled = true;
            this.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Scanning...';

            fetch('/api/queue_scan.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ journey_id: id })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert('Journey queued successfully! Results will update in a few moments.');
                    location.reload();
                } else {
                    alert('Error: ' + (data.error || 'Unknown error'));
                }
                this.disabled = false;
                this.innerHTML = origText;
            })
            .catch(err => {
                console.error(err);
                alert('Request failed. See logs for details.');
                this.disabled = false;
                this.innerHTML = origText;
            });
        });
    });
    </script>
<?php include __DIR__ . '/../../includes/footer.php'; ?>


