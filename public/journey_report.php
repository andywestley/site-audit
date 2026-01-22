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
$lastScan = $issues[0]['last_checked'] ?? 'Never';

// Group by Step
$issuesByStep = [];
foreach ($issues as $issue) {
    // Context starts with [Step X: Descr] ...
    if (preg_match('/^\[Step (\d+):/', $issue['context'], $m)) {
        $sNum = $m[1];
        $issuesByStep[$sNum] = $issuesByStep[$sNum] ?? [];
        $issuesByStep[$sNum][] = $issue;
    } else {
        $issuesByStep[0] = $issuesByStep[0] ?? [];
        $issuesByStep[0][] = $issue;
    }
}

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
    ['label' => 'Site', 'url' => "site.php?id=$site_id"], // Simplified label as site name not fetched here yet? No, we need site name.
    ['label' => 'User Journeys', 'url' => "journeys.php?site_id=$site_id"],
    ['label' => $journey['name']]
];

include 'includes/header.php';
?>

    <!-- PrismJS for inline snippet (Coy theme) -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-coy.min.css" rel="stylesheet" />
    <style> 
        /* Override Prism pre margin in cards */
        pre[class*="language-"] { margin: 0; border-radius: 4px; } 
    </style>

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
                            <div class="display-6 fw-bold"><?= $stepCount ?></div>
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

    <!-- ROW 2: Breakdown Cards (WCAG 2.2) -->
    <div class="row g-3 mb-4">
        <?php
        $cards = [
            ['title' => 'WCAG 2.2 Level A', 'count' => $counts['A'], 'bg' => 'bg-danger', 'text' => 'text-white'],
            ['title' => 'WCAG 2.2 Level AA', 'count' => $counts['AA'], 'bg' => 'bg-warning', 'text' => 'text-dark'],
            ['title' => 'WCAG 2.2 Level AAA', 'count' => $counts['AAA'], 'bg' => 'bg-primary', 'text' => 'text-white'],
            ['title' => 'Section 508', 'count' => $counts['508'], 'bg' => 'bg-secondary', 'text' => 'text-white'],
            ['title' => 'Best Practice', 'count' => $counts['BP'], 'bg' => 'bg-success', 'text' => 'text-white'],
            ['title' => 'Needs Review', 'count' => $counts['Review'], 'bg' => 'bg-warning', 'text' => 'text-dark', 'border' => 'border-dark'],
        ];
        ?>

        <?php foreach ($cards as $c): ?>
        <div class="col-md-2">
            <div class="card h-100 shadow-sm border-0 <?= $c['border'] ?? '' ?>">
                <div class="card-body text-center p-3">
                     <h6 class="card-subtitle mb-2 text-muted text-uppercase" style="font-size: 0.75rem;"><?= $c['title'] ?></h6>
                     <div class="display-6 fw-bold <?= $c['text'] === 'text-white' ? 'text-dark' : 'text-dark' ?>">
                         <?= number_format($c['count']) ?>
                     </div>
                     <span class="badge rounded-pill <?= $c['bg'] ?> <?= $c['text'] ?>" style="font-size: 0.6rem;">Issues</span>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Issues List -->
    <div class="card shadow-sm">
        <div class="card-header bg-white">
            <h5 class="mb-0">Issues by Journey Step</h5>
        </div>
        <div class="card-body bg-light">
            <?php if (empty($issues)): ?>
                <div class="alert alert-success text-center py-4">
                    <i class="bi bi-check-circle-fill fs-1 text-success d-block mb-3"></i>
                    No accessibility issues found in the last journey scan.
                </div>
            <?php else: ?>
                
                <?php for($i=0; $i <= $stepCount; $i++): 
                    // Calculate expected URL for this step
                    $stepUrl = $journey['start_url'] ?? 'about:blank';
                    for($k=0; $k < $i; $k++) {
                        if (($steps[$k]['type'] ?? '') === 'navigate') {
                             $stepUrl = $steps[$k]['url'] ?? $steps[$k]['value'] ?? $stepUrl;
                        }
                    }

                    if (empty($issuesByStep[$i])) continue;
                    $stepIssues = $issuesByStep[$i];
                    $stepDesc = $i === 0 ? "Initial Load" : ($steps[$i-1]['type'] . " " . ($steps[$i-1]['selector'] ?? ''));
                    
                    // Screenshot path
                    $screenshotPath = "data/screenshots/$journeyId/step_$i.jpg";
                ?>
                    <div class="card mb-4 border-0 shadow-sm">
                         <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                            <span>
                                <span class="badge bg-secondary me-2">Step <?= $i ?></span>
                                <span class="fw-bold"><?= htmlspecialchars($stepDesc) ?></span>
                            </span>
                            <span class="badge bg-danger"><?= count($stepIssues) ?> Issues</span>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <!-- Step Context (Optional Thumbnail) -->
                                <div class="col-md-3 mb-3 mb-md-0 text-center">
                                    <a href="<?= $screenshotPath ?>" target="_blank" title="View Full Screenshot">
                                        <img src="<?= $screenshotPath ?>" class="img-fluid rounded border mb-2" style="max-height: 150px;" onerror="this.src='https://placehold.co/400x300?text=No+Screenshot'">
                                    </a>
                                    <div class="small text-muted">Screenshot at Step <?= $i ?></div>
                                </div>
                                <div class="col-md-9">
                                    <div class="accordion" id="accordionStep<?= $i ?>">
                                        <?php 
                                            // Group issues by code for aggregation
                                            $groupedStepIssues = [];
                                            foreach ($stepIssues as $issue) {
                                                $k = $issue['code'];
                                                if (!isset($groupedStepIssues[$k])) {
                                                    $groupedStepIssues[$k] = [
                                                        'code' => $issue['code'],
                                                        'message' => $issue['message'],
                                                        'type' => $issue['type'],
                                                        'instances' => []
                                                    ];
                                                }
                                                $groupedStepIssues[$k]['instances'][] = $issue;
                                            }
                                        ?>
                                        <?php foreach ($groupedStepIssues as $groupKey => $group): 
                                            $uniqueId = "step{$i}_" . preg_replace('/[^a-z0-9]/i', '_', $group['code']);
                                            $instanceCount = count($group['instances']);
                                            $badgeClass = $group['type'] === 'error' ? 'bg-danger' : 'bg-warning text-dark';
                                        ?>
                                            <div class="accordion-item border-bottom mb-2 rounded">
                                                <h2 class="accordion-header" id="heading<?= $uniqueId ?>">
                                                    <button class="accordion-button collapsed py-2" type="button" data-bs-toggle="collapse" data-bs-target="#collapse<?= $uniqueId ?>">
                                                        <div class="d-flex align-items-center w-100 me-3">
                                                            <span class="badge <?= $badgeClass ?> me-2"><?= $instanceCount ?></span>
                                                            <div class="text-truncate fw-bold text-dark" style="max-width: 80%;">
                                                                <?= htmlspecialchars($group['message']) ?>
                                                            </div>
                                                        </div>
                                                    </button>
                                                </h2>
                                                <div id="collapse<?= $uniqueId ?>" class="accordion-collapse collapse" data-bs-parent="#accordionStep<?= $i ?>">
                                                    <div class="accordion-body bg-light p-2">
                                                        <div class="list-group list-group-flush">
                                                            <?php foreach ($group['instances'] as $instIdx => $issue): 
                                                                $uniqueInstId = $uniqueId . '_inst' . $instIdx;
                                                            ?>
                                                                <div class="card mb-3 shadow-sm border" id="<?= $uniqueInstId ?>">
                                                                    <div class="card-header d-flex justify-content-between align-items-center bg-white px-3 py-2">
                                                                        <span class="fw-bold small text-uppercase text-muted">Instance #<?= $instIdx + 1 ?></span>
                                                                        <?php if (!empty($issue['line_number'])): ?>
                                                                            <span class="badge bg-light text-dark border">Line <?= $issue['line_number'] ?></span>
                                                                        <?php endif; ?>
                                                                    </div>
                                                                    <div class="card-body p-3">
                                                                        
                                                                        <?php 
                                                                        // Contrast Logic
                                                                        $code = $issue['code'];
                                                                        $fgColor = null; $bgColor = null; $ratio = null; $expected = null;
                                                                        $rawContext = $issue['context'];
                                                                        $parts = explode('|||', $rawContext);
                                                                        $htmlSnippet = $parts[0];
                                                                        $failureDetails = $parts[1] ?? $issue['message'];

                                                                        if ($code === 'color-contrast') {
                                                                            if (preg_match('/Foreground color: (#(?:[0-9a-fA-F]{3}){1,2})[^,]*, background color: (#(?:[0-9a-fA-F]{3}){1,2})/i', $failureDetails, $match)) {
                                                                                $fgColor = $match[1]; $bgColor = $match[2];
                                                                            }
                                                                            if (preg_match('/contrast (?:ratio )?of ([\d\.]+)/i', $failureDetails, $match)) $ratio = $match[1];
                                                                            if (preg_match('/expected (?:contrast ratio of )?([\d\.]+)/i', $failureDetails, $match)) $expected = $match[1];
                                                                        }
                                                                        ?>

                                                                        <!-- Contrast Preview -->
                                                                        <?php if ($fgColor && $bgColor): ?>
                                                                        <div class="card mb-3 shadow-sm border-start border-4 border-warning">
                                                                            <div class="card-body p-3">
                                                                                <div class="row align-items-center">
                                                                                    <div class="col-md-6">
                                                                                        <label class="text-muted small fw-bold text-uppercase mb-1">Visual Preview</label>
                                                                                        <div class="p-3 border rounded d-flex align-items-center justify-content-center" 
                                                                                                style="background-color: <?= $bgColor ?>; color: <?= $fgColor ?>; min-height: 80px;">
                                                                                            <span class="fs-5 fw-bold">Sample Text</span>
                                                                                        </div>
                                                                                    </div>
                                                                                    <div class="col-md-6 mt-2 mt-md-0">
                                                                                         <div class="d-flex align-items-baseline mb-1">
                                                                                            <span class="h4 fw-bold mb-0 <?= ($ratio < $expected) ? 'text-danger' : 'text-success' ?>">
                                                                                                <?= $ratio ? $ratio . ':1' : '?' ?>
                                                                                            </span>
                                                                                            <?php if ($expected): ?>
                                                                                                <span class="text-muted ms-2 small">(Target: <?= $expected ?>:1)</span>
                                                                                            <?php endif; ?>
                                                                                        </div>
                                                                                        <div class="font-monospace super-small text-muted" style="font-size: 0.75rem;">
                                                                                            FG: <span class="fw-bold text-dark"><?= $fgColor ?></span> | BG: <span class="fw-bold text-dark"><?= $bgColor ?></span>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                        <?php endif; ?>

                                                                        <!-- Heading Map -->
                                                                        <?php if ($code === 'heading-order'): 
                                                                            $hierarchy = \App\HeadingMap::getHierarchy($stepUrl, $htmlSnippet);
                                                                            if ($hierarchy):
                                                                        ?>
                                                                        <div class="card mb-3 shadow-sm border-start border-4 border-info">
                                                                            <div class="card-body p-3">
                                                                                <h6 class="text-uppercase text-muted fw-bold small mb-2">Heading Map</h6>
                                                                                <div class="bg-light p-2 rounded font-monospace" style="font-size: 0.8rem;">
                                                                                    <?php foreach ($hierarchy as $h): 
                                                                                        $indent = ($h['level'] - 1) * 15; 
                                                                                        $isTarget = $h['is_target'];
                                                                                        $cClass = $isTarget ? 'text-danger fw-bold' : 'text-dark';
                                                                                        $bClass = $isTarget ? 'bg-white border rounded px-1 shadow-sm' : '';
                                                                                    ?>
                                                                                        <div class="mb-1 text-truncate" style="margin-left: <?= $indent ?>px;">
                                                                                            <span class="badge bg-secondary me-1" style="font-size: 0.65rem;">H<?= $h['level'] ?></span>
                                                                                            <span class="<?= $cClass ?> <?= $bClass ?>"><?= htmlspecialchars($h['text']) ?></span>
                                                                                        </div>
                                                                                    <?php endforeach; ?>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                        <?php endif; endif; ?>

                                                                        <!-- Code Snippet -->
                                                                        <?php if($htmlSnippet): ?>
                                                                        <div class="mb-3">
                                                                            <label class="form-label text-muted small text-uppercase fw-bold mb-1">Code Snippet</label>
                                                                            <pre><code class="language-html"><?= htmlspecialchars($htmlSnippet) ?></code></pre>
                                                                        </div>
                                                                        <?php endif; ?>

                                                                        <!-- Selector -->
                                                                        <div class="mb-3">
                                                                            <label class="form-label text-muted small text-uppercase fw-bold mb-1">Selector</label>
                                                                            <div class="input-group input-group-sm">
                                                                                <input type="text" class="form-control font-monospace text-muted" value="<?= htmlspecialchars($issue['selector']) ?>" readonly>
                                                                            </div>
                                                                        </div>

                                                                        <!-- Inspector Button -->
                                                                        <div class="d-grid mb-2">
                                                                            <button class="btn btn-sm btn-outline-dark" type="button" data-bs-toggle="collapse" data-bs-target="#inspect-<?= $uniqueInstId ?>" 
                                                                                aria-expanded="false" 
                                                                                onclick="loadSource('<?= $uniqueInstId ?>', '<?= urlencode($stepUrl) ?>', '<?= $issue['line_number'] ?? 0 ?>', '<?= urlencode($htmlSnippet) ?>')">
                                                                                <i class="bi bi-search me-1"></i> Inspect (Source & Visual)
                                                                            </button>
                                                                        </div>

                                                                        <!-- Inspector Content -->
                                                                        <div class="collapse" id="inspect-<?= $uniqueInstId ?>">
                                                                            <div class="card card-body p-0 border-0">
                                                                                <div class="px-3 pt-2">
                                                                                    <div class="small text-muted text-truncate" title="<?= htmlspecialchars($stepUrl) ?>">
                                                                                        <i class="bi bi-globe me-1"></i> <?= htmlspecialchars($stepUrl) ?>
                                                                                    </div>
                                                                                </div>
                                                                                <ul class="nav nav-tabs nav-justified" id="tab-<?= $uniqueInstId ?>" role="tablist">
                                                                                    <li class="nav-item" role="presentation">
                                                                                        <button class="nav-link active small py-1" id="source-tab-<?= $uniqueInstId ?>" data-bs-toggle="tab" data-bs-target="#source-<?= $uniqueInstId ?>" type="button" role="tab"
                                                                                            onclick="loadSource('<?= $uniqueInstId ?>', '<?= urlencode($stepUrl) ?>', '<?= $issue['line_number'] ?? 0 ?>', '<?= urlencode($htmlSnippet) ?>')">
                                                                                            <i class="bi bi-code-slash"></i> Source
                                                                                        </button>
                                                                                    </li>
                                                                                    <li class="nav-item" role="presentation">
                                                                                        <button class="nav-link small py-1" id="visual-tab-<?= $uniqueInstId ?>" data-bs-toggle="tab" data-bs-target="#visual-<?= $uniqueInstId ?>" type="button" role="tab"
                                                                                            onclick="loadIframe('<?= $uniqueInstId ?>', '<?= urlencode($stepUrl) ?>', '<?= urlencode($issue['selector']) ?>', '<?= $issue['code'] ?>')">
                                                                                            <i class="bi bi-eye"></i> Visual
                                                                                        </button>
                                                                                    </li>
                                                                                </ul>
                                                                                <div class="tab-content border-start border-end border-bottom p-2 bg-white" id="tabContent-<?= $uniqueInstId ?>">
                                                                                    <!-- Source Pane -->
                                                                                    <div class="tab-pane fade show active" id="source-<?= $uniqueInstId ?>" role="tabpanel" style="position: relative; min-height: 200px;">
                                                                                        <div id="loader-source-<?= $uniqueInstId ?>" class="position-absolute top-50 start-50 translate-middle d-none">
                                                                                            <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                                                                                        </div>
                                                                                        <div class="ratio ratio-16x9">
                                                                                            <iframe id="iframe-source-<?= $uniqueInstId ?>" src="about:blank" title="Page Source" class="border w-100 h-100" onload="hideLoader('source', '<?= $uniqueInstId ?>')"></iframe>
                                                                                        </div>
                                                                                    </div>
                                                                                    <!-- Visual Pane -->
                                                                                    <div class="tab-pane fade" id="visual-<?= $uniqueInstId ?>" role="tabpanel" style="position: relative; min-height: 200px;">
                                                                                        <div id="loader-visual-<?= $uniqueInstId ?>" class="position-absolute top-50 start-50 translate-middle d-none">
                                                                                            <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                                                                                        </div>
                                                                                        <div class="ratio ratio-16x9">
                                                                                            <iframe id="iframe-<?= $uniqueInstId ?>" src="about:blank" title="Visual Preview" class="border w-100 h-100" onload="hideLoader('visual', '<?= $uniqueInstId ?>')"></iframe>
                                                                                        </div>
                                                                                        <div class="text-center mt-1 super-small text-muted" style="font-size:0.7rem;">
                                                                                            <i class="bi bi-info-circle"></i> Element should be highlighted. <a href="view_in_context.php?url=<?= urlencode($stepUrl) ?>&selector=<?= urlencode($issue['selector']) ?>" target="_blank">Open New Tab</a>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                        
                                                                        <!-- Fixed Advice Link (Bottom) -->
                                                                        <div class="mt-2 text-end">
                                                                             <a href="https://dequeuniversity.com/rules/axe/4.8/<?= $issue['code'] ?>" target="_blank" class="text-decoration-none small text-info">
                                                                                <i class="bi bi-info-circle me-1"></i> Fix Advice (Deque)
                                                                             </a>
                                                                        </div>

                                                                    </div>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                        <div class="text-end text-muted small px-2">
                                                            Code: <span class="font-monospace"><?= htmlspecialchars($group['code']) ?></span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endfor; ?>
                
            <?php endif; ?>
        </div>
    </div>

</div>

<!-- Replay Modal -->


<script>

    // Inspector Tab Helpers
    window.showLoader = function(type, index) {
        const loader = document.getElementById('loader-' + type + '-' + index);
        if (loader) loader.classList.remove('d-none');
    };

    window.hideLoader = function(type, index) {
        const loader = document.getElementById('loader-' + type + '-' + index);
        if (loader) loader.classList.add('d-none');
    };

    window.loadIframe = function(index, urlEncoded, selectorEncoded, code) {
        console.log('loadIframe', {index, url: decodeURIComponent(urlEncoded), selector: decodeURIComponent(selectorEncoded), code});
        const iframe = document.getElementById('iframe-' + index);
        if (iframe && iframe.src === 'about:blank') {
            showLoader('visual', index);
            iframe.src = 'view_in_context.php?url=' + urlEncoded + '&selector=' + selectorEncoded + '&code=' + code;
        }
    };
    
    window.loadSource = function(index, urlEncoded, lineNumber, snippetEncoded) {
        console.log('loadSource', {index, url: decodeURIComponent(urlEncoded), lineNumber});
        const iframe = document.getElementById('iframe-source-' + index);
        if (iframe && iframe.src === 'about:blank') {
            showLoader('source', index);
            iframe.src = 'view_in_context.php?mode=source&url=' + urlEncoded + '&line=' + lineNumber + '&snippet=' + snippetEncoded;
        }
    };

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

<script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js"></script>

<?php include 'includes/footer.php'; ?>
