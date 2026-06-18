<?php
/**
 * @file index.php
 * @description Global administrative dashboard. Modularized version.
 * 
 * @package Site Audit\Admin
 * @author  Site Audit
 */
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/../../vendor/autoload.php';
use App\Database;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$pdo = $db->getPdo();

// Set up results
$success = false;
$error = null;

// Include refactored components
require_once __DIR__ . '/tabs/_actions.php';
require_once __DIR__ . '/tabs/_data.php';

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Admin Settings', 'url' => '/admin/index.php']
];

require_once __DIR__ . '/../includes/header.php'; ?>

    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h4 class="mb-0">Administration</h4>
                <div class="text-muted extra-small">Modular Dashboard v2.0</div>
            </div>
            
            <?php if (isset($success) && $success): ?>
                <div class="alert alert-success shadow-sm"><?= is_string($success) ? htmlspecialchars($success) : 'Settings saved successfully.' ?></div>
            <?php endif; ?>
            <?php if (isset($error) && $error): ?>
                <div class="alert alert-danger shadow-sm"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <div class="card shadow-sm border-0">
                <div class="card-header bg-white py-0 border-bottom-0">
                    <ul class="nav nav-tabs card-header-tabs border-bottom-0" id="adminTabs" role="tablist">
                        <li class="nav-item">
                            <button class="nav-link active" id="config-tab" data-bs-toggle="tab" data-bs-target="#config" type="button" role="tab">Configuration</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="maintenance-tab" data-bs-toggle="tab" data-bs-target="#maintenance" type="button" role="tab">Maintenance</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="users-tab" data-bs-toggle="tab" data-bs-target="#users" type="button" role="tab">Access Control</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="workers-tab" data-bs-toggle="tab" data-bs-target="#workers" type="button" role="tab">Workers</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="schedule-tab" data-bs-toggle="tab" data-bs-target="#schedule" type="button" role="tab">Schedule Manager</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="storage-tab" data-bs-toggle="tab" data-bs-target="#storage" type="button" role="tab"><i class="bi bi-hdd-fill me-1"></i> Storage</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="templates-tab" data-bs-toggle="tab" data-bs-target="#templates" type="button" role="tab"><i class="bi bi-file-earmark-word-fill me-1"></i> Audit Templates</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="performance-tab" data-bs-toggle="tab" data-bs-target="#performance" type="button" role="tab"><i class="bi bi-speedometer2 me-1"></i> Scan Performance</button>
                        </li>
                    </ul>
                </div>
                <div class="card-body p-4">
                    <div class="tab-content" id="adminTabsContent">
                        <?php 
                            require_once __DIR__ . '/tabs/config.php';
                            require_once __DIR__ . '/tabs/maintenance.php';
                            require_once __DIR__ . '/tabs/users.php';
                            require_once __DIR__ . '/tabs/workers.php';
                            require_once __DIR__ . '/tabs/schedule.php';
                            require_once __DIR__ . '/tabs/storage.php';
                            require_once __DIR__ . '/tabs/templates.php';
                            require_once __DIR__ . '/tabs/performance.php';
                        ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

<?php 
require_once __DIR__ . '/tabs/_scripts.php';
require_once __DIR__ . '/../includes/footer.php'; 
?>
