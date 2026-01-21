<?php
require_once 'includes/init.php';

use App\JourneyRepository;
use App\ReportRepository;
use App\Database;

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();
$repo = new JourneyRepository($pdo);
$reportRepo = new ReportRepository($db);

$journeyId = filter_input(INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT);
if (!$journeyId) die("Journey ID required");

$journey = $repo->getById($journeyId);
if (!$journey) die("Journey not found");

$site_id = $journey['site_id'];
$steps = json_decode($journey['steps'] ?? '[]', true);
$stepCount = count($steps);

// Fake "Page" ID for this Journey?
// We need to find the page_id that corresponds to this journey in the pages table
// But we didn't strictly link them in the DB yet, scanning creates a page entry
// For now, let's look up issues by joining pages on url = 'JOURNEY:ID'
// Or easier: add a helper to ReportRepo to getIssuesForJourney($journeyId)

// Let's do a direct query for now to get stats
$stmt = $pdo->prepare("
    SELECT i.*, p.last_checked 
    FROM issues i 
    JOIN pages p ON i.page_id = p.id 
    WHERE p.url = ? 
    ORDER BY i.id ASC
");
$stmt->execute(['JOURNEY:' . $journeyId]);
$issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalIssues = count($issues);
$lastScan = $issues[0]['last_checked'] ?? 'Never';

// Group by Step
$issuesByStep = [];
foreach ($issues as $issue) {
    // Context starts with [Step X: Descr] ...
    // Regex extract
    if (preg_match('/^\[Step (\d+):/', $issue['context'], $m)) {
        $sNum = $m[1];
        $issuesByStep[$sNum] = $issuesByStep[$sNum] ?? [];
        $issuesByStep[$sNum][] = $issue;
    } else {
        // Step 0 or unknown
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
    }
    // simple mapping
}

$pageTitle = "Journey Report: " . htmlspecialchars($journey['name']);
include 'includes/header.php';
?>

<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="mb-0"><?= htmlspecialchars($journey['name']) ?></h1>
            <p class="text-muted">Last Scanned: <?= $lastScan ?></p>
        </div>
        <div>
            <a href="journeys.php?site_id=<?= $site_id ?>" class="btn btn-outline-secondary">Back</a>
            <!-- Download JSON -->
            <a href="data:text/json;charset=utf-8,<?= rawurlencode(json_encode($chromeJson, JSON_PRETTY_PRINT)) ?>" 
               download="<?= htmlspecialchars($journey['name']) ?>.json" 
               class="btn btn-outline-primary">
               <i class="bi bi-download"></i> Download for Chrome
            </a>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#replayModal">
                <i class="bi bi-play-circle"></i> Visual Replay
            </button>
        </div>
    </div>

    <!-- Stats -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card text-center text-bg-light">
                <div class="card-body">
                    <h3 class="card-title"><?= $stepCount ?></h3>
                    <p class="card-text">Interaction Steps</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center <?= $totalIssues > 0 ? 'text-bg-warning' : 'text-bg-success' ?>">
                <div class="card-body">
                    <h3 class="card-title"><?= $totalIssues ?></h3>
                    <p class="card-text">Total Issues</p>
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
