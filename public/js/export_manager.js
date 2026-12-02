/**
 * @file export_manager.js
 * @description Client-side manager for asynchronous report exports.
 */

window.ExportManager = {
    modal: null,

    init() {
        this.refreshRecentExports();
        this.pollWorkerStatus();
        this.updateNotificationBadge();

        // Refresh every 5 seconds
        if (this._interval) clearInterval(this._interval);
        this._interval = setInterval(() => {
            this.refreshRecentExports();
            this.pollWorkerStatus();
            this.updateNotificationBadge();
        }, 5000);
    },

    start(type, siteId, format = 'html', extraParams = {}) {
        if (typeof window.Logger !== 'undefined') {
            window.Logger.info("ExportManager.start triggered", { type, siteId, format, extraParams });
        }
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
                    if (typeof window.showToast !== 'undefined') window.showToast("Export requested. We'll notify you here when it's ready.");
                } else {
                    if (typeof window.showToast !== 'undefined') window.showToast("Error: Could not queue export job.", 'danger');
                }
            })
            .catch(() => {
                if (typeof window.showToast !== 'undefined') window.showToast("Network error while queueing job.", 'danger');
            });
    },

    poll(endpoint, siteId, jobId, format) {
        fetch(`${endpoint}?action=status&id=${siteId}&job_id=${jobId}`)
            .then(res => res.json())
            .then(data => {
                if (data.status === 'completed') {
                    if (typeof window.Logger !== 'undefined') window.Logger.info("Export completed", { file: data.output_file });
                    if (typeof window.showToast !== 'undefined') window.showToast("Export complete! Check the Reports menu.", 'success');
                    this.updateNotificationBadge();
                    this.refreshRecentExports();
                } else if (data.status === 'error') {
                    if (typeof window.Logger !== 'undefined') window.Logger.error("Export failed", { msg: data.error_message });
                    this.updateNotificationBadge();
                    this.refreshRecentExports();
                } else {
                    // Still polling in the background
                    setTimeout(() => this.poll(endpoint, siteId, jobId, format), 5000);
                }
            })
            .catch(() => {
                if (typeof window.Logger !== 'undefined') window.Logger.debug("Polling disconnected (likely network)");
            });
    },

    updateNotificationBadge() {
        const urlParams = new URLSearchParams(window.location.search);
        const siteId = urlParams.get('id') || window.location.pathname.split('/')[2];
        if (!siteId || isNaN(siteId)) return;

        fetch(`/api/export_notifications.php?id=${siteId}&action=count`)
            .then(res => res.json())
            .then(data => {
                const badge = document.getElementById('export-notification-badge');
                if (!badge) return;

                if (data.success && data.unseen_count > 0) {
                    badge.style.display = 'inline-block';
                    badge.innerText = data.unseen_count;
                } else {
                    badge.style.display = 'none';
                }
            });
    },

    markSeen() {
        const urlParams = new URLSearchParams(window.location.search);
        const siteId = urlParams.get('id') || window.location.pathname.split('/')[2];
        if (!siteId || isNaN(siteId)) return;

        fetch(`/api/export_notifications.php?id=${siteId}&action=mark_seen`)
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    this.updateNotificationBadge();
                }
            });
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
            .catch(err => {
                if (typeof window.Logger !== 'undefined') window.Logger.error("Failed to poll worker status", { error: err.message });
            });
    },

    formatDateTime(isoString) {
        if (!isoString) return '-';
        if (typeof window.formatLocalDateTime === 'function') {
            return window.formatLocalDateTime(isoString);
        }
        const iso = isoString.includes('Z') || isoString.includes('+') ? isoString : (isoString.replace(' ', 'T') + 'Z');
        const d = new Date(iso);
        return isNaN(d.getTime()) ? isoString : d.toLocaleString([], { hour: '2-digit', minute: '2-digit', month: 'short', day: 'numeric', year: 'numeric' });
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

                    // Capture currently expanded IDs
                    const expandedIds = Array.from(parent.querySelectorAll('.collapse.show')).map(el => el.id);

                    data.jobs.forEach(job => {
                        const div = document.createElement('div');
                        div.className = 'export-item list-group-item list-group-item-action py-3';

                        let statusColor = 'text-warning';
                        let icon = 'bi-clock-history';
                        let statusText = job.progress || 'In Queue';

                        if (job.status === 'completed') {
                            statusColor = 'text-success';
                            icon = 'bi-check-circle-fill';
                            statusText = 'Ready';
                        } else if (job.status === 'error') {
                            statusColor = 'text-danger';
                            icon = 'bi-exclamation-octagon-fill';
                            statusText = 'Failed';
                        }

                        const typeLabel = job.job_type === 'audit' ? 'Audit Report' : 'Accessibility Statement';
                        const formatLabel = job.format.toUpperCase();
                        
                        const createdStr = this.formatDateTime(job.created_at);
                        const completedStr = job.completed_at ? this.formatDateTime(job.completed_at) : (job.status === 'processing' ? 'Processing...' : 'Pending');

                        const engines = Array.isArray(job.engines) ? job.engines.join(', ') : 'All Engines';
                        const collapseId = `wizJobDetails_${job.id}`;
                        const isExpanded = expandedIds.includes(collapseId);
                        const orientation = (job.orientation === 'engine' || job.orientation === 'pillar' ? 'Engine' : 'Page') + '-by-' + (job.orientation === 'engine' || job.orientation === 'pillar' ? 'Engine' : 'Page');

                        div.innerHTML = `
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center" style="max-width: 70%;">
                                    <div class="me-3 fs-4 ${statusColor}">
                                        <i class="bi ${icon}"></i>
                                    </div>
                                    <div class="text-truncate">
                                        <div class="fw-bold">${typeLabel} (${formatLabel})</div>
                                        <div class="extra-small text-muted">
                                            <span title="Created"><i class="bi bi-plus-circle me-1"></i>${createdStr}</span>
                                            <span class="ms-2" title="Finished"><i class="bi bi-flag-fill me-1"></i>${completedStr}</span>
                                            <button class="btn btn-link btn-xs p-0 ms-2 text-decoration-none extra-small" type="button" data-bs-toggle="collapse" data-bs-target="#${collapseId}">
                                                Details
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex gap-2 align-items-center">
                                    ${job.status === 'completed' ? `<a href="/api/export_download.php?job_id=${job.id}" target="_blank" class="btn btn-sm btn-success px-3 shadow-sm"><i class="bi bi-download me-1"></i>Download</a>` : ''}
                                    ${job.status === 'error' ? `<button onclick="window.location.href='/monitor/exports.php'" class="btn btn-sm btn-outline-danger py-1">View Error</button>` : ''}
                                </div>
                            </div>
                            <div class="collapse mt-2 ${isExpanded ? 'show' : ''}" id="${collapseId}">
                                <div class="p-2 bg-light border rounded extra-small">
                                    <div class="row g-2">
                                        <div class="col-6"><strong>Engines:</strong> ${engines}</div>
                                        <div class="col-6"><strong>Orientation:</strong> ${orientation}</div>
                                        <div class="col-6"><strong>Audience:</strong> ${job.audience}</div>
                                        <div class="col-6"><strong>Status:</strong> ${job.status.toUpperCase()}</div>
                                    </div>
                                </div>
                            </div>
                        `;
                        parent.appendChild(div);
                    });
                } else {
                    list.innerHTML = `<div class="p-4 text-center text-muted small"><i class="bi bi-info-circle me-2"></i>No recent exports for this site.</div>`;
                    list.style.display = 'block';
                }
            });
    },

    performMaintenance(action, jobId, siteId = null) {
        if (action === 'delete') {
            if (!confirm('Are you sure you want to delete this export?')) return;
        } else if (action === 'clear') {
            if (!confirm('Are you sure you want to clear ALL export history for this site?')) return;
        }

        const deleteFiles = (action === 'delete' || action === 'clear') ? 
            confirm("Do you also want to delete the physical report files from the server? (This cannot be undone)") : false;

        const params = new URLSearchParams({ action: action });
        if (jobId) params.append('job_id', jobId);
        if (siteId) params.append('site_id', siteId);
        if (deleteFiles) params.append('delete_files', '1');

        fetch(`/api/export_maintenance.php?${params.toString()}`)
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    this.refreshRecentExports();
                } else {
                    if (typeof window.showToast !== 'undefined') window.showToast("Error: " + data.error, 'danger');
                }
            })
            .catch(err => {
                if (typeof window.showToast !== 'undefined') window.showToast("Maintenance request failed.", 'danger');
            });
    },

    clearAllExports(siteId) {
        this.performMaintenance('clear', null, siteId);
    }
};
