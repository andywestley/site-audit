<?php
require_once __DIR__ . '/boot.php';

$isNew = false;
$id = $site_id; // from boot

// POST actions for Settings
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update') {
        $name = $_POST['name'] ?? '';
        $enabled = isset($_POST['enabled']) ? 1 : 0;
        $frequency = $_POST['frequency'] ?? 'hourly';
        $scan_time = $_POST['scan_time'] ?? '00:00';
        $scan_day = (int)($_POST['scan_day'] ?? 1);
        
        $discovery_mode = $_POST['discovery_mode'] ?? 'sitemap';
        $max_pages = (int)($_POST['max_pages'] ?? 100);
        $crawl_throttle = (int)($_POST['crawl_throttle'] ?? 2000);
        $run_crawl_on_import = isset($_POST['run_crawl_on_import']) ? 1 : 0;
        
        $org_name = $_POST['org_name'] ?? '';
        $statement_contact_email = $_POST['statement_contact_email'] ?? '';
        $statement_contact_phone = $_POST['statement_contact_phone'] ?? '';
        $statement_response_days = $_POST['statement_response_days'] ?? '';
        $statement_feedback_contact = $_POST['statement_feedback_contact'] ?? '';
        $statement_fix_date = $_POST['statement_fix_date'] ?? '';
        
        $cookie_selector = $_POST['cookie_selector'] ?? null;
        $cookie_strategy = $_POST['cookie_strategy'] ?? 'default';
        $extra_css = $_POST['extra_css'] ?? null;
        
        $target_version = $_POST['target_version'] ?? '2.2';
        $target_level = $_POST['target_level'] ?? 'AA';
        
        $sql = "UPDATE sites SET 
                name = ?, enabled = ?, frequency = ?, scan_time = ?, scan_day = ?,
                org_name = ?, statement_contact_email = ?, statement_contact_phone = ?,
                statement_response_days = ?, statement_feedback_contact = ?, statement_fix_date = ?,
                cookie_selector = ?, cookie_strategy = ?, extra_css = ?,
                discovery_mode = ?, max_pages = ?, crawl_throttle = ?, run_crawl_on_import = ?,
                target_version = ?, target_level = ?
                WHERE id = ?";
                
        $stmt = $db->getPdo()->prepare($sql);
        $stmt->execute([
            $name, $enabled, $frequency, $scan_time, $scan_day,
            $org_name, $statement_contact_email, $statement_contact_phone,
            $statement_response_days, $statement_feedback_contact, $statement_fix_date,
            $cookie_selector, $cookie_strategy, $extra_css,
            $discovery_mode, $max_pages, $crawl_throttle, $run_crawl_on_import,
            $target_version, $target_level,
            $id
        ]);
        
        $message = "Site updated successfully.";
        // Refetch site data
        $site = $repo->getSite($id);
    } elseif ($action === 'rescan_sitemap') {
        $script = __DIR__ . '/../../public/cli_import.php';
        $logFile = __DIR__ . '/../../../logs/cli_debug.txt';
        
        // Find PHP Bin (re-use logic from init? no, let's keep it simple or move to Repo)
        $phpBin = 'php';
        $pStmt = $db->getPdo()->query("SELECT value FROM settings WHERE key = 'php_binary_path'");
        $configPhp = $pStmt->fetchColumn();
        if ($configPhp && file_exists($configPhp) && is_executable($configPhp)) {
            $phpBin = $configPhp;
        }
        // ... (detection logic omitted for brevity, should ideally be in a service)

        $cmd = "\"$phpBin\" \"$script\" $id";
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            pclose(popen("start /B $cmd", "r")); 
            $message = "Process started in background.";
        } else {
            exec("$cmd >> \"$logFile\" 2>&1 &");
            $message = "Process started in background. Check logs/cli_debug.txt for details.";
        }
    } elseif ($action === 'delete') {
        $stmt = $db->getPdo()->prepare("DELETE FROM sites WHERE id = ?");
        $stmt->execute([$id]);
        header('Location: /');
        exit;
    }
}

$view = 'settings';
$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => $site['name'], 'url' => "/site/$id/"],
    ['label' => 'Settings']
];

require_once __DIR__ . '/../includes/header.php';
?>
<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm bg-secondary text-white">
            <div class="card-body p-4">
                <div class="d-flex align-items-center">
                    <div class="bg-white bg-opacity-25 rounded-circle p-2 me-3">
                        <i class="bi bi-gear fs-3"></i>
                    </div>
                    <div>
                        <h1 class="h3 mb-0"><?= htmlspecialchars($site['name']) ?></h1>
                        <div class="small opacity-75 mb-1"><?= htmlspecialchars(preg_replace('/^https?:\/\//', '', rtrim($site['base_url'], '/'))) ?></div>
                        <span class="badge bg-white bg-opacity-25 fw-normal">
                            Target: WCAG <?= htmlspecialchars($site['target_version'] ?? '2.2') ?> <?= htmlspecialchars($site['target_level'] ?? 'AA') ?>
                        </span>
                    </div>
                </div>
                
                <div class="mt-2">
                    <h5 class="mb-1">Site Settings</h5>
                    <p class="mb-0 opacity-75">Configure site-wide parameters, compliance targets, and scan scheduling.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/site_header.php'; ?>

<?php require __DIR__ . '/../views/site_form.php'; ?>
require_once __DIR__ . '/../includes/footer.php';
