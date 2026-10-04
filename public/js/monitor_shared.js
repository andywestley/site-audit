/**
 * @file monitor_shared.js
 * @description Shared JavaScript functions and state management for worker monitoring dashboards.
 */

let throughputChartInstance = null;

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
        return url;
    }
}

function killWorkers(callback) {
    if (!confirm("CRITICAL: This will kill ALL active worker processes (Node.exe) and reset the worker table. Any running scans will be interrupted. Proceed?")) return;
    
    const btn = document.getElementById('killBtn');
    if (btn) {
        btn.disabled = true;
        btn.innerText = 'Killing...';
    }

    fetch('/api/system_worker_kill.php', { method: 'POST' })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if (typeof window.showToast !== 'undefined') window.showToast('Cleanup complete: ' + data.message, 'success');
                if (callback) callback();
            } else {
                if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
            }
        })
        .catch(err => { if (typeof window.showToast !== 'undefined') window.showToast('Failed: ' + err, 'danger'); })
        .finally(() => {
            if (btn) {
                btn.disabled = false;
                btn.innerText = 'Kill All Workers';
            }
        });
}

function pruneChrome(callback) {
    if (!confirm("This will kill ALL Chrome/Chromium processes on the server. If a scan is currently running, it will fail. Proceed?")) return;
    
    const btn = document.getElementById('pruneBtn');
    if (btn) {
        btn.disabled = true;
        btn.innerText = 'Pruning...';
    }

    fetch('/api/system_cleanup.php', { method: 'POST' })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if (typeof window.showToast !== 'undefined') window.showToast('Cleanup complete: ' + data.message, 'success');
                if (callback) callback();
            } else {
                if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
            }
        })
        .catch(err => { if (typeof window.showToast !== 'undefined') window.showToast('Failed: ' + err, 'danger'); })
        .finally(() => {
            if (btn) {
                btn.disabled = false;
                btn.innerText = 'Prune Chrome';
            }
        });
}

function spawnWorker(callback) {
    if (!confirm("Launch an additional scanner worker instance? This will increase server load but clear the queue faster.")) return;
    
    fetch('/api/worker_spawn.php', { method: 'POST' })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if (typeof window.showToast !== 'undefined') window.showToast(data.message, 'success');
                if (typeof updateStats === 'function') {
                    updateStats();
                    setTimeout(updateStats, 1500);
                    setTimeout(updateStats, 3500);
                } else if (callback) {
                    callback();
                }
            } else {
                if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
            }
        })
        .catch(err => { if (typeof window.showToast !== 'undefined') window.showToast('Failed: ' + err, 'danger'); });
}

function renderThroughputChart(labels, jobCounts, errorCounts) {
    const canvas = document.getElementById('throughputChart');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    
    if (throughputChartInstance) {
        throughputChartInstance.data.labels = labels;
        throughputChartInstance.data.datasets[0].data = jobCounts;
        throughputChartInstance.data.datasets[1].data = errorCounts;
        throughputChartInstance.update('none');
        return;
    }

    throughputChartInstance = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Jobs Completed',
                    data: jobCounts,
                    backgroundColor: 'rgba(13, 110, 253, 0.65)',
                    borderColor: '#0d6efd',
                    borderWidth: 1,
                    borderRadius: 4
                },
                {
                    label: 'Errors',
                    data: errorCounts,
                    backgroundColor: 'rgba(220, 53, 69, 0.65)',
                    borderColor: '#dc3545',
                    borderWidth: 1,
                    borderRadius: 4
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                x: {
                    grid: { display: false },
                    ticks: {
                        color: 'rgba(255,255,255,0.7)',
                        font: { size: 9 },
                        autoSkip: false,
                        maxRotation: 45,
                        minRotation: 45
                    }
                },
                y: {
                    grid: { color: 'rgba(255,255,255,0.05)' },
                    ticks: {
                        color: 'rgba(255,255,255,0.5)',
                        font: { size: 9 },
                        precision: 0
                    },
                    beginAtZero: true
                }
            },
            plugins: {
                legend: {
                    display: true,
                    position: 'bottom',
                    labels: {
                        color: 'rgba(255,255,255,0.7)',
                        font: { size: 10 }
                    }
                },
                tooltip: {
                    mode: 'index',
                    intersect: false,
                    backgroundColor: 'rgba(33, 37, 41, 0.95)',
                    titleColor: '#fff',
                    bodyColor: '#ccc',
                    borderColor: 'rgba(255,255,255,0.15)',
                    borderWidth: 1
                }
            }
        }
    });
}

function updateCommonStats(data) {
    const now = Math.floor(Date.now() / 1000);

    // Queue Count
    const queueCountEl = document.getElementById('queueCount');
    if (queueCountEl) queueCountEl.innerText = data.queued;

    // Active Workers
    const workersList = document.getElementById('activeWorkersList');
    const workerBadge = document.getElementById('workerCountBadge');
    if (workerBadge) workerBadge.innerText = `${data.active_workers.length} / ${data.max_workers}`;
    
    if (workersList) {
        if (data.active_workers && data.active_workers.length > 0) {
            workersList.innerHTML = data.active_workers.map(worker => {
                const shortId = worker.id.split('-').pop();
                const lastSeen = formatStatusTime(new Date(worker.last_heartbeat).getTime() / 1000);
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
    }

    // Crawler Status
    if (data.crawler_status) {
        const cCardEl = document.getElementById('crawlerCard');
        const cStatusEl = document.getElementById('crawlerStatusBadge');
        const cLastEl = document.getElementById('crawlerLastActive');
        
        if (cCardEl && cStatusEl && cLastEl) {
            const lastActive = data.crawler_status.last_active ? parseInt(data.crawler_status.last_active) : 0;
            const isRecentlyActive = (now - lastActive) < 300;

            if (data.crawler_status.running && isRecentlyActive) {
                cStatusEl.innerText = 'Running';
                cCardEl.classList.remove('bg-secondary');
                cCardEl.classList.add('bg-success');
            } else {
                cStatusEl.innerText = 'Idle';
                cCardEl.classList.remove('bg-success');
                cCardEl.classList.add('bg-secondary');
            }
            cLastEl.innerText = 'Last seen: ' + formatStatusTime(lastActive);
        }
    }

    // System Stats
    if (data.system_stats) {
        const stats = data.system_stats;
        const loadEl = document.getElementById('sysLoad');
        const memEl = document.getElementById('sysMem');
        const nodeEl = document.getElementById('sysNode');
        const chromeEl = document.getElementById('sysChrome');
        const orphanEl = document.getElementById('sysChromeOrphans');

        if (loadEl) loadEl.innerText = stats.load || 'N/A';
        if (memEl) memEl.innerText = stats.memory || 'N/A';
        if (nodeEl) nodeEl.innerText = stats.node_procs;
        if (chromeEl) chromeEl.innerHTML = `${stats.chrome_main || 0} <span class="opacity-50 mx-1" style="font-size: 0.8em;">Main /</span> ${stats.chrome_child || 0} <span class="opacity-50" style="font-size: 0.8em;">Sub</span>`;
        
        if (orphanEl) {
            if (stats.chrome_orphans > 0) {
                orphanEl.innerHTML = `<span class="badge bg-danger pulse-red ms-1" title="${stats.chrome_orphans} Orphaned Chrome processes detected (No parent worker)">${stats.chrome_orphans} Orphans</span>`;
            } else {
                orphanEl.innerHTML = '';
            }
        }
        
        const chromeCard = document.getElementById('chromeProcCard');
        if (chromeCard) {
            chromeCard.classList.remove('bg-info', 'bg-danger', 'bg-secondary');
            if (stats.chrome_procs > 20) {
                chromeCard.classList.add('bg-danger');
            } else if (stats.chrome_procs > 5) {
                chromeCard.classList.add('bg-info');
            } else {
                chromeCard.classList.add('bg-secondary');
            }
        }
    }

    // Performance Stats
    if (data.performance_stats && data.performance_stats.length > 0) {
        const stats = data.performance_stats;
        const labels = stats.map(s => {
            const dateStr = s.hour_time.replace(/-/g, '/');
            const dateObj = new Date(dateStr);
            const time = dateObj.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
            const date = dateObj.toLocaleDateString([], {month: 'short', day: 'numeric'});
            return `${date} ${time}`;
        });
        
        const jobCounts = stats.map(s => parseInt(s.job_count || 0));
        const errorCounts = stats.map(s => parseInt(s.error_count || 0));

        renderThroughputChart(labels, jobCounts, errorCounts);
    }
}
