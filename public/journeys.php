<?php
require_once 'includes/init.php';

use App\JourneyRepository;
use App\Database;

// Auth Check
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$db = new Database(__DIR__ . '/../db/database.sqlite');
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
                            <h5 class="mb-1"><?= htmlspecialchars($j['name']) ?></h5>
                            <p class="mb-1 text-muted"><?= htmlspecialchars($j['description'] ?? '') ?></p>
                            <small class="text-muted"><?= $stepCount ?> Steps</small>
                        </div>
                        <div>
                            <a href="journey_report.php?id=<?= $j['id'] ?>" class="btn btn-sm btn-info text-white me-1">Report</a>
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
