<?php
// public/admin/tabs/workers.php
?>
<div class="tab-pane fade" id="workers" role="tabpanel">
    <form method="post">
        <input type="hidden" name="action" value="workers">
        <h5>Worker Orchestration</h5>
        <p class="text-muted small">Configure concurrency limits for scanners and exporters. These are global limits across the system.</p>

        <div class="row mb-4">
            <div class="col-md-6 mb-3">
                <label class="form-label fw-bold small text-uppercase">Node Executable Path</label>
                <input type="text" name="node_binary_path" class="form-control" placeholder="e.g. /usr/bin/node" value="<?= htmlspecialchars($settings['node_binary_path'] ?? '') ?>">
                <div class="form-text extra-small">Specify full path if 'node' command is not in path.</div>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label fw-bold small text-uppercase">PHP Executable Path</label>
                <input type="text" name="php_binary_path" class="form-control" placeholder="e.g. /usr/bin/php" value="<?= htmlspecialchars($settings['php_binary_path'] ?? '') ?>">
                <div class="form-text extra-small">Required if background scripts fail to launch.</div>
            </div>
        </div>
        
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card bg-light border-0 shadow-sm mb-3">
                    <div class="card-body">
                        <h6 class="fw-bold"><i class="bi bi-search me-2"></i>Scanner Workers</h6>
                        <p class="text-muted extra-small">Handles accessibility and insight scans.</p>
                        <div class="input-group">
                            <span class="input-group-text">Max Instances</span>
                            <input type="number" name="max_scanner_workers" class="form-control" value="<?= $settings['max_scanner_workers'] ?>" min="1" max="20">
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card bg-light border-0 shadow-sm mb-3">
                    <div class="card-body">
                        <h6 class="fw-bold"><i class="bi bi-file-earmark-pdf me-2"></i>Exporter Workers</h6>
                        <p class="text-muted extra-small">Handles report generation and PDF conversion.</p>
                        <div class="input-group">
                            <span class="input-group-text">Max Instances</span>
                            <input type="number" name="max_exporter_workers" class="form-control" value="<?= $settings['max_exporter_workers'] ?>" min="1" max="5">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold small text-uppercase">Batch Limit</label>
                <input type="number" name="worker_limit" class="form-control" value="<?= $settings['worker_limit'] ?>" min="1" max="100">
                <div class="form-text extra-small">Pages per scanner instance.</div>
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold small text-uppercase">Scan Delay (sec)</label>
                <input type="number" name="scan_delay" class="form-control" value="<?= $settings['scan_delay'] ?>" min="0" max="10">
                <div class="form-text extra-small">Pause between pages.</div>
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-bold small text-uppercase">Max Log Size</label>
                <div class="input-group input-group-sm">
                    <input type="number" name="log_max_size" class="form-control" value="<?= $settings['log_max_size'] ?>" min="1" max="100">
                    <span class="input-group-text px-2">MB</span>
                </div>
                <div class="form-text extra-small">Auto-rotate logs at this size.</div>
            </div>
        </div>

        <div class="alert alert-info small d-flex align-items-center">
            <i class="bi bi-info-circle-fill fs-4 me-3"></i>
            <div>
                <strong>Note on Parallelism:</strong> Scanners and Exporters run in separate pools. Increasing these limits requires sufficient server RAM.
            </div>
        </div>

        <button type="submit" class="btn btn-primary">Save Worker Settings</button>
    </form>
</div>
