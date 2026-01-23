<?php
require_once 'includes/init.php';

use App\JourneyRepository;
use App\ReportRepository;
use App\Database;
use App\Auth;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$auth = new Auth($db);
$auth->requireLogin();

$repo = new JourneyRepository($db->getPdo());
$reportRepo = new ReportRepository($db);

$site_id = filter_input(INPUT_GET, 'site_id', FILTER_SANITIZE_NUMBER_INT);
if (!$site_id) {
    die("Site ID required");
}

$site = $reportRepo->getSite($site_id);
if (!$site) die("Site not found");

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $delId = $_POST['delete_id'];
    $repo->delete($delId);
    debugLog("Journey deleted: ID $delId (Site ID: $site_id)");
    header("Location: journeys.php?site_id=$site_id&msg=deleted");
    exit;
}

$journeys = $repo->getAllForSite($site_id);
$pageTitle = "User Journeys";

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name'], 'url' => "site.php?id=$site_id"],
    ['label' => 'User Journeys'] // Active
];

include 'includes/header.php';
?>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1><?= htmlspecialchars($site['name']) ?>: User Journeys</h1>
            <p class="text-muted">Manage recorded user flows for accessibility testing.</p>
        </div>
        <div>
            <a href="site.php?id=<?= $site_id ?>" class="btn btn-outline-secondary me-2">Back to Site</a>
            <a href="edit_journey.php?site_id=<?= $site_id ?>" class="btn btn-primary">+ New Journey</a>
        </div>
    </div>

    <?php if (empty($journeys)): ?>
        <div class="alert alert-info py-4 text-center">
            <h4 class="alert-heading"><i class="bi bi-diagram-3"></i> No Journeys Yet</h4>
            <p>User Journeys allow you to test critical flows (like Login, Checkout) step-by-step.</p>
            <a href="edit_journey.php?site_id=<?= $site_id ?>" class="btn btn-primary mt-2">Create First Journey</a>
        </div>
    <?php else: ?>
        <div class="card shadow-sm">
            <div class="card-body p-0">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 30%;">Journey Name</th>
                            <th>Score</th>
                            <th>Issues</th>
                            <th>Steps</th>
                            <th>Last Scanned</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($journeys as $j): 
                            $steps = json_decode($j['steps'], true);
                            $stepCount = is_array($steps) ? count($steps) : 0;
                            
                            // Fetch Page & Stats
                            // We need to match the journey to a 'page' record to get scan data
                            $stmtPage = $db->getPdo()->prepare("SELECT id, last_checked FROM pages WHERE url = ? AND site_id = ?");
                            $stmtPage->execute(["JOURNEY:" . $j['id'], $site_id]);
                            $pageRow = $stmtPage->fetch(PDO::FETCH_ASSOC);

                            $score = '-';
                            $issueCount = '-';
                            $stepsWithIssues = 0;
                            $lastScanned = 'Never';
                            $statusBadge = '<span class="badge bg-secondary">New</span>';

                            if ($pageRow) {
                                $lastScanned = $pageRow['last_checked'] ? date('M j, Y H:i', strtotime($pageRow['last_checked'])) : 'Never';
                                
                                // Get Issues
                                $stmtIssues = $db->getPdo()->prepare("SELECT * FROM issues WHERE page_id = ?");
                                $stmtIssues->execute([$pageRow['id']]);
                                $allIssues = $stmtIssues->fetchAll(PDO::FETCH_ASSOC);

                                // Calculate Score (Simplified logic similar to ReportRepository)
                                $totalIssues = count($allIssues);
                                $issueCount = $totalIssues;

                                // Calc Score
                                // Snapshot for simplified score: assume 1 page (the journey)
                                $tagCounts = [];
                                foreach ($allIssues as $i) {
                                    $tags = explode(',', $i['wcag_criteria'] ?? '');
                                    foreach($tags as $t) if(trim($t)) $tagCounts[trim($t)] = ($tagCounts[trim($t)] ?? 0) + 1;
                                }
                                $stats = $reportRepo->calculateScore([
                                    'total_pages' => 1,
                                    'issue_breakdown' => json_encode($tagCounts),
                                    'site_wide_issues' => 0
                                ]);
                                $scoreVal = $stats['score'];
                                $scoreClass = $scoreVal >= 80 ? 'text-success' : ($scoreVal >= 50 ? 'text-warning' : 'text-danger');
                                $score = "<strong class='$scoreClass'>$scoreVal</strong>";

                                // Steps with Issues
                                $affectedSteps = [];
                                foreach ($allIssues as $i) {
                                    if (preg_match('/^\[Step (\d+):/', $i['context'], $m)) {
                                        $affectedSteps[$m[1]] = true;
                                    } else {
                                        $affectedSteps[0] = true; // Step 0 (Load)
                                    }
                                }
                                $stepsWithIssues = count($affectedSteps);
                            }
                        ?>
                            <tr>
                                <td>
                                    <div class="fw-bold">
                                        <a href="journey_report.php?id=<?= $j['id'] ?>" class="text-decoration-none text-dark">
                                            <?= htmlspecialchars($j['name']) ?>
                                        </a>
                                    </div>
                                    <small class="text-muted"><?= htmlspecialchars($j['description'] ?? '') ?></small>
                                </td>
                                <td><?= $score ?></td>
                                <td><?= $issueCount ?></td>
                                <td>
                                    <div class="small">
                                        <div>Tested: <strong><?= $stepCount ?></strong></div>
                                        <div class="text-muted">Issues: <strong><?= $stepsWithIssues ?></strong></div>
                                    </div>
                                </td>
                                <td class="text-muted small">
                                    <?= $lastScanned ?>
                                </td>
                                <td class="text-end">
                                    <div class="dropdown">
                                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                            Actions
                                        </button>
                                        <ul class="dropdown-menu">
                                            <li>
                                                <a class="dropdown-item btn-scan-journey" href="#" data-id="<?= $j['id'] ?>">
                                                    <i class="bi bi-play-circle me-2"></i> Scan Now
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item" href="journey_report.php?id=<?= $j['id'] ?>">
                                                    <i class="bi bi-bar-chart me-2"></i> View Report
                                                </a>
                                            </li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <a class="dropdown-item" href="edit_journey.php?id=<?= $j['id'] ?>&site_id=<?= $site_id ?>">
                                                    <i class="bi bi-pencil me-2"></i> Edit
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item text-danger" href="#" onclick="if(confirm('Delete journey?')) { var f = document.createElement('form'); f.method='POST'; f.innerHTML='<input type=hidden name=delete_id value=<?= $j['id'] ?>>'; document.body.appendChild(f); f.submit(); return false; }">
                                                    <i class="bi bi-trash me-2"></i> Delete
                                                </a>
                                            </li>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>

<script>
document.querySelectorAll('.btn-scan-journey').forEach(btn => {
    btn.addEventListener('click', function() {
        if (!confirm('Queue this journey for immediate scanning?')) return;
        
        const id = this.getAttribute('data-id');
        const origText = this.innerHTML;
        this.disabled = true;
        this.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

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
                alert('Journey queued successfully!');
            } else {
                const errMsg = data.error || 'Unknown error';
                if (window.Logger) window.Logger.error('Journey queue failed', {error: errMsg, journey_id: id});
                alert('Error: ' + errMsg);
            }
            this.disabled = false;
            this.innerHTML = origText;
        })
        .catch(err => {
            if (window.Logger) window.Logger.error('Journey scan request network/parsing error', {error: err.toString(), journey_id: id});
            else console.error(err);
            
            alert('Request failed. See logs for details.');
            this.disabled = false;
            this.innerHTML = origText;
        });
    });
});
</script>
