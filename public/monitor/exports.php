<?php
/**
 * Export Worker Monitoring Dashboard.
 *
 * Dedicated dashboard for tracking document export jobs and worker status.
 * 
 * @package FourCore\UI\Monitor
 * @author  FourCore
 */
require_once __DIR__ . '/../../vendor/autoload.php';

use App\Database;

$db = new Database(__DIR__ . '/../../db/database.sqlite');

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'System Monitor', 'url' => '/monitor/index.php'],
    ['label' => 'Export Monitor']
];

require_once __DIR__ . '/../includes/header.php'; ?>

    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm bg-primary text-white">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center">
                        <div class="bg-white bg-opacity-25 rounded-circle p-2 me-3">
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
    
    <div class="row mb-4">
        <!-- 1. Exporter Status -->
        <div class="col-md-4 mb-3">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-cpu me-2"></i>Worker Instance</h5>
                </div>
                <div class="card-body" id="exporterStatusContainer">
                    <div class="text-center py-4 text-muted">
                        <div class="spinner-border spinner-border-sm me-2" role="status"></div>
                        Checking worker...
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Queue Depth -->
        <div class="col-md-4 mb-3">
            <div class="card h-100 border-0 shadow-sm bg-dark text-white">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="text-uppercase opacity-50 small fw-bold mb-2">Queue Depth</h6>
                    <h1 class="display-4 fw-bold mb-0" id="exportQueueCount">-</h1>
                    <p class="small opacity-75 mb-0">Jobs waiting for pickup</p>
                </div>
            </div>
        </div>

        <!-- 3. Success Rate (Calculated from last 50) -->
        <div class="col-md-4 mb-3">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body text-center d-flex flex-column justify-content-center">
                    <h6 class="text-uppercase text-muted small fw-bold mb-2">Job Success Rate</h6>
                    <h1 class="display-4 fw-bold mb-0" id="exportSuccessRate">-</h1>
                    <p class="small text-muted mb-0">Last 50 attempts</p>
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
