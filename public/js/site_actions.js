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
});
