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
        $statement_contact_name = $_POST['statement_contact_name'] ?? '';
        $statement_contact_email = $_POST['statement_contact_email'] ?? '';
        $statement_contact_phone = $_POST['statement_contact_phone'] ?? '';
        $statement_contact_address = $_POST['statement_contact_address'] ?? '';
        $statement_contact_social = $_POST['statement_contact_social'] ?? '';
        $statement_response_days = $_POST['statement_response_days'] ?? '';
        $statement_feedback_contact = $_POST['statement_feedback_contact'] ?? '';
        $statement_fix_date = $_POST['statement_fix_date'] ?? '';

        $statement_approved_by = $_POST['statement_approved_by'] ?? '';
        $statement_approver_role = $_POST['statement_approver_role'] ?? '';
        $statement_approver_org = $_POST['statement_approver_org'] ?? '';
        $statement_review_date = $_POST['statement_review_date'] ?? '';
        $statement_assessment_approach = $_POST['statement_assessment_approach'] ?? '';
        $statement_tech_spec = $_POST['statement_tech_spec'] ?? '';
        $statement_assess_automated = isset($_POST['statement_assess_automated']) ? 1 : 0;
        $statement_assess_manual = isset($_POST['statement_assess_manual']) ? 1 : 0;
        $statement_assess_user_testing = isset($_POST['statement_assess_user_testing']) ? 1 : 0;
        $statement_assess_external_audit = isset($_POST['statement_assess_external_audit']) ? 1 : 0;

        $rawThirdParty = $_POST['statement_third_party_systems'] ?? '';
        $cleanThirdParty = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string)$rawThirdParty)), function($item) {
            return $item !== '';
        }));
        $statement_third_party_systems = !empty($cleanThirdParty) ? json_encode(array_values(array_unique($cleanThirdParty)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;

        // WCAG 3.0 Organizational Assertions
        $rawAssertions = $_POST['wcag3_assertions'] ?? [];
        $assertionsPayload = [];
        foreach (\App\ScoringService::$WCAG3_ASSERTIONS as $aKey => $aMeta) {
            $entry = is_array($rawAssertions[$aKey] ?? null) ? $rawAssertions[$aKey] : [];
            $assertionsPayload[$aKey] = [
                'verified'     => !empty($entry['verified']),
                'evidence_url' => trim((string)($entry['evidence_url'] ?? '')),
                'notes'        => trim((string)($entry['notes'] ?? '')),
            ];
        }
        $wcag3_assertions = json_encode($assertionsPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        // External Statement Publishing & Shopify Admin API Sync
        $statement_org_type = in_array(($_POST['statement_org_type'] ?? 'public_sector'), ['public_sector', 'private'], true)
            ? $_POST['statement_org_type']
            : 'public_sector';
        $statement_include_appendix = isset($_POST['statement_include_appendix']) ? 1 : 0;
        $statement_show_rule_codes = isset($_POST['statement_show_rule_codes']) ? 1 : 0;
        $statement_embed_enabled = isset($_POST['statement_embed_enabled']) ? 1 : 0;
        $statement_embed_token = trim((string)($site['statement_embed_token'] ?? ''));
        if ($statement_embed_enabled && $statement_embed_token === '') {
            $statement_embed_token = bin2hex(random_bytes(16));
        }

        $shopify_sync_enabled = isset($_POST['shopify_sync_enabled']) ? 1 : 0;
        $shopify_shop_domain = \App\StatementPublishService::normalizeShopDomain((string)($_POST['shopify_shop_domain'] ?? ''));
        $shopify_page_id = trim((string)($_POST['shopify_page_id'] ?? ''));
        $shopify_client_id = trim((string)($_POST['shopify_client_id'] ?? ''));
        $shopify_client_secret = trim((string)($_POST['shopify_client_secret'] ?? ''));
        if ($shopify_client_secret === '' && !empty($site['shopify_client_secret'])) {
            $shopify_client_secret = (string)$site['shopify_client_secret'];
        }
        $shopify_admin_token = trim((string)($_POST['shopify_admin_token'] ?? ''));
        if ($shopify_admin_token === '' && !empty($site['shopify_admin_token'])) {
            $shopify_admin_token = (string)$site['shopify_admin_token'];
        }
        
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
        $engines_ux = isset($_POST['engines_ux']) ? 1 : 0;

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
        $content_ignore_ugc = isset($_POST['content_ignore_ugc']) ? 1 : 0;
        $content_exclude_selectors = !empty($_POST['content_exclude_selectors']) ? trim($_POST['content_exclude_selectors']) : null;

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
        if ($auth_type !== 'none' && empty($auth_password) && !empty($site['auth_password'])) {
            $auth_password = $site['auth_password'];
        } elseif ($auth_type === 'none') {
            $auth_username = null;
            $auth_password = null;
        }
        $auth_login_url = !empty($_POST['auth_login_url']) ? trim($_POST['auth_login_url']) : null;
        $auth_user_selector = !empty($_POST['auth_user_selector']) ? trim($_POST['auth_user_selector']) : null;
        $auth_pass_selector = !empty($_POST['auth_pass_selector']) ? trim($_POST['auth_pass_selector']) : null;
        $auth_submit_selector = !empty($_POST['auth_submit_selector']) ? trim($_POST['auth_submit_selector']) : null;
        $auth_test_url = !empty($_POST['auth_test_url']) ? trim($_POST['auth_test_url']) : null;
        
        // Export tool toggles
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

        $data = [
            'name' => $name, 'enabled' => $enabled, 'frequency' => $frequency, 'scan_time' => $scan_time, 'scan_day' => $scan_day,
            'sitemap_url' => $sitemap_url,
            'org_name' => $org_name,
            'statement_contact_name' => $statement_contact_name,
            'statement_contact_email' => $statement_contact_email,
            'statement_contact_phone' => $statement_contact_phone,
            'statement_contact_address' => $statement_contact_address,
            'statement_contact_social' => $statement_contact_social,
            'statement_response_days' => $statement_response_days,
            'statement_feedback_contact' => $statement_feedback_contact,
            'statement_fix_date' => $statement_fix_date,
            'statement_approved_by' => $statement_approved_by,
            'statement_approver_role' => $statement_approver_role,
            'statement_approver_org' => $statement_approver_org,
            'statement_review_date' => $statement_review_date,
            'statement_assessment_approach' => $statement_assessment_approach,
            'statement_tech_spec' => $statement_tech_spec,
            'statement_assess_automated' => $statement_assess_automated,
            'statement_assess_manual' => $statement_assess_manual,
            'statement_assess_user_testing' => $statement_assess_user_testing,
            'statement_assess_external_audit' => $statement_assess_external_audit,
            'statement_third_party_systems' => $statement_third_party_systems,
            'wcag3_assertions' => $wcag3_assertions,
            'statement_embed_enabled' => $statement_embed_enabled,
            'statement_embed_token' => $statement_embed_token,
            'statement_org_type' => $statement_org_type,
            'statement_include_appendix' => $statement_include_appendix,
            'statement_show_rule_codes' => $statement_show_rule_codes,
            'shopify_sync_enabled' => $shopify_sync_enabled,
            'shopify_shop_domain' => $shopify_shop_domain,
            'shopify_page_id' => $shopify_page_id,
            'shopify_client_id' => $shopify_client_id,
            'shopify_client_secret' => $shopify_client_secret,
            'shopify_admin_token' => $shopify_admin_token,
            'cookie_selector' => $cookie_selector, 'cookie_strategy' => $cookie_strategy, 'extra_css' => $extra_css, 'crawler_headers' => $crawler_headers,
            'discovery_mode' => $discovery_mode, 'max_pages' => $max_pages, 'crawl_throttle' => $crawl_throttle, 'run_crawl_on_import' => $run_crawl_on_import,
            'target_version' => $target_version, 'target_level' => $target_level,
            'engines_static' => $engines_static, 'engines_metadata' => $engines_metadata, 'engines_content' => $engines_content, 'engines_heuristics' => $engines_heuristics, 'engines_lighthouse' => $engines_lighthouse, 'engines_journey' => $engines_journey, 'engines_neurodivergence' => $engines_neurodivergence, 'engines_coga' => $engines_coga, 'engines_ux' => $engines_ux,
            'values_enabled' => $values_enabled, 'values_dictionary' => $values_dictionary, 'values_thesaurus' => $values_thesaurus,
            'content_max_nlp_issues' => $content_max_nlp_issues, 'values_max_nlp_issues' => $values_max_nlp_issues,
            'content_rules_config' => $content_rules_config, 'values_rules_config' => $values_rules_config,
            'content_whitelist' => $content_whitelist,
            'content_ignore_ugc' => $content_ignore_ugc,
            'content_exclude_selectors' => $content_exclude_selectors,
            'auth_type' => $auth_type,
            'auth_username' => $auth_username,
            'auth_password' => $auth_password,
            'auth_login_url' => $auth_login_url,
            'auth_user_selector' => $auth_user_selector,
            'auth_pass_selector' => $auth_pass_selector,
            'auth_submit_selector' => $auth_submit_selector,
            'auth_test_url' => $auth_test_url,
            'export_tools_enabled' => $export_tools_enabled,
            'export_ai_prompts_enabled' => $export_ai_prompts_enabled,
            'export_tickets_enabled' => $export_tickets_enabled,
            'export_devtools_enabled' => $export_devtools_enabled,
            'excluded_extensions' => $excluded_extensions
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
    } elseif ($action === 'regenerate_embed_token') {
        $newToken = bin2hex(random_bytes(16));
        $repo->updateSite($id, [
            'statement_embed_enabled' => 1,
            'statement_embed_token'   => $newToken,
        ]);
        $message = "Public statement embed token rotated successfully.";
        $site = $repo->getSite($id);
    } elseif ($action === 'sync_shopify') {
        $shopDomain = \App\StatementPublishService::normalizeShopDomain((string)($_POST['shopify_shop_domain'] ?? ($site['shopify_shop_domain'] ?? '')));
        $pageId = trim((string)($_POST['shopify_page_id'] ?? ($site['shopify_page_id'] ?? '')));
        $clientId = trim((string)($_POST['shopify_client_id'] ?? ($site['shopify_client_id'] ?? '')));
        $clientSecret = trim((string)($_POST['shopify_client_secret'] ?? ''));
        if ($clientSecret === '' && !empty($site['shopify_client_secret'])) {
            $clientSecret = (string)$site['shopify_client_secret'];
        }
        $adminToken = trim((string)($_POST['shopify_admin_token'] ?? ''));
        if ($adminToken === '' && !empty($site['shopify_admin_token'])) {
            $adminToken = (string)$site['shopify_admin_token'];
        }
        $repo->updateSite($id, [
            'shopify_sync_enabled'  => isset($_POST['shopify_sync_enabled']) ? 1 : ($site['shopify_sync_enabled'] ?? 0),
            'shopify_shop_domain'   => $shopDomain,
            'shopify_page_id'       => $pageId,
            'shopify_client_id'     => $clientId,
            'shopify_client_secret' => $clientSecret,
            'shopify_admin_token'   => $adminToken,
        ]);
        $publishService = new \App\StatementPublishService($db);
        $syncResult = $publishService->syncToShopify($id);
        if ($syncResult['success']) {
            $message = $syncResult['message'];
        } else {
            $error = $syncResult['message'];
        }
        $site = $repo->getSite($id);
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
