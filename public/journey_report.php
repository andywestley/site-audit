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
$issueCountsByCode = [];
foreach ($issues as $issue) {
    // 1. Tag Counts
    $tags = explode(',', $issue['wcag_criteria'] ?? '');
    foreach ($tags as $t) {
        $t = trim($t);
        if ($t) $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
    }
    // 2. Code Counts
    $code = $issue['code'] ?? 'unknown';
    $issueCountsByCode[$code] = ($issueCountsByCode[$code] ?? 0) + 1;
}

// Construct pseudo-snapshot for score calculation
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

<div class="container mt-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="mb-0"><?= htmlspecialchars($journey['name']) ?></h1>
            <p class="text-muted">Last Scanned: <?= $lastScan ?></p>
        </div>
        <div>
            <a href="journeys.php?site_id=<?= $site_id ?>" class="btn btn-outline-secondary">Back</a>
            
            <div class="btn-group ms-2">
                <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown">
                   <i class="bi bi-download"></i> Export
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
            </div>

            <button class="btn btn-primary ms-2" data-bs-toggle="modal" data-bs-target="#replayModal">
                <i class="bi bi-play-circle"></i> Visual Replay
            </button>
        </div>
    </div>

    <!-- Dashboard Cards -->
    <div class="row mb-4">
        <!-- Card 1: Score -->
        <div class="col-md-4">
            <div class="card h-100 text-center">
                <div class="card-header bg-light fw-bold">Journey Accessibility Score</div>
                <div class="card-body d-flex flex-column justify-content-center align-items-center">
                    <div style="font-size: 4rem; font-weight: bold; color: <?= $score >= 80 ? 'green' : ($score >= 50 ? 'orange' : 'red') ?>">
                        <?= $score ?>
                    </div>
                </div>
            </div>
        </div>
        <!-- Card 2: Counts -->
        <div class="col-md-4">
             <div class="card h-100">
                <div class="card-header bg-light fw-bold">Overview</div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2 border-bottom pb-2">
                        <span>Steps Tested:</span>
                        <span class="fw-bold"><?= $stepCount ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2 border-bottom pb-2">
                        <span>Total Issues:</span>
                        <span class="fw-bold text-danger"><?= $totalIssues ?></span>
                    </div>
                    <?php 
                        $errCount = count(array_filter($issues, fn($i) => $i['type'] === 'error'));
                        $warnCount = count(array_filter($issues, fn($i) => $i['type'] !== 'error'));
                    ?>
                    <div class="d-flex justify-content-between">
                        <span>Errors / Warnings:</span>
                        <span>
                            <span class="badge bg-danger"><?= $errCount ?></span> / 
                            <span class="badge bg-warning text-dark"><?= $warnCount ?></span>
                        </span>
                    </div>
                </div>
             </div>
        </div>
        <!-- Card 3: Breakdown Table -->
        <div class="col-md-4">
             <div class="card h-100">
                <div class="card-header bg-light fw-bold">Issue Breakdown</div>
                <div class="card-body p-0">
                    <table class="table table-sm table-borderless mb-0">
                        <tbody>
                            <?php foreach ($breakdown as $b): ?>
                                <tr class="border-bottom">
                                    <td class="ps-3"><?= $b['label'] ?> <small class="text-muted d-block"><?= $b['desc'] ?></small></td>
                                    <td class="text-end pe-3 align-middle">
                                        <span class="badge bg-<?= $b['color'] ?> rounded-pill"><?= $b['count'] ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
             </div>
        </div>
    </div>

    <!-- Issues List -->
    <div class="card">
        <div class="card-header">Issues by Journey Step</div>
        <div class="card-body">
            <?php if (empty($issues)): ?>
                <div class="alert alert-success">No accessibility issues found in the last journey scan.</div>
            <?php else: ?>
                <div class="accordion" id="issuesAccordion">
                    <?php for($i=0; $i <= $stepCount; $i++): 
                        if (empty($issuesByStep[$i])) continue;
                        $stepIssues = $issuesByStep[$i];
                        $stepDesc = $i === 0 ? "Initial Load" : ($steps[$i-1]['type'] . " " . ($steps[$i-1]['selector'] ?? ''));
                    ?>
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="heading<?= $i ?>">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse<?= $i ?>">
                                    Step <?= $i ?>: <?= htmlspecialchars($stepDesc) ?> 
                                    <span class="badge bg-danger ms-2"><?= count($stepIssues) ?> Issues</span>
                                </button>
                            </h2>
                            <div id="collapse<?= $i ?>" class="accordion-collapse collapse" data-bs-parent="#issuesAccordion">
                                <div class="accordion-body">
                                    <table class="table table-sm">
                                        <thead><tr><th>Impact</th><th>Issue</th><th>Selector</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($stepIssues as $issue): ?>
                                                <tr>
                                                    <td><span class="badge bg-secondary"><?= $issue['type'] ?></span></td>
                                                    <td><?= htmlspecialchars($issue['message']) ?></td>
                                                    <td><code><?= htmlspecialchars($issue['selector']) ?></code></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<!-- Replay Modal -->
<div class="modal fade" id="replayModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Journey Replay</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0 text-center bg-dark">
                <div id="journeyCarousel" class="carousel slide" data-bs-ride="false">
                    <div class="carousel-inner">
                        <div class="carousel-item active">
                            <img src="data/screenshots/<?= $journeyId ?>/step_0.jpg" class="d-block w-100" style="max-height: 80vh; object-fit: contain;" alt="Step 0" onerror="this.src='https://placehold.co/800x600?text=No+Screenshot'">
                            <div class="carousel-caption d-none d-md-block bg-dark opacity-75">
                                <h5>Step 0: Start</h5>
                                <p><?= htmlspecialchars($journey['start_url'] ?? '') ?></p>
                            </div>
                        </div>
                        <?php foreach ($steps as $idx => $step): 
                            $stepN = $idx + 1;
                        ?>
                        <div class="carousel-item">
                            <img src="data/screenshots/<?= $journeyId ?>/step_<?= $stepN ?>.jpg" class="d-block w-100" style="max-height: 80vh; object-fit: contain;" alt="Step <?= $stepN ?>" onerror="this.src='https://placehold.co/800x600?text=No+Screenshot'">
                            <div class="carousel-caption d-none d-md-block bg-dark opacity-75">
                                <h5>Step <?= $stepN ?>: <?= htmlspecialchars($step['type']) ?></h5>
                                <p><?= htmlspecialchars($step['selector'] ?? '') ?></p>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <button class="carousel-control-prev" type="button" data-bs-target="#journeyCarousel" data-bs-slide="prev">
                        <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                        <span class="visually-hidden">Previous</span>
                    </button>
                    <button class="carousel-control-next" type="button" data-bs-target="#journeyCarousel" data-bs-slide="next">
                        <span class="carousel-control-next-icon" aria-hidden="true"></span>
                        <span class="visually-hidden">Next</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
