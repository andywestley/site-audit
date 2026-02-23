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
require __DIR__ . '/../../includes/site_header.php';
require __DIR__ . '/../../includes/site_dashboard.php';
?>

<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm bg-danger text-white">
            <div class="card-body p-4">
                <div class="d-flex align-items-center">
                    <div class="bg-white bg-opacity-25 rounded-circle p-3 me-3">
                        <i class="bi bi-file-earmark-code fs-1"></i>
                    </div>
                    <div>
                        <h2 class="mb-1">Static Accessibility Lens</h2>
                        <p class="mb-0 opacity-75">Core WCAG compliance auditing using automated Axe-core analysis.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <?php require __DIR__ . '/../../views/site_issues.php'; ?>
</div>

<div class="mb-4">
    <?php 
    $chartTitle = 'Compliance history';
    require __DIR__ . '/../../includes/compliance_history_chart.php'; 
    ?>
</div>
<?php require __DIR__ . '/../shared_scripts.php'; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
