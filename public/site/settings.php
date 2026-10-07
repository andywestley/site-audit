<?php
/**
 * Site Settings Controller.
 *
 * UI for managing site-specific configuration, scan targets, 
 * and compliance mandates.
 * 
 * @package Site Audit\UI\Site
 * @author  Site Audit
 */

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
        
        $crawler_headers = $_POST['crawler_headers'] ?? null;
        if ($crawler_headers) {
            $decoded = json_decode($crawler_headers, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $crawler_headers = null;
            } else {
                $crawler_headers = json_encode($decoded, JSON_PRETTY_PRINT);
            }
        }
        
        $target_version = $_POST['target_version'] ?? '2.2';
        $target_level = $_POST['target_level'] ?? 'AA';
        $target_level = $_POST['target_level'] ?? 'AA';

        // Engines toggles
        $engines_static = isset($_POST['engines_static']) ? 1 : 0;
        $engines_journey = isset($_POST['engines_journey']) ? 1 : 0;
        $engines_metadata = isset($_POST['engines_metadata']) ? 1 : 0;
        $engines_content = isset($_POST['engines_content']) ? 1 : 0;
        $engines_heuristics = isset($_POST['engines_heuristics']) ? 1 : 0;
        $engines_lighthouse = isset($_POST['engines_lighthouse']) ? 1 : 0;
        $engines_neurodivergence = isset($_POST['engines_neurodivergence']) ? 1 : 0;
        $engines_coga = isset($_POST['engines_coga']) ? 1 : 0;

        // Values engine settings
        $values_enabled = isset($_POST['values_enabled']) ? 1 : 0;
        $values_dictionary = $_POST['values_dictionary'] ?? '{}';
        // Thesaurus expansion is now hardcoded to ON to ensure recommendations work
        $values_thesaurus = 1;
        if ($values_dictionary) {
            $decoded = json_decode($values_dictionary, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                // Re-encode to ensure safe storage/formatting
                $values_dictionary = json_encode($decoded, JSON_PRETTY_PRINT);
            } else {
                $values_dictionary = null; // invalid JSON is discarded. Could show an error instead.
            }
        }

        $content_max_nlp_issues = (int)($_POST['content_max_nlp_issues'] ?? 20);
        $values_max_nlp_issues = (int)($_POST['values_max_nlp_issues'] ?? 100);
        $content_whitelist = $_POST['content_whitelist'] ?? null;

        $content_rules_config = $_POST['content_rules_config'] ?? null;
        if ($content_rules_config) {
            $decoded = json_decode($content_rules_config, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $content_rules_config = null;
            }
        }

        $values_rules_config = $_POST['values_rules_config'] ?? null;
        if ($values_rules_config) {
            $decoded = json_decode($values_rules_config, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $values_rules_config = null;
            }
        }
        
        $sitemap_url = !empty($_POST['sitemap_url']) ? trim($_POST['sitemap_url']) : null;
        $auth_type = $_POST['auth_type'] ?? 'none';
        $auth_username = !empty($_POST['auth_username']) ? trim($_POST['auth_username']) : null;
        $auth_password = !empty($_POST['auth_password']) ? $_POST['auth_password'] : null;
        $auth_login_url = !empty($_POST['auth_login_url']) ? trim($_POST['auth_login_url']) : null;
        $auth_user_selector = !empty($_POST['auth_user_selector']) ? trim($_POST['auth_user_selector']) : null;
        $auth_pass_selector = !empty($_POST['auth_pass_selector']) ? trim($_POST['auth_pass_selector']) : null;
        $auth_submit_selector = !empty($_POST['auth_submit_selector']) ? trim($_POST['auth_submit_selector']) : null;
        
        // Export tool toggles
        $export_tools_enabled = isset($_POST['export_tools_enabled']) ? 1 : 0;
        $export_ai_prompts_enabled = isset($_POST['export_ai_prompts_enabled']) ? 1 : 0;
        $export_tickets_enabled = isset($_POST['export_tickets_enabled']) ? 1 : 0;
        $export_devtools_enabled = isset($_POST['export_devtools_enabled']) ? 1 : 0;

        $data = [
            'name' => $name, 'enabled' => $enabled, 'frequency' => $frequency, 'scan_time' => $scan_time, 'scan_day' => $scan_day,
            'sitemap_url' => $sitemap_url,
            'org_name' => $org_name, 'statement_contact_email' => $statement_contact_email, 'statement_contact_phone' => $statement_contact_phone,
            'statement_response_days' => $statement_response_days, 'statement_feedback_contact' => $statement_feedback_contact, 'statement_fix_date' => $statement_fix_date,
            'cookie_selector' => $cookie_selector, 'cookie_strategy' => $cookie_strategy, 'extra_css' => $extra_css, 'crawler_headers' => $crawler_headers,
            'discovery_mode' => $discovery_mode, 'max_pages' => $max_pages, 'crawl_throttle' => $crawl_throttle, 'run_crawl_on_import' => $run_crawl_on_import,
            'target_version' => $target_version, 'target_level' => $target_level,
            'engines_static' => $engines_static, 'engines_metadata' => $engines_metadata, 'engines_content' => $engines_content, 'engines_heuristics' => $engines_heuristics, 'engines_lighthouse' => $engines_lighthouse, 'engines_journey' => $engines_journey, 'engines_neurodivergence' => $engines_neurodivergence, 'engines_coga' => $engines_coga,
            'values_enabled' => $values_enabled, 'values_dictionary' => $values_dictionary, 'values_thesaurus' => $values_thesaurus,
            'content_max_nlp_issues' => $content_max_nlp_issues, 'values_max_nlp_issues' => $values_max_nlp_issues,
            'content_rules_config' => $content_rules_config, 'values_rules_config' => $values_rules_config,
            'content_whitelist' => $content_whitelist,
            'auth_type' => $auth_type,
            'auth_username' => $auth_username,
            'auth_password' => $auth_password,
            'auth_login_url' => $auth_login_url,
            'auth_user_selector' => $auth_user_selector,
            'auth_pass_selector' => $auth_pass_selector,
            'auth_submit_selector' => $auth_submit_selector,
            'export_tools_enabled' => $export_tools_enabled,
            'export_ai_prompts_enabled' => $export_ai_prompts_enabled,
            'export_tickets_enabled' => $export_tickets_enabled,
            'export_devtools_enabled' => $export_devtools_enabled
        ];

        $repo->updateSite($id, $data);
        
        $message = "Site updated successfully.";
        // Refetch site data
        $site = $repo->getSite($id);
    } elseif ($action === 'rescan_sitemap') {
        $projectDir = dirname(__DIR__, 2);
        $script = __DIR__ . '/../cli_import.php';
        $logsDir = $projectDir . '/logs';
        if (!is_dir($logsDir)) {
            @mkdir($logsDir, 0775, true);
        }
        $logFile = $logsDir . '/cli_import.log';
        
        // Find PHP CLI Binary safely under open_basedir
        $phpBin = 'php';
        $configPhp = $repo->getGlobalSetting('php_binary_path');
        if ($configPhp && strlen(trim($configPhp)) > 0) {
            $phpBin = trim($configPhp);
        } elseif (defined('PHP_BINDIR') && strlen(PHP_BINDIR) > 1) {
            $phpBin = PHP_BINDIR . '/php';
        } elseif (defined('PHP_BINARY') && (str_ends_with(PHP_BINARY, '/php') || str_ends_with(PHP_BINARY, '\\php.exe'))) {
            $phpBin = PHP_BINARY;
        }

        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $cmd = "cd /d \"$projectDir\" && \"$phpBin\" \"$script\" $id";
            pclose(popen("start /B \"\" $cmd >> \"$logFile\" 2>&1", "r")); 
            $message = "Sitemap discovery started in background. Check logs/cli_import.log for details.";
        } else {
            $cmd = "cd \"$projectDir\" && export PATH=\"/opt/plesk/php/8.4/bin:/opt/plesk/php/8.3/bin:/opt/plesk/php/8.2/bin:/opt/plesk/php/8.1/bin:/usr/local/bin:/usr/bin:\$PATH\" && \"$phpBin\" \"$script\" $id";
            exec("$cmd >> \"$logFile\" 2>&1 &");
            $message = "Sitemap discovery started in background. Check logs/cli_import.log for details.";
        }
    } elseif ($action === 'reactivate') {
        $repo->clearSiteSuspension($id);
        $message = "Site reactivated successfully. Automated scanning will resume.";
        $site = $repo->getSite($id);
    } elseif ($action === 'delete') {
        $repo->deleteSite($id);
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
<?php 
$view = 'settings';
require __DIR__ . '/../views/section_header.php'; 
?>

<?php require __DIR__ . '/../includes/site_header.php'; ?>

<?php 
require __DIR__ . '/../views/site_form.php'; 
require_once __DIR__ . '/../includes/footer.php'; 
?>
