/**
 * @file queue_monitor.js
 * @description Real-time queue pagination, batch highlighting, and bulk action handling for Scan Queue Monitor.
 * 
 * @package Site Audit\UI\Monitor
 */

let isSelectionActive = false;
let selectedIds = new Set();
let currentQueuePage = 1;
let currentQueueLimit = 50;
let totalQueuePages = 1;
let lastWorkerBatchId = null;
let lastJobsProcessedSum = 0;
const batchJobMap = new Map();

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
    if (!bulkDiv) return;
    if (selectedIds.size > 0) {
        bulkDiv.classList.remove('d-none');
    } else {
        bulkDiv.classList.add('d-none');
    }
}

function executeBulkAction() {
    const actionEl = document.getElementById('bulkActionSelect');
    if (!actionEl) return;
    const action = actionEl.value;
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
            const selectAllEl = document.getElementById('selectAllQueue');
            if (selectAllEl) selectAllEl.checked = false;
            batchJobMap.clear();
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
            if (typeof updateCommonStats === 'function') {
                updateCommonStats(data);
            }

            const now = Math.floor(Date.now() / 1000);

            // Pagination Logic
            if (data.queued_pagination) {
                const pg = data.queued_pagination;
                totalQueuePages = Math.ceil(pg.total_queued / pg.limit) || 1;
                const pageInd = document.getElementById('queuePageIndicator');
                if (pageInd) pageInd.innerText = `Page ${pg.current_page} of ${totalQueuePages}`;

                // Update Pagination UI
                const firstBtn = document.getElementById('liQueueFirst');
                const prevBtn = document.getElementById('liQueuePrev');
                const nextBtn = document.getElementById('liQueueNext');
                const lastBtn = document.getElementById('liQueueLast');

                if (firstBtn) firstBtn.classList.toggle('disabled', pg.current_page <= 1);
                if (prevBtn) prevBtn.classList.toggle('disabled', pg.current_page <= 1);
                if (nextBtn) nextBtn.classList.toggle('disabled', pg.current_page >= totalQueuePages);
                if (lastBtn) lastBtn.classList.toggle('disabled', pg.current_page >= totalQueuePages);
            }

            // Queued Pages List
            const queuedTableBody = document.getElementById('queuedJobsTable');
            const totalQueued = data.queued_pagination ? data.queued_pagination.total_queued : (data.queued ?? 0);
            const currentPage = data.queued_pagination ? data.queued_pagination.current_page : 1;
            const pageLimit = data.queued_pagination ? data.queued_pagination.limit : 50;

            // Dynamic Batch Calculation
            const configBatchLimit = parseInt(data.worker_limit) || 10;
            const activeWorkers = (data.active_workers || []).filter(w => w.is_running !== false);

            let totalBatchLimit = 0;
            let totalStarted = 0;
            let activeRemaining = 0;
            let batchHighlightCount = 0;
            let batchContextText = '';

            if (activeWorkers.length > 0) {
                const currentWorkerIds = activeWorkers.map(w => w.id).sort().join(',');
                const currentProcessedSum = activeWorkers.reduce((sum, w) => sum + (parseInt(w.jobs_processed) || 0), 0);

                // Reset batch cache if worker instances changed or new batch cycle started (processed count rolled over)
                if (lastWorkerBatchId !== currentWorkerIds || currentProcessedSum < lastJobsProcessedSum) {
                    batchJobMap.clear();
                    lastWorkerBatchId = currentWorkerIds;
                }
                lastJobsProcessedSum = currentProcessedSum;

                activeWorkers.forEach(w => {
                    const limit = parseInt(w.batch_limit) || configBatchLimit;
                    const processed = parseInt(w.jobs_processed) || 0;
                    const isBusy = (data.active_jobs || []).some(j => j.worker_id === w.id);
                    const startedForWorker = processed + (isBusy ? 1 : 0);
                    const remainingForWorker = Math.max(0, limit - startedForWorker);

                    totalBatchLimit += limit;
                    totalStarted += startedForWorker;
                    activeRemaining += remainingForWorker;
                });

                if (activeRemaining > 0) {
                    batchHighlightCount = activeRemaining;
                    batchContextText = `active scanner (${activeRemaining} remaining of ${totalBatchLimit})`;
                } else {
                    batchJobMap.clear();
                    totalBatchLimit = configBatchLimit;
                    totalStarted = 0;
                    batchHighlightCount = configBatchLimit;
                    batchContextText = `next scanner run (${configBatchLimit} batch limit)`;
                }
            } else {
                if (lastWorkerBatchId !== 'none') {
                    batchJobMap.clear();
                    lastWorkerBatchId = 'none';
                    lastJobsProcessedSum = 0;
                }
                totalBatchLimit = configBatchLimit;
                totalStarted = 0;
                batchHighlightCount = configBatchLimit;
                batchContextText = `next scanner run (${configBatchLimit} batch limit)`;
            }

            // Update Batch Badge in Header
            const batchIndicatorEl = document.getElementById('queueBatchIndicator');
            if (batchIndicatorEl) {
                if (totalQueued > 0 && batchHighlightCount > 0) {
                    batchIndicatorEl.style.display = 'inline-block';
                    const displayCount = Math.min(batchHighlightCount, totalQueued);
                    const batchOnPage = Math.ceil(batchHighlightCount / pageLimit) || 1;
                    if (currentPage > batchOnPage) {
                        batchIndicatorEl.innerHTML = `<i class="bi bi-collection-play me-1"></i>Current Batch: ${displayCount} of ${totalBatchLimit} (on Page ${batchOnPage})`;
                    } else if (activeRemaining > 0 && totalStarted > 0) {
                        batchIndicatorEl.innerHTML = `<i class="bi bi-collection-play me-1"></i>Current Batch: ${displayCount} of ${totalBatchLimit} remaining`;
                    } else {
                        batchIndicatorEl.innerHTML = `<i class="bi bi-collection-play me-1"></i>Current Batch: ${displayCount}${totalQueued < totalBatchLimit ? ' of ' + totalBatchLimit : ''} items`;
                    }
                    batchIndicatorEl.title = `Current batch capacity: ${totalBatchLimit} (${batchContextText})`;
                } else {
                    batchIndicatorEl.style.display = 'none';
                }
            }

            if (!data.queued_list || data.queued_list.length === 0) {
                if (queuedTableBody) queuedTableBody.innerHTML = '<tr><td colspan="4" class="text-center">Queue empty.</td></tr>';
            } else if (queuedTableBody) {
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
                    const label = (typeof formatDisplayUrl === 'function') ? formatDisplayUrl(job.display_url || job.url) : (job.display_url || job.url);
                    const globalIndex = (data.queued_pagination ? ((data.queued_pagination.current_page - 1) * data.queued_pagination.limit) : 0) + index + 1;
                    const isInBatch = globalIndex <= batchHighlightCount;

                    let batchNumber = null;
                    if (isInBatch) {
                        const jobIdKey = String(job.id);
                        if (batchJobMap.has(jobIdKey)) {
                            batchNumber = batchJobMap.get(jobIdKey);
                        } else {
                            batchNumber = Math.min(totalBatchLimit, totalStarted + globalIndex);
                            batchJobMap.set(jobIdKey, batchNumber);
                        }
                    }
                    
                    let estTimeStr = '<span class="text-muted small">Paused (No workers)</span>';
                    if (activeWorkersCount > 0) {
                        const msFromNow = (globalIndex / activeWorkersCount) * avgDurationMs;
                        const estDate = new Date(now * 1000 + msFromNow);
                        
                        if (msFromNow < 3600000) {
                            const mins = Math.max(1, Math.ceil(msFromNow / 60000));
                            estTimeStr = `<small class="text-muted" title="Based on ${Math.round(avgDurationMs/1000)}s avg">Ready in ${mins} min${mins !== 1 ? 's' : ''}</small>`;
                        } else {
                            estTimeStr = `<small class="text-muted" title="Based on ${Math.round(avgDurationMs/1000)}s avg">Ready at ${estDate.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}</small>`;
                        }
                    }

                    let dividerRow = '';
                    if (globalIndex === batchHighlightCount && globalIndex < totalQueued) {
                        dividerRow = `
                            <tr class="table-light border-top border-bottom border-2 border-primary text-center">
                                <td colspan="4" class="py-2 px-3 small bg-light bg-opacity-75 text-secondary">
                                    <div class="d-flex align-items-center justify-content-center gap-2">
                                        <i class="bi bi-arrow-down-circle text-primary"></i>
                                        <strong class="text-dark">End of Current Batch</strong>
                                        <span class="text-muted">&bull; ${activeRemaining > 0 ? `${activeRemaining} queued items remaining in batch of ${totalBatchLimit}` : `Next ${batchHighlightCount} items handled by ${batchContextText}`}</span>
                                    </div>
                                </td>
                            </tr>
                        `;
                    }
                    
                    return `
                        <tr class="${isInBatch ? 'table-primary table-batch-item' : ''}">
                            <td><input type="checkbox" class="queue-item-check" value="${job.id}" onclick="toggleItem('${job.id}')"></td>
                            <td><small>${job.site_name}</small></td>
                            <td class="text-wrap">
                                ${job.priority > 0 ? '<span class="badge bg-warning text-dark me-1" title="Prioritized">Priority</span>' : ''}
                                ${isInBatch ? `<span class="badge bg-primary text-white me-1" style="font-size: 0.7rem;" title="Part of current batch run (Job ${batchNumber} of ${totalBatchLimit})"><i class="bi bi-collection-play me-1"></i>Batch #${batchNumber} of ${totalBatchLimit}</span>` : ''}
                                <a href="${job.link_url || '#'}" title="${job.url}" class="text-break">${label}</a>
                            </td>
                            <td>${estTimeStr}</td>
                        </tr>
                    ` + dividerRow;
                }).join('');
            }

            // Recent Jobs
            const tableBody = document.getElementById('recentJobsTable');
            if (tableBody) {
                const displayJobs = (data.recent_jobs || []).slice(0, 5);
                
                if (displayJobs.length === 0) {
                    tableBody.innerHTML = '<tr><td colspan="5" class="text-center py-3">No recent activity.</td></tr>';
                } else {
                    tableBody.innerHTML = displayJobs.map(job => {
                        const label = (typeof formatDisplayUrl === 'function') ? formatDisplayUrl(job.display_url || job.url) : (job.display_url || job.url);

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
                                <td class="align-middle pe-3"><small class="text-nowrap" title="UTC: ${job.created_at}">${
                                    typeof formatLocalDateTime === 'function' ? formatLocalDateTime(job.created_at) : (job.created_at.split(' ')[1] || job.created_at)
                                }</small></td>
                            </tr>
                        `;
                    }).join('');
                }
            }
        })
        .catch(err => {
            if (typeof window.Logger !== 'undefined') window.Logger.error('Failed to poll status', {error: err.toString()});
        });
}

// Initial call and poll every 2 seconds
updateStats();
setInterval(updateStats, 2000);
