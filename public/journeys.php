<?php
require_once 'includes/init.php';

use App\JourneyRepository;
use App\Database;
use App\Auth;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$auth = new Auth($db);
$auth->requireLogin();

$repo = new JourneyRepository($db->getPdo());

$site_id = filter_input(INPUT_GET, 'site_id', FILTER_SANITIZE_NUMBER_INT);
if (!$site_id) {
    die("Site ID required");
}

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $repo->delete($_POST['delete_id']);
    header("Location: journeys.php?site_id=$site_id&msg=deleted");
    exit;
}

$journeys = $repo->getAllForSite($site_id);
$pageTitle = "User Journeys";
include 'includes/header.php';
?>

<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1>User Journeys</h1>
        <div>
            <a href="site.php?id=<?= $site_id ?>" class="btn btn-outline-secondary">Back to Site</a>
            <a href="edit_journey.php?site_id=<?= $site_id ?>" class="btn btn-primary">+ New Journey</a>
        </div>
    </div>

    <?php if (empty($journeys)): ?>
        <div class="alert alert-info">
            No journeys recorded yet. Create one to test multi-step flows (e.g., Checkout, Login).
        </div>
    <?php else: ?>
        <div class="card">
            <div class="list-group list-group-flush">
                <?php foreach ($journeys as $j): 
                    $steps = json_decode($j['steps'], true);
                    $stepCount = is_array($steps) ? count($steps) : 0;
                ?>
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="mb-1">
                                <a href="journey_report.php?id=<?= $j['id'] ?>" class="text-decoration-none text-dark"><?= htmlspecialchars($j['name']) ?></a>
                            </h5>
                            <p class="mb-1 text-muted"><?= htmlspecialchars($j['description'] ?? '') ?></p>
                            <small class="text-muted"><?= $stepCount ?> Steps</small>
                        </div>
                        <div>
                            <button class="btn btn-sm btn-success text-white me-1 btn-scan-journey" data-id="<?= $j['id'] ?>"><i class="bi bi-play-fill"></i> Scan Now</button>
                            <!-- Report button removed, click title instead -->
                            <a href="edit_journey.php?id=<?= $j['id'] ?>&site_id=<?= $site_id ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                            <form method="post" class="d-inline" onsubmit="return confirm('Delete this journey?');">
                                <input type="hidden" name="delete_id" value="<?= $j['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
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
