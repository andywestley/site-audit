<?php
require_once 'includes/init.php';

use App\JourneyRepository;
use App\ReportRepository;
use App\Database;
use App\Auth;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$auth = new Auth($db);
$auth->requireLogin();

$pdo = $db->getPdo();
$repo = new JourneyRepository($pdo);
$reportRepo = new ReportRepository($db);

$journeyId = $_GET['id'] ?? null;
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
} else {
    // Journey never scanned
    $issues = [];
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
$lastScan = $pageRow['last_checked'] ? date('M j, Y H:i', strtotime($pageRow['last_checked'])) : 'Never';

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

$pageTitle = "Journey Report: " . htmlspecialchars($journey['name']);

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Site', 'url' => "site.php?id=$site_id"], 
    ['label' => 'Journeys and interactivity', 'url' => "journeys.php?site_id=$site_id"],
    ['label' => $journey['name']]
];

include 'includes/header.php';
?>



<div class="container mt-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="mb-0"><?= htmlspecialchars($journey['name']) ?></h1>
            <p class="text-muted">Last Scanned: <?= $lastScan ?></p>
        </div>
        <div>
            <a href="journeys.php?site_id=<?= $site_id ?>" class="btn btn-secondary">Back</a>
            
            <button type="button" class="btn btn-success ms-2 btn-scan-journey" data-id="<?= $journeyId ?>">
                Scan Now
            </button>

            <div class="btn-group ms-2">
                <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown">
                   Export
                </button>
                <ul class="dropdown-menu">
                    <li><h6 class="dropdown-header">Replay Data</h6></li>
                    <li>
                        <a href="data:text/json;charset=utf-8,<?= rawurlencode(json_encode($chromeJson, JSON_PRETTY_PRINT)) ?>" 
                           download="<?= htmlspecialchars($journey['name']) ?>.json" 
                           class="dropdown-item">
                           JSON (Chrome Recorder)
                        </a>
                    </li>
                </ul>
                </ul>
            </div>
        </div>
    </div>

    <!-- Dashboard Cards (Replicating site.php style) -->
    <div class="row mb-4">
        <!-- TOP ROW: Score & Overview -->
        <div class="col-md-6">
            <div class="row g-3 h-100">
                <!-- SCORE CARD -->
                <div class="col-md-6">
                    <div class="card h-100 shadow-sm border-0">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title text-muted text-uppercase fs-6">
                                Journey Score
                            </h5>
                            <?php 
                                $textClass = $score >= 80 ? 'text-success' : ($score >= 50 ? 'text-warning' : 'text-danger'); 
                                $badgeClass = $score >= 80 ? 'bg-success' : ($score >= 50 ? 'bg-warning' : 'bg-danger'); 
                            ?>
                            <div class="display-1 fw-bold my-2 <?= $textClass ?>"><?= $score ?></div>
                            <div>
                                <span class="badge <?= $badgeClass ?> fw-normal fs-6">
                                    <?= $score >= 90 ? 'Excellent' : ($score >= 80 ? 'Good' : ($score >= 50 ? 'Needs Work' : 'Critical')) ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- TOTAL ISSUES CARD -->
                <div class="col-md-6">
                    <div class="card h-100 shadow-sm border-danger border-2">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                             <h5 class="card-title text-muted text-uppercase fs-6">Total Issues</h5>
                             <div class="display-1 fw-bold text-dark my-2"><?= $totalIssues ?></div>
                             <?php 
                                $errCount = count(array_filter($issues, fn($i) => $i['type'] === 'error'));
                                $warnCount = count(array_filter($issues, fn($i) => $i['type'] !== 'error'));
                             ?>
                             <div class="small text-muted">
                                <span class="text-danger fw-bold"><?= $errCount ?> Errors</span> / 
                                <span class="text-warning fw-bold"><?= $warnCount ?> Warnings</span>
                             </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- METADATA CARD (Steps & Status) -->
        <div class="col-md-6">
             <div class="card h-100 shadow-sm">
                <div class="card-body d-flex flex-column justify-content-center">
                    <div class="d-flex justify-content-center align-items-center mb-3">
                         <div class="text-center px-4 border-end">
                            <!-- We add +1 for the Initial Load step -->
                            <div class="display-6 fw-bold"><?= $stepCount + 1 ?></div>
                            <div class="small text-muted text-uppercase">Steps Tested</div>
                         </div>
                         <div class="text-center px-4">
                            <div class="display-6 fw-bold"><?= count($issuesByStep) ?></div>
                            <div class="small text-muted text-uppercase">Steps with Issues</div>
                         </div>
                    </div>
                    <div class="text-center">
                        <small class="text-muted">Last Scanned: <?= $lastScan ?></small>
                    </div>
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
                        <?php 
                        // Estimate Unique Issues Count
                        // We need the grouped array to know unique count.
                        // We can calculate it early or just use total instances.
                        // Since groupedIssues is calculated inside the tab pane, we might need to hoist it or just count distinct codes.
                        // Or we can just count distinct codes in $issues array.
                        $uniqueCodes = count(array_unique(array_column($issues, 'code')));
                        ?>
                        Issue Description List <span class="badge bg-secondary rounded-pill ms-1"><?= $uniqueCodes ?> Issues</span> / <span class="badge bg-secondary rounded-pill ms-1"><?= $totalIssues ?> Instances</span>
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
                                    <th>Issues</th>
                                    <th>Status</th>
                                    <th class="text-end pe-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php for($i=0; $i <= $stepCount; $i++): 
                                     $stepDesc = $i === 0 ? "Initial Load" : ($steps[$i-1]['type'] . " " . ($steps[$i-1]['selector'] ?? ''));
                                     $localIssues = $issuesByStep[$i] ?? [];
                                     $errCount = count(array_filter($localIssues, fn($x) => $x['type'] === 'error'));
                                     $warnCount = count(array_filter($localIssues, fn($x) => $x['type'] !== 'error'));
                                     
                                     $thumb = "data/screenshots/$journeyId/step_$i.jpg";
                                ?>
                                <tr>
                                    <td class="ps-4">
                                        <div class="d-flex align-items-center">
                                            <img src="<?= $thumb ?>" class="rounded border me-3" style="width: 60px; height: 40px; object-fit: cover;" onerror="this.src='https://placehold.co/60x40?text=...'">
                                            <span class="badge bg-secondary rounded-pill">Step <?= $i ?></span>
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
                                            <div class="d-flex gap-2">
                                                <?php if($errCount): ?>
                                                    <span class="badge bg-danger"><?= $errCount ?> Errors</span>
                                                <?php endif; ?>
                                                <?php if($warnCount): ?>
                                                    <span class="badge bg-warning text-dark"><?= $warnCount ?> Warnings</span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (empty($localIssues)): ?>
                                            <span class="badge bg-success-subtle text-success border border-success px-3">Pass</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger px-3">Fail</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end pe-4">
                                        <a href="journey_step.php?id=<?= $journeyId ?>&step=<?= $i ?>" class="btn btn-sm btn-primary">
                                            View Details
                                        </a>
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
                                
                                // Extract WCAG for display (from first instance)
                                $wcagRaw = $group['instances'][0]['wcag_criteria'] ?? '';
                                $tags = explode(',', $wcagRaw);
                                
                                // Find primary WCAG SC
                                $wcagPrefix = '';
                                foreach ($tags as $t) {
                                    $t = trim($t);
                                    if (preg_match('/^wcag(\d)(\d)(\d)$/', $t, $m)) {
                                        $wcagPrefix = "WCAG {$m[1]}.{$m[2]}.{$m[3]} - ";
                                        break; 
                                    } elseif (preg_match('/^wcag(\d)(\d)(\d)a+$/', $t, $m)) {
                                         // match wcag21aa etc but getting the numbers
                                        $wcagPrefix = "WCAG {$m[1]}.{$m[2]}.{$m[3]} - ";
                                        break;
                                    }
                                }
                                
                                $displayTitle = $wcagPrefix . $group['message'];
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
                                                                <a href="journey_step.php?id=<?= $journeyId ?>&step=<?= $sNum ?>" class="badge bg-secondary text-decoration-none">Step <?= $sNum ?></a>
                                                            </td>
                                                            <td class="align-middle py-3">
                                                                <div class="font-monospace text-primary mb-1"><?= htmlspecialchars($inst['selector']) ?></div>
                                                                <div class="text-muted"><?= htmlspecialchars($cleanContext) ?></div>
                                                            </td>
                                                            <td class="align-middle text-end py-3">
                                                                <a href="journey_step.php?id=<?= $journeyId ?>&step=<?= $sNum ?>" class="btn btn-sm btn-outline-secondary">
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

</div>

<!-- Replay Modal -->


<script>
document.querySelectorAll('.btn-scan-journey').forEach(btn => {
    btn.addEventListener('click', function() {
        if (!confirm('Queue this journey for immediate scanning?')) return;
        
        const id = this.getAttribute('data-id');
        const origText = this.innerHTML;
        this.disabled = true;
        this.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Scanning...';

        if (window.Logger) window.Logger.info('Initiating manual journey scan', {journey_id: id});

        fetch('api/queue_journey.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ journey_id: id })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if (window.Logger) window.Logger.info('Journey queued successfully', {journey_id: id});
                alert('Journey queued successfully! Reload page in a few moments to see results.');
                // Optional: Auto-reload or poll? Simple alert is fine for now.
            } else {
                const errMsg = data.error || 'Unknown error';
                if (window.Logger) window.Logger.error('Journey queue failed', {error: errMsg, journey_id: id});
                alert('Error: ' + errMsg);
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



<?php include 'includes/footer.php'; ?>
