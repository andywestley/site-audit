<?php
require_once __DIR__ . '/../boot.php';

$view = 'static';
$sort = $_GET['sort'] ?? 'total_count';
$dir = $_GET['dir'] ?? 'DESC';

// Fetch Static Lens issues
// We need a method in ViolationRepository for this.
// For now, let's use getAllViolations with a filter or a new method.
$siteIssues = $repo->getStaticViolations($site_id, $wcagFilter, $sort, $dir);

// Dashboard data
$currentStats = $staticStats;
$dashUnique = count($siteIssues);
$dashInstances = array_sum(array_column($siteIssues, 'total_count'));

$breadcrumbs[] = ['label' => 'Static Accessibility'];

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm bg-danger text-white">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center">
                        <div class="bg-white bg-opacity-25 rounded-circle p-2 me-3">
                            <i class="bi bi-file-earmark-code fs-3"></i>
                        </div>
                        <div>
                            <h1 class="h3 mb-0"><?= htmlspecialchars($site['name']) ?></h1>
                            <span class="badge bg-white bg-opacity-25 fw-normal">
                                Target: WCAG <?= htmlspecialchars($site['target_version'] ?? '2.2') ?> <?= htmlspecialchars($site['target_level'] ?? 'AA') ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="d-flex gap-2">
                        <!-- Actions Dropdown -->
                        <div class="btn-group">
                            <button type="button" class="btn btn-light dropdown-toggle" data-bs-toggle="dropdown">
                                Actions
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                <li><a class="dropdown-item" href="/site/<?= $site_id ?>/settings.php"><i class="bi bi-gear me-2"></i>Settings</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><button class="dropdown-item text-warning" id="queueScan"><i class="bi bi-arrow-clockwise me-2"></i>Request Manual Scan</button></li>
                            </ul>
                        </div>

                        <!-- Export Dropdown -->
                        <div class="btn-group">
                            <button type="button" class="btn btn-outline-light dropdown-toggle" data-bs-toggle="dropdown">
                                Export
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                <li><h6 class="dropdown-header">Reports</h6></li>
                                <li><a class="dropdown-item" href="/api/export_report.php?id=<?= $site_id ?>&format=html" target="_blank">Executive Summary</a></li>
                                <li><a class="dropdown-item" href="/api/export_report.php?id=<?= $site_id ?>&format=md">Criteria Report</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><h6 class="dropdown-header">Statement</h6></li>
                                <li><a class="dropdown-item" href="/api/export_statement.php?id=<?= $site_id ?>" target="_blank">Web Statement</a></li>
                                <li><a class="dropdown-item" href="/api/export_statement.php?id=<?= $site_id ?>&format=pdf" target="_blank">PDF Export</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><h6 class="dropdown-header">Data</h6></li>
                                <li><a class="dropdown-item" href="/api/export_report.php?id=<?= $site_id ?>&format=csv">Developer CSV</a></li>
                            </ul>
                        </div>
                    </div>
                </div>
                
                <div class="mt-2">
                    <h5 class="mb-1">Static Accessibility Lens</h5>
                    <p class="mb-0 opacity-75">Core WCAG compliance auditing using automated Axe-core analysis.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/site_header.php'; ?>

<div class="card shadow-sm mb-4">
    <?php require __DIR__ . '/../../views/site_issues.php'; ?>
</div>
<?php require __DIR__ . '/../shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
