/**
 * @file monitor_shared.js
 * @description Shared JavaScript functions, countdown timers, and state management for worker monitoring dashboards.
 */

let throughputChartInstance = null;
let cronCountdownSeconds = null;
let cronCountdownInterval = null;

function formatCountdown(seconds) {
    if (seconds <= 0) return '00:00 (due)';
    const mins = Math.floor(seconds / 60);
    const secs = seconds % 60;
    return `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
}

function startCronCountdownTimer() {
    if (cronCountdownInterval) clearInterval(cronCountdownInterval);
    cronCountdownInterval = setInterval(() => {
        if (cronCountdownSeconds !== null) {
            if (cronCountdownSeconds > 0) {
                cronCountdownSeconds--;
            }
            const displayEl = document.getElementById('cronMainDisplay');
            if (displayEl && cronCountdownSeconds !== null) {
                displayEl.innerText = formatCountdown(cronCountdownSeconds);
            }
        }
    }, 1000);
}

function formatStatusTime(timestamp) {
    if (!timestamp || timestamp == 0) return 'Never';
    const now = Math.floor(Date.now() / 1000);
    const diff = now - timestamp;
    if (diff < 0) return 'Just now';
    if (diff < 60) return diff + 's ago';
    if (diff < 3600) {
        const m = Math.floor(diff / 60);
        const s = diff % 60;
        return m > 0 ? `${m}m ${s}s ago` : `${s}s ago`;
    }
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
    if (!confirm("This will kill ONLY the active worker processes and child browsers attached to THIS application instance, and reset stuck jobs to queued. Proceed?")) return;
    
    const btn = document.getElementById('killBtn');
    if (btn) {
        btn.disabled = true;
        btn.innerText = 'Killing...';
    }

    fetch('/api/system_worker_kill.php', { method: 'POST' })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if (typeof window.showToast !== 'undefined') window.showToast('Cleanup complete: ' + (data.message || 'Workers terminated.'), 'success');
                if (typeof updateStats === 'function') updateStats();
                else if (callback) callback();
            } else {
                if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
            }
        })
        .catch(err => { if (typeof window.showToast !== 'undefined') window.showToast('Failed: ' + err, 'danger'); })
        .finally(() => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-stop-circle me-1"></i>Kill Instance Workers';
            }
        });
}

function pruneChrome(callback) {
    if (!confirm("This will prune Chrome/Chromium processes attached to THIS application instance. Proceed?")) return;
    
    const btn = document.getElementById('pruneBtn');
    if (btn) {
        btn.disabled = true;
        btn.innerText = 'Pruning...';
    }

    fetch('/api/system_cleanup.php', { method: 'POST' })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if (typeof window.showToast !== 'undefined') window.showToast('Cleanup complete: ' + (data.message || 'Prune completed.'), 'success');
                if (typeof updateStats === 'function') updateStats();
                else if (callback) callback();
            } else {
                if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
            }
        })
        .catch(err => { if (typeof window.showToast !== 'undefined') window.showToast('Failed: ' + err, 'danger'); })
        .finally(() => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-eraser me-1"></i>Prune Instance Chrome';
            }
        });
}

function spawnWorker(callback) {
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

    // 0. Maintenance Window Banner
    const maintBanner = document.getElementById('maintenanceAlertBanner');
    const maintResumeBadge = document.getElementById('maintenanceResumeBadge');
    const maint = data.maintenance_window;
    if (maintBanner) {
        if (maint && maint.is_active) {
            maintBanner.classList.remove('d-none');
            maintBanner.classList.add('d-flex');
            if (maintResumeBadge && maint.next_unlocked_time) {
                maintResumeBadge.innerText = `Resumes at ${maint.next_unlocked_time}`;
            }
        } else {
            maintBanner.classList.add('d-none');
            maintBanner.classList.remove('d-flex');
        }
    }


    // 1. Queue Depth Count
    const queueCountEl = document.getElementById('queueCount');
    if (queueCountEl) queueCountEl.innerText = data.queued ?? '-';

    const queueSubTextEl = document.getElementById('queueSubText');
    if (queueSubTextEl) {
        if (maint && maint.is_active) {
            queueSubTextEl.innerHTML = `<span class="badge bg-warning text-dark"><i class="bi bi-pause-fill me-1"></i>Queue Paused</span>`;
        } else {
            queueSubTextEl.innerText = `${data.processing_count ?? 0} scanning now`;
        }
    }

    // 2. Active Workers Counts & Badge
    const activeWorkers = data.active_workers || [];
    const maxWorkers = data.max_workers || 3;
    
    const workerDisplayEl = document.getElementById('workerCountDisplay');
    if (workerDisplayEl) workerDisplayEl.innerText = activeWorkers.length;

    const workerLimitDisplayEl = document.getElementById('workerLimitDisplay');
    if (workerLimitDisplayEl) workerLimitDisplayEl.innerText = `/ ${maxWorkers} max`;

    const workerBadge = document.getElementById('workerCountBadge');
    if (workerBadge) {
        if (maint && maint.is_active) {
            workerBadge.className = 'badge bg-warning text-dark';
            workerBadge.innerHTML = `<i class="bi bi-lock-fill me-1"></i>Maintenance Pause`;
        } else {
            workerBadge.className = 'badge bg-secondary';
            workerBadge.innerText = `${activeWorkers.length} / ${maxWorkers}`;
        }
    }

    const workerSubTextEl = document.getElementById('workerSubText');
    if (workerSubTextEl) {
        workerSubTextEl.innerText = (maint && maint.is_active) ? 'Paused (Maintenance Window)' : 'Worker Concurrency';
    }


    const btnScale = document.getElementById('btnScaleWorker');
    if (btnScale) {
        if (activeWorkers.length >= maxWorkers) {
            btnScale.disabled = true;
            btnScale.classList.add('opacity-50');
            btnScale.title = `Max concurrency limit reached (${maxWorkers} workers)`;
        } else {
            btnScale.disabled = false;
            btnScale.classList.remove('opacity-50');
            btnScale.title = 'Scale up concurrency by launching an additional worker';
        }
    }

    // 3. Observed Worker Dispatch & Schedule State
    const headerTitleEl = document.getElementById('cronHeaderTitle');
    const mainDisplayEl = document.getElementById('cronMainDisplay');
    const subDisplayEl = document.getElementById('cronSubDisplay');
    const lastRunEl = document.getElementById('cronLastRunLabel');

    const instStats = data.instance_stats || {};
    const isCronActive = instStats.is_cron_active || false;
    const cronMinutes = instStats.cron_interval_minutes || 0;
    const secondsToNext = instStats.seconds_to_next_cron;

    if (isCronActive) {
        if (headerTitleEl) headerTitleEl.innerText = 'Cron Schedule';
        if (subDisplayEl) {
            subDisplayEl.innerText = cronMinutes > 0 ? `every ${cronMinutes}m` : 'next pulse';
        }
        if (typeof secondsToNext !== 'undefined' && secondsToNext !== null) {
            cronCountdownSeconds = parseInt(secondsToNext);
            if (mainDisplayEl) mainDisplayEl.innerText = formatCountdown(cronCountdownSeconds);
            if (!cronCountdownInterval) {
                startCronCountdownTimer();
            }
        } else if (mainDisplayEl) {
            mainDisplayEl.innerText = cronMinutes > 0 ? `every ${cronMinutes}m` : 'Active';
        }
    } else {
        cronCountdownSeconds = null;
        if (cronCountdownInterval) {
            clearInterval(cronCountdownInterval);
            cronCountdownInterval = null;
        }
        if (headerTitleEl) headerTitleEl.innerText = 'Worker Dispatch';
        if (mainDisplayEl) mainDisplayEl.innerText = 'Manual';
        if (subDisplayEl) subDisplayEl.innerText = 'On Demand';
    }

    if (lastRunEl) {
        if (isCronActive && instStats.cron_last_seen) {
            const cronSeenTs = parseInt(instStats.cron_last_seen);
            lastRunEl.innerText = 'Last: ' + formatStatusTime(cronSeenTs);
        } else {
            const lastRunTs = data.worker_last_run ? parseInt(data.worker_last_run) : 0;
            lastRunEl.innerText = 'Last: ' + formatStatusTime(lastRunTs);
        }
    }

    // 3.5 Active Scanner Velocity Card
    const throughput = data.active_throughput;
    const cardSpeedEl = document.getElementById('cardActiveThroughput');
    const cardUnitEl = document.getElementById('cardActiveUnit');
    const cardDutyCycleEl = document.getElementById('cardActiveDutyCycle');
    const cardAvgDurationEl = document.getElementById('cardAvgDuration');

    if (throughput) {
        if (cardSpeedEl) cardSpeedEl.innerText = throughput.active_jobs_per_min || '-';
        if (cardUnitEl) cardUnitEl.innerText = 'jobs/min';
        if (cardDutyCycleEl) cardDutyCycleEl.innerText = `~${throughput.duty_cycle_percent ?? 0}% duty cycle`;
        if (cardAvgDurationEl) cardAvgDurationEl.innerText = `Avg: ${throughput.avg_duration_sec ?? '-'}s/job`;
    }

    // 4. Instance Footprint (RAM, DB, Chrome)
    const ramDisplayEl = document.getElementById('instanceRamDisplay');
    if (ramDisplayEl) {
        ramDisplayEl.innerText = (instStats.total_worker_ram_mb ?? 0) + ' MB';
    }

    const dbSizeEl = document.getElementById('instanceDbSize');
    if (dbSizeEl) {
        dbSizeEl.innerText = instStats.db_size || '-';
    }

    const chromeCountEl = document.getElementById('instanceChromeCount');
    if (chromeCountEl) {
        chromeCountEl.innerText = instStats.total_chrome_procs ?? 0;
    }

    // 5. Active Workers List Rendering
    const workersList = document.getElementById('activeWorkersList');
    if (workersList) {
        if (activeWorkers.length > 0) {
            workersList.innerHTML = activeWorkers.map(worker => {
                const shortId = (worker.id || '').split('-').pop() || 'Worker';
                const lastSeen = formatStatusTime(new Date(worker.last_heartbeat).getTime() / 1000);
                const activeJob = (data.active_jobs || []).find(j => j.worker_id === worker.id);
                const statusColor = activeJob ? 'text-success' : 'text-white-50';
                const jobLabel = activeJob ? formatDisplayUrl(activeJob.display_url || activeJob.url) : '<span class="opacity-50">Idle (Polling queue)</span>';
                const memLabel = (worker.memory_mb && worker.memory_mb > 0) ? `${worker.memory_mb} MB` : 'Node.js';

                const batchLimit = parseInt(worker.batch_limit || 0);
                const jobsProcessed = parseInt(worker.jobs_processed || 0);
                let batchBadge = '';
                let miniBar = '';

                if (batchLimit > 0) {
                    const pct = worker.batch_progress_percent ?? Math.min(100, Math.round((jobsProcessed / batchLimit) * 100));
                    batchBadge = `<span class="badge bg-primary text-white" style="font-size: 0.65em;" title="Batch Progress: ${jobsProcessed} of ${batchLimit} pages completed"><i class="bi bi-collection-play me-1"></i>Batch: ${jobsProcessed}/${batchLimit} (${pct}%)</span>`;
                    miniBar = `
                        <div class="progress mt-1" style="height: 4px; width: 100px; background-color: rgba(255,255,255,0.15);" title="Batch progress: ${pct}%">
                            <div class="progress-bar bg-info" role="progressbar" style="width: ${pct}%" aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100"></div>
                        </div>
                    `;
                } else {
                    batchBadge = `<span class="badge bg-primary bg-opacity-75 text-white" style="font-size: 0.65em;" title="Pages scanned in current batch run"><i class="bi bi-collection-play me-1"></i>Batch: ${jobsProcessed} pages</span>`;
                }

                return `
                    <li class="list-group-item bg-transparent text-white border-secondary py-2 px-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div class="text-wrap" style="max-width: 82%;">
                                <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                                    <small class="text-info fw-bold" style="font-size: 0.75em; letter-spacing: 0.05em;">WORKER #${shortId}</small>
                                    <span class="badge bg-secondary" style="font-size: 0.65em;">PID ${worker.pid}</span>
                                    ${batchBadge}
                                    <span class="badge bg-dark border border-secondary text-info" style="font-size: 0.65em;">RAM: ${memLabel}</span>
                                    <span class="badge bg-dark border border-secondary text-white-50" style="font-size: 0.65em;" title="Chrome Main / Sub-processes">Chrome: ${worker.chrome_main || 0}/${worker.chrome_child || 0}</span>
                                </div>
                                <div class="${statusColor} fw-bold text-break" style="font-size: 0.95em;">${jobLabel}</div>
                            </div>
                            <div class="d-flex flex-column align-items-end flex-shrink-0 ms-2">
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    ${miniBar}
                                    <div class="spinner-grow spinner-grow-sm ${activeJob ? 'text-success' : 'text-secondary'}" role="status" style="width: 0.6rem; height: 0.6rem;"></div>
                                </div>
                                <small class="text-light opacity-75" style="font-size: 0.7em;">Seen ${lastSeen}</small>
                            </div>
                        </div>
                    </li>
                `;
            }).join('');
        } else {
            workersList.innerHTML = '<li class="list-group-item bg-transparent text-white border-secondary py-4 text-center opacity-50"><i class="bi bi-pause-circle me-1"></i> No active worker processes running for this instance</li>';
        }
    }

    // 6. Host System Stats
    const hostStats = data.host_stats || data.system_stats || {};
    const loadEl = document.getElementById('sysLoad');
    const memEl = document.getElementById('sysMem');
    const nodeEl = document.getElementById('sysNode');
    const chromeEl = document.getElementById('sysChrome');
    const orphanEl = document.getElementById('sysChromeOrphans');

    if (loadEl) loadEl.innerText = hostStats.load || 'N/A';
    if (memEl) memEl.innerText = hostStats.memory || 'N/A';
    if (nodeEl) nodeEl.innerText = hostStats.host_node_procs ?? hostStats.node_procs ?? 0;
    if (chromeEl) chromeEl.innerText = hostStats.host_chrome_procs ?? hostStats.chrome_procs ?? 0;
    
    if (orphanEl) {
        const orphans = hostStats.host_chrome_orphans ?? hostStats.chrome_orphans ?? 0;
        if (orphans > 0) {
            orphanEl.innerHTML = `<span class="badge bg-danger pulse-red ms-1" title="${orphans} Orphaned Chrome processes across host server">${orphans} Host Orphans</span>`;
        } else {
            orphanEl.innerHTML = '';
        }
    }

    // 7. Performance Throughput Chart
    if (data.performance_stats && data.performance_stats.length > 0) {
        const stats = data.performance_stats;
        const labels = stats.map(s => {
            const dateStr = (s.hour_time || '').replace(/-/g, '/');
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
