/**
 * @file export_manager.js
 * @description Client-side manager for asynchronous report exports.
 */

window.ExportManager = {
    modal: null,

    init() {
        const modalEl = document.getElementById('exportModal');
        if (modalEl) {
            // Remove static backdrop to allow dismissing
            modalEl.removeAttribute('data-bs-backdrop');
            this.modal = new bootstrap.Modal(modalEl);
        }
        this.refreshRecentExports();
        this.pollWorkerStatus();

        // Refresh every 5 seconds
        if (this._interval) clearInterval(this._interval);
        this._interval = setInterval(() => {
            this.refreshRecentExports();
            this.pollWorkerStatus();
        }, 5000);
    },

    start(type, siteId, format = 'html', extraParams = {}) {
        if (!this.modal) this.init();

        // Reset and Show Modal
        document.getElementById('exportLoader').style.display = 'block';
        document.getElementById('exportSuccess').style.display = 'none';
        document.getElementById('exportError').style.display = 'none';
        this.modal.show();

        const endpoint = (type === 'audit' ? '/api/export_audit.php' : '/api/export_statement.php');
        const queryParams = new URLSearchParams({ id: siteId, format: format, action: 'queue' });

        // Add extra params correctly (especially arrays)
        for (const [key, value] of Object.entries(extraParams)) {
            if (Array.isArray(value)) {
                value.forEach(v => queryParams.append(`${key}[]`, v));
            } else {
                queryParams.append(key, value);
            }
        }

        fetch(`${endpoint}?${queryParams.toString()}`)
            .then(res => res.json())
            .then(data => {
                if (data.success && data.job_id) {
                    this.poll(endpoint, siteId, data.job_id, format);
                    this.refreshRecentExports(); // Update list immediately
                } else {
                    this.showError("Could not queue export job.");
                }
            })
            .catch(() => this.showError("Network error while queueing job."));
    },

    poll(endpoint, siteId, jobId, format) {
        fetch(`${endpoint}?action=status&id=${siteId}&job_id=${jobId}`)
            .then(res => res.json())
            .then(data => {
                if (data.status === 'completed') {
                    this.showSuccess(`/${data.output_file}`, format);
                    this.refreshRecentExports();
                } else if (data.status === 'error') {
                    this.showError(data.error_message || "An unknown error occurred.");
                    this.refreshRecentExports();
                } else {
                    if (data.progress) {
                        const msgEl = document.querySelector('#exportLoader .text-muted');
                        if (msgEl) msgEl.textContent = data.progress;
                    }
                    setTimeout(() => this.poll(endpoint, siteId, jobId, format), 2000);
                }
            })
            .catch(() => this.showError("Disconnected from server."));
    },

    pollWorkerStatus() {
        fetch('/api/export_status.php')
            .then(res => res.json())
            .then(data => {
                const indicator = document.getElementById('workerStatusIndicator');
                if (!indicator) return;

                if (data.worker_online) {
                    let queueText = data.queue_count > 0 ? ` &bull; ${data.queue_count} in queue` : '';
                    indicator.innerHTML = `
                        <span class="badge bg-success-subtle text-success border border-success-subtle me-2">
                            <i class="bi bi-cpu-fill me-1"></i>Worker Online
                        </span>
                        <span class="text-muted small">${queueText}</span>
                    `;
                } else {
                    indicator.innerHTML = `
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle me-2">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>Worker Offline
                        </span>
                        <span class="text-muted small">Exports may be delayed</span>
                    `;
                }
            })
            .catch(err => console.error("Failed to poll worker status:", err));
    },

    refreshRecentExports() {
        const urlParams = new URLSearchParams(window.location.search);
        const siteId = urlParams.get('id') || window.location.pathname.split('/')[2];
        if (!siteId || isNaN(siteId)) return;

        const list = document.getElementById('recentExportsList');
        if (!list) return;

        fetch(`/api/export_jobs.php?id=${siteId}`)
            .then(res => res.json())
            .then(data => {
                const parent = list.parentElement;
                if (data.success && data.jobs.length > 0) {
                    // Remove all previous items with class .export-item
                    parent.querySelectorAll('.export-item').forEach(el => el.remove());
                    list.style.display = 'none';

                    data.jobs.forEach(job => {
                        const div = document.createElement('div');
                        div.className = 'export-item list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3';

                        let statusColor = 'text-warning';
                        let icon = 'bi-clock-history';
                        let statusText = job.progress || 'Processing...';

                        if (job.status === 'completed') {
                            statusColor = 'text-success';
                            icon = 'bi-check-circle-fill';
                            statusText = 'Ready to Download';
                        } else if (job.status === 'error') {
                            statusColor = 'text-danger';
                            icon = 'bi-exclamation-octagon-fill';
                            statusText = job.error_message || 'Failed';
                        }

                        const typeLabel = job.job_type === 'audit' ? 'Audit Report' : 'Accessibility Statement';
                        const formatLabel = job.format.toUpperCase();
                        const date = new Date(job.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

                        div.innerHTML = `
                            <div class="d-flex align-items-center" style="max-width: 60%;">
                                <div class="me-3 fs-4 ${statusColor}">
                                    <i class="bi ${icon}"></i>
                                </div>
                                <div class="text-truncate">
                                    <div class="fw-bold">${typeLabel} (${formatLabel})</div>
                                    <div class="text-muted small text-truncate" title="${statusText}">${date} &bull; ${statusText}</div>
                                </div>
                            </div>
                            <div class="d-flex gap-2 align-items-center">
                                ${job.status === 'completed' ? `<a href="/${job.output_file}" target="_blank" class="btn btn-sm btn-outline-primary px-3"><i class="bi bi-download"></i></a>` : ''}
                                ${job.status === 'error' || (job.status === 'processing' && new Date() - new Date(job.started_at) > 120000) ?
                                `<button onclick="ExportManager.performMaintenance('retry', ${job.id}); event.stopPropagation();" class="btn btn-sm btn-outline-warning" title="Retry"><i class="bi bi-arrow-clockwise"></i></button>` : ''}
                                <button onclick="ExportManager.performMaintenance('delete', ${job.id}); event.stopPropagation();" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                            </div>
                        `;
                        parent.appendChild(div);
                    });
                } else {
                    list.innerHTML = "No recent exports";
                    list.style.display = 'block';
                }
            });
    },

    performMaintenance(action, jobId, siteId = null) {
        if (action === 'delete' && !confirm('Are you sure you want to delete this export?')) return;
        if (action === 'clear' && !confirm('Are you sure you want to clear ALL export history for this site?')) return;

        const params = new URLSearchParams({ action: action });
        if (jobId) params.append('job_id', jobId);
        if (siteId) params.append('site_id', siteId);

        fetch(`/api/export_maintenance.php?${params.toString()}`)
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    this.refreshRecentExports();
                } else {
                    alert("Error: " + data.error);
                }
            })
            .catch(err => alert("Maintenance request failed."));
    },

    clearAllExports(siteId) {
        this.performMaintenance('clear', null, siteId);
    },

    showSuccess(url, format) {
        document.getElementById('exportLoader').style.display = 'none';
        document.getElementById('exportSuccess').style.display = 'block';
        const dBtn = document.getElementById('downloadBtn');
        dBtn.href = url;

        // Auto-download for non-HTML
        if (format !== 'html') {
            window.location.href = url;
        }
    },

    showError(msg) {
        document.getElementById('exportLoader').style.display = 'none';
        document.getElementById('exportError').style.display = 'block';
        document.getElementById('errorMsg').textContent = msg;
    }
};
