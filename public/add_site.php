<?php
/**
 * Add New Site Interface.
 *
 * Controller for adding new sites to the monitoring system. 
 * Handles form submission and initial scan triggers.
 * 
 * @package Site Audit\UI
 * @author  Site Audit
 */

require_once __DIR__ . '/includes/init.php';
use App\Database;

$auth = getAuth();
$auth->requireLogin();

$db = getDatabase();
$pdo = $db->getPdo();

$id = null;
$isNew = true;
$message = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    $name = $_POST['name'] ?? '';
    $base_url = $_POST['base_url'] ?? '';
    $enabled = isset($_POST['enabled']) ? 1 : 0;
    $frequency = $_POST['frequency'] ?? 'hourly';
    $scan_time = $_POST['scan_time'] ?? '00:00';
    $scan_day = (int)($_POST['scan_day'] ?? 1);

    if (in_array($frequency, ['daily', 'weekly'], true)) {
        $reportRepo = new \App\ReportRepository($db);
        $lockedHours = $reportRepo->getLockedSchedulerHours();
        $scanHour = (int)explode(':', $scan_time)[0];
        if (in_array($scanHour, $lockedHours, true)) {
            $nextHour = $reportRepo->findNextUnlockedHour($scanHour, $lockedHours);
            $scanMin = explode(':', $scan_time)[1] ?? '00';
            $scan_time = sprintf('%02d:%s', $nextHour, $scanMin);
        }
    }

    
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

    $engines_static = isset($_POST['engines_static']) ? 1 : 0;
    $engines_journey = isset($_POST['engines_journey']) ? 1 : 0;
    $engines_metadata = isset($_POST['engines_metadata']) ? 1 : 0;
    $engines_content = isset($_POST['engines_content']) ? 1 : 0;
    $engines_heuristics = isset($_POST['engines_heuristics']) ? 1 : 0;
    $engines_lighthouse = isset($_POST['engines_lighthouse']) ? 1 : 0;
    $engines_neurodivergence = isset($_POST['engines_neurodivergence']) ? 1 : 0;

    $values_enabled = isset($_POST['values_enabled']) ? 1 : 0;
    $values_thesaurus = isset($_POST['values_thesaurus']) ? 1 : 0;
    $values_dictionary = !empty($_POST['values_dictionary']) ? $_POST['values_dictionary'] : null;
    if ($values_dictionary) {
        $decoded = json_decode($values_dictionary, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $values_dictionary = json_encode($decoded, JSON_PRETTY_PRINT);
        } else {
            $values_dictionary = null;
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
    $auth_test_url = !empty($_POST['auth_test_url']) ? trim($_POST['auth_test_url']) : null;

    $export_tools_enabled = isset($_POST['export_tools_enabled']) ? 1 : 0;
    $export_ai_prompts_enabled = isset($_POST['export_ai_prompts_enabled']) ? 1 : 0;
    $export_tickets_enabled = isset($_POST['export_tickets_enabled']) ? 1 : 0;
    $export_devtools_enabled = isset($_POST['export_devtools_enabled']) ? 1 : 0;

    $rawExclusions = $_POST['excluded_extensions'] ?? '';
    $cleanExclusions = array_values(array_filter(array_map(function($item) {
        return ltrim(trim(strtolower((string)$item)), '.');
    }, explode(',', $rawExclusions)), function($item) {
        return $item !== '';
    }));
    $excluded_extensions = !empty($cleanExclusions) ? implode(',', array_unique($cleanExclusions)) : null;

    $content_ignore_ugc = isset($_POST['content_ignore_ugc']) ? 1 : 0;
    $content_exclude_selectors = !empty($_POST['content_exclude_selectors']) ? trim($_POST['content_exclude_selectors']) : null;

    $sql = "INSERT INTO sites (
                name, base_url, sitemap_url, enabled, frequency, scan_time, scan_day,
                org_name, statement_contact_email, statement_contact_phone,
                statement_response_days, statement_feedback_contact, statement_fix_date,
                cookie_selector, cookie_strategy, extra_css, crawler_headers,
                discovery_mode, max_pages, crawl_throttle, run_crawl_on_import,
                target_version, target_level, 
                engines_static, engines_metadata, engines_content, engines_heuristics, engines_lighthouse, engines_journey, engines_neurodivergence,
                values_enabled, values_dictionary, values_thesaurus,
                auth_type, auth_username, auth_password, auth_login_url, auth_user_selector, auth_pass_selector, auth_submit_selector, auth_test_url,
                export_tools_enabled, export_ai_prompts_enabled, export_tickets_enabled, export_devtools_enabled, excluded_extensions,
                content_ignore_ugc, content_exclude_selectors
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $name, $base_url, $sitemap_url, $enabled, $frequency, $scan_time, $scan_day,
        $org_name, $statement_contact_email, $statement_contact_phone,
        $statement_response_days, $statement_feedback_contact, $statement_fix_date,
        $cookie_selector, $cookie_strategy, $extra_css, $crawler_headers,
        $discovery_mode, $max_pages, $crawl_throttle, $run_crawl_on_import,
        $target_version, $target_level, 
        $engines_static, $engines_metadata, $engines_content, $engines_heuristics, $engines_lighthouse, $engines_journey, $engines_neurodivergence,
        $values_enabled, $values_dictionary, $values_thesaurus,
        $auth_type, $auth_username, $auth_password, $auth_login_url, $auth_user_selector, $auth_pass_selector, $auth_submit_selector, $auth_test_url,
        $export_tools_enabled, $export_ai_prompts_enabled, $export_tickets_enabled, $export_devtools_enabled, $excluded_extensions,
        $content_ignore_ugc, $content_exclude_selectors
    ]);
    
    $newId = $pdo->lastInsertId();
    
    // Initial Scan Logic
    if (isset($_POST['initial_scan']) && $_POST['initial_scan'] == '1') {
        $projectDir = dirname(__DIR__);
        $script = __DIR__ . '/cli_import.php';
        $logsDir = $projectDir . '/logs';
        if (!is_dir($logsDir)) {
            @mkdir($logsDir, 0775, true);
        }
        $logFile = $logsDir . '/cli_import.log';

        $phpBin = 'php';
        $pStmt = $pdo->query("SELECT value FROM settings WHERE `key` = 'php_binary_path'");
        $configPhp = $pStmt->fetchColumn();
        if ($configPhp && strlen(trim($configPhp)) > 0) { 
            $phpBin = trim($configPhp); 
        } elseif (defined('PHP_BINDIR') && strlen(PHP_BINDIR) > 1) {
            $phpBin = PHP_BINDIR . '/php';
        } elseif (defined('PHP_BINARY') && (str_ends_with(PHP_BINARY, '/php') || str_ends_with(PHP_BINARY, '\\php.exe'))) {
            $phpBin = PHP_BINARY;
        }

        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') { 
            $cmd = "cd /d \"$projectDir\" && \"$phpBin\" \"$script\" $newId";
            pclose(popen("start /B \"\" $cmd >> \"$logFile\" 2>&1", "r")); 
        } else { 
            $cmd = "cd \"$projectDir\" && export PATH=\"/opt/plesk/php/8.4/bin:/opt/plesk/php/8.3/bin:/opt/plesk/php/8.2/bin:/opt/plesk/php/8.1/bin:/usr/local/bin:/usr/bin:\$PATH\" && \"$phpBin\" \"$script\" $newId";
            exec("$cmd >> \"$logFile\" 2>&1 &"); 
        }
    }

    header("Location: /site/$newId/");
    exit;
}

$site = [
    'name' => '', 'base_url' => '', 'enabled' => 1, 'frequency' => 'hourly', 'scan_time' => '00:00', 'scan_day' => 1,
    'cookie_strategy' => 'default', 'discovery_mode' => 'sitemap', 'max_pages' => 100, 'crawl_throttle' => 2000,
    'run_crawl_on_import' => 1, 'target_version' => '2.2', 'target_level' => 'AA', 'org_name' => '',
    'statement_contact_email' => '', 'statement_contact_phone' => '', 'statement_response_days' => '',
    'statement_feedback_contact' => '', 'statement_fix_date' => '', 'cookie_selector' => '', 'extra_css' => '',
    'engines_static' => 1, 'engines_metadata' => 1, 'engines_content' => 1, 'engines_heuristics' => 1, 'engines_lighthouse' => 1, 'engines_journey' => 1, 'engines_neurodivergence' => 1,
    'values_enabled' => 1, 'values_dictionary' => '', 'values_thesaurus' => 0,
    'auth_type' => 'none', 'auth_username' => '', 'auth_password' => '', 'auth_login_url' => '',
    'auth_user_selector' => '', 'auth_pass_selector' => '', 'auth_submit_selector' => '',
    'auth_test_url' => '',
    'excluded_extensions' => ''
];

$breadcrumbs = [
    ['label' => 'Home', 'url' => '/'],
    ['label' => 'Add New Site']
];

require_once __DIR__ . '/includes/header.php';
require __DIR__ . '/views/site_form.php';
require_once __DIR__ . '/includes/footer.php';
