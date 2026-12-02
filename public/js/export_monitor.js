/**
 * @file export_monitor.js
 * @description Client-side telemetry, real-time polling, and controls for the Export Worker Monitor.
 */

window.ExportMonitor = {
    init() {
        this.refresh();
        if (this._interval) clearInterval(this._interval);
        this._interval = setInterval(() => this.refresh(), 3000);
    },

    refresh() {
        fetch('/api/export_monitor_stats.php')
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    this.renderStatus(data.status, data.instance_stats, data.host_stats, data.maintenance_window);
                    this.renderPending(data.pending);
                    this.renderHistory(data.history);
                }
            })
            .catch(err => {
                if (typeof window.Logger !== 'undefined') window.Logger.error("Monitor Refresh Failed", { error: err.message });
            });
    },

    renderStatus(status, instanceStats = {}, hostStats = {}, maintenanceWindow = null) {
        // 0. Maintenance Banner
        const maintBanner = document.getElementById('maintenanceAlertBanner');
        const maintResumeBadge = document.getElementById('maintenanceResumeBadge');
        if (maintBanner) {
            if (maintenanceWindow && maintenanceWindow.is_active) {
                maintBanner.classList.remove('d-none');
                maintBanner.classList.add('d-flex');
                if (maintResumeBadge && maintenanceWindow.next_unlocked_time) {
                    maintResumeBadge.innerText = `Resumes at ${maintenanceWindow.next_unlocked_time}`;
                }
            } else {
                maintBanner.classList.add('d-none');
                maintBanner.classList.remove('d-flex');
            }
        }


        // 1. Queue Depth
        const queueEl = document.getElementById('exportQueueCount');
        if (queueEl) queueEl.textContent = status.queue_count;

        // 2. Exporter Workers
        const workerCountDisplay = document.getElementById('workerCountDisplay');
        const workerLimitDisplay = document.getElementById('workerLimitDisplay');
        const workerBadge = document.getElementById('workerCountBadge');

        if (workerCountDisplay) workerCountDisplay.textContent = status.worker_count;
        if (workerLimitDisplay) workerLimitDisplay.textContent = `/ ${status.max_workers} max`;
        if (workerBadge) {
            if (maintenanceWindow && maintenanceWindow.is_active) {
                workerBadge.className = 'badge bg-warning text-dark';
                workerBadge.innerHTML = `<i class="bi bi-lock-fill me-1"></i>Maintenance Pause`;
            } else {
                workerBadge.className = 'badge bg-secondary';
                workerBadge.innerText = `${status.worker_count} / ${status.max_workers}`;
            }
        }

        // 3. Worker Dispatch / Heartbeat
        const cronMainDisplay = document.getElementById('cronMainDisplay');
        const cronLastRunLabel = document.getElementById('cronLastRunLabel');
        if (cronMainDisplay) {
            if (maintenanceWindow && maintenanceWindow.is_active) {
                cronMainDisplay.textContent = 'Paused';
                cronMainDisplay.className = 'display-6 fw-bold mb-0 text-warning';
            } else {
                cronMainDisplay.textContent = status.worker_online ? 'Active' : 'Idle';
                cronMainDisplay.className = `display-6 fw-bold mb-0 ${status.worker_online ? 'text-success' : 'text-warning'}`;
            }
        }
        if (cronLastRunLabel) {
            const lastSeen = status.last_heartbeat ? this.formatStatusTime(new Date(status.last_heartbeat).getTime() / 1000) : 'Never';
            cronLastRunLabel.textContent = `Heartbeat: ${lastSeen}`;
        }


        // 4. Footprint & Storage
        const instanceRamDisplay = document.getElementById('instanceRamDisplay');
        const instanceDiskSize = document.getElementById('instanceDiskSize');
        const exportSuccessRate = document.getElementById('exportSuccessRate');

        if (instanceRamDisplay) instanceRamDisplay.textContent = `${status.exporter_ram_mb || 0} MB`;
        if (instanceDiskSize) instanceDiskSize.textContent = `${status.exports_disk_mb || 0} MB`;
        if (exportSuccessRate) exportSuccessRate.textContent = `${status.success_rate || 100}%`;

        // 5. Host Server & System Stats
        const sysLoad = document.getElementById('sysLoad');
        const sysMem = document.getElementById('sysMem');
        const sysNode = document.getElementById('sysNode');

        if (sysLoad && hostStats.load_avg) sysLoad.textContent = hostStats.load_avg;
        if (sysMem && hostStats.mem_usage) sysMem.textContent = hostStats.mem_usage;
        if (sysNode && hostStats.node_procs !== undefined) sysNode.textContent = hostStats.node_procs;

        // 6. Active Workers List
        const workersList = document.getElementById('activeWorkersList');
        if (workersList) {
            if (status.workers && status.workers.length > 0) {
                workersList.innerHTML = status.workers.map(worker => {
                    const shortId = worker.id.split('-').pop();
                    const lastSeen = this.formatStatusTime(new Date(worker.last_heartbeat).getTime() / 1000);
                    
                    const myJob = status.pending ? status.pending.find(j => j.status === 'processing' && j.worker_id === worker.id) : null; 
                    const isWorking = !!myJob;
                    const statusColor = isWorking ? 'text-success' : 'text-white-50';
                    const jobLabel = isWorking ? `${myJob.site_name}: ${myJob.job_type.toUpperCase()} (${myJob.format.toUpperCase()})` : '<span class="opacity-50">Idle (Polling)</span>';

                    return `
                        <li class="list-group-item bg-transparent text-white border-secondary py-2 px-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="text-wrap" style="max-width: 85%;">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <small class="text-info fw-bold" style="font-size: 0.75em; letter-spacing: 0.05em;">EXPORTER #${shortId}</small>
                                        <small class="text-white-50" style="font-size: 0.7em;">PID: ${worker.pid}</small>
                                        <small class="text-white-50" style="font-size: 0.7em;">Host: ${worker.hostname || 'localhost'}</small>
                                    </div>
                                    <div class="${statusColor} fw-bold text-break" style="font-size: 0.95em;">${jobLabel}</div>
                                </div>
                                <div class="d-flex flex-column align-items-end flex-shrink-0">
                                    <div class="spinner-grow spinner-grow-sm ${isWorking ? 'text-success' : 'text-secondary'} mb-1" role="status" style="width: 0.6rem; height: 0.6rem;"></div>
                                    <small class="text-light opacity-75" style="font-size: 0.7em;">Seen ${lastSeen}</small>
                                </div>
                            </div>
                        </li>
                    `;
                }).join('');
            } else {
                workersList.innerHTML = '<li class="list-group-item bg-transparent text-white border-secondary py-4 text-center opacity-50">No active exporter processes detected</li>';
            }
        }
    },

    formatStatusTime(timestamp) {
        if (!timestamp || timestamp == 0) return 'Never';
        const now = Math.floor(Date.now() / 1000);
        const diff = now - timestamp;
        if (diff < 0) return 'Just now';
        if (diff < 60) return diff + 's ago';
        if (diff < 3600) return Math.floor(diff / 60) + 'm ago';
        return 'Long ago';
    },

    spawnWorker() {
        fetch('/api/worker_spawn.php?role=exporter', { method: 'POST' })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (typeof window.showToast !== 'undefined') window.showToast(data.message || 'Export worker launched.', 'success');
                    this.refresh();
                } else {
                    if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
                }
            })
            .catch(err => {
                if (typeof window.showToast !== 'undefined') window.showToast('Failed to spawn worker.', 'danger');
            });
    },

    killWorkers() {
        if (!confirm("This will kill ONLY active export worker processes for THIS application instance and reset processing jobs to queued. Proceed?")) return;
        
        const btn = document.getElementById('killBtn');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="bi bi-hourglass-split me-1"></i>Killing...';
        }

        fetch('/api/system_worker_kill.php?role=exporter', { method: 'POST' })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (typeof window.showToast !== 'undefined') window.showToast('All export worker processes terminated.', 'success');
                    this.refresh();
                } else {
                    if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + data.error, 'danger');
                }
            })
            .finally(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-stop-circle me-1"></i>Kill Exporter Workers';
                }
            });
    },

    renderPending(jobs) {
        const table = document.getElementById('exportPendingTable');
        const badge = document.getElementById('pendingJobCount');
        if (badge) badge.textContent = jobs.length + ' Jobs';
        if (!table) return;

        if (jobs.length === 0) {
            table.innerHTML = `<tr><td colspan="5" class="text-center py-5 text-muted">No active or pending exports</td></tr>`;
            return;
        }

        const expandedIds = Array.from(table.querySelectorAll('.collapse.show')).map(el => el.id);

        table.innerHTML = jobs.map(job => {
            const isProcessing = job.status === 'processing';
            const progress = job.progress || (isProcessing ? 'Waiting for worker...' : 'Queued');
            const engines = Array.isArray(job.engines) ? job.engines.join(', ') : 'All Engines';
            const collapseId = `jobDetailsPending_${job.id}`;
            const isExpanded = expandedIds.includes(collapseId);
            const orientation = (job.orientation === 'engine' || job.orientation === 'pillar' ? 'Engine' : 'Page') + '-by-' + (job.orientation === 'engine' || job.orientation === 'pillar' ? 'Engine' : 'Page');

            return `
                <tr>
                    <td class="ps-4">
                        <div class="fw-bold">${job.site_name}</div>
                        <div class="text-muted small">ID: ${job.site_id}</div>
                    </td>
                    <td>
                        <div class="badge bg-light text-dark border">${job.job_type.toUpperCase()}</div>
                        <div class="badge bg-secondary-subtle text-secondary border">${job.format.toUpperCase()}</div>
                        <button class="btn btn-link btn-sm p-0 ms-2 text-decoration-none" type="button" data-bs-toggle="collapse" data-bs-target="#${collapseId}">
                            <i class="bi bi-info-circle"></i> Info
                        </button>
                        <div class="collapse mt-2 ${isExpanded ? 'show' : ''}" id="${collapseId}">
                            <div class="p-2 bg-light border rounded extra-small">
                                <div><strong>Engines:</strong> ${engines}</div>
                                <div><strong>Orientation:</strong> ${orientation}</div>
                                <div><strong>Audience:</strong> ${job.audience || 'management'}</div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="d-flex align-items-center">
                            ${isProcessing ? '<div class="spinner-border spinner-border-sm text-primary me-2"></div>' : '<i class="bi bi-clock text-muted me-2"></i>'}
                            <div>
                                <div class="${isProcessing ? 'text-primary fw-bold' : 'text-muted'}">${progress}</div>
                            </div>
                        </div>
                    </td>
                    <td><div class="text-muted small">${this.formatTime(job.created_at)}</div></td>
                    <td class="text-end pe-4">
                        <button class="btn btn-sm btn-outline-danger" title="Cancel export" onclick="ExportMonitor.cancelJob(${job.id})">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    },

    renderHistory(jobs) {
        const table = document.getElementById('exportHistoryTable');
        if (!table) return;

        if (jobs.length === 0) {
            table.innerHTML = `<tr><td colspan="5" class="text-center py-5 text-muted">No history found</td></tr>`;
            return;
        }

        const expandedIds = Array.from(table.querySelectorAll('.collapse.show')).map(el => el.id);

        table.innerHTML = jobs.map(job => {
            const isError = job.status === 'error';
            const statusIcon = isError ? 'bi-exclamation-octagon text-danger' : 'bi-check-circle text-success';
            const engines = Array.isArray(job.engines) ? job.engines.join(', ') : 'All Engines';
            const collapseId = `jobDetailsHistory_${job.id}`;
            const isExpanded = expandedIds.includes(collapseId);
            const orientation = (job.orientation === 'engine' || job.orientation === 'pillar' ? 'Engine' : 'Page') + '-by-' + (job.orientation === 'engine' || job.orientation === 'pillar' ? 'Engine' : 'Page');
            
            return `
                <tr>
                    <td class="ps-4">
                        <div class="fw-bold text-truncate" style="max-width: 200px;">${job.site_name}</div>
                        <div class="text-muted extra-small">${job.site_url}</div>
                    </td>
                    <td>
                        <div class="small fw-medium">${job.job_type.toUpperCase()} Report</div>
                        <div class="text-muted extra-small">${job.format.toUpperCase()} &bull; ${job.output_file ? 'File Produced' : 'No Output'}</div>
                        <button class="btn btn-link btn-xs p-0 text-decoration-none extra-small" type="button" data-bs-toggle="collapse" data-bs-target="#${collapseId}">
                            View Specs
                        </button>
                        <div class="collapse mt-2 ${isExpanded ? 'show' : ''}" id="${collapseId}">
                            <div class="p-2 bg-light border rounded extra-small">
                                <div><strong>Engines:</strong> ${engines}</div>
                                <div><strong>Orientation:</strong> ${orientation}</div>
                                <div><strong>Audience:</strong> ${job.audience || 'management'}</div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="d-flex align-items-center">
                            <i class="bi ${statusIcon} me-2"></i>
                            <div class="small ${isError ? 'text-danger text-break text-wrap' : 'text-success' } d-flex align-items-center gap-1" style="max-width: 450px;">
                                <span>${isError ? (job.error_message || 'Failed') : 'Completed'}</span>
                                ${isError ? `<button class="btn btn-xs btn-link p-0 text-danger opacity-75" title="Copy Error" onclick="ExportMonitor.copyEncoded('${btoa(unescape(encodeURIComponent(job.error_message || 'Failed')))}')"><i class="bi bi-clipboard"></i></button>` : ''}
                            </div>
                        </div>
                    </td>
                    <td><div class="text-muted small">${this.formatTime(job.completed_at)}</div></td>
                    <td class="text-end pe-4">
                        ${job.status === 'completed' ? 
                            `<a href="/api/export_download.php?job_id=${job.id}" target="_blank" class="btn btn-sm btn-primary"><i class="bi bi-download me-1"></i>Download</a>` : 
                            `<button class="btn btn-sm btn-outline-warning" onclick="ExportMonitor.retryJob(${job.id})">Retry</button>`
                        }
                    </td>
                </tr>
            `;
        }).join('');
    },

    formatTime(ts) {
        if (!ts) return '-';
        if (typeof window.formatLocalDateTime === 'function') {
            return window.formatLocalDateTime(ts);
        }
        const iso = ts.includes('Z') || ts.includes('+') ? ts : (ts.replace(' ', 'T') + 'Z');
        const d = new Date(iso);
        return isNaN(d.getTime()) ? ts : d.toLocaleString([], { hour: '2-digit', minute: '2-digit', month: 'short', day: 'numeric', year: 'numeric' });
    },

    cancelJob(jobId) {
        if (!confirm("Are you sure you want to cancel and remove this export job?")) return;
        fetch(`/api/export_maintenance.php?action=delete&job_id=${jobId}`)
            .then(res => res.json())
            .then(data => { if (data.success) this.refresh(); });
    },

    retryJob(jobId) {
        fetch(`/api/export_maintenance.php?action=retry&job_id=${jobId}`)
            .then(res => res.json())
            .then(data => { if (data.success) this.refresh(); });
    },

    copyToClipboard(text) {
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(() => {
                if (typeof window.showToast !== 'undefined') window.showToast('Error message copied to clipboard!', 'success');
            });
        } else {
            const textArea = document.createElement("textarea");
            textArea.value = text;
            textArea.style.position = "fixed";
            textArea.style.left = "-9999px";
            textArea.style.top = "0";
            document.body.appendChild(textArea);
            textArea.focus();
            textArea.select();
            try {
                document.execCommand('copy');
                if (typeof window.showToast !== 'undefined') window.showToast('Error message copied!', 'success');
            } catch (err) {
                if (typeof window.Logger !== 'undefined') window.Logger.error('Fallback Copy Failed', { error: err.message });
            }
            document.body.removeChild(textArea);
        }
    },

    copyEncoded(base64) {
        try {
            const text = decodeURIComponent(escape(atob(base64)));
            this.copyToClipboard(text);
        } catch (e) {
            if (typeof window.Logger !== 'undefined') window.Logger.error('Decode Failed', { error: e.message });
        }
    },

    clearAllHistory() {
        if (!confirm("CRITICAL: This will remove ALL export records from the database. Proceed?")) return;
        const deleteFiles = confirm("Do you also want to delete the physical report files from the server? (This cannot be undone)");
        const url = `/api/export_maintenance.php?action=clear_all${deleteFiles ? '&delete_files=1' : ''}`;
        
        fetch(url)
            .then(res => res.json())
            .then(data => { if (data.success) this.refresh(); });
    }
};
