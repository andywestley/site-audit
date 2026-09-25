<?php
/**
 * @file compliance_history_chart.php
 * @description Reusable chart component for displaying accessibility compliance trends over time.
 * 
 * @package Site Audit\UI\Charts
 * @author  Site Audit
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
$datasets = $passedDatasets ?? $chartDatasets ?? [];
$title = $chartTitle ?? 'Compliance history';
$description = $chartDescription ?? '';
$noCard = $noCard ?? false;
$isScoreChart = $isScoreChart ?? false;
?>

<?php if (!$noCard): ?>
<div class="card h-100 shadow-sm">
    <div class="card-header bg-white py-3">
        <span class="fw-bold text-muted d-block mb-1"><?= htmlspecialchars($title) ?></span>
        <?php if (!empty($description)): ?>
            <small class="text-muted d-block fw-normal" style="font-size: 0.85rem; line-height: 1.4;"><?= htmlspecialchars($description) ?></small>
        <?php endif; ?>
    </div>
    <div class="card-body">
<?php else: ?>
    <?php if (!empty($description)): ?>
        <p class="text-muted small mb-3"><?= htmlspecialchars($description) ?></p>
    <?php endif; ?>
<?php endif; ?>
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
<?php if (!$noCard): ?>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($labels)): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('<?= htmlspecialchars($chartId) ?>').getContext('2d');
    const labels = <?= json_encode($labels) ?>;
    const datasets = <?= json_encode($datasets) ?>;
    
    // Check if the last label is 'Live'
    const isLive = labels[labels.length - 1] === 'Live';

    new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: datasets.map(ds => {
                if (isLive) {
                    // Make the last point distinct
                    ds.pointStyle = labels.map(l => l === 'Live' ? 'rectRot' : 'circle');
                    ds.pointRadius = labels.map(l => l === 'Live' ? 6 : 3);
                    ds.pointHoverRadius = labels.map(l => l === 'Live' ? 8 : 5);
                    
                    // Make the line dashed for the last segment
                    ds.segment = {
                        borderDash: ctx => ctx.p1DataIndex === labels.length - 1 ? [5, 5] : undefined
                    };
                }
                return ds;
            })
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: true, position: 'bottom' },
                tooltip: { 
                    mode: 'index', 
                    intersect: false,
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            if (label) label += ': ';
                            if (context.parsed.y !== null) label += context.parsed.y;
                            if (context.label === 'Live') label += ' (Real-time)';
                            return label;
                        }
                    }
                }
            },
            scales: {
                y: { 
                    type: 'linear',
                    display: true,
                    position: 'left',
                    <?php if ($isScoreChart): ?>
                    min: 0,
                    max: 100,
                    title: { display: true, text: 'Score (%)' },
                    <?php else: ?>
                    beginAtZero: true, 
                    title: { display: true, text: 'Issues' },
                    <?php endif; ?>
                    grid: { borderDash: [2, 2] }
                },
                <?php if (!$isScoreChart): ?>
                y1: {
                    type: 'linear',
                    display: true,
                    position: 'right',
                    min: 0,
                    suggestedMax: 100, 
                    grid: { display: false },
                    title: { display: true, text: 'Score' }
                },
                <?php endif; ?>
                x: { grid: { display: false } }
            }
        }
    });
});
</script>

<?php if (in_array('Live', $labels)): ?>
<div class="px-3 pb-2">
    <div class="alert alert-light border-0 small py-1 px-2 mb-0 d-inline-flex align-items-center text-muted">
        <i class="bi bi-info-circle me-2"></i>
        <span>The final point on this chart represents **real-time data** since the last recorded scan.</span>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
<?php
// Clean up variables to prevent global state pollution across multiple includes in the same request.
unset($passedDatasets);
unset($chartId);
unset($chartTitle);
unset($chartDescription);
unset($isScoreChart);
unset($noCard);
?>
