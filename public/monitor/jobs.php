<?php
/**
 * Completed Jobs History.
 *
 * Historical log of completed scans. Provides filtering, sorting, 
 * and database pruning tools for job history.
 * 
 * @package Site Audit\UI\Monitor
 * @author  Site Audit
 */
require_once __DIR__ . '/../../vendor/autoload.php';

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Scan queue monitor', 'url' => '/monitor/index.php'],
    ['label' => 'Completed Jobs']
];

require_once __DIR__ . '/../includes/header.php'; ?>

    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm bg-dark text-white">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div class="d-flex align-items-center">
                            <div class="bg-white bg-opacity-25 rounded-circle p-2 me-3 flex-shrink-0">
                                <i class="bi bi-clock-history fs-3"></i>
                            </div>
                            <div>
                                <h2 class="h3 mb-0">Completed Jobs History</h2>
                                <p class="mb-0 opacity-75">Historical log of all processed scans and their outcomes.</p>
                            </div>
                        </div>
                        <a href="/monitor/index.php" class="btn btn-outline-light btn-sm ms-auto ms-md-0">
                            <i class="bi bi-arrow-left me-1"></i> Back to Monitor
                        </a>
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

    <!-- Worker Throughput (Hourly / 7 Days) -->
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
                        <div class="p-3" style="padding-left: 45px !important;">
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

    <!-- Main Jobs Table -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span>Completed Jobs History</span>
                        <span class="badge bg-light text-dark border" id="pageIndicator">Page 1</span>
                        <span class="text-muted small ms-2" id="totalCountIndicator">0 total</span>
                    </div>
                    
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        
                        <!-- Filters -->
                        <div class="d-flex align-items-center gap-2">
                            <select id="filterSuccess" class="form-select form-select-sm w-auto" onchange="applyFilters()">
                                <option value="">All Results</option>
                                <option value="1">Success</option>
                                <option value="0">Failed</option>
                            </select>
                        </div>

                        <!-- Management Actions -->
                        <div class="d-flex align-items-center gap-2 border-start ps-3">
                            <div id="bulkActions" class="d-none me-2">
                                <button class="btn btn-outline-danger btn-sm" onclick="deleteSelected()">
                                    <i class="bi bi-trash"></i> Delete Selected (<span id="selectedCount">0</span>)
                                </button>
                            </div>
                            
                            <div class="dropdown">
                                <button class="btn btn-outline-warning btn-sm dropdown-toggle" type="button" id="pruneDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="bi bi-eraser"></i> Prune DB
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="pruneDropdown">
                                    <li><a class="dropdown-item text-danger" href="#" onclick="pruneJobs(7); return false;">Older than 7 days</a></li>
                                    <li><a class="dropdown-item text-danger" href="#" onclick="pruneJobs(30); return false;">Older than 30 days</a></li>
                                    <li><a class="dropdown-item text-danger" href="#" onclick="pruneJobs(90); return false;">Older than 90 days</a></li>
                                </ul>
                            </div>
                        </div>

                        <!-- Pagination Controls -->
                        <div class="d-flex align-items-center gap-2 border-start ps-3">
                            <select class="form-select form-select-sm w-auto" id="limitSelect" onchange="changeLimit(this.value)">
                                <option value="25">25 / page</option>
                                <option value="50" selected>50 / page</option>
                                <option value="100">100 / page</option>
                                <option value="250">250 / page</option>
                            </select>

                            <nav aria-label="Page navigation">
                                <ul class="pagination pagination-sm mb-0">
                                    <li class="page-item" id="liFirst">
                                        <button class="page-link" onclick="gotoPage(1)">&laquo;&laquo;</button>
                                    </li>
                                    <li class="page-item" id="liPrev">
                                        <button class="page-link" onclick="changePage(-1)">&laquo;</button>
                                    </li>
                                    <li class="page-item" id="liNext">
                                        <button class="page-link" onclick="changePage(1)">&raquo;</button>
                                    </li>
                                    <li class="page-item" id="liLast">
                                        <button class="page-link" onclick="gotoPage('last')">&raquo;&raquo;</button>
                                    </li>
                                </ul>
                            </nav>
                        </div>
                        
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 40px;" class="ps-3"><input type="checkbox" id="selectAll" onclick="toggleSelectAll()"></th>
                                    <th><a href="#" class="text-dark text-decoration-none sort-link" data-sort="site_name">Site <i class="bi bi-arrow-down-up small text-muted"></i></a></th>
                                    <th><a href="#" class="text-dark text-decoration-none sort-link" data-sort="url">URL/Journey <i class="bi bi-arrow-down-up small text-muted"></i></a></th>
                                    <th><a href="#" class="text-dark text-decoration-none sort-link" data-sort="success">Result <i class="bi bi-arrow-down-up small text-muted"></i></a></th>
                                    <th>Memory</th>
                                    <th><a href="#" class="text-dark text-decoration-none sort-link" data-sort="duration_ms">Duration <i class="bi bi-arrow-down-up small text-muted"></i></a></th>
                                    <th class="pe-3"><a href="#" class="text-dark text-decoration-none sort-link" data-sort="created_at">Time <i class="bi bi-arrow-down-up small text-muted"></i></a></th>
                                </tr>
                            </thead>
                            <tbody id="jobsTableBody">
                                <tr><td colspan="7" class="text-center py-4">Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Shared logic from index.php
        function formatStatusTime(timestamp) {
            if (!timestamp || timestamp == 0) return 'Never';
            const now = Math.floor(Date.now() / 1000);
            const diff = now - timestamp;
            if (diff < 0) return 'Just now';
            if (diff < 60) return diff + 's ago';
            if (diff < 3600) return Math.floor(diff / 60) + 'm ago';
            if (diff < 172800) return Math.floor(diff / 3600) + 'h ago';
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
                        updateSharedStats(); // Refresh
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
                        updateSharedStats();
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

        function updateSharedStats() {
            fetch(`/api/worker_stats.php`)
                .then(response => response.json())
                .then(data => {
                    const now = Math.floor(Date.now() / 1000);

                    // Queue Count
                    document.getElementById('queueCount').innerText = data.queued;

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
                        cLastEl.innerText = 'Last seen: ' + formatStatusTime(lastActive);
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
                            orphanEl.innerHTML = `<span class="badge bg-danger pulse-red ms-1" title="${stats.chrome_orphans} Orphaned Chrome processes detected (No parent worker)">${stats.chrome_orphans} Orphans</span>`;
                        } else {
                            orphanEl.innerHTML = '';
                        }
                        
                        // Show warning colors if procs too high
                        const chromeCard = document.getElementById('chromeProcCard');
                        chromeCard.classList.remove('bg-info', 'bg-danger', 'bg-secondary');
                        if (stats.chrome_procs > 20) {
                            chromeCard.classList.add('bg-danger');
                        } else if (stats.chrome_procs > 5) {
                            chromeCard.classList.add('bg-info');
                        } else {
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
                        document.getElementById('scaleMax').innerText = maxJpm.toFixed(1);
                        document.getElementById('scaleMid').innerText = (maxJpm / 2).toFixed(2);

                        chartEl.innerHTML = stats.map(s => {
                            const jpm = parseFloat(s.jobs_per_min || 0);
                            const height = Math.max((jpm / maxJpm) * 100, 2); // Min 2% height
                            const time = s.hour_time.split(' ')[1].substring(0, 5);
                            const date = s.hour_time.split(' ')[0].substring(5); // MM-DD
                            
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
                        if (stats.length >= 2) {
                            const first = stats[0].hour_time.split(' ')[0].substring(5);
                            const last = stats[stats.length - 1].hour_time.split(' ')[0].substring(5);
                            labelsEl.innerHTML = `<span>${first}</span><span>${last} (Current)</span>`;
                        }
                    } else if (data.performance_stats) {
                        document.getElementById('performanceChart').innerHTML = '<div class="text-white-50 small w-100 text-center py-4">No performance history recorded yet.</div>';
                    }
                })
                .catch(err => {
                    if (typeof window.Logger !== 'undefined') window.Logger.error('Failed to poll shared status', { error: err.message });
                });
        }

        updateSharedStats();
        setInterval(updateSharedStats, 2000);
    </script>

    <!-- Detailed Table Logic Script -->
    <script>
        // Table State
        let currentPage = 1;
        let limit = 50;
        let sortField = 'created_at';
        let sortDir = 'DESC';
        let totalPages = 1;
        let selectedIds = new Set();
        let isSelectionActive = false;

        // Fetch Data
        function loadTableData() {
            if (isSelectionActive) return; // Prevent refresh if selecting

            const successFilter = document.getElementById('filterSuccess').value;
            const params = new URLSearchParams({
                page: currentPage,
                limit: limit,
                sort: sortField,
                dir: sortDir,
                success: successFilter
            });

            fetch('/api/jobs_list.php?' + params.toString())
                .then(res => res.json())
                .then(data => {
                    if (!data.success) {
                        if (typeof window.showToast !== 'undefined') window.showToast('Failed to load data: ' + data.error, 'danger');
                        return;
                    }
                    renderTable(data.data);
                    updatePagination(data.pagination);
                })
                .catch(err => {
                    if (typeof window.Logger !== 'undefined') window.Logger.error('Table load error', { error: err.message });
                });
        }

        function renderTable(jobs) {
            const tbody = document.getElementById('jobsTableBody');
            
            if (jobs.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">No jobs found matching criteria.</td></tr>';
                return;
            }

            tbody.innerHTML = jobs.map(job => {
                const label = formatDisplayUrl(job.display_url || job.url);
                
                let memLabel = '<span class="text-muted">-</span>';
                const match = job.message ? job.message.match(/\[Mem:\s*([\d.]+)\s*MB\]/i) : null;
                if (match) memLabel = `${match[1]} MB`;

                return `
                    <tr>
                        <td class="ps-3"><input type="checkbox" class="row-check form-check-input" value="${job.id}" onclick="toggleRow('${job.id}')"></td>
                        <td class="align-middle"><small>${job.site_name}</small></td>
                        <td class="align-middle text-wrap">
                            <a href="${job.link_url}" class="fw-medium text-decoration-none text-break" title="${job.url}">${label}</a>
                        </td>
                        <td class="align-middle">
                            ${job.success == 1 
                                ? '<span class="badge bg-success">Success</span>' 
                                : '<span class="badge bg-danger">Failed</span>'
                            }
                        </td>
                        <td class="align-middle">${memLabel}</td>
                        <td class="align-middle"><small class="text-muted">${job.duration}</small></td>
                        <td class="align-middle pe-3"><small class="text-nowrap">${job.created_at}</small></td>
                    </tr>
                `;
            }).join('');
            
            // Reapply existing selection state
            document.querySelectorAll('.row-check').forEach(cb => {
                if(selectedIds.has(cb.value)) cb.checked = true;
            });
            updateBulkUI();
        }

        // Pagination
        function updatePagination(pg) {
            totalPages = pg.total_pages || 1;
            document.getElementById('pageIndicator').innerText = `Page ${pg.current_page} of ${totalPages}`;
            document.getElementById('totalCountIndicator').innerText = `${pg.total_items} total`;

            document.getElementById('liFirst').classList.toggle('disabled', pg.current_page <= 1);
            document.getElementById('liPrev').classList.toggle('disabled', pg.current_page <= 1);
            document.getElementById('liNext').classList.toggle('disabled', pg.current_page >= totalPages);
            document.getElementById('liLast').classList.toggle('disabled', pg.current_page >= totalPages);
        }

        function changePage(delta) {
            currentPage += delta;
            if (currentPage < 1) currentPage = 1;
            if (currentPage > totalPages) currentPage = totalPages;
            clearSelection();
            loadTableData();
        }

        function gotoPage(page) {
            if (page === 'last') currentPage = totalPages;
            else currentPage = parseInt(page);
            clearSelection();
            loadTableData();
        }

        function changeLimit(newLimit) {
            limit = parseInt(newLimit);
            currentPage = 1;
            clearSelection();
            loadTableData();
        }

        function applyFilters() {
            currentPage = 1;
            clearSelection();
            loadTableData();
        }

        // Sorting
        document.querySelectorAll('.sort-link').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                const field = this.dataset.sort;
                
                // Reset icons
                document.querySelectorAll('.sort-link i').forEach(i => {
                    i.className = 'bi bi-arrow-down-up small text-muted';
                });

                if (sortField === field) {
                    sortDir = sortDir === 'ASC' ? 'DESC' : 'ASC';
                } else {
                    sortField = field;
                    sortDir = 'DESC'; // Default to newest first for history
                }

                // Update current icon
                const icon = this.querySelector('i');
                icon.className = sortDir === 'ASC' ? 'bi bi-arrow-up text-primary' : 'bi bi-arrow-down text-primary';

                currentPage = 1;
                clearSelection();
                loadTableData();
            });
        });

        // Selection & Bulk Actions
        function toggleSelectAll() {
            const master = document.getElementById('selectAll');
            const checkboxes = document.querySelectorAll('.row-check');
            
            checkboxes.forEach(cb => {
                cb.checked = master.checked;
                if (master.checked) selectedIds.add(cb.value);
                else selectedIds.delete(cb.value);
            });
            updateBulkUI();
        }

        function toggleRow(id) {
            const cb = document.querySelector(`.row-check[value="${id}"]`);
            if (cb.checked) selectedIds.add(id);
            else selectedIds.delete(id);
            
            // Check master if all are checked
            const checkboxes = document.querySelectorAll('.row-check');
            const allChecked = Array.from(checkboxes).every(c => c.checked);
            document.getElementById('selectAll').checked = allChecked && checkboxes.length > 0;
            
            updateBulkUI();
        }

        function clearSelection() {
            selectedIds.clear();
            document.getElementById('selectAll').checked = false;
            updateBulkUI();
        }

        function updateBulkUI() {
            isSelectionActive = selectedIds.size > 0;
            const bulkDiv = document.getElementById('bulkActions');
            const countSpan = document.getElementById('selectedCount');
            
            if (selectedIds.size > 0) {
                bulkDiv.classList.remove('d-none');
                countSpan.innerText = selectedIds.size;
            } else {
                bulkDiv.classList.add('d-none');
            }
        }

        function deleteSelected() {
            if (!confirm(`Are you sure you want to delete ${selectedIds.size} completed jobs from history?`)) return;

            fetch('/api/jobs_manage.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    action: 'delete',
                    ids: Array.from(selectedIds)
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    clearSelection();
                    loadTableData(); // Refresh immediately
                } else {
                    if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
                }
            })
            .catch(err => { if (typeof window.showToast !== 'undefined') window.showToast('Failed: ' + err, 'danger'); });
        }

        function pruneJobs(days) {
            if (!confirm(`Are you sure you want to delete ALL jobs older than ${days} days from history?`)) return;

            // Calculate date YYYY-MM-DD HH:MM:SS
            const d = new Date();
            d.setDate(d.getDate() - days);
            const dateStr = d.toISOString().slice(0, 19).replace('T', ' ');

            fetch('/api/jobs_manage.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    action: 'prune',
                    date: dateStr
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (typeof window.showToast !== 'undefined') window.showToast(data.message, 'success');
                    clearSelection();
                    currentPage = 1;
                    loadTableData();
                } else {
                    if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
                }
            })
            .catch(err => { if (typeof window.showToast !== 'undefined') window.showToast('Failed: ' + err, 'danger'); });
        }

        // Initialize table
        document.addEventListener('DOMContentLoaded', () => {
            loadTableData();
            // Start silent polling for table updates if not selecting
            setInterval(() => {
                if (!isSelectionActive) loadTableData();
            }, 5000);
        });

    </script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
