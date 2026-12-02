<?php
/**
 * System Monitoring Dashboard.
 *
 * Background worker monitor dashboard. Tracks queue depth, 
 * worker heartbeats, and system resource usage.
 * 
 * @package Site Audit\UI\Monitor
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
$auth = getAuth();
$auth->requireLogin();

// Simple file-based logging for the monitor page
function monitorLog($message) {
    $logFile = __DIR__ . '/../../logs/monitor.log';
    if (!file_exists(dirname($logFile))) mkdir(dirname($logFile), 0777, true);
    $entry = "[" . date('Y-m-d H:i:s') . "] " . $message . PHP_EOL;
    file_put_contents($logFile, $entry, FILE_APPEND);
}

monitorLog("Monitor page accessed by IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Scan queue monitor']
];

require_once __DIR__ . '/../includes/header.php'; ?>
<script src="/js/monitor_shared.js?v=<?= filemtime(__DIR__ . '/../js/monitor_shared.js') ?>"></script>
<script src="/js/queue_monitor.js?v=<?= filemtime(__DIR__ . '/../js/queue_monitor.js') ?>"></script>

    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm bg-dark text-white">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center">
                        <div class="bg-white bg-opacity-25 rounded-circle p-2 me-3 flex-shrink-0">
                            <i class="bi bi-speedometer2 fs-3"></i>
                        </div>
                        <div>
                            <h2 class="h3 mb-0">Scan queue monitor</h2>
                            <p class="mb-0 opacity-75">Real-time system performance and job queue tracking.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <?php require_once __DIR__ . '/../includes/monitor_nav.php'; ?>
    <?php require_once __DIR__ . '/../includes/monitor_common_layout.php'; ?>




            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div>
                        <span>Worker Queue</span>
                        <span class="badge bg-light text-dark border ms-2" id="queuePageIndicator">Page 1</span>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-2" id="queueBatchIndicator" style="display: none;"></span>
                    </div>
                    <div class="d-flex align-items-center gap-3">
                        <div id="bulkActions" class="d-none">
                            <select id="bulkActionSelect" class="form-select form-select-sm d-inline-block w-auto me-2">
                                <option value="">Bulk Actions...</option>
                                <option value="remove">Remove from Queue</option>
                                <option value="move_to_front">Move to front of queue</option>
                            </select>
                            <button class="btn btn-primary btn-sm" onclick="executeBulkAction()">Apply</button>
                        </div>
                        
                        <div class="d-flex align-items-center gap-2">
                            <span class="small text-muted text-nowrap">Rows:</span>
                            <select class="form-select form-select-sm" style="width: auto;" id="queueLimitSelect" onchange="changeQueueLimit(this.value)">
                                <?php foreach ([10, 25, 50, 100, 250] as $l): ?>
                                    <option value="<?= $l ?>" <?= $l == 50 ? 'selected' : '' ?>><?= $l ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <nav aria-label="Queue navigation">
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item" id="liQueueFirst">
                                    <button class="page-link" onclick="gotoQueuePage(1)">&laquo;&laquo;</button>
                                </li>
                                <li class="page-item" id="liQueuePrev">
                                    <button class="page-link" onclick="changeQueuePage(-1)">&laquo;</button>
                                </li>
                                <li class="page-item" id="liQueueNext">
                                    <button class="page-link" onclick="changeQueuePage(1)">&raquo;</button>
                                </li>
                                <li class="page-item" id="liQueueLast">
                                    <button class="page-link" id="btnQueueLast" onclick="gotoQueuePage('last')">&raquo;&raquo;</button>
                                </li>
                            </ul>
                        </nav>
                    </div>
                </div>
                <div class="card-body">
                        <table class="table table-sm table-striped">
                        <thead>
                            <tr>
                                <th style="width: 40px;"><input type="checkbox" id="selectAllQueue" onclick="toggleSelectAll()"></th>
                                <th>Site</th>
                                <th>Job Target</th>
                                <th>Estimated Completion</th>
                            </tr>
                        </thead>
                        <tbody id="queuedJobsTable">
                            <tr><td colspan="4" class="text-center">Loading...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Recently Completed Jobs (Latest 5)</span>
                    <a href="/monitor/jobs.php" class="btn btn-sm btn-primary">View All Completed Jobs &raquo;</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped table-borderless mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Site/URL</th>
                                    <th>Result</th>
                                    <th>Memory</th>
                                    <th>Duration</th>
                                    <th class="pe-3">Time</th>
                                </tr>
                            </thead>
                            <tbody id="recentJobsTable">
                                <tr><td colspan="5" class="text-center py-3">Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>



<?php require_once __DIR__ . '/../includes/footer.php'; ?>
