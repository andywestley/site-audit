<?php
/**
 * @file index.php
 * @description In-depth viewer for a specific scan result, showing raw logs, step-by-step interaction data, and system metrics for a single job instance.
 * 
 * @package Site Audit\Monitor\Job
 * @author  Site Audit
 */
require_once __DIR__ . '/../../../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../../../db/database.sqlite');
$pdo = $db->getPdo();

$id = $_GET['id'] ?? null;
if (!$id) {
    header("Location: /monitor/");
    exit;
}

// Fetch Job Details
$stmt = $pdo->prepare("
    SELECT sh.*, p.url, p.id as page_id, s.name as site_name, s.id as site_id, p.interactivity_score,
           CASE 
                WHEN p.url LIKE 'JOURNEY:%' THEN COALESCE(uj.name, p.url)
                ELSE p.url 
           END as display_url
    FROM scan_history sh
    LEFT JOIN pages p ON sh.page_id = p.id
    LEFT JOIN sites s ON p.site_id = s.id
    LEFT JOIN user_journeys uj ON p.url LIKE 'JOURNEY:%' AND CAST(SUBSTR(p.url, 9) AS INTEGER) = uj.id
    WHERE sh.id = :id
");
$stmt->execute([':id' => $id]);
$job = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$job) {
    die("Job/Scan history record not found.");
}

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Monitor', 'url' => '/monitor/'],
    ['label' => 'Job #' . $id]
];

require_once __DIR__ . '/../../includes/header.php'; 
?>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0">Scan Job Details #<?= htmlspecialchars($id) ?></h1>
        <a href="/monitor/" class="btn btn-secondary">Back to Monitor</a>
    </div>

    <div class="row">
        <div class="col-md-4">
            <div class="card mb-4">
                <div class="card-header">Job Information</div>
                <div class="card-body">
                    <table class="table table-borderless">
                        <tr>
                            <th style="width: 150px;">Status:</th>
                            <td>
                                <?php if ($job['success']): ?>
                                    <span class="badge bg-success">Success</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Failed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th>Status Code:</th>
                            <td><?= htmlspecialchars($job['status_code'] ?? 'N/A') ?></td>
                        </tr>
                        <tr>
                            <th>Duration:</th>
                            <td><?= number_format(($job['duration_ms'] ?? 0) / 1000, 2) ?> s</td>
                        </tr>
                        <tr>
                            <th>Created At:</th>
                            <td><?= htmlspecialchars($job['created_at']) ?></td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-md-8">
             <div class="card mb-4">
                <div class="card-header">Target Information</div>
                <div class="card-body">
                     <table class="table table-borderless">
                        <tr>
                            <th style="width: 150px;">Site:</th>
                            <td><?= htmlspecialchars($job['site_name'] ?? 'Unknown') ?></td>
                        </tr>
                        <tr>
                            <th>Target URL:</th>
                            <td>
                                <a href="<?= htmlspecialchars($job['url']) ?>" target="_blank" class="text-break">
                                    <?= htmlspecialchars($job['display_url']) ?> <i class="bi bi-box-arrow-up-right small"></i>
                                </a>
                            </td>
                        </tr>
                        <tr>
                            <th>Errors Found:</th>
                            <td><span class="text-danger fw-bold"><?= $job['error_count'] ?? 0 ?></span></td>
                        </tr>
                        <tr>
                            <th>Warnings Found:</th>
                            <td><span class="text-warning fw-bold"><?= $job['warning_count'] ?? 0 ?></span></td>
                        </tr>
                        <tr>
                            <th>Interactivity Score:</th>
                            <td>
                                <?php if ($job['interactivity_score'] !== null): ?>
                                    <span class="badge <?= $job['interactivity_score'] >= 50 ? 'bg-success' : ($job['interactivity_score'] >= 20 ? 'bg-warning text-dark' : 'bg-secondary') ?>">
                                        <?= $job['interactivity_score'] ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted small">N/A</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                         <tr>
                            <th>Page Report:</th>
                            <td>
                                <?php if ($job['page_id']): ?>
                                    <a href="/site/<?= $job['site_id'] ?>/pages/<?= $job['page_id'] ?>/index.php" class="btn btn-sm btn-primary">
                                        View Page Report
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted">Page deleted or not linked</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($job['message'])): ?>
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Log Message / Output</span>
            <button class="btn btn-sm btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('logOutput').innerText).then(() => { const orig = this.innerHTML; this.innerHTML = '<i class=\'bi bi-check2\'></i> Copied!'; setTimeout(() => this.innerHTML = orig, 2000); })"><i class="bi bi-clipboard"></i> Copy</button>
        </div>
        <div class="card-body bg-light">
            <pre id="logOutput" class="mb-0" style="white-space: pre-wrap;"><?= htmlspecialchars($job['message']) ?></pre>
        </div>
    </div>
    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
