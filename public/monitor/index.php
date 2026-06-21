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
require_once __DIR__ . '/../../vendor/autoload.php';

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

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
    
    <div class="row mb-4">
        <!-- 1. Active Workers (Full Width) -->
        <div class="col-12 mb-3">
            <div class="card text-white bg-dark mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Active Worker Persistent Instances</span>
                    <div class="d-flex align-items-center gap-3">
                        <a href="/admin_logs.php?log=worker" class="btn btn-sm btn-outline-light" style="font-size: 0.7em;">Logs</a>
                        <button class="btn btn-sm btn-outline-success" onclick="spawnWorker()" style="font-size: 0.7em;">Spawn Worker</button>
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
    
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-light">
                <div class="card-header py-2 d-flex justify-content-between align-items-center">
                    <strong>System Resources</strong>
                    <div>
                        <button class="btn btn-outline-danger btn-sm me-2" onclick="killWorkers()" id="killBtn">Kill All Workers</button>
                        <button class="btn btn-outline-warning btn-sm me-2" onclick="pruneChrome()" id="pruneBtn">Prune Chrome</button>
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

    <!-- 4. Worker Throughput (Hourly / 7 Days) -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-dark text-white border-0 shadow-sm">
                <div class="card-header border-secondary py-2 d-flex justify-content-between align-items-center" style="cursor: pointer;" data-bs-toggle="collapse" data-bs-target="#throughputCollapse">
                    <strong>Worker Throughput (Last 7 Days)</strong>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-secondary">Hourly Avg (Jobs/min)</span>
                        <i class="bi bi-chevron-down"></i>
                    </div>
                </div>
                <div id="throughputCollapse" class="collapse show">
                    <div class="card-body p-0 position-relative">
                        <!-- Y-Axis Scale -->
                        <div id="performanceScale" class="position-absolute start-0 top-0 bottom-0 d-flex flex-column justify-content-between p-2 text-white-50 small opacity-50" style="z-index: 10; pointer-events: none;">
                            <div id="scaleMax">0.5</div>
                            <div id="scaleMid">0.25</div>
                            <div id="scaleZero">0</div>
                        </div>
                        
                        <!-- Chart Area -->
                        <div class="p-3" style="padding-left: 55px !important;">
                            <div id="performanceChart" style="height: 120px; display: flex; align-items: flex-end; gap: 2px;">
                                <div class="text-white-50 small w-100 text-center py-4">Waiting for performance data...</div>
                            </div>
                            <!-- X-Axis Labels -->
                            <div id="performanceLabels" class="d-flex justify-content-between mt-2 pt-2 border-top border-secondary border-opacity-25 text-white-50" style="font-size: 0.65em;">
                                <span>Earlier</span>
                                <span>Recent</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>



            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div>
                        <span>Worker Queue</span>
                        <span class="badge bg-light text-dark border ms-2" id="queuePageIndicator">Page 1</span>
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

    <script>
        let isSelectionActive = false;
        let selectedIds = new Set();
        let currentQueuePage = 1;
        let currentQueueLimit = 50;
        let totalQueuePages = 1;

        function changeQueuePage(delta) {
            currentQueuePage += delta;
            if (currentQueuePage < 1) currentQueuePage = 1;
            if (currentQueuePage > totalQueuePages) currentQueuePage = totalQueuePages;
            updateStats();
        }

        function gotoQueuePage(page) {
            if (page === 'last') currentQueuePage = totalQueuePages;
            else currentQueuePage = parseInt(page);
            updateStats();
        }

        function changeQueueLimit(limit) {
            currentQueueLimit = parseInt(limit);
            currentQueuePage = 1;
            updateStats();
        }

        function toggleSelectAll() {
            const master = document.getElementById('selectAllQueue');
            const checkboxes = document.querySelectorAll('.queue-item-check');
            
            isSelectionActive = master.checked;
            
            checkboxes.forEach(cb => {
                cb.checked = master.checked;
                if (master.checked) selectedIds.add(cb.value);
                else selectedIds.delete(cb.value);
            });
            
            updateBulkUI();
        }

        function toggleItem(id) {
            const cb = document.querySelector(`.queue-item-check[value="${id}"]`);
            if (cb.checked) selectedIds.add(id);
            else selectedIds.delete(id);
            
            isSelectionActive = selectedIds.size > 0;
            updateBulkUI();
        }

        function updateBulkUI() {
            const bulkDiv = document.getElementById('bulkActions');
            if (selectedIds.size > 0) {
                bulkDiv.classList.remove('d-none');
            } else {
                bulkDiv.classList.add('d-none');
            }
        }

        function executeBulkAction() {
            const action = document.getElementById('bulkActionSelect').value;
            if (!action) return;
            
            if (!confirm(`Are you sure you want to ${action} ${selectedIds.size} items?`)) return;

            fetch('/api/queue_manage.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    action: action,
                    ids: Array.from(selectedIds)
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    selectedIds.clear();
                    isSelectionActive = false;
                    updateBulkUI();
                    document.getElementById('selectAllQueue').checked = false;
                    updateStats(); // Force refresh
                } else {
                    if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
                }
            })
            .catch(err => { if (typeof window.showToast !== 'undefined') window.showToast('Failed: ' + err, 'danger'); });
        }

        function spawnWorker() {
            if (!confirm("Launch an additional scanner worker instance? This will increase server load but clear the queue faster.")) return;
            
            fetch('/api/worker_spawn.php', { method: 'POST' })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        if (typeof window.showToast !== 'undefined') window.showToast(data.message, 'success');
                        updateStats();
                    } else {
                        if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
                    }
                })
                .catch(err => { if (typeof window.showToast !== 'undefined') window.showToast('Failed: ' + err, 'danger'); });
        }

        function killWorkers() {
            if (!confirm("CRITICAL: This will kill ALL active worker processes (Node.exe) and reset the worker table. Any running scans will be interrupted. Proceed?")) return;
            
            const btn = document.getElementById('killBtn');
            btn.disabled = true;
            btn.innerText = 'Killing...';

            fetch('/api/system_worker_kill.php', { method: 'POST' })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        if (typeof window.showToast !== 'undefined') window.showToast('Cleanup complete: ' + data.message, 'success');
                        updateStats();
                    } else {
                        if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
                    }
                })
                .catch(err => { if (typeof window.showToast !== 'undefined') window.showToast('Failed: ' + err, 'danger'); })
                .finally(() => {
                    btn.disabled = false;
                    btn.innerText = 'Kill All Workers';
                });
        }

        function pruneChrome() {
            if (!confirm("This will kill ALL Chrome/Chromium processes on the server. If a scan is currently running, it will fail. Proceed?")) return;
            
            const btn = document.getElementById('pruneBtn');
            btn.disabled = true;
            btn.innerText = 'Pruning...';

            fetch('/api/system_cleanup.php', { method: 'POST' })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        if (typeof window.showToast !== 'undefined') window.showToast('Cleanup complete: ' + data.message, 'success');
                        updateStats(); // Refresh
                    } else {
                        if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
                    }
                })
                .catch(err => { if (typeof window.showToast !== 'undefined') window.showToast('Failed: ' + err, 'danger'); })
                .finally(() => {
                    btn.disabled = false;
                    btn.innerText = 'Prune Chrome';
                });
        }

        function formatStatusTime(timestamp) {
            if (!timestamp || timestamp == 0) return 'Never';
            const now = Math.floor(Date.now() / 1000);
            const diff = now - timestamp;
            if (diff < 0) return 'Just now'; // Clock skew
            if (diff < 60) return diff + 's ago';
            if (diff < 3600) return Math.floor(diff / 60) + 'm ago';
            if (diff < 172800) return Math.floor(diff / 3600) + 'h ago'; // Up to 48h
            
            const date = new Date(timestamp * 1000);
            return date.toLocaleDateString([], {month: 'short', day: 'numeric'}) + ' ' + 
                   date.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
        }

        function formatDisplayUrl(url) {
            if (!url) return '-';
            if (url.startsWith('JOURNEY:')) {
                return `<span class="badge bg-info text-dark me-1">Journey</span>${url.replace('JOURNEY: ', '')}`;
            }
            try {
                const urlObj = new URL(url);
                return urlObj.pathname + urlObj.search + urlObj.hash;
            } catch (e) {
                return url; // Fallback for things that aren't full URLs
            }
        }

        function updateStats() {
            // Pause updates if user is selecting items to prevent UI jumping
            if (isSelectionActive) return;

            fetch(`/api/worker_stats.php?q_page=${currentQueuePage}&q_limit=${currentQueueLimit}`)
                .then(response => response.json())
                .then(data => {
                    const now = Math.floor(Date.now() / 1000);

                    // Queue Count
                    document.getElementById('queueCount').innerText = data.queued;

                    // Pagination Logic
                    if (data.queued_pagination) {
                        const pg = data.queued_pagination;
                        totalQueuePages = Math.ceil(pg.total_queued / pg.limit) || 1;
                        document.getElementById('queuePageIndicator').innerText = `Page ${pg.current_page} of ${totalQueuePages}`;

                        // Update Pagination UI
                        document.getElementById('liQueueFirst').classList.toggle('disabled', pg.current_page <= 1);
                        document.getElementById('liQueuePrev').classList.toggle('disabled', pg.current_page <= 1);
                        document.getElementById('liQueueNext').classList.toggle('disabled', pg.current_page >= totalQueuePages);
                        document.getElementById('liQueueLast').classList.toggle('disabled', pg.current_page >= totalQueuePages);
                    }

                    // Queued Pages List
                    const queuedTableBody = document.getElementById('queuedJobsTable');
                    if (!data.queued_list || data.queued_list.length === 0) {
                            queuedTableBody.innerHTML = '<tr><td colspan="4" class="text-center">Queue empty.</td></tr>';
                    } else {
                        // Calculate Average Duration
                        let avgDurationMs = 30000; // Default 30s
                        if (data.recent_jobs && data.recent_jobs.length > 0) {
                            const successfulJobs = data.recent_jobs.filter(j => j.success == 1 && j.duration_ms > 0);
                            if (successfulJobs.length > 0) {
                                const totalMs = successfulJobs.reduce((sum, j) => sum + parseInt(j.duration_ms), 0);
                                avgDurationMs = totalMs / successfulJobs.length;
                            }
                        }
                        const activeWorkersCount = (data.active_workers && data.active_workers.length > 0) ? data.active_workers.length : 0;

                        queuedTableBody.innerHTML = data.queued_list.map((job, index) => {
                            const label = formatDisplayUrl(job.display_url || job.url);
                            
                            let estTimeStr = '<span class="text-muted small">Paused (No workers)</span>';
                            if (activeWorkersCount > 0) {
                                const globalIndex = (data.queued_pagination ? ((data.queued_pagination.current_page - 1) * data.queued_pagination.limit) : 0) + index + 1;
                                const msFromNow = (globalIndex / activeWorkersCount) * avgDurationMs;
                                const estDate = new Date(now * 1000 + msFromNow);
                                
                                if (msFromNow < 3600000) {
                                    const mins = Math.max(1, Math.ceil(msFromNow / 60000));
                                    estTimeStr = `<small class="text-muted" title="Based on ${Math.round(avgDurationMs/1000)}s avg">Ready in ${mins} min${mins !== 1 ? 's' : ''}</small>`;
                                } else {
                                    estTimeStr = `<small class="text-muted" title="Based on ${Math.round(avgDurationMs/1000)}s avg">Ready at ${estDate.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}</small>`;
                                }
                            }
                            
                            return `
                                <tr>
                                    <td><input type="checkbox" class="queue-item-check" value="${job.id}" onclick="toggleItem('${job.id}')"></td>
                                    <td><small>${job.site_name}</small></td>
                                    <td class="text-wrap">
                                        ${job.priority > 0 ? '<span class="badge bg-warning text-dark me-1" title="Prioritized">Priority</span>' : ''}
                                        <a href="${job.link_url || '#'}" title="${job.url}" class="text-break">${label}</a>
                                    </td>
                                    <td>${estTimeStr}</td>
                                </tr>
                            `;
                        }).join('');
                    }

                    // Active Workers (Persistent Instances)
                    const workersList = document.getElementById('activeWorkersList');
                    const workerBadge = document.getElementById('workerCountBadge');
                    
                    workerBadge.innerText = `${data.active_workers.length} / ${data.max_workers}`;
                    
                    if (data.active_workers && data.active_workers.length > 0) {
                        workersList.innerHTML = data.active_workers.map(worker => {
                            const shortId = worker.id.split('-').pop();
                            const lastSeen = formatStatusTime(new Date(worker.last_heartbeat).getTime() / 1000);
                            
                            // Check if this worker is currently processing a job
                            const activeJob = data.active_jobs.find(j => j.worker_id === worker.id);
                            const statusColor = activeJob ? 'text-success' : 'text-white-50';
                            const jobLabel = activeJob ? formatDisplayUrl(activeJob.display_url || activeJob.url) : '<span class="opacity-50">Idle (Polling)</span>';

                            return `
                                <li class="list-group-item bg-transparent text-white border-secondary py-2 px-3">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="text-wrap" style="max-width: 85%;">
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                <small class="text-info fw-bold" style="font-size: 0.75em; letter-spacing: 0.05em;">WORKER #${shortId}</small>
                                                <small class="text-white-50" style="font-size: 0.7em;">${worker.hostname}:${worker.pid}</small>
                                                <small class="badge bg-dark border border-secondary text-white-50 ms-1" style="font-size: 0.65em;" title="Chrome Main / Sub-processes">Chrome: ${worker.chrome_main || 0}/${worker.chrome_child || 0}</small>
                                            </div>
                                            <div class="${statusColor} fw-bold text-break" style="font-size: 1.0em;">${jobLabel}</div>
                                        </div>
                                        <div class="d-flex flex-column align-items-end flex-shrink-0">
                                            <div class="spinner-grow spinner-grow-sm ${activeJob ? 'text-success' : 'text-secondary'} mb-1" role="status" style="width: 0.6rem; height: 0.6rem;"></div>
                                            <small class="text-light opacity-75" style="font-size: 0.7em;">Seen ${lastSeen}</small>
                                        </div>
                                    </div>
                                </li>
                            `;
                        }).join('');
                    } else {
                        workersList.innerHTML = '<li class="list-group-item bg-transparent text-white border-secondary py-4 text-center opacity-50">No active worker processes detected</li>';
                    }

                    // Recent Jobs
                    const tableBody = document.getElementById('recentJobsTable');
                    // Only show the latest 5 here
                    const displayJobs = data.recent_jobs.slice(0, 5);
                    
                    if (displayJobs.length === 0) {
                        tableBody.innerHTML = '<tr><td colspan="5" class="text-center py-3">No recent activity.</td></tr>';
                    } else {
                        tableBody.innerHTML = displayJobs.map(job => {
                            const label = formatDisplayUrl(job.display_url || job.url);

                            return `
                                <tr>
                                    <td class="ps-3 text-wrap">
                                        <small class="d-block text-muted">${job.site_name}</small>
                                        <a href="${job.link_url || '#'}" class="d-block fw-bold text-break">${label}</a>
                                    </td>
                                    <td class="align-middle">
                                        ${job.success == 1 ? 
                                            '<span class="badge bg-success">Scanned</span>' : 
                                            '<span class="badge bg-danger">Failed</span>'
                                        }
                                    </td>
                                    <td class="align-middle">
                                        ${(() => {
                                            const match = job.message ? job.message.match(/\[Mem:\s*([\d.]+)\s*MB\]/i) : null;
                                            return match ? `<span class="badge bg-secondary">${match[1]} MB</span>` : '<span class="text-muted">-</span>';
                                        })()}
                                    </td>
                                    <td class="align-middle"><small class="text-muted">${(job.duration_ms / 1000).toFixed(2)}s</small></td>
                                    <td class="align-middle pe-3"><small>${
                                        (() => {
                                            try {
                                                const d = new Date(job.created_at.replace(' ', 'T') + 'Z');
                                                return d.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit', timeZone: 'Europe/London'});
                                            } catch(e) {
                                                return job.created_at.split(' ')[1];
                                            }
                                        })()
                                    }</small></td>
                                </tr>
                            `;
                        }).join('');
                    }

                    // --- CRAWLER STATUS ---
                    if (data.crawler_status) {
                        const cCardEl = document.getElementById('crawlerCard');
                        const cStatusEl = document.getElementById('crawlerStatusBadge');
                        const cLastEl = document.getElementById('crawlerLastActive');
                        
                        const lastActive = data.crawler_status.last_active ? parseInt(data.crawler_status.last_active) : 0;
                        const isRecentlyActive = (now - lastActive) < 300; // 5 mins

                        // Status Badge - only show Running if recently active log or process found
                        if (data.crawler_status.running && isRecentlyActive) {
                            cStatusEl.innerText = 'Running';
                            cCardEl.classList.remove('bg-secondary');
                            cCardEl.classList.add('bg-success');
                        } else {
                            cStatusEl.innerText = 'Idle';
                            cCardEl.classList.remove('bg-success');
                            cCardEl.classList.add('bg-secondary');
                        }

                        // Last Activity
                        cLastEl.innerText = 'Last activity: ' + formatStatusTime(lastActive);
                    } 

                    // --- SYSTEM STATS ---
                    if (data.system_stats) {
                        const stats = data.system_stats;
                        document.getElementById('sysLoad').innerText = stats.load || 'N/A';
                        document.getElementById('sysMem').innerText = stats.memory || 'N/A';
                        document.getElementById('sysNode').innerText = stats.node_procs;
                        document.getElementById('sysChrome').innerHTML = `${stats.chrome_main || 0} <span class="opacity-50 mx-1" style="font-size: 0.8em;">Main /</span> ${stats.chrome_child || 0} <span class="opacity-50" style="font-size: 0.8em;">Sub</span>`;
                        
                        const orphanEl = document.getElementById('sysChromeOrphans');
                        if (stats.chrome_orphans > 0) {
                            orphanEl.innerHTML = `<span class="badge bg-danger pulse-red" title="${stats.chrome_orphans} Orphaned Chrome processes detected (No parent worker)">${stats.chrome_orphans} Orphans</span>`;
                        } else {
                            orphanEl.innerHTML = '';
                        }
                        
                        // Show warning colors if procs too high
                        const chromeCard = document.getElementById('chromeProcCard');
                        if (stats.chrome_procs > 20) {
                            chromeCard.classList.remove('bg-info', 'bg-secondary');
                            chromeCard.classList.add('bg-danger');
                        } else if (stats.chrome_procs > 5) {
                            chromeCard.classList.remove('bg-secondary', 'bg-danger');
                            chromeCard.classList.add('bg-info');
                        } else {
                            chromeCard.classList.remove('bg-info', 'bg-danger');
                            chromeCard.classList.add('bg-secondary');
                        }
                    }

                    // --- PERFORMANCE STATS ---
                    if (data.performance_stats && data.performance_stats.length > 0) {
                        const chartEl = document.getElementById('performanceChart');
                        const labelsEl = document.getElementById('performanceLabels');
                        const stats = data.performance_stats;
                        
                        // Find max for scaling
                        const maxJpm = Math.max(...stats.map(s => parseFloat(s.jobs_per_min || 0)), 0.1);
                        
                        // Update scale labels
                        document.getElementById('scaleMax').innerText = maxJpm.toFixed(1) + ' j/m';
                        document.getElementById('scaleMid').innerText = (maxJpm / 2).toFixed(2) + ' j/m';

                        chartEl.innerHTML = stats.map(s => {
                            const jpm = parseFloat(s.jobs_per_min || 0);
                            const height = Math.max((jpm / maxJpm) * 100, 2); // Min 2% height
                            
                            // Safe date parsing for cross browser
                            const dateStr = s.hour_time.replace(/-/g, '/');
                            const dateObj = new Date(dateStr);
                            const time = dateObj.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
                            const date = dateObj.toLocaleDateString([], {month: 'short', day: 'numeric'});
                            
                            let color = 'bg-primary';
                            if (jpm > (maxJpm * 0.75)) color = 'bg-success';
                            if (jpm < 0.05 && jpm > 0) color = 'bg-warning';

                            return `
                                <div class="flex-grow-1 ${color} opacity-75 chart-bar" 
                                     style="height: ${height}%; min-width: 4px; transition: height 0.3s;" 
                                     title="${date} ${time}: ${jpm.toFixed(2)} jobs/min (${s.job_count} total)">
                                </div>
                            `;
                        }).join('');

                        // Update X-Axis labels (start, mid, end)
                        if (stats.length > 0) {
                            let lastDate = '';
                            const days = [];
                            stats.forEach(s => {
                                const dateStr = s.hour_time.replace(/-/g, '/');
                                const dateObj = new Date(dateStr);
                                const shortDate = dateObj.toLocaleDateString([], {month: 'short', day: 'numeric'});
                                if (shortDate !== lastDate) {
                                    days.push(shortDate);
                                    lastDate = shortDate;
                                }
                            });
                            
                            // Show max 7 labels, evenly distributed
                            const step = Math.max(1, Math.floor(days.length / 7));
                            const displayDays = days.filter((d, i) => i % step === 0 || i === days.length - 1);
                            
                            labelsEl.innerHTML = displayDays.map((d, i) => {
                                // Add "Current" to the last element
                                const isLast = i === displayDays.length - 1;
                                return `<span>${d}${isLast ? ' (Current)' : ''}</span>`;
                            }).join('');
                        }
                    } else if (data.performance_stats) {
                        document.getElementById('performanceChart').innerHTML = '<div class="text-white-50 small w-100 text-center py-4">No performance history recorded yet.</div>';
                    }
                })
                .catch(err => {
                    if (typeof window.Logger !== 'undefined') window.Logger.error('Failed to poll status', {error: err.toString()});
                    
                    const statusEl = document.getElementById('workerStatus');
                    if(statusEl) {
                         statusEl.innerText = 'Error';
                         statusEl.title = err.toString();
                    }
                });
        }

        // Initial call and poll every 2 seconds
        updateStats();
        setInterval(updateStats, 2000);
    </script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
