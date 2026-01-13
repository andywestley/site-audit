<?php require_once __DIR__ . '/../vendor/autoload.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Worker Monitor - Accessibility Analyser</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .status-card { transition: all 0.3s ease; }
        .blink { animation: blinker 1.5s linear infinite; }
        @keyframes blinker { 50% { opacity: 0.5; } }
    </style>
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="/">Accessibility Analyser</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link active" href="monitor.php">Monitor</a>
                <a class="nav-link" href="settings.php">Settings</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h2 class="mb-4">Background Worker Monitor</h2>
        
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card text-white bg-info mb-3">
                    <div class="card-header">Worker Status</div>
                    <div class="card-body">
                        <h1 class="card-title" id="workerStatus">-</h1>
                        <p class="card-text" id="workerLastRun">Last seen: Never</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card text-white bg-primary mb-3">
                    <div class="card-header">Queued Jobs</div>
                    <div class="card-body">
                        <h1 class="card-title display-4" id="queueCount">-</h1>
                        <p class="card-text">Pages waiting to be scanned</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card text-white bg-success mb-3">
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

        <div class="row">
            <div class="col-md-6">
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
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header">Recently Completed Jobs</div>
                    <div class="card-body">
                        <table class="table table-sm table-striped">
                            <thead>
                                <tr>
                                    <th>Site/URL</th>
                                    <th>Result</th>
                                    <th>Time</th>
                                </tr>
                            </thead>
                            <tbody id="recentJobsTable">
                                <tr><td colspan="3" class="text-center">Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/logger.js"></script>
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
                        lastRunEl.innerText = 'Run worker.php to start.';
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
                                <td class="text-truncate" style="max-width: 250px;"><a href="${job.url}" target="_blank" title="${job.url}">${job.url}</a></td>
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
                                <strong>URL:</strong> <a href="${data.current_job.url}" target="_blank" class="text-white">${data.current_job.url}</a>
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
                        tableBody.innerHTML = '<tr><td colspan="3" class="text-center">No recent activity.</td></tr>';
                    } else {
                        tableBody.innerHTML = data.recent_jobs.map(job => `
                            <tr>
                                <td>
                                    <small class="d-block text-muted">${job.site_name}</small>
                                    <a href="page.php?id=${job.page_id}" class="text-truncate d-block fw-bold" style="max-width: 200px;">${job.url}</a>
                                </td>
                                <td>
                                    ${job.success == 1 ? 
                                        '<span class="badge bg-success">Scanned</span>' : 
                                        '<span class="badge bg-danger">Failed</span>'
                                    }
                                    <small class="d-block text-muted">${job.duration_ms}ms</small>
                                </td>
                                <td><small>${job.created_at.split(' ')[1]}</small></td>
                            </tr>
                        `).join('');
                    }
                })
                .catch(err => {
                    console.error('Failed to poll status', err);
                    if (window.Logger) window.Logger.error('Failed to poll status', {error: err.toString()});
                });
        }

        // Initial call and poll every 2 seconds
        updateStats();
        setInterval(updateStats, 2000);
    </script>
</body>
</html>
