document.addEventListener('DOMContentLoaded', () => {
    // 1. Accordion Sorting
    document.querySelectorAll('.sort-action').forEach(item => {
        item.addEventListener('click', function(e) {
            e.preventDefault();
            const sortType = this.getAttribute('data-sort');
            const label = this.getAttribute('data-label');
            const currentLabelEl = document.getElementById('currentSortLabel');
            if (currentLabelEl) currentLabelEl.textContent = label;
            
            const container = document.getElementById('issuesAccordion');
            if (!container) return;
            const items = Array.from(container.querySelectorAll('.accordion-item'));
            
            items.sort((a, b) => {
                if (sortType === 'count') {
                    return parseInt(b.getAttribute('data-count')) - parseInt(a.getAttribute('data-count'));
                } else if (sortType === 'title') {
                    return a.getAttribute('data-title').localeCompare(b.getAttribute('data-title'));
                } else {
                    // Default: code a-z
                    return a.getAttribute('data-code').localeCompare(b.getAttribute('data-code'));
                }
            });
            
            items.forEach(item => container.appendChild(item));
        });
    });

    // 2. Duration Chart
    const durationChartEl = document.getElementById('durationChart');
    if (durationChartEl && window.JourneyDetailsConfig && window.JourneyDetailsConfig.scanLabels) {
        const ctx = durationChartEl.getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: window.JourneyDetailsConfig.scanLabels,
                datasets: [{
                    label: 'Duration (s)',
                    data: window.JourneyDetailsConfig.scanDurations,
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

    // 3. Scan Journey
    document.querySelectorAll('.btn-scan-journey').forEach(btn => {
        btn.addEventListener('click', function() {
            if (!confirm('Queue this journey for immediate scanning?')) return;
            
            const id = this.getAttribute('data-id');
            const origText = this.innerHTML;
            this.disabled = true;
            this.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Scanning...';

            fetch('/api/queue_scan.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ journey_id: id })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (typeof window.showToast !== 'undefined') window.showToast('Journey queued successfully! Results will update in a few moments.', 'success');
                    setTimeout(() => location.reload(), 2000);
                } else {
                    if (typeof window.showToast !== 'undefined') window.showToast('Error: ' + (data.error || 'Unknown error'), 'danger');
                }
                this.disabled = false;
                this.innerHTML = origText;
            })
            .catch(err => {
                if (typeof window.Logger !== 'undefined') window.Logger.error('Journey action failed', { error: err.message });
                if (typeof window.showToast !== 'undefined') window.showToast('Request failed. See logs for details.', 'danger');
                this.disabled = false;
                this.innerHTML = origText;
            });
        });
    });
});
