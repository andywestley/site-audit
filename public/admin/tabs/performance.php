<?php
// public/admin/tabs/performance.php
if (!isset($pdo)) {
    // Safety check to ensure it's included inside index.php
    die("Direct access not allowed");
}

// Determine the starting point for the 30-day trend chart.
// Anchor the 30 days relative to the most recent scan to ensure trend charts remain populated
// and visually complete in environments with historical or static seed data.
$latestScanTimeStmt = $pdo->query("SELECT MAX(created_at) FROM scan_history");
$latestScanTime = $latestScanTimeStmt->fetchColumn();
$sinceDate = $latestScanTime 
    ? date('Y-m-d H:i:s', strtotime($latestScanTime . ' -30 days')) 
    : date('Y-m-d H:i:s', strtotime('-30 days'));

// 1. Fetch overall summary metrics
$totalScansStmt = $pdo->query("SELECT COUNT(*) FROM scan_history");
$totalScans = $totalScansStmt->fetchColumn();

$avgDurationStmt = $pdo->query("SELECT AVG(duration_ms) FROM scan_history");
$avgDurationGlobal = $avgDurationStmt->fetchColumn() ?: 0;

// 2. Fetch Performance stats per Site for the summary table
$sitesPerfStmt = $pdo->prepare("
    SELECT 
        s.id as site_id,
        s.name as site_name,
        COUNT(sh.id) as page_scans,
        AVG(sh.duration_ms) as avg_duration_ms,
        MIN(sh.duration_ms) as min_duration_ms,
        MAX(sh.duration_ms) as max_duration_ms,
        MAX(sh.created_at) as latest_scan
    FROM scan_history sh
    JOIN pages p ON sh.page_id = p.id
    JOIN sites s ON p.site_id = s.id
    GROUP BY s.id, s.name
    ORDER BY page_scans DESC
");
$sitesPerfStmt->execute();
$sitesPerformance = $sitesPerfStmt->fetchAll(PDO::FETCH_ASSOC);

// 3. Fetch Trend Data (Daily Average Scan Duration per Site for last 30 days)
$trendStmt = $pdo->prepare("
    SELECT 
        s.id as site_id,
        s.name as site_name,
        DATE(sh.created_at) as scan_date,
        AVG(sh.duration_ms) as avg_duration_ms
    FROM scan_history sh
    JOIN pages p ON sh.page_id = p.id
    JOIN sites s ON p.site_id = s.id
    WHERE sh.created_at >= :sinceDate
    GROUP BY s.id, s.name, DATE(sh.created_at)
    ORDER BY scan_date ASC
");
$trendStmt->execute([':sinceDate' => $sinceDate]);
$trendRaw = $trendStmt->fetchAll(PDO::FETCH_ASSOC);

// Process trend data for Chart.js
$dates = [];
$siteTrends = []; // site_id => ['name' => ..., 'data' => [date => avg]]

foreach ($trendRaw as $row) {
    $date = $row['scan_date'];
    $siteId = $row['site_id'];
    $siteName = $row['site_name'];
    $avgSec = round($row['avg_duration_ms'] / 1000, 2);
    
    if (!in_array($date, $dates)) {
        $dates[] = $date;
    }
    
    if (!isset($siteTrends[$siteId])) {
        $siteTrends[$siteId] = [
            'name' => $siteName,
            'data' => []
        ];
    }
    $siteTrends[$siteId]['data'][$date] = $avgSec;
}

sort($dates); // Ensure dates are in chronological order

// Prepare Chart.js Datasets
$chartDatasets = [];
$colorIndex = 0;

function getChartColor(int $index): string {
    $colors = ['#0d6efd', '#198754', '#dc3545', '#ffc107', '#0dcaf0', '#6610f2', '#fd7e14', '#f43f5e'];
    if (isset($colors[$index])) {
        return $colors[$index];
    }
    $hue = ($index * 137.5) % 360;
    return "hsl($hue, 70%, 50%)";
}

foreach ($siteTrends as $siteId => $trend) {
    $color = getChartColor($colorIndex++);
    $datasetData = [];
    foreach ($dates as $date) {
        $datasetData[] = $trend['data'][$date] ?? null; // Use null for missing dates to create a gap in Chart.js
    }
    
    $chartDatasets[] = [
        'label' => $trend['name'],
        'data' => $datasetData,
        'borderColor' => $color,
        'backgroundColor' => 'transparent',
        'borderWidth' => 2,
        'tension' => 0.3,
        'spanGaps' => true
    ];
}
?>

<div class="tab-pane fade" id="performance" role="tabpanel">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5>Scan Performance Dashboard</h5>
            <p class="text-muted small mb-0">Track and compare site-level crawling and scanning times to measure optimization impact.</p>
        </div>
    </div>

    <!-- Summary cards -->
    <div class="row mb-4">
        <div class="col-md-6 mb-3">
            <div class="card border-0 bg-light shadow-sm">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small text-uppercase fw-bold">Overall Scans Recorded</div>
                        <h3 class="mb-0 fw-bold mt-1 text-primary"><?= number_format($totalScans) ?></h3>
                    </div>
                    <i class="bi bi-activity text-primary fs-3"></i>
                </div>
            </div>
        </div>
        <div class="col-md-6 mb-3">
            <div class="card border-0 bg-light shadow-sm">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small text-uppercase fw-bold">Global Average Scan Time</div>
                        <h3 class="mb-0 fw-bold mt-1 text-success"><?= number_format($avgDurationGlobal / 1000, 2) ?>s</h3>
                    </div>
                    <i class="bi bi-clock-history text-success fs-3"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Trend Line Chart -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3 border-bottom-0 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold"><i class="bi bi-graph-up me-2 text-primary"></i>Daily Scan Time Trends (Last 30 Days)</h6>
            <span class="badge bg-light text-dark border">Average Duration (seconds)</span>
        </div>
        <div class="card-body">
            <?php if (empty($dates)): ?>
                <div class="py-5 text-center text-muted">
                    <i class="bi bi-bar-chart fs-1 mb-2 d-block"></i>
                    No historic trend data found. Scans must complete to generate performance metrics.
                </div>
            <?php else: ?>
                <div style="height: 320px; position: relative;">
                    <canvas id="scanTrendsChart"></canvas>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Sites Performance Summary Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3 border-bottom-0">
            <h6 class="mb-0 fw-bold"><i class="bi bi-table me-2 text-success"></i>Performance Summary by Site</h6>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">Site Name</th>
                            <th class="text-center">Total Scans</th>
                            <th class="text-center">Avg Duration</th>
                            <th class="text-center">Min Duration</th>
                            <th class="text-center">Max Duration</th>
                            <th class="pe-4 text-end">Latest Scan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($sitesPerformance)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">No scan history recorded.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($sitesPerformance as $row): ?>
                                <tr>
                                    <td class="ps-4 fw-medium text-dark"><?= htmlspecialchars($row['site_name']) ?></td>
                                    <td class="text-center"><?= number_format($row['page_scans']) ?></td>
                                    <td class="text-center fw-bold text-success"><?= number_format($row['avg_duration_ms'] / 1000, 2) ?>s</td>
                                    <td class="text-center text-muted"><?= number_format($row['min_duration_ms'] / 1000, 2) ?>s</td>
                                    <td class="text-center text-muted"><?= number_format($row['max_duration_ms'] / 1000, 2) ?>s</td>
                                    <td class="pe-4 text-end text-muted small"><?= $row['latest_scan'] ?: 'Never' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($dates)): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('scanTrendsChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode(array_map(function($d) {
                return date('M d', strtotime($d));
            }, $dates)) ?>,
            datasets: <?= json_encode($chartDatasets) ?>
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        boxWidth: 12,
                        padding: 15,
                        font: {
                            size: 11
                        }
                    }
                },
                tooltip: {
                    padding: 10,
                    callbacks: {
                        label: function(context) {
                            return context.dataset.label + ': ' + context.parsed.y + 's';
                        }
                    }
                }
            },
            scales: {
                y: {
                    title: {
                        display: true,
                        text: 'Duration (seconds)',
                        font: {
                            weight: 'bold'
                        }
                    },
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(0,0,0,0.05)'
                    }
                },
                x: {
                    grid: {
                        display: false
                    }
                }
            }
        }
    });
});
</script>
<?php endif; ?>
