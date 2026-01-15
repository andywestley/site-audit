<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../db/database.sqlite');
$pdo = $db->getPdo();

// DEFINITIVE EXPECTED SCHEMA
$expected = [
    'sites' => [
        'columns' => ['id', 'name', 'base_url', 'frequency', 'scan_time', 'last_scan_date', 'enabled']
    ],
    'pages' => [
        'columns' => ['id', 'site_id', 'url', 'status', 'last_checked', 'issue_count']
    ],
    'issues' => [
        'columns' => ['id', 'page_id', 'code', 'message', 'selector', 'type', 'context', 'wcag_criteria']
    ],
    'scan_history' => [
        'columns' => ['id', 'page_id', 'status_code', 'success', 'message', 'duration_ms', 'error_count', 'warning_count', 'created_at']
    ],
    'site_stats_history' => [
        'columns' => ['id', 'site_id', 'total_issues', 'total_pages', 'issue_breakdown', 'recorded_at']
    ],
    'users' => [
        'columns' => ['id', 'username', 'password', 'created_at']
    ],
    'sessions' => [
        'columns' => ['id', 'user_id', 'token', 'expires_at']
    ],
    'settings' => [
        'columns' => ['key', 'value']
    ]
];

$results = [];

foreach ($expected as $tableName => $specs) {
    // Check if table exists
    $stmt = $pdo->prepare("SELECT count(*) FROM sqlite_master WHERE type='table' AND name=?");
    $stmt->execute([$tableName]);
    $exists = $stmt->fetchColumn() > 0;

    $tableResult = [
        'name' => $tableName,
        'exists' => $exists,
        'missing_columns' => [],
        'extra_columns' => [],
        'status' => 'OK' // Default
    ];

    if ($exists) {
        // Check Columns
        $stmt = $pdo->query("PRAGMA table_info($tableName)");
        $actualCols = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $actualColNames = array_column($actualCols, 'name');

        // Check for missing
        foreach ($specs['columns'] as $col) {
            if (!in_array($col, $actualColNames)) {
                $tableResult['missing_columns'][] = $col;
            }
        }

        // Check for extra (optional, but good to know)
        foreach ($actualColNames as $col) {
            if (!in_array($col, $specs['columns'])) {
                $tableResult['extra_columns'][] = $col;
            }
        }

        if (!empty($tableResult['missing_columns'])) {
            $tableResult['status'] = 'MISSING COLUMNS';
        }
    } else {
        $tableResult['status'] = 'MISSING TABLE';
    }

    $results[] = $tableResult;
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-10">
        <div class="card shadow-sm">
            <div class="card-header bg-info text-white d-flex justify-content-between align-items-center">
                <span><i class="bi bi-search me-2"></i> Database Schema Verification</span>
                <a href="migrate.php" class="btn btn-sm btn-light text-primary fw-bold">Run Migration to Fix</a>
            </div>
            <div class="card-body">
                <p>Comparing your <strong>Live Database</strong> against the <strong>Expected Code Configuration</strong>.</p>
                
                <table class="table table-bordered">
                    <thead class="table-light">
                        <tr>
                            <th>Table</th>
                            <th>Status</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($results as $r): ?>
                            <?php 
                                $rowClass = '';
                                if ($r['status'] === 'OK') $rowClass = 'table-success';
                                elseif ($r['status'] === 'MISSING COLUMNS') $rowClass = 'table-warning';
                                else $rowClass = 'table-danger';
                            ?>
                            <tr class="<?= $rowClass ?>">
                                <td class="fw-bold"><?= htmlspecialchars($r['name']) ?></td>
                                <td class="fw-bold">
                                    <?php if ($r['status'] === 'OK'): ?>
                                        <div class="text-success"><i class="bi bi-check-circle-fill"></i> OK</div>
                                    <?php else: ?>
                                        <div class="text-danger"><i class="bi bi-x-circle-fill"></i> <?= $r['status'] ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($r['missing_columns'])): ?>
                                        <div class="text-danger mb-1">
                                            <strong>Missing:</strong> 
                                            <?= implode(', ', $r['missing_columns']) ?>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($r['extra_columns'])): ?>
                                        <div class="text-muted small">
                                            <strong>Extra:</strong> 
                                            <?= implode(', ', $r['extra_columns']) ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($r['status'] === 'OK'): ?>
                                        <span class="text-muted small">All <?= count($expected[$r['name']]['columns']) ?> columns present.</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
