<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card bg-light border-0 text-center p-3">
            <div class="text-uppercase text-muted small fw-bold">Penalization Logic</div>
            <div class="h5 mb-0">The 80/20 Rule</div>
            <small class="text-muted mt-1">Unique violation types contribution: <strong>80%</strong>.<br>Total frequency contribution: <strong>20%</strong>.</small>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card bg-light border-0 text-center p-3">
            <div class="text-uppercase text-muted small fw-bold">Mathematical Model</div>
            <div class="h5 mb-0">60/20/20 Split</div>
            <small class="text-muted mt-1">Balanced weighting of <strong>Density</strong>, <strong>Breadth</strong>, and <strong>Excellence</strong> components.</small>
        </div>
    </div>
</div>

<div class="card bg-white border rounded p-3 mb-4">
    <h3 class="text-uppercase text-muted small fw-bold mb-3 h6">Formula Verification</h3>
    <div class="font-monospace small p-2 bg-light rounded text-center mb-0">
        EngineScore = (Density × 0.6) + (Breadth × 0.2) + (Excellence × 0.2)
    </div>
</div>

<div class="table-responsive">
    <table class="table table-bordered align-middle">
        <thead class="bg-light">
            <tr>
                <th>Component</th>
                <th width="15%" class="text-center">Weight</th>
                <th width="15%" class="text-center">Your Score</th>
                <th>Description</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><strong>1. Issue Density</strong></td>
                <td class="text-center">60%</td>
                <td class="text-center fw-bold text-primary"><?= $stats['breakdown']['compliance'] ?? '--' ?></td>
                <td><small>Weighted impact of failures relative to page count and severity multipliers.</small></td>
            </tr>
            <tr>
                <td><strong>2. Criteria Breadth</strong></td>
                <td class="text-center">20%</td>
                <td class="text-center fw-bold text-primary"><?= $stats['breakdown']['breadth'] ?? '--' ?></td>
                <td><small>Diversity of unique compliance criteria impacted by findings.</small></td>
            </tr>
            <tr>
                <td><strong>3. Excellence</strong></td>
                <td class="text-center">20%</td>
                <td class="text-center fw-bold text-primary"><?= $stats['breakdown']['excellence'] ?? '--' ?></td>
                <td><small>Bonus weighting for high-impact best practices and advanced accessibility tiering.</small></td>
            </tr>
        </tbody>
    </table>
</div>
