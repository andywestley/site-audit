<?php
/**
 * Export Worker Monitoring Dashboard.
 *
 * Dedicated dashboard for tracking document export jobs and worker status.
 * Standardized with the scan queue monitor layout and host telemetry.
 * 
 * @package Site Audit\UI\Monitor
 * @author  Site Audit
 */
require_once __DIR__ . '/../includes/init.php';
use App\Database;

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Scan queue monitor', 'url' => '/monitor/index.php'],
    ['label' => 'Export Monitor']
];

require_once __DIR__ . '/../includes/header.php'; ?>

    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm bg-dark text-white">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center">
                        <div class="bg-white bg-opacity-25 rounded-circle p-2 me-3 flex-shrink-0">
                            <i class="bi bi-file-earmark-pdf fs-3"></i>
                        </div>
                        <div>
                            <h2 class="h3 mb-0">Export Worker Monitor</h2>
                            <p class="mb-0 opacity-75">Tracking document generation, PDF conversion, and Word exports.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <?php require_once __DIR__ . '/../includes/monitor_nav.php'; ?>

    <!-- Maintenance Window Active Banner -->
    <div id="maintenanceAlertBanner" class="alert alert-warning border border-warning shadow-sm d-none flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div class="d-flex align-items-center gap-3">

            <i class="bi bi-shield-lock-fill fs-2 text-warning flex-shrink-0"></i>
            <div>
                <div class="fw-bold fs-6 mb-0" id="maintenanceAlertTitle"><i class="bi bi-pause-circle-fill me-1"></i> Protected Maintenance Window Active</div>
                <div class="small text-muted mb-0" id="maintenanceAlertDesc">Export generation queues are intentionally paused to protect system backups and prevent VPS overload. Processing will automatically resume when the maintenance window concludes.</div>
            </div>
        </div>
        <div class="flex-shrink-0">
            <span class="badge bg-dark text-warning border border-warning px-3 py-2 fs-6" id="maintenanceResumeBadge">Resumes at --:--</span>
        </div>
    </div>

    <!-- 4-Card Quick Metrics Grid (Standardized with Queue Monitor) -->
    <div class="row g-3 mb-4">

        <!-- 1. Queue Depth -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card text-white bg-primary shadow-sm h-100">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase small fw-bold opacity-75">Queue Depth</span>
                        <i class="bi bi-stack fs-4 opacity-75"></i>
                    </div>
                    <h2 class="display-6 fw-bold mb-1" id="exportQueueCount">-</h2>
                    <div class="small opacity-75" id="queueSubText">Pending export jobs</div>
                </div>
            </div>
        </div>

        <!-- 2. Active Exporters -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card text-white bg-dark shadow-sm h-100 border-secondary">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase small fw-bold text-info">Export Workers</span>
                        <i class="bi bi-cpu fs-4 text-info"></i>
                    </div>
                    <div class="d-flex align-items-baseline gap-2 mb-1">
                        <h2 class="display-6 fw-bold mb-0 text-white" id="workerCountDisplay">-</h2>
                        <span class="text-white-50 small" id="workerLimitDisplay">/ - max</span>
                    </div>
                    <div class="d-flex align-items-center justify-content-between mt-2">
                        <span class="small text-white-50 text-truncate me-1">Concurrency</span>
                        <button class="btn btn-xs btn-outline-info py-0 px-2 rounded-pill flex-shrink-0" onclick="ExportMonitor.spawnWorker()" title="Launch an additional export worker" style="font-size: 0.75rem;">
                            <i class="bi bi-plus-lg me-1"></i>Add Exporter
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Worker Dispatch / Cron Schedule -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card text-white bg-dark shadow-sm h-100 border-secondary">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase small fw-bold text-warning">Worker Dispatch</span>
                        <i class="bi bi-clock-history fs-4 text-warning"></i>
                    </div>
                    <div class="d-flex align-items-baseline gap-2 mb-1">
                        <h2 class="display-6 fw-bold mb-0 text-warning" id="cronMainDisplay">Active</h2>
                        <span class="text-white-50 small" id="cronSubDisplay">On Demand</span>
                    </div>
                    <div class="d-flex align-items-center justify-content-between mt-2">
                        <span class="small text-white-50" id="cronLastRunLabel">Heartbeat: -</span>
                        <button class="btn btn-xs btn-outline-warning py-0 px-2 rounded-pill" onclick="ExportMonitor.spawnWorker()" title="Start an export batch immediately" style="font-size: 0.75rem;">
                            <i class="bi bi-play-fill me-1"></i>Run Now
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. Export RAM & Storage Footprint -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card text-white bg-dark shadow-sm h-100 border-secondary">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase small fw-bold text-success">Instance Footprint</span>
                        <i class="bi bi-hdd-network fs-4 text-success"></i>
                    </div>
                    <div class="d-flex align-items-baseline gap-2 mb-1">
                        <h2 class="display-6 fw-bold mb-0 text-success" id="instanceRamDisplay">0 MB</h2>
                        <span class="text-white-50 small">Exporter RAM</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center small text-white-50 mt-2">
                        <span>Reports: <strong class="text-white" id="instanceDiskSize">0 MB</strong></span>
                        <span>Success: <strong class="text-white" id="exportSuccessRate">100%</strong></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Active Export Worker Instances (Full Width) -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card text-white bg-dark border-secondary shadow-sm">
                <div class="card-header border-secondary d-flex justify-content-between align-items-center py-2">
                    <div class="d-flex align-items-center gap-2">
                        <strong class="text-light"><i class="bi bi-cpu me-2"></i>Active Export Worker Instances</strong>
                        <span id="workerCountBadge" class="badge bg-secondary">- / -</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <a href="/admin_logs.php?log=export" class="btn btn-sm btn-outline-light" style="font-size: 0.75rem;">
                            <i class="bi bi-file-text me-1"></i>Logs
                        </a>
                    </div>
                </div>
                <div class="card-body p-0" style="max-height: 380px; overflow-y: auto;">
                    <ul class="list-group list-group-flush" id="activeWorkersList">
                        <li class="list-group-item bg-transparent text-white border-secondary py-3 text-center">Loading workers...</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Host Machine Resources & Instance Controls -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-light border shadow-sm">
                <div class="card-header py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <strong><i class="bi bi-hdd-stack me-2"></i>Host Server &amp; Resource Controls</strong>
                        <span class="badge bg-secondary" id="sysOs"><?php echo PHP_OS; ?></span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button class="btn btn-outline-danger btn-sm" onclick="ExportMonitor.killWorkers()" id="killBtn" title="Kill all active export worker processes">
                            <i class="bi bi-stop-circle me-1"></i>Kill Exporter Workers
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="row g-0 text-center">
                        <div class="col-6 col-md-4 border-end py-3">
                            <div class="text-muted small mb-1">Host Load Average</div>
                            <h5 class="mb-0 fw-bold" id="sysLoad">-</h5>
                        </div>
                        <div class="col-6 col-md-4 border-md-end py-3">
                            <div class="text-muted small mb-1">Host System Memory</div>
                            <h5 class="mb-0 fw-bold" id="sysMem">-</h5>
                        </div>
                        <div class="col-12 col-md-4 py-3">
                            <div class="text-muted small mb-1">Server Node Processes</div>
                            <h5 class="mb-0 fw-bold" id="sysNode">0</h5>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Active & Pending Exports Table -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-list-task me-2"></i>Active &amp; Pending Exports</h5>
                    <div class="badge bg-light text-dark border" id="pendingJobCount">0 Jobs</div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Site</th>
                                    <th>Type / Format</th>
                                    <th>Status / Progress</th>
                                    <th>Created</th>
                                    <th class="text-end pe-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="exportPendingTable">
                                <tr><td colspan="5" class="text-center py-5 text-muted">Loading pending jobs...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recently Completed Exports Table -->
    <div class="row mb-5">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-clock-history me-2"></i>Recently Completed</h5>
                    <button class="btn btn-sm btn-outline-danger" onclick="ExportMonitor.clearAllHistory()">Clear History</button>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Site</th>
                                    <th>Report Details</th>
                                    <th>Result</th>
                                    <th>Completed</th>
                                    <th class="text-end pe-4">Output</th>
                                </tr>
                            </thead>
                            <tbody id="exportHistoryTable">
                                <tr><td colspan="5" class="text-center py-5 text-muted">Loading history...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="/js/export_monitor.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => ExportMonitor.init());
    </script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
