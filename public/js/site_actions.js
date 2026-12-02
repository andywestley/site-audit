/**
 * Global Site Actions Handler
 * 
 * Manages shared interactions like requesting manual scans.
 */
document.addEventListener('click', function(e) {
    // 1. Rescan whole site
    const queueBtn = e.target.closest('.queue-scan-btn');
    if (queueBtn) {
        e.preventDefault();
        e.stopPropagation();
        
        const siteId = queueBtn.getAttribute('data-site-id');
        if (!siteId) {
            console.warn('Site Audit: No site_id found on scan button.');
            return;
        }

        if (!confirm('This will reset all pages to "queued" and the background worker will re-scan them. Continue?')) {
            return;
        }

        queueBtn.disabled = true;
        const originalText = queueBtn.innerHTML;
        queueBtn.textContent = 'Queuing...';

        fetch('/api/queue_scan.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ site_id: parseInt(siteId) })
        })
        .then(async response => {
            const isJson = response.headers.get('content-type')?.includes('application/json');
            const data = isJson ? await response.json() : null;
            
            if (!response.ok) {
                const errorMsg = (data && data.error) ? data.error : `Server responded with status ${response.status}`;
                throw new Error(errorMsg);
            }
            
            if (data && data.success) {
                if (typeof window.showToast !== 'undefined') window.showToast('Manual scan requested!', 'success');
                setTimeout(() => location.reload(), 1500);
            } else {
                throw new Error((data && data.error) || 'Unknown server error');
            }
        })
        .catch(error => {
            if (typeof window.showToast !== 'undefined') window.showToast('Error queuing scan: ' + error.message, 'danger');
            queueBtn.disabled = false;
            queueBtn.innerHTML = originalText;
        });
        return;
    }

    // 2. Rescan single page
    const rescanBtn = e.target.closest('.rescan-page-btn');
    if (rescanBtn) {
        e.preventDefault();
        e.stopPropagation();
        
        const pageId = rescanBtn.getAttribute('data-page-id');
        if (!pageId) {
            console.warn('Site Audit: No page_id found on rescan button.');
            return;
        }

        rescanBtn.disabled = true;
        const originalText = rescanBtn.innerHTML;
        rescanBtn.textContent = 'Queuing...';

        fetch(`/api/scan_page.php?page_id=${pageId}`)
        .then(async response => {
            const isJson = response.headers.get('content-type')?.includes('application/json');
            const data = isJson ? await response.json() : null;
            
            if (!response.ok) {
                const errorMsg = (data && data.error) ? data.error : ((data && data.message) ? data.message : `Server responded with status ${response.status}`);
                throw new Error(errorMsg);
            }
            
            if (data && data.status === 'queued') {
                if (typeof window.showToast !== 'undefined') window.showToast('Page scan queued successfully!', 'success');
                
                const badgeContainer = document.getElementById('page-scan-badge-container');
                if (badgeContainer) {
                    badgeContainer.innerHTML = `
                        <span class="badge bg-white bg-opacity-25 text-white fw-normal">
                            <i class="bi bi-clock-history me-1"></i>Last Scanned: Just now
                        </span>
                        <span class="badge bg-warning text-dark fw-bold ms-2" id="page-queue-badge">
                            <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" style="width: 0.7rem; height: 0.7rem;"></span>
                            Queued (Estimating...)
                        </span>
                    `;
                }
                
                setTimeout(() => location.reload(), 1500);
            } else {
                throw new Error((data && data.message) || 'Unknown server error');
            }
        })
        .catch(error => {
            if (typeof window.showToast !== 'undefined') window.showToast('Error queuing page scan: ' + error.message, 'danger');
            rescanBtn.disabled = false;
            rescanBtn.innerHTML = originalText;
        });
        return;
    }

    // 3. Rescan multiple listed pages
    const rescanPagesBtn = e.target.closest('.rescan-pages-btn');
    if (rescanPagesBtn) {
        e.preventDefault();
        e.stopPropagation();
        
        const rawPageIds = rescanPagesBtn.getAttribute('data-page-ids');
        const siteId = rescanPagesBtn.getAttribute('data-site-id');
        if (!rawPageIds) {
            console.warn('Site Audit: No page_ids found on rescan-pages button.');
            return;
        }

        const pageIds = rawPageIds.split(',').map(id => parseInt(id.trim())).filter(id => !isNaN(id) && id > 0);
        if (pageIds.length === 0) return;

        if (!confirm(`Queue ${pageIds.length} listed page(s) for re-scan?`)) {
            return;
        }

        rescanPagesBtn.disabled = true;
        const originalText = rescanPagesBtn.innerHTML;
        rescanPagesBtn.textContent = 'Queuing...';

        fetch('/api/queue_scan.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ site_id: siteId ? parseInt(siteId) : null, page_ids: pageIds })
        })
        .then(async response => {
            const isJson = response.headers.get('content-type')?.includes('application/json');
            const data = isJson ? await response.json() : null;
            
            if (!response.ok) throw new Error(`API Error (${response.status})`);
            
            if (data && data.success) {
                if (typeof window.showToast !== 'undefined') {
                    window.showToast(`${pageIds.length} page(s) queued for re-scan!`, 'success');
                }
                setTimeout(() => location.reload(), 1200);
            } else {
                throw new Error((data && data.error) || 'Unknown server error');
            }
        })
        .catch(error => {
            if (typeof window.showToast !== 'undefined') {
                window.showToast('Error queuing pages: ' + error.message, 'danger');
            } else {
                alert('Error queuing pages: ' + error.message);
            }
            rescanPagesBtn.disabled = false;
            rescanPagesBtn.innerHTML = originalText;
        });
    }
});

