window.ExportMonitor = {
    init() {
        this.refresh();
        setInterval(() => this.refresh(), 3000);
    },

    refresh() {
        fetch('/api/export_monitor_stats.php')
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    this.renderStatus(data.status);
                    this.renderPending(data.pending);
                    this.renderHistory(data.history);
                }
            })
            .catch(err => console.error("Monitor Refresh Failed:", err));
    },

    renderStatus(status) {
        const container = document.getElementById('exporterStatusContainer');
        const queueEl = document.getElementById('exportQueueCount');
        const rateEl = document.getElementById('exportSuccessRate');

        queueEl.textContent = status.queue_count;
        rateEl.textContent = status.success_rate + '%';
        rateEl.className = 'display-4 fw-bold mb-0 ' + (status.success_rate > 90 ? 'text-success' : (status.success_rate > 70 ? 'text-warning' : 'text-danger'));

        if (status.worker_online) {
            container.innerHTML = `
                <div class="d-flex align-items-center mb-3">
                    <div class="spinner-grow text-success me-3" role="status"></div>
                    <div>
                        <div class="fw-bold text-success">Worker Online</div>
                        <div class="text-muted small">${status.worker_count} instance(s) active</div>
                    </div>
                </div>
                <div class="p-3 bg-light rounded border">
                    <div class="small text-muted mb-1">Host: ${status.workers[0].hostname}</div>
                    <div class="small text-muted mb-1">PID: ${status.workers[0].pid}</div>
                    <div class="small text-muted">Last Pulse: ${this.formatTime(status.last_heartbeat)}</div>
                </div>
            `;
        } else {
            container.innerHTML = `
                <div class="d-flex align-items-center mb-3">
                    <i class="bi bi-exclamation-triangle-fill text-danger fs-2 me-3"></i>
                    <div>
                        <div class="fw-bold text-danger">Worker Offline</div>
                        <div class="text-muted small">Exports are queued but not processing</div>
                    </div>
                </div>
                <div class="alert alert-warning small py-2">
                    Ensure a cron job is active or start the worker manually via SSH.
                </div>
            `;
        }
    },

    renderPending(jobs) {
        const table = document.getElementById('exportPendingTable');
        const badge = document.getElementById('pendingJobCount');
        badge.textContent = jobs.length + ' Jobs';

        if (jobs.length === 0) {
            table.innerHTML = `<tr><td colspan="5" class="text-center py-5 text-muted">No active or pending exports</td></tr>`;
            return;
        }

        // Capture currently expanded IDs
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
                                <div class="${isProcessing ? 'text-primary' : 'text-muted'} fw-medium">${progress}</div>
                            </div>
                        </div>
                    </td>
                    <td><div class="text-muted small">${this.formatTime(job.created_at)}</div></td>
                    <td class="text-end pe-4">
                        <button class="btn btn-sm btn-outline-danger" onclick="ExportMonitor.cancelJob(${job.id})">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    },

    renderHistory(jobs) {
        const table = document.getElementById('exportHistoryTable');
        if (jobs.length === 0) {
            table.innerHTML = `<tr><td colspan="5" class="text-center py-5 text-muted">No history found</td></tr>`;
            return;
        }

        // Capture currently expanded IDs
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
                            <div class="small ${isError ? 'text-danger' : 'text-success'}">${isError ? (job.error_message || 'Failed') : 'Completed'}</div>
                        </div>
                    </td>
                    <td><div class="text-muted small">${this.formatTime(job.completed_at)}</div></td>
                    <td class="text-end pe-4">
                        ${job.status === 'completed' ? 
                            `<a href="/${job.output_file}" target="_blank" class="btn btn-sm btn-primary">Download</a>` : 
                            `<button class="btn btn-sm btn-outline-warning" onclick="ExportMonitor.retryJob(${job.id})">Retry</button>`
                        }
                    </td>
                </tr>
            `;
        }).join('');
    },

    formatTime(ts) {
        if (!ts) return '-';
        const d = new Date(ts.includes(' ') ? ts.replace(' ', 'T') : ts);
        return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) + ' ' + d.toLocaleDateString([], { month: 'short', day: 'numeric' });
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

    clearAllHistory() {
        if (!confirm("CRITICAL: This will remove ALL export records from the database. Proceed?")) return;
        
        const deleteFiles = confirm("Do you also want to delete the physical report files from the server? (This cannot be undone)");
        const url = `/api/export_maintenance.php?action=clear_all${deleteFiles ? '&delete_files=1' : ''}`;
        
        fetch(url)
            .then(res => res.json())
            .then(data => { if (data.success) this.refresh(); });
    }
};
