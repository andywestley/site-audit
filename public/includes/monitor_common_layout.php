<?php
/**
 * @file monitor_common_layout.php
 * @description Shared layout section for active workers list, queue stats, instance memory, host metrics, and throughput chart.
 */
?>
    <!-- Maintenance Window Active Banner -->
    <div id="maintenanceAlertBanner" class="alert alert-warning border border-warning shadow-sm d-none flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div class="d-flex align-items-center gap-3">

            <i class="bi bi-shield-lock-fill fs-2 text-warning flex-shrink-0"></i>
            <div>
                <div class="fw-bold fs-6 mb-0" id="maintenanceAlertTitle"><i class="bi bi-pause-circle-fill me-1"></i> Protected Maintenance Window Active</div>
                <div class="small text-muted mb-0" id="maintenanceAlertDesc">Worker queues are intentionally paused to protect system backups and prevent VPS overload. Scans will automatically resume when the maintenance window concludes.</div>
            </div>
        </div>
        <div class="flex-shrink-0">
            <span class="badge bg-dark text-warning border border-warning px-3 py-2 fs-6" id="maintenanceResumeBadge">Resumes at --:--</span>
        </div>
    </div>

    <!-- 5-Card Quick Metrics Grid -->
    <div class="row g-3 mb-4 row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xl-5">

        <!-- 1. Queue Depth -->
        <div class="col">
            <div class="card text-white bg-primary shadow-sm h-100">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase small fw-bold opacity-75">Queue Depth</span>
                        <i class="bi bi-stack fs-4 opacity-75"></i>
                    </div>
                    <h2 class="display-6 fw-bold mb-1" id="queueCount">-</h2>
                    <div class="small opacity-75" id="queueSubText">Pending scan jobs</div>
                </div>
            </div>
        </div>

        <!-- 2. Active Workers -->
        <div class="col">
            <div class="card text-white bg-dark shadow-sm h-100 border-secondary">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase small fw-bold text-info">Instance Workers</span>
                        <i class="bi bi-cpu fs-4 text-info"></i>
                    </div>
                    <div class="d-flex align-items-baseline gap-2 mb-1">
                        <h2 class="display-6 fw-bold mb-0 text-white" id="workerCountDisplay">-</h2>
                        <span class="text-white-50 small" id="workerLimitDisplay">/ - max</span>
                    </div>
                    <div class="d-flex align-items-center justify-content-between mt-2">
                        <span class="small text-white-50 text-truncate me-1" id="workerSubText">Concurrency</span>
                        <button class="btn btn-xs btn-outline-info py-0 px-2 rounded-pill flex-shrink-0" id="btnScaleWorker" onclick="spawnWorker(updateStats)" title="Scale up concurrency by launching an additional worker" style="font-size: 0.75rem;">
                            <i class="bi bi-plus-lg me-1"></i>Add Worker
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Worker Dispatch / Cron Schedule -->
        <div class="col">
            <div class="card text-white bg-dark shadow-sm h-100 border-secondary">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase small fw-bold text-warning" id="cronHeaderTitle">Worker Dispatch</span>
                        <i class="bi bi-clock-history fs-4 text-warning"></i>
                    </div>
                    <div class="d-flex align-items-baseline gap-2 mb-1">
                        <h2 class="display-6 fw-bold mb-0 text-warning" id="cronMainDisplay">Manual</h2>
                        <span class="text-white-50 small" id="cronSubDisplay">On Demand</span>
                    </div>
                    <div class="d-flex align-items-center justify-content-between mt-2">
                        <span class="small text-white-50" id="cronLastRunLabel">Last: -</span>
                        <button class="btn btn-xs btn-outline-warning py-0 px-2 rounded-pill" onclick="spawnWorker(updateStats)" title="Start a worker batch immediately" style="font-size: 0.75rem;">
                            <i class="bi bi-play-fill me-1"></i>Run Now
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. Active Velocity & Tuning -->
        <div class="col">
            <div class="card text-white bg-dark shadow-sm h-100 border-secondary position-relative">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase small fw-bold text-warning">Active Velocity</span>
                        <i class="bi bi-speedometer2 fs-4 text-warning"></i>
                    </div>
                    <div class="d-flex align-items-baseline gap-2 mb-1">
                        <h2 class="display-6 fw-bold mb-0 text-white" id="cardActiveThroughput">-</h2>
                        <span class="text-white-50 small" id="cardActiveUnit">jobs/min</span>
                    </div>
                    <div class="d-flex align-items-center justify-content-between mt-2">
                        <span class="small text-white-50 text-truncate me-1" id="cardActiveDutyCycle">~--% duty cycle</span>
                        <button type="button" class="btn btn-xs btn-outline-warning py-0 px-2 rounded-pill flex-shrink-0" data-bs-toggle="modal" data-bs-target="#scannerOptimizationModal" title="Tune Batch Size and Cron Schedule to eliminate idle gaps" style="font-size: 0.75rem;">
                            <i class="bi bi-sliders me-1"></i>Tune Batch
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 5. Instance RAM & Database -->
        <div class="col">
            <div class="card text-white bg-dark shadow-sm h-100 border-secondary">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase small fw-bold text-success">Instance Footprint</span>
                        <i class="bi bi-hdd-network fs-4 text-success"></i>
                    </div>
                    <div class="d-flex align-items-baseline gap-2 mb-1">
                        <h2 class="display-6 fw-bold mb-0 text-success" id="instanceRamDisplay">0 MB</h2>
                        <span class="text-white-50 small">Worker RAM</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center small text-white-50 mt-2">
                        <span>DB: <strong class="text-white" id="instanceDbSize">-</strong></span>
                        <span>Chrome: <strong class="text-white" id="instanceChromeCount">0</strong></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Active Worker Instances (Full Width) -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card text-white bg-dark border-secondary shadow-sm">
                <div class="card-header border-secondary d-flex justify-content-between align-items-center py-2">
                    <div class="d-flex align-items-center gap-2">
                        <strong class="text-light">Active Instance Worker Processes</strong>
                        <span id="workerCountBadge" class="badge bg-secondary">- / -</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <a href="/admin_logs.php?log=worker" class="btn btn-sm btn-outline-light" style="font-size: 0.75rem;">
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
                        <strong>Host Server &amp; Resource Controls</strong>
                        <span class="badge bg-secondary" id="sysOs"><?php echo PHP_OS; ?></span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button class="btn btn-outline-danger btn-sm" onclick="killWorkers(updateStats)" id="killBtn" title="Kill only workers and child processes spawned by this specific app instance">
                            <i class="bi bi-stop-circle me-1"></i>Kill Instance Workers
                        </button>
                        <button class="btn btn-outline-warning btn-sm" onclick="pruneChrome(updateStats)" id="pruneBtn" title="Prune orphaned Chrome processes belonging to this instance">
                            <i class="bi bi-eraser me-1"></i>Prune Instance Chrome
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="row g-0 text-center">
                        <div class="col-6 col-md-3 border-end py-3">
                            <div class="text-muted small mb-1">Host Load Average</div>
                            <h5 class="mb-0 fw-bold" id="sysLoad">-</h5>
                        </div>
                        <div class="col-6 col-md-3 border-md-end py-3">
                            <div class="text-muted small mb-1">Host System Memory</div>
                            <h5 class="mb-0 fw-bold" id="sysMem">-</h5>
                        </div>
                        <div class="col-6 col-md-3 border-end py-3">
                            <div class="text-muted small mb-1">Server Node Processes</div>
                            <h5 class="mb-0 fw-bold" id="sysNode">0</h5>
                        </div>
                        <div class="col-6 col-md-3 py-3" id="chromeProcCard">
                            <div class="text-muted small mb-1">
                                Server Chrome Procs
                                <span id="sysChromeOrphans"></span>
                            </div>
                            <h5 class="mb-0 fw-bold" id="sysChrome">0</h5>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Worker Throughput (Last 7 Days) -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-dark text-white border-0 shadow-sm">
                <div class="card-header border-secondary py-3 d-flex justify-content-between align-items-center flex-wrap gap-2" style="cursor: pointer;" data-bs-toggle="collapse" data-bs-target="#throughputCollapse">
                    <div class="d-flex align-items-center gap-2">
                        <strong>Worker Throughput (Last 7 Days)</strong>
                        <span class="badge bg-secondary">Jobs Completed per Hour</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-warning py-1 px-2" onclick="event.stopPropagation();" data-bs-toggle="modal" data-bs-target="#scannerOptimizationModal" title="Analyze Active Scanner Velocity & Optimize Batch Schedule">
                            <i class="bi bi-speedometer2 me-1"></i>Active Velocity &amp; Tuning
                        </button>
                        <i class="bi bi-chevron-down"></i>
                    </div>
                </div>
                <div id="throughputCollapse" class="collapse show">
                    <div class="card-body p-3">
                        <div style="height: 160px; position: relative;">
                            <canvas id="throughputChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scanner Velocity & Schedule Optimizer Modal -->
    <?php require_once __DIR__ . '/scanner_optimization_modal.php'; ?>
