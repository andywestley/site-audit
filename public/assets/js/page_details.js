document.addEventListener('DOMContentLoaded', () => {
    // 1. Rescan button listener
    document.getElementById('rescanPage')?.addEventListener('click', function() {
        if (!confirm('Queue this page for immediate re-scan?')) return;
        this.disabled = true;
        this.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Queuing...';

        const forcePassive = document.getElementById('forcePassive')?.checked ? 1 : 0;

        fetch('/api/queue_scan.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ 
                page_id: window.PageDetailsConfig.pageId,
                force_passive: forcePassive
            })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                if (typeof window.showToast !== 'undefined') window.showToast('Page queued successfully!', 'success');
                location.reload();
            } else {
                if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + (data.error || 'Unknown error'), 'danger');
                this.disabled = false;
                this.innerHTML = '<i class="bi bi-arrow-clockwise me-1"></i> Request manual scan';
            }
        })
        .catch(err => {
            if (typeof window.showToast !== 'undefined') window.showToast('Connection error', 'danger');
            this.disabled = false;
        });
    });

    // 2. Duration Chart
    const durationChartEl = document.getElementById('durationChart');
    if (durationChartEl && window.PageDetailsConfig && window.PageDetailsConfig.scanLabels) {
        const ctx = durationChartEl.getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: window.PageDetailsConfig.scanLabels,
                datasets: [{
                    label: 'Duration (s)',
                    data: window.PageDetailsConfig.scanDurations,
                    borderColor: '#0d6efd',
                    backgroundColor: 'rgba(13, 110, 253, 0.1)',
                    tension: 0.3,
                    fill: true,
                    pointRadius: 3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: 'seconds' } },
                    x: { display: false }
                }
            }
        });
    }
});
