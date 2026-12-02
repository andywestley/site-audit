<?php
/**
 * @file index.php
 * @description In-depth viewer for a specific scan result, showing raw logs, step-by-step interaction data, and system metrics for a single job instance.
 * 
 * @package Site Audit\Monitor\Job
 * @author  Site Audit
 */
require_once __DIR__ . '/../../includes/init.php';
use App\Database;
use App\StatsRepository;

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();
$repo = new StatsRepository($db);

$id = $_GET['id'] ?? null;
if (!$id) {
    header("Location: /monitor/");
    exit;
}

// Fetch Job Details
$job = $repo->getJobDetails((int)$id);

if (!$job) {
    abort404("The scan job or worker history record #{$id} could not be found.", "Scan Job Not Found", "bi-cpu");
}

// Parse Scan Results Summary from message if present
$scanSummaryLines = [];
if (!empty($job['message'])) {
    if (preg_match('/={5,}\s*SCAN RESULTS SUMMARY\s*={5,}(.*?)(?:={5,}|$)/s', $job['message'], $m)) {
        $rawSection = trim($m[1]);
        $lines = explode("\n", $rawSection);
        foreach ($lines as $line) {
            $cleaned = trim(preg_replace('/^(\[[\d.]+s\])?\s*(\[System\])?\s*/', '', trim($line)));
            if ($cleaned !== '' && !str_starts_with($cleaned, '----')) {
                $scanSummaryLines[] = $cleaned;
            }
        }
    }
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
                            <td><span class="utc-time" data-utc="<?= htmlspecialchars($job['created_at']) ?>"><?= htmlspecialchars($job['created_at']) ?></span></td>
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
                            <th>Active Errors:</th>
                            <td><span class="text-danger fw-bold"><?= $job['error_count'] ?? 0 ?></span></td>
                        </tr>
                        <tr>
                            <th>Active Warnings:</th>
                            <td><span class="text-warning fw-bold"><?= $job['warning_count'] ?? 0 ?></span></td>
                        </tr>
                        <?php if (!empty($job['remediated_count']) && $job['remediated_count'] > 0): ?>
                        <tr>
                            <th>Remediated / Ignored:</th>
                            <td><span class="badge bg-secondary"><?= (int)$job['remediated_count'] ?> suppressed by rules</span></td>
                        </tr>
                        <?php endif; ?>
                        <?php if (!empty($scanSummaryLines)): ?>
                        <tr>
                            <th class="align-top">Results Breakdown:</th>
                            <td>
                                <div class="p-2 bg-light rounded border">
                                    <ul class="list-unstyled mb-0 small font-monospace">
                                        <?php foreach ($scanSummaryLines as $sLine): ?>
                                            <?php if (str_starts_with($sLine, '• Active Violations:')): ?>
                                                <li class="fw-bold text-dark border-top pt-1 mt-1"><i class="bi bi-shield-exclamation text-danger me-1"></i><?= htmlspecialchars(ltrim($sLine, '• ')) ?></li>
                                            <?php elseif (str_starts_with($sLine, '• Suppressed by Site Rules:')): ?>
                                                <li class="text-muted"><i class="bi bi-shield-check text-success me-1"></i><?= htmlspecialchars(ltrim($sLine, '• ')) ?></li>
                                            <?php else: ?>
                                                <li class="text-secondary"><i class="bi bi-chevron-right small me-1 text-muted"></i><?= htmlspecialchars(ltrim($sLine, '• ')) ?></li>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>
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
