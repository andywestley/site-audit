<?php
// public/admin/tabs/storage.php
?>
<div class="tab-pane fade" id="storage" role="tabpanel">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h5>Visual Asset Storage</h5>
            <p class="text-muted small mb-0">Monitor and manage screenshot storage across all sites.</p>
        </div>
        <button class="btn btn-danger btn-sm" onclick="clearAllScreenshots()"><i class="bi bi-trash3-fill me-1"></i> Kill Switch: Delete All</button>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card bg-light border shadow-sm h-100">
                <div class="card-body text-center">
                    <h6 class="text-muted small text-uppercase fw-bold">Total Screenshots</h6>
                    <div class="h2 mb-0" id="globalFileCount">-</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card bg-light border shadow-sm h-100">
                <div class="card-body text-center">
                    <h6 class="text-muted small text-uppercase fw-bold">Disk Usage</h6>
                    <div class="h2 mb-0" id="globalDiskUsage">-</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card bg-light border shadow-sm h-100">
                <div class="card-body">
                    <h6 class="text-muted small text-uppercase fw-bold text-center">System Capacity</h6>
                    <div class="progress mb-2" style="height: 10px;">
                        <div id="diskUsageBar" class="progress-bar bg-primary" role="progressbar" style="width: 0%"></div>
                    </div>
                    <div class="d-flex justify-content-between small text-muted">
                        <span id="diskFree">- free</span>
                        <span id="diskTotal">of -</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border shadow-sm">
        <div class="card-header bg-white">
            <h6 class="mb-0 small fw-bold text-muted text-uppercase">Storage Breakdown by Site</h6>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Site Name</th>
                            <th class="text-center">Journeys</th>
                            <th class="text-center">Pages</th>
                            <th class="text-center">Lighthouse</th>
                            <th class="text-center">Total Files</th>
                            <th class="text-end">Storage Used</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody id="storageTableBody">
                        <tr><td colspan="7" class="text-center py-4 text-muted">Loading stats...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
