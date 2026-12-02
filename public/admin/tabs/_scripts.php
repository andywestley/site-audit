<?php
// public/admin/tabs/_scripts.php
?>
<style>
    #adminScheduleGrid .slot {
        min-height: 40px;
        border: 1px solid #eee;
        border-radius: 4px;
        padding: 2px;
        position: relative;
        cursor: pointer;
        transition: background 0.2s;
    }
    #adminScheduleGrid .slot:hover { background-color: rgba(0,123,255,0.05); border-color: #007bff; }
    #adminScheduleGrid .slot.drag-over { background-color: #e3f2fd; border: 2px dashed #007bff; }
    #adminScheduleGrid .job-pill {
        font-size: 0.65rem;
        padding: 1px 4px;
        margin-bottom: 2px;
        border-radius: 3px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        display: block;
        background: #fff;
        border: 1px solid #ddd;
        cursor: grab;
    }
    #adminScheduleGrid .job-pill:active { cursor: grabbing; }
    #adminScheduleGrid .job-pill.dragging { opacity: 0.5; }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const daysShort = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
        const daysFull = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        
        // --- SCHEDULE MANAGER LOGIC ---
        const scheduleGrid = document.getElementById('adminScheduleGrid');
        const scheduleStatus = document.getElementById('scheduleStatus');
        const conflictBanner = document.getElementById('scheduleConflictBanner');
        const conflictText = document.getElementById('scheduleConflictText');
        let allSchedules = [];
        let lockedHours = [];

        function loadAdminSchedules() {
            if (!scheduleGrid) return;
            fetch('/api/schedules.php')
                .then(r => r.json())
                .then(data => {
                    if(data.success) {
                        allSchedules = data.schedules;
                        lockedHours = data.locked_hours || [];
                        
                        if (conflictBanner && conflictText) {
                            if (data.conflicts && data.conflicts.length > 0) {
                                conflictBanner.style.display = 'flex';
                                conflictText.innerHTML = `<strong>${data.conflicts.length} site(s)</strong> (${data.conflicts.map(c => htmlEscape(c.name) + ' at ' + htmlEscape(c.scan_time)).join(', ')}) are set to scan during locked hours.`;
                            } else {
                                conflictBanner.style.display = 'none';
                            }
                        }
                        
                        renderAdminGrid();
                    }
                });
        }

        function htmlEscape(str) {
            return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        function renderAdminGrid() {
            let html = '';
            html += '<div class="bg-white"></div>';
            daysShort.forEach(d => html += `<div class="text-center fw-bold py-2 bg-white border-bottom">${d}</div>`);

            for (let h = 0; h < 24; h++) {
                const isHourLocked = lockedHours.includes(h);
                const timeLabel = `${h.toString().padStart(2, '0')}:00`;
                const labelContent = isHourLocked 
                    ? `<span class="badge bg-secondary text-white py-1 px-1" title="Protected Maintenance Window"><i class="bi bi-lock-fill"></i> ${timeLabel}</span>`
                    : timeLabel;

                html += `<div class="text-end pe-2 text-muted fw-bold bg-white d-flex align-items-center justify-content-end" style="font-size:0.7em; height: 100%;">${labelContent}</div>`;

                for (let d = 0; d < 7; d++) {
                    const jobs = allSchedules.filter(s => {
                        const sHour = parseInt(s.time.split(':')[0]);
                        if (s.frequency === 'daily') return sHour === h;
                        if (s.frequency === 'weekly') return s.day === d && sHour === h;
                        return false;
                    });

                    let bgClass = 'bg-white';
                    let extraStyle = '';
                    if (isHourLocked) {
                        bgClass = 'bg-light';
                        extraStyle = 'background: repeating-linear-gradient(45deg, #f8f9fa, #f8f9fa 6px, #e9ecef 6px, #e9ecef 12px); opacity: 0.85;';
                    } else if (jobs.length > 0) {
                        bgClass = 'bg-success-subtle';
                    }
                    if (!isHourLocked && jobs.length > 2) bgClass = 'bg-warning-subtle';
                    if (!isHourLocked && jobs.length > 5) bgClass = 'bg-danger-subtle';

                    const lockTitle = isHourLocked ? ' (Protected Maintenance Window - Scans Paused)' : '';

                    html += `
                        <div class="slot ${bgClass}" 
                             data-day="${d}" 
                             data-hour="${h}"
                             data-locked="${isHourLocked ? '1' : '0'}"
                             style="${extraStyle}"
                             title="${timeLabel} ${daysFull[d]}${lockTitle}"
                             ondragover="if(!${isHourLocked}) { event.preventDefault(); this.classList.add('drag-over'); }"
                             ondragleave="this.classList.remove('drag-over')"
                             ondrop="handleDrop(event, ${d}, ${h})">
                            ${jobs.map(j => `
                                <div class="job-pill ${isHourLocked ? 'border border-danger border-2 text-danger' : ''}" 
                                     draggable="true" 
                                     ondragstart="handleDragStart(event, ${j.id})"
                                     title="${j.name} (${j.mode})${isHourLocked ? ' - ⚠️ In Protected Window!' : ''}">
                                    ${isHourLocked ? '<i class="bi bi-exclamation-triangle-fill me-1"></i>' : ''}${j.name}
                                </div>
                            `).join('')}
                        </div>
                    `;
                }
            }
            scheduleGrid.innerHTML = html;
        }

        window.handleDragStart = function(e, id) {
            e.dataTransfer.setData('text/plain', id);
            e.target.classList.add('dragging');
        };

        window.handleDrop = function(e, day, hour) {
            e.preventDefault();
            e.currentTarget.classList.remove('drag-over');
            
            const isLocked = lockedHours.includes(hour);
            if (isLocked) {
                const msg = `Hour ${hour.toString().padStart(2, '0')}:00 is a protected maintenance window. Automated scans cannot be placed here.`;
                if (typeof window.showToast !== 'undefined') {
                    window.showToast(msg, 'warning');
                } else {
                    alert(msg);
                }
                return;
            }

            const siteId = e.dataTransfer.getData('text/plain');
            const site = allSchedules.find(s => s.id == siteId);
            if (!site) return;

            const timeStr = `${hour.toString().padStart(2, '0')}:00`;
            const oldDay = site.day;
            const oldTime = site.time;

            site.day = day;
            site.time = timeStr;
            renderAdminGrid();
            scheduleStatus.innerText = `Updating schedule for ${site.name}...`;

            fetch('/api/schedules.php?action=update', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `id=${site.id}&day=${day}&time=${encodeURIComponent(timeStr)}`
            })
            .then(r => r.json())
            .then(res => {
                if(res.success) {
                    scheduleStatus.innerText = `Updated ${site.name} to ${daysFull[day]} at ${timeStr}.`;
                    setTimeout(() => scheduleStatus.innerText = 'Showing all active schedules.', 3000);
                    loadAdminSchedules(); // refresh to update conflicts if any
                } else {
                    const err = res.error || res.message || 'Failed to update schedule';
                    if (typeof window.showToast !== 'undefined') window.showToast("Failed to update schedule: " + err, 'danger');
                    else alert("Failed to update schedule: " + err);
                    site.day = oldDay;
                    site.time = oldTime;
                    renderAdminGrid();
                }
            })
            .catch(err => {
                site.day = oldDay;
                site.time = oldTime;
                renderAdminGrid();
                if (typeof window.showToast !== 'undefined') window.showToast('Network error: ' + err, 'danger');
            });
        };


        // --- STORAGE MANAGER LOGIC ---
        function loadStorageStats() {
            const tbody = document.getElementById('storageTableBody');
            if (!tbody) return;

            fetch('/api/storage.php?action=stats')
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('globalFileCount').innerText = data.global.count.toLocaleString();
                        document.getElementById('globalDiskUsage').innerText = data.global.size_fmt;
                        
                        const bar = document.getElementById('diskUsageBar');
                        bar.style.width = data.global.usage_pct + '%';
                        bar.classList.remove('bg-primary', 'bg-warning', 'bg-danger');
                        if (data.global.usage_pct > 90) bar.classList.add('bg-danger');
                        else if (data.global.usage_pct > 70) bar.classList.add('bg-warning');
                        else bar.classList.add('bg-primary');

                        document.getElementById('diskFree').innerText = data.global.disk_free_fmt + ' free';
                        document.getElementById('diskTotal').innerText = 'of ' + data.global.disk_total_fmt;

                        if (data.sites.length === 0) {
                            tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">No site data found.</td></tr>';
                            return;
                        }

                        let html = '';
                        data.sites.sort((a, b) => b.total_size - a.total_size);
                        data.sites.forEach(site => {
                            html += `
                                <tr>
                                    <td>
                                        <div class="fw-bold">${site.name}</div>
                                        <div class="small text-muted">ID: ${site.id}</div>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-light text-dark border">${site.journey_count} files</span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-light text-dark border">${site.page_count} files</span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-light text-dark border" title="${site.lighthouse_size_fmt || '0 B'}">${site.lighthouse_count || 0} snaps</span>
                                    </td>
                                    <td class="text-center"><div class="fw-bold">${site.total_count}</div></td>
                                    <td class="text-end"><div class="fw-bold text-primary">${site.total_size_fmt}</div></td>
                                    <td class="text-end">
                                        <button class="btn btn-outline-danger btn-sm" onclick="clearSiteScreenshots(${site.id}, '${site.name}')">
                                            <i class="bi bi-eraser"></i> Purge
                                        </button>
                                    </td>
                                </tr>`;
                        });
                        tbody.innerHTML = html;
                    }
                });
        }

        window.clearAllScreenshots = function() {
            if (confirm("CRITICAL WARNING: This will delete EVERY screenshot captured across ALL sites. This action cannot be undone.\n\nAre you absolutely sure?")) {
                fetch('/api/storage.php?action=clear_all')
                    .then(r => r.json())
                    .then(res => {
                        if (res.success) {
                            loadStorageStats();
                            if (typeof window.showToast !== 'undefined') window.showToast("All screenshots have been deleted.", 'success');
                        }
                    });
            }
        };

        window.clearSiteScreenshots = function(id, name) {
            if (confirm(`Delete all screenshots for site "${name}"?`)) {
                fetch(`/api/storage.php?action=clear_site&site_id=${id}`)
                    .then(r => r.json())
                    .then(res => {
                        if (res.success) loadStorageStats();
                    });
            }
        };

        // --- TAB PERSISTENCE ---
        const tabEl = document.querySelectorAll('button[data-bs-toggle="tab"]');
        tabEl.forEach(el => {
            el.addEventListener('shown.bs.tab', event => {
                localStorage.setItem('activeAdminTab', event.target.id);
                
                // Trigger specific data loads
                if (event.target.id === 'schedule-tab') loadAdminSchedules();
                if (event.target.id === 'storage-tab') loadStorageStats();
            });
        });

        const activeTabId = localStorage.getItem('activeAdminTab');
        if (activeTabId) {
            const activeTab = document.getElementById(activeTabId);
            if (activeTab) {
                const bsTab = new bootstrap.Tab(activeTab);
                bsTab.show();
            }
        }

        // Initial Load for whatever is active
        loadAdminSchedules();
        loadStorageStats();
    });
</script>
