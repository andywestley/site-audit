<?php
/**
 * Export Worker Monitoring Dashboard.
 *
 * Dedicated dashboard for tracking document export jobs and worker status.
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

    <div class="row mb-4">
        <!-- 1. Active Workers (Full Width) -->
        <div class="col-12 mb-3">
            <div class="card text-white bg-dark mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Active Export Worker Instances</span>
                    <div class="d-flex align-items-center gap-3">
                        <a href="/admin_logs.php?log=export" class="btn btn-sm btn-outline-light" style="font-size: 0.7em;">Logs</a>
                        <button class="btn btn-sm btn-outline-success" onclick="ExportMonitor.spawnWorker()" style="font-size: 0.7em;">Spawn Worker</button>
                        <span id="workerCountBadge" class="badge bg-light text-dark">- / -</span>
                    </div>
                </div>
                <div class="card-body p-0" style="max-height: 300px; overflow-y: auto;">
                    <ul class="list-group list-group-flush" id="activeWorkersList">
                        <li class="list-group-item bg-transparent text-white border-secondary py-3 text-center">Loading workers...</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="row mb-4">
        <!-- 2. Queue Depth Card -->
        <div class="col-md-6 mb-3 mx-auto">
            <div class="card text-white bg-primary mb-3 h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Queue Depth</span>
                    <button class="btn btn-outline-light btn-sm" onclick="ExportMonitor.killWorkers()" id="killBtn" style="font-size: 0.7em;">Kill All Exporters</button>
                </div>
                <div class="card-body text-center">
                    <h1 class="card-title display-4" id="exportQueueCount">-</h1>
                    <p class="card-text small">Jobs waiting in database</p>
                </div>
            </div>
        </div>
    </div>

    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-list-task me-2"></i>Active & Pending Exports</h5>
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

    <div class="row">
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
