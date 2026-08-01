<?php
/**
 * @file monitor_common_layout.php
 * @description Shared layout section for active workers list, queue stats, system resources, and throughput chart.
 */
?>
    <div class="row mb-4">
        <!-- 1. Active Workers (Full Width) -->
        <div class="col-12 mb-3">
            <div class="card text-white bg-dark mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Active Worker Persistent Instances</span>
                    <div class="d-flex align-items-center gap-3">
                        <a href="/admin_logs.php?log=worker" class="btn btn-sm btn-outline-light" style="font-size: 0.7em;">Logs</a>
                        <button class="btn btn-sm btn-outline-success" onclick="spawnWorker(updateStats)" style="font-size: 0.7em;">Spawn Worker</button>
                        <span id="workerCountBadge" class="badge bg-light text-dark">- / -</span>
                    </div>
                </div>
                <div class="card-body p-0" style="max-height: 400px; overflow-y: auto;">
                    <ul class="list-group list-group-flush" id="activeWorkersList">
                        <li class="list-group-item bg-transparent text-white border-secondary py-3 text-center">Loading workers...</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="row mb-4">
        <!-- 2. Worker Queue Card -->
        <div class="col-12 col-md-6 mb-3">
            <div class="card text-white bg-primary mb-3 h-100">
                <div class="card-header text-center">Queue Depth</div>
                <div class="card-body text-center">
                    <h1 class="card-title display-4" id="queueCount">-</h1>
                    <p class="card-text small">Jobs waiting in database</p>
                </div>
            </div>
        </div>

        <!-- 3. Discovery Crawler Card -->
        <div class="col-12 col-md-6 mb-3">
            <div class="card text-white bg-secondary mb-3 h-100" id="crawlerCard">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Discovery Crawler</span>
                    <a href="/admin_logs.php?log=crawler" class="btn btn-sm btn-light text-dark" style="font-size: 0.7em;">Logs</a>
                </div>
                <div class="card-body text-center">
                    <h1 class="card-title display-4" id="crawlerStatusBadge">Idle</h1>
                    <p class="card-text small" id="crawlerLastActive">Last seen: Never</p>
                </div>
            </div>
        </div>
    </div>

    <!-- System Resources -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-light">
                <div class="card-header py-2 d-flex justify-content-between align-items-center">
                    <strong>System Resources</strong>
                    <div>
                        <button class="btn btn-outline-danger btn-sm me-2" onclick="killWorkers(updateStats)" id="killBtn">Kill All Workers</button>
                        <button class="btn btn-outline-warning btn-sm me-2" onclick="pruneChrome(updateStats)" id="pruneBtn">Prune Chrome</button>
                        <span class="badge bg-secondary" id="sysOs"><?php echo PHP_OS; ?></span>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="row g-0 text-center">
                        <div class="col-6 col-md-3 border-end py-3">
                            <div class="text-muted small mb-1">Load Average</div>
                            <h4 class="mb-0" id="sysLoad">-</h4>
                        </div>
                        <div class="col-6 col-md-3 border-md-end py-3">
                            <div class="text-muted small mb-1">System Memory</div>
                            <h4 class="mb-0" id="sysMem">-</h4>
                        </div>
                        <div class="col-6 col-md-3 border-end py-3">
                            <div class="text-muted small mb-1">Node Processes</div>
                            <h4 class="mb-0" id="sysNode">0</h4>
                        </div>
                        <div class="col-6 col-md-3 py-3" id="chromeProcCard">
                            <div class="text-muted small mb-1" title="Main Browser Processes / Sub-processes (Renderers, GPU, etc)">
                                Chrome Instances <i class="bi bi-info-circle" style="font-size: 0.8em;"></i>
                                <span id="sysChromeOrphans"></span>
                            </div>
                            <h4 class="mb-0" id="sysChrome">0 / 0</h4>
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
