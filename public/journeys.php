<?php
/**
 * @file journeys.php
 * @description Management dashboard for site-specific user journeys and interactivity testing profiles.
 * 
 * @package Site Audit\UI
 * @author  Site Audit
 */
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
    $sites = $reportRepo->getAllSites();
    if (!empty($sites)) {
        $site_id = $sites[0]['id'];
    } else {
        $pageTitle = "Journeys";
        include 'includes/header.php';
        echo '<div class="alert alert-info mt-4">No sites found. Please <a href="/add_site.php">add a site</a> first.</div>';
        include 'includes/footer.php';
        exit;
    }
}

$site = $reportRepo->getSite($site_id);
if (!$site) {
    abort404("The site with ID #{$site_id} could not be found.", "Site Not Found", "bi-globe");
}

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $delId = $_POST['delete_id'];
    $repo->delete($delId);
    debugLog("Journey deleted: ID $delId (Site ID: $site_id)");
    header("Location: journeys.php?site_id=$site_id&msg=deleted");
    exit;
}

$journeys = $repo->getAllForSite($site_id);
$pageTitle = "Journeys and interactivity";

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name'], 'url' => "site.php?id=$site_id"],
    ['label' => 'Journeys and interactivity'] // Active
];

include 'includes/header.php';
?>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1><?= htmlspecialchars($site['name']) ?>: Journeys and interactivity</h1>
            <p class="text-muted">Manage recorded user flows for accessibility testing.</p>
        </div>
        <div>
            <a href="site.php?id=<?= $site_id ?>" class="btn btn-outline-secondary me-2">Back to Site</a>
            <a href="/edit_journey.php?site_id=<?= $site_id ?>" class="btn btn-primary">+ New Journey</a>
        </div>
    </div>

    <?php if (empty($journeys)): ?>
        <div class="alert alert-info py-4 text-center">
            <h4 class="alert-heading"><i class="bi bi-diagram-3"></i> No Journeys Yet</h4>
            <p>Journeys and interactivity allow you to test critical flows (like Login, Checkout) step-by-step.</p>
            <a href="/edit_journey.php?site_id=<?= $site_id ?>" class="btn btn-primary mt-2">Create First Journey</a>
        </div>
    <?php else: ?>
        <div class="card shadow-sm">
            <div class="card-body p-0">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 25%;">Journey</th>
                            <th class="text-center">Steps</th>
                            <th class="text-center">Score</th>
                            <th>Issue Breakdown</th>
                            <th>Last Scanned</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($journeys as $j): 
                            $steps = json_decode($j['steps'], true);
                            $stepCount = is_array($steps) ? count($steps) : 0;
                            // Add Load step
                            $displayStepCount = $stepCount + 1;
                            
                            // Fetch Page & Stats
                            // We need to match the journey to a 'page' record to get scan data
                            $pageRepo = new \App\PageRepository($db);
                            $violationRepo = new \App\ViolationRepository($db);
                            
                            $pageId = $pageRepo->getPageIdByUrl((int)$site_id, "JOURNEY:" . $j['id']);
                            $pageRow = $pageId ? $pageRepo->getPage($pageId) : null;

                            $score = '-';
                            $scoreClass = 'text-muted';
                            $scoreBadgeClass = 'bg-light text-muted border';
                            $scoreLabel = 'Pending';
                            $c = ['A'=>0, 'AA'=>0, 'AAA'=>0, 'BP'=>0, '508'=>0, 'Review'=>0, 'Total'=>0];
                            $lastScanned = 'Never';
                            $hasData = false;

                            if ($pageRow) {
                                $lastScanned = !empty($pageRow['last_checked']) ? '<span class="utc-time" data-format="friendly" data-utc="' . htmlspecialchars($pageRow['last_checked']) . '">' . htmlspecialchars(date('M d, H:i', strtotime($pageRow['last_checked']))) . '</span>' : 'Never';
                                $hasData = true;

                                // Get Issues
                                $allIssues = $violationRepo->getIssuesForPage($pageRow['id']);

                                // Calc Score
                                $tagCounts = [];
                                foreach ($allIssues as $i) {
                                    $tags = explode(',', $i['wcag_criteria'] ?? '');
                                    foreach($tags as $t) if(trim($t)) $tagCounts[trim($t)] = ($tagCounts[trim($t)] ?? 0) + 1;
                                }
                                $stats = $reportRepo->calculateScore([
                                    'total_pages' => $stepCount > 0 ? $stepCount : 1,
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
                            <tr>
                                <td>
                                    <h2 class="h5 mb-0">
                                        <a href="journey_report.php?id=<?= $j['id'] ?>" class="text-decoration-none text-dark">
                                            <?= htmlspecialchars($j['name']) ?>
                                        </a>
                                    </h2>
                                    <small class="text-muted d-block text-truncate" style="max-width: 300px;">
                                        <?= htmlspecialchars($j['description'] ?? '') ?>
                                    </small>
                                </td>
                                
                                <!-- Steps -->
                                <td class="text-center">
                                    <span class="fw-bold"><?= $displayStepCount ?></span>
                                </td>
                                
                                <!-- Score -->
                                <td class="text-center">
                                    <?php if($hasData): ?>
                                        <div class="d-flex flex-column align-items-center">
                                            <span class="h4 mb-0 fw-bold <?= $scoreClass ?>"><?= $score ?></span>
                                            <span class="badge rounded-pill <?= $scoreBadgeClass ?>" style="font-size: 0.6rem;">
                                                <?= $scoreLabel ?>
                                            </span>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border">Pending</span>
                                    <?php endif; ?>
                                </td>
                                
                                <!-- Breakdown -->
                                <td>
                                    <?php if($hasData): ?>
                                        <div class="d-flex flex-wrap gap-2">
                                            <div class="text-center border rounded px-2 py-1 bg-light">
                                                <div class="small text-muted" style="font-size: 0.65rem;">WCAG A</div>
                                                <div class="fw-bold text-danger" style="font-size: 0.9rem;"><?= $c['A'] ?></div>
                                            </div>
                                            <div class="text-center border rounded px-2 py-1 bg-light">
                                                <div class="small text-muted" style="font-size: 0.65rem;">WCAG AA</div>
                                                <div class="fw-bold text-warning text-dark" style="font-size: 0.9rem;"><?= $c['AA'] ?></div>
                                            </div>
                                            <div class="text-center border rounded px-2 py-1 bg-light">
                                                <div class="small text-muted" style="font-size: 0.65rem;">WCAG AAA</div>
                                                <div class="fw-bold text-primary" style="font-size: 0.9rem;"><?= $c['AAA'] ?></div>
                                            </div>
                                            <div class="text-center border rounded px-2 py-1 bg-light">
                                                <div class="small text-muted" style="font-size: 0.65rem;">508</div>
                                                <div class="fw-bold text-secondary" style="font-size: 0.9rem;"><?= $c['508'] ?></div>
                                            </div>
                                            <div class="text-center border rounded px-2 py-1 bg-light">
                                                <div class="small text-muted" style="font-size: 0.65rem;">Best Prac</div>
                                                <div class="fw-bold text-success" style="font-size: 0.9rem;"><?= $c['BP'] ?></div>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted small">No data yet</span>
                                    <?php endif; ?>
                                </td>

                                <td class="text-muted small">
                                    <?= $lastScanned ?>
                                </td>
                                <td class="text-end">
                                    <div class="dropdown">
                                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-label="Actions for <?= htmlspecialchars($j['name']) ?>">
                                            Actions
                                        </button>
                                        <ul class="dropdown-menu">
                                            <li>
                                                <a class="dropdown-item btn-scan-journey" href="#" data-id="<?= $j['id'] ?>" aria-label="Scan now for <?= htmlspecialchars($j['name']) ?>">
                                                    <i class="bi bi-play-circle me-2"></i> Scan Now
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item" href="journey_report.php?id=<?= $j['id'] ?>" aria-label="View report for <?= htmlspecialchars($j['name']) ?>">
                                                    <i class="bi bi-bar-chart me-2"></i> View Report
                                                </a>
                                            </li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <a class="dropdown-item" href="edit_journey.php?id=<?= $j['id'] ?>&site_id=<?= $site_id ?>" aria-label="Edit <?= htmlspecialchars($j['name']) ?>">
                                                    <i class="bi bi-pencil me-2"></i> Edit
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item text-danger" href="#" aria-label="Delete <?= htmlspecialchars($j['name']) ?>" onclick="if(confirm('Delete journey?')) { var f = document.createElement('form'); f.method='POST'; f.innerHTML='<input type=hidden name=delete_id value=<?= $j['id'] ?>>'; document.body.appendChild(f); f.submit(); return false; }">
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

        fetch('/api/queue_scan.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ journey_id: id })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if (typeof window.showToast !== 'undefined') window.showToast('Journey queued successfully!', 'success');
                location.reload();
            } else {
                if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + (data.error || 'Unknown error'), 'danger');
            }
            this.disabled = false;
            this.innerHTML = origText;
        })
        .catch(err => {
            if (typeof window.Logger !== 'undefined') window.Logger.error('Journey action failed', { error: err.message });
            if (typeof window.showToast !== 'undefined') window.showToast('Request failed. See logs for details.', 'danger');
            this.disabled = false;
            this.innerHTML = origText;
        });
    });
});
</script>
