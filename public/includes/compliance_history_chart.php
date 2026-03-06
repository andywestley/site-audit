<?php
/**
 * @file compliance_history_chart.php
 * @description Reusable chart component for displaying accessibility compliance trends over time.
 * 
 * @package FourCore\UI\Charts
 * @author  FourCore
 */
/**
 * Modular Compliance History Chart Component
 * @param string $chartId Unique ID for the canvas
 * @param array $labels Labels for the X-axis (strings)
 * @param array $datasets Array of datasets for Chart.js
 * @param string $title Title of the card (default: Compliance history)
 */
$chartId = $chartId ?? 'complianceChart';
$labels = $chartLabels ?? [];
$datasets = $chartDatasets ?? [];
$title = $chartTitle ?? 'Compliance history';
?>

<div class="card h-100 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-bold text-muted"><?= htmlspecialchars($title) ?></span>
    </div>
    <div class="card-body">
        <?php if (!empty($labels)): ?>
            <div style="height: 250px;">
                <canvas id="<?= htmlspecialchars($chartId) ?>"></canvas>
            </div>
        <?php else: ?>
            <div class="d-flex align-items-center justify-content-center h-100 text-muted" style="min-height: 200px;">
                <div class="text-center">
                    <i class="bi bi-bar-chart fs-1 opacity-25"></i>
                    <p class="mb-0 mt-2">Not enough data for trend analysis.</p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($labels)): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('<?= htmlspecialchars($chartId) ?>').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode($labels) ?>,
            datasets: <?= json_encode($datasets) ?>
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: true, position: 'bottom' },
                tooltip: { mode: 'index', intersect: false }
            },
            scales: {
                y: { 
                    type: 'linear',
                    display: true,
                    position: 'left',
                    beginAtZero: true, 
                    grid: { borderDash: [2, 2] },
                    title: { display: true, text: 'Issues' }
                },
                y1: {
                    type: 'linear',
                    display: true,
                    position: 'right',
                    min: 0,
                    suggestedMax: 100, 
                    grid: { display: false },
                    title: { display: true, text: 'Score' }
                },
                x: { grid: { display: false } }
            }
        }
    });
});
</script>
<?php endif; ?>
