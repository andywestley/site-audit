<?php
require_once __DIR__ . '/../vendor/autoload.php';

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Simple file-based logging for the monitor page
function monitorLog($message) {
    $logFile = __DIR__ . '/../logs/monitor.log';
    if (!file_exists(dirname($logFile))) mkdir(dirname($logFile), 0777, true);
    $entry = "[" . date('Y-m-d H:i:s') . "] " . $message . PHP_EOL;
    file_put_contents($logFile, $entry, FILE_APPEND);
}

monitorLog("Monitor page accessed by IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));

require_once __DIR__ . '/includes/header.php'; ?>

    <h2 class="mb-4">Background Worker Monitor</h2>
    
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card text-white bg-info mb-3 h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Worker Status</span>
                    <a href="admin_logs.php" class="btn btn-sm btn-light text-dark" style="font-size: 0.7em;">Logs</a>
                </div>
                <div class="card-body">
                    <h1 class="card-title" id="workerStatus">-</h1>
                    <p class="card-text" id="workerLastRun">Last seen: Never</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card text-white bg-primary mb-3 h-100">
                <div class="card-header">Queued Jobs</div>
                <div class="card-body">
                    <h1 class="card-title display-4" id="queueCount">-</h1>
                    <p class="card-text">Pages waiting to be scanned</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card text-white bg-success mb-3 h-100">
                <div class="card-header">Active Job</div>
                <div class="card-body">
                    <div id="activeJobContent">
                        <h5 class="card-title">Idle</h5>
                        <p class="card-text">No page is currently being processed.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Discovery Crawler Monitor -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-info">
                <div class="card-header d-flex justify-content-between align-items-center bg-light">
                    <h5 class="mb-0"><i class="bi bi-robot me-2"></i>Discovery Crawler (Manual / Fallback)</h5>
                    <div>
                        <span id="crawlerStatusBadge" class="badge bg-secondary me-2">Idle</span>
                        <a href="api/debug_logs.php?action=read&file=cli_debug.txt" target="_blank" class="btn btn-sm btn-outline-dark"><i class="bi bi-file-text me-1"></i>View Full Log</a>
                    </div>
                </div>
                <div class="card-body bg-dark text-white font-monospace p-3" style="max-height: 200px; overflow-y: auto;">
                    <div id="crawlerLogPreview" class="small">Waiting for log data...</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card mb-4">
                <div class="card-header">Queued Pages (Next 50)</div>
                <div class="card-body">
                        <table class="table table-sm table-striped">
                        <thead>
                            <tr>
                                <th>Site</th>
                                <th>URL</th>
                            </tr>
                        </thead>
                        <tbody id="queuedJobsTable">
                            <tr><td colspan="2" class="text-center">Loading...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card mb-4">
                <div class="card-header">Recently Completed Jobs</div>
                <div class="card-body">
                    <table class="table table-sm table-striped">
                        <thead>
                            <tr>
                                <th>Site/URL</th>
                                <th>Result</th>
                                <th>Duration</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody id="recentJobsTable">
                            <tr><td colspan="4" class="text-center">Loading...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        function updateStats() {
            fetch('api/worker_stats.php')
                .then(response => response.json())
                .then(data => {
                    // Worker Status
                    const now = Math.floor(Date.now() / 1000);
                    const lastRun = data.worker_last_run ? parseInt(data.worker_last_run) : 0;
                    const diff = now - lastRun;
                    
                    const statusEl = document.getElementById('workerStatus');
                    const lastRunEl = document.getElementById('workerLastRun');
                    
                    if (lastRun === 0) {
                        statusEl.innerText = 'Unknown';
                        statusEl.parentElement.parentElement.classList.remove('bg-success', 'bg-danger', 'bg-info');
                        statusEl.parentElement.parentElement.classList.add('bg-secondary');
                        lastRunEl.innerText = "Run 'npm run worker' to start.";
                    } else if (diff < 90) { // Active within last 90s
                        statusEl.innerText = 'Online';
                        statusEl.parentElement.parentElement.classList.remove('bg-secondary', 'bg-danger', 'bg-info');
                        statusEl.parentElement.parentElement.classList.add('bg-success');
                        lastRunEl.innerText = 'Last seen: ' + diff + 's ago';
                    } else {
                        statusEl.innerText = 'Offline';
                        statusEl.parentElement.parentElement.classList.remove('bg-secondary', 'bg-success', 'bg-info');
                        statusEl.parentElement.parentElement.classList.add('bg-danger');
                        lastRunEl.innerText = 'Last seen: ' + diff + 's ago';
                    }

                    // Queue Count
                    document.getElementById('queueCount').innerText = data.queued;

                    // Queued Pages List
                    const queuedTableBody = document.getElementById('queuedJobsTable');
                    if (data.queued_list.length === 0) {
                            queuedTableBody.innerHTML = '<tr><td colspan="2" class="text-center">Queue empty.</td></tr>';
                    } else {
                        queuedTableBody.innerHTML = data.queued_list.map(job => `
                            <tr>
                                <td><small>${job.site_name}</small></td>
                                <td><a href="${job.url}" target="_blank" title="${job.url}">${job.url}</a></td>
                            </tr>
                        `).join('');
                    }

                    // Active Job
                    const activeContainer = document.getElementById('activeJobContent');
                    if (data.current_job) {
                        activeContainer.innerHTML = `
                            <h5 class="card-title blink">Processing...</h5>
                            <p class="card-text">
                                <strong>Site:</strong> ${data.current_job.site_name}<br>
                                <strong>URL:</strong> <a href="page_history.php?id=${data.current_job.page_id}" class="text-white">${data.current_job.url}</a>
                            </p>
                        `;
                    } else {
                        activeContainer.innerHTML = `
                            <h5 class="card-title">Idle</h5>
                            <p class="card-text">No page is currently being processed.</p>
                        `;
                    }

                    // Recent Jobs
                    const tableBody = document.getElementById('recentJobsTable');
                    if (data.recent_jobs.length === 0) {
                        tableBody.innerHTML = '<tr><td colspan="4" class="text-center">No recent activity.</td></tr>';
                    } else {
                        tableBody.innerHTML = data.recent_jobs.map(job => `
                            <tr>
                                <td>
                                    <small class="d-block text-muted">${job.site_name}</small>
                                    <a href="page_history.php?id=${job.page_id}" class="text-truncate d-block fw-bold">${job.url}</a>
                                </td>
                                <td>
                                    ${job.success == 1 ? 
                                        '<span class="badge bg-success">Scanned</span>' : 
                                        '<span class="badge bg-danger">Failed</span>'
                                    }
                                </td>
                                <td><small class="text-muted">${job.duration_ms}ms</small></td>
                                <td><small>${job.created_at.split(' ')[1]}</small></td>
                            </tr>
                        `).join('');
                    }

                    // --- CRAWLER STATUS ---
                    if (data.crawler_status) {
                        const cStatusEl = document.getElementById('crawlerStatusBadge');
                        const cLogEl = document.getElementById('crawlerLogPreview');
                        
                        // Status Badge
                        if (data.crawler_status.running) {
                            cStatusEl.innerText = 'Running';
                            cStatusEl.classList.replace('bg-secondary', 'bg-success');
                            cStatusEl.classList.add('blink'); 
                        } else {
                            cStatusEl.innerText = 'Idle';
                            cStatusEl.classList.replace('bg-success', 'bg-secondary');
                            cStatusEl.classList.remove('blink');
                        }

                        // Log Tail
                        if (data.crawler_status.log_tail && data.crawler_status.log_tail.length > 0) {
                            cLogEl.innerText = data.crawler_status.log_tail.join('');
                            // Auto-scroll to bottom
                            cLogEl.parentElement.scrollTop = cLogEl.parentElement.scrollHeight;
                        } else if (!data.crawler_status.log_file_exists) {
                            cLogEl.innerText = "Log file not found (no activity yet).";
                        } else {
                            cLogEl.innerText = "No recent log activity.";
                        }
                    } 
                })
                .catch(err => {
                    if (window.Logger) window.Logger.error('Failed to poll status', {error: err.toString()});
                    else console.error('Failed to poll status', err); // Fallback
                    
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

<?php require_once __DIR__ . '/includes/footer.php'; ?>
