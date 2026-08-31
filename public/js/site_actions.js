/**
 * Global Site Actions Handler
 * 
 * Manages shared interactions like requesting manual scans.
 */
document.addEventListener('DOMContentLoaded', function() {
    const queueBtns = document.querySelectorAll('.queue-scan-btn');
    
    queueBtns.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            
            const siteId = this.getAttribute('data-site-id');
            if (!siteId) {
                if (typeof window.Logger !== 'undefined') window.Logger.error('Site Audit: No site_id found on scan button.');
                return;
            }

            if (!confirm('This will reset all pages to "queued" and the background worker will re-scan them. Continue?')) {
                return;
            }

            this.disabled = true;
            const originalText = this.innerHTML;
            this.textContent = 'Queuing...';

            fetch('/api/queue_scan.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ site_id: parseInt(siteId) })
            })
            .then(async response => {
                const isJson = response.headers.get('content-type')?.includes('application/json');
                const data = isJson ? await response.json() : null;
                
                if (!response.ok) throw new Error(`API Error (${response.status})`);
                
                if (data && data.success) {
                    if (typeof window.showToast !== 'undefined') window.showToast('Manual scan requested!', 'success');
                    setTimeout(() => location.reload(), 1500); // Give time for toast
                } else {
                    throw new Error(data.error || 'Unknown server error');
                }
            })
            .catch(error => {
                if (typeof window.showToast !== 'undefined') window.showToast('Error queuing scan: ' + error.message, 'danger');
                this.disabled = false;
                this.innerHTML = originalText;
            });
        });
    });

    const rescanBtns = document.querySelectorAll('.rescan-page-btn');
    rescanBtns.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            
            const pageId = this.getAttribute('data-page-id');
            if (!pageId) {
                if (typeof window.Logger !== 'undefined') window.Logger.error('Site Audit: No page_id found on rescan button.');
                return;
            }

            this.disabled = true;
            const originalText = this.innerHTML;
            this.textContent = 'Queuing...';

            fetch(`/api/scan_page.php?page_id=${pageId}`)
            .then(async response => {
                const isJson = response.headers.get('content-type')?.includes('application/json');
                const data = isJson ? await response.json() : null;
                
                if (!response.ok) throw new Error(`API Error (${response.status})`);
                
                if (data && data.status === 'queued') {
                    if (typeof window.showToast !== 'undefined') window.showToast('Page scan queued successfully!', 'success');
                    
                    // Update the UI header badge if it exists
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
                this.disabled = false;
                this.innerHTML = originalText;
            });
        });
    });

    const rescanPagesBtns = document.querySelectorAll('.rescan-pages-btn');
    rescanPagesBtns.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            
            const rawPageIds = this.getAttribute('data-page-ids');
            const siteId = this.getAttribute('data-site-id');
            if (!rawPageIds) {
                if (typeof window.Logger !== 'undefined') window.Logger.error('Site Audit: No page_ids found on rescan-pages button.');
                return;
            }

            const pageIds = rawPageIds.split(',').map(id => parseInt(id.trim())).filter(id => !isNaN(id) && id > 0);
            if (pageIds.length === 0) return;

            if (!confirm(`Queue ${pageIds.length} listed page(s) for re-scan?`)) {
                return;
            }

            this.disabled = true;
            const originalText = this.innerHTML;
            this.textContent = 'Queuing...';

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
                    if (typeof window.showToast !== 'undefined') window.showToast(`${pageIds.length} page(s) queued for re-scan!`, 'success');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    throw new Error(data.error || 'Unknown server error');
                }
            })
            .catch(error => {
                if (typeof window.showToast !== 'undefined') window.showToast('Error queuing pages: ' + error.message, 'danger');
                this.disabled = false;
                this.innerHTML = originalText;
            });
        });
    });
});

