<?php
/**
 * @file monitor_common_layout.php
 * @description Shared layout section for active workers list, queue stats, instance memory, host metrics, and throughput chart.
 */
?>
    <!-- 4-Card Quick Metrics Grid -->
    <div class="row g-3 mb-4">
        <!-- 1. Queue Depth -->
        <div class="col-12 col-sm-6 col-xl-3">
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
        <div class="col-12 col-sm-6 col-xl-3">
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

        <!-- 3. Cron Pulse & Next Spawn Countdown -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card text-white bg-dark shadow-sm h-100 border-secondary">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-uppercase small fw-bold text-warning">Dispatch Schedule</span>
                        <div class="dropdown">
                            <button class="btn btn-link text-warning p-0 text-decoration-none" data-bs-toggle="dropdown" title="Configure schedule interval or set to manual">
                                <i class="bi bi-clock-history fs-5"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end shadow">
                                <li><h6 class="dropdown-header">Cron Schedule Mode</h6></li>
                                <li><a class="dropdown-item" href="javascript:void(0)" onclick="setCronInterval(0)"><i class="bi bi-hand-index me-2"></i>Manual (No cron)</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="javascript:void(0)" onclick="setCronInterval(1)"><i class="bi bi-alarm me-2"></i>Every 1 minute</a></li>
                                <li><a class="dropdown-item" href="javascript:void(0)" onclick="setCronInterval(5)"><i class="bi bi-alarm me-2"></i>Every 5 minutes</a></li>
                                <li><a class="dropdown-item" href="javascript:void(0)" onclick="setCronInterval(10)"><i class="bi bi-alarm me-2"></i>Every 10 minutes</a></li>
                                <li><a class="dropdown-item" href="javascript:void(0)" onclick="setCronInterval(15)"><i class="bi bi-alarm me-2"></i>Every 15 minutes</a></li>
                                <li><a class="dropdown-item" href="javascript:void(0)" onclick="setCronInterval(30)"><i class="bi bi-alarm me-2"></i>Every 30 minutes</a></li>
                                <li><a class="dropdown-item" href="javascript:void(0)" onclick="setCronInterval(60)"><i class="bi bi-alarm me-2"></i>Every 1 hour</a></li>
                            </ul>
                        </div>
                    </div>
                    <div class="d-flex align-items-baseline gap-2 mb-1">
                        <h2 class="display-6 fw-bold mb-0 text-warning" id="cronCountdownDisplay">Manual</h2>
                        <span class="text-white-50 small" id="cronIntervalLabel">On Demand</span>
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

        <!-- 4. Instance RAM & Database -->
        <div class="col-12 col-sm-6 col-xl-3">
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
                <div class="card-header border-secondary py-3 d-flex justify-content-between align-items-center" style="cursor: pointer;" data-bs-toggle="collapse" data-bs-target="#throughputCollapse">
                    <strong>Worker Throughput (Last 7 Days)</strong>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-secondary">Jobs Completed per Hour</span>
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
