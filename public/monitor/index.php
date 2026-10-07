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
require_once __DIR__ . '/../includes/init.php';
$auth = getAuth();
$auth->requireLogin();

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
<script src="/js/monitor_shared.js?v=<?= filemtime(__DIR__ . '/../js/monitor_shared.js') ?>"></script>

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
    
    <?php require_once __DIR__ . '/../includes/monitor_nav.php'; ?>
    <?php require_once __DIR__ . '/../includes/monitor_common_layout.php'; ?>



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

        function updateStats() {
            // Pause updates if user is selecting items to prevent UI jumping
            if (isSelectionActive) return;

            fetch(`/api/worker_stats.php?q_page=${currentQueuePage}&q_limit=${currentQueueLimit}`)
                .then(response => response.json())
                .then(data => {
                    // Update common dashboard components
                    updateCommonStats(data);

                    const now = Math.floor(Date.now() / 1000);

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

                    // Recent Jobs
                    const tableBody = document.getElementById('recentJobsTable');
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
                                            const match = job.message ? job.message.match(/Mem:\s*([\d.]+)\s*MB/i) : null;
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
                })
                .catch(err => {
                    if (typeof window.Logger !== 'undefined') window.Logger.error('Failed to poll status', {error: err.toString()});
                });
        }

        // Initial call and poll every 2 seconds
        updateStats();
        setInterval(updateStats, 2000);
    </script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
