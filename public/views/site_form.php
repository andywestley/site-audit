<?php
/**
 * @file site_form.php
 * @description Comprehensive form view for adding and editing site configurations, including scan settings and reporting metadata.
 * 
 * @package Site Audit\UI\Views
 * @author  Site Audit
 */
/**
 * Shared Site Form View
 * Required Variables:
 * @param array $site - Site data array
 * @param int|null $id - Site ID
 * @param bool $isNew - Whether this is a new site
 * @param string|null $message - Optional success message
 */
?>
<div class="row">
    <link rel="stylesheet" href="/assets/css/site_form.css">
    <?php if ($isNew): ?>
    <div class="col-12 mb-3">
        <h1 class="h3 mb-1">Add New Site</h1>
        <p class="text-muted small mb-0">Configure crawling, scheduled scans, and compliance targets for a new site.</p>
    </div>
    <?php endif; ?>
    <div class="col-12">
        <div class="card shadow-sm">
<?php
$activeTab = $_POST['active_tab'] ?? ($_GET['tab'] ?? 'general');
$validTabs = ['general', 'discovery', 'authentication', 'scanner', 'statement', 'site-storage', 'danger'];
if (!in_array($activeTab, $validTabs)) {
    $activeTab = 'general';
}
$isServerPostedTab = isset($_POST['active_tab']) ? '1' : '0';
?>
            <div class="card-header bg-white p-0">
                <ul class="nav nav-tabs card-header-tabs m-0 p-2 bg-light border-bottom-0" id="siteTabs" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link <?= $activeTab === 'general' ? 'active' : '' ?> fw-bold" data-bs-toggle="tab" data-bs-target="#general" type="button">General</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link <?= $activeTab === 'discovery' ? 'active' : '' ?> fw-bold" data-bs-toggle="tab" data-bs-target="#discovery" type="button">Discovery</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link <?= $activeTab === 'authentication' ? 'active' : '' ?> fw-bold" data-bs-toggle="tab" data-bs-target="#authentication" type="button"><i class="bi bi-shield-lock me-1"></i> Authentication</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link <?= $activeTab === 'scanner' ? 'active' : '' ?> fw-bold" data-bs-toggle="tab" data-bs-target="#scanner" type="button">Scanning engine configuration</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link <?= $activeTab === 'statement' ? 'active' : '' ?> fw-bold" data-bs-toggle="tab" data-bs-target="#statement" type="button">Statement</button>
                    </li>
                    <?php if (!$isNew): ?>
                    <li class="nav-item">
                        <button class="nav-link <?= $activeTab === 'site-storage' ? 'active' : '' ?> fw-bold" id="site-storage-tab" data-bs-toggle="tab" data-bs-target="#site-storage" type="button"><i class="bi bi-hdd-fill me-1"></i> Storage</button>
                    </li>
                    <li class="nav-item ms-auto">
                        <button class="nav-link <?= $activeTab === 'danger' ? 'active' : '' ?> text-danger fw-bold" data-bs-toggle="tab" data-bs-target="#danger" type="button">Danger Zone</button>
                    </li>
                    <?php endif; ?>
                </ul>
            </div>
            
            <div class="card-body p-4">
                <?php if (isset($message)): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                         <?= htmlspecialchars($message) ?>
                         <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($site['rate_limited']) && $site['rate_limited'] == 1): 
                    $reason = $site['suspension_reason'] ?? 'Unknown error';
                    $advice = '';
                    if (strpos($reason, '429') !== false) {
                        $advice = 'The host is rate-limiting requests. Try increasing the <strong>Crawl Throttle</strong> delay (in the <strong>Discovery</strong> tab) or wait for the host\'s rate-limiting window to cool down before reactivating.';
                    } elseif (strpos($reason, '403') !== false) {
                        $advice = 'Access was forbidden (HTTP 403). This may be due to protected routes requiring elevated user permissions/roles, missing or expired authentication credentials, missing authorization headers, or server firewall/WAF restrictions. Use the <strong>Test Authentication</strong> tool in the Discovery tab to verify access.';
                    } else {
                        $advice = 'The server could not be resolved or refused the connection. Please verify the URL is correct and the site is online.';
                    }
                ?>
                    <div class="alert alert-danger shadow-sm mb-4 d-flex justify-content-between align-items-center flex-wrap gap-3" role="alert">
                        <div>
                            <h2 class="h6 fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-2"></i> Automated Scanning Suspended</h2>
                            <p class="mb-1 small"><strong>Reason:</strong> <?= htmlspecialchars($reason) ?></p>
                            <p class="mb-0 small text-muted"><?= $advice ?></p>
                        </div>
                        <form method="post" action="/site/<?= $id ?>/settings.php" class="m-0">
                            <input type="hidden" name="action" value="reactivate">
                            <button type="submit" class="btn btn-danger btn-sm text-nowrap"><i class="bi bi-play-circle-fill me-1"></i> Reactivate Scanning</button>
                        </form>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= $isNew ? '/add_site.php' : '/site/' . $id . '/settings.php' ?>" id="siteForm">
                    <input type="hidden" name="active_tab" id="activeTabInput" value="<?= htmlspecialchars($activeTab) ?>" data-server-posted="<?= $isServerPostedTab ?>">
                    <div class="tab-content">
                        
                        <!-- TAB: GENERAL -->
                        <div class="tab-pane fade <?= $activeTab === 'general' ? 'show active' : '' ?>" id="general">
                            <fieldset class="border-0 p-0 m-0">
                                <legend class="visually-hidden">General Settings</legend>
                                <h2 class="mb-3 h5 text-secondary"><?= $isNew ? 'Add New Site' : 'Edit Site Settings' ?></h2>
                                <div class="row g-3">
                                    <div class="col-md-8">
                                        <label for="name" class="form-label">Site Name</label>
                                        <input type="text" class="form-control" id="name" name="name" value="<?= htmlspecialchars($site['name']) ?>" autocomplete="off" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Scanning Mode</label>
                                        <div class="form-check form-switch mt-2">
                                            <input class="form-check-input" type="checkbox" id="enabled" name="enabled" <?= $site['enabled'] ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="enabled">Enable Automated Scanning</label>
                                        </div>
                                        <div class="form-text" style="font-size: 0.8rem;">When off (Manual Only), cron schedules will skip this site, but manual scans from the UI remain active.</div>
                                    </div>
                                    <div class="col-12">
                                        <label for="base_url" class="form-label">Base URL (Website Origin)</label>
                                        <input type="text" class="form-control <?= !$isNew ? 'bg-light' : '' ?>" id="base_url" name="base_url" value="<?= htmlspecialchars($site['base_url']) ?>" <?= !$isNew ? 'readonly' : '' ?> placeholder="https://example.com/">
                                        <?php if (!$isNew): ?>
                                            <div class="form-text">The root domain origin for this site. (To change your sitemap endpoint, edit the <strong>Custom Sitemap URL</strong> under the <em>Discovery &amp; Crawling</em> tab).</div>
                                        <?php else: ?>
                                            <div class="form-text">Enter the website homepage or root domain (e.g. <code>https://example.com/</code>).</div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="col-12"><hr class="my-2"></div>
                                    
                                    <div class="col-md-4">
                                        <label for="freqSelect" class="form-label">Scan Frequency</label>
                                        <select name="frequency" id="freqSelect" class="form-select">
                                            <option value="hourly" <?= ($site['frequency'] ?? '') === 'hourly' ? 'selected' : '' ?>>Hourly</option>
                                            <option value="daily" <?= ($site['frequency'] ?? '') === 'daily' ? 'selected' : '' ?>>Nightly (Daily)</option>
                                            <option value="weekly" <?= ($site['frequency'] ?? '') === 'weekly' ? 'selected' : '' ?>>Weekly</option>
                                            <option value="cron" <?= ($site['frequency'] ?? '') === 'cron' ? 'selected' : '' ?>>Continuous (Every CRON)</option>
                                        </select>
                                    </div>
                                    <?php 
                                        $freq = $site['frequency'] ?? '';
                                        $showDay = ($freq === 'weekly');
                                        $showTime = in_array($freq, ['daily', 'weekly']);
                                    ?>
                                    <div class="col-md-4" id="daySelectGroup" style="display: <?= $showDay ? 'block' : 'none' ?>;">
                                        <label for="scan_day" class="form-label">Day of Week</label>
                                        <select name="scan_day" id="scan_day" class="form-select" aria-label="Day of Week">
                                            <option value="1" <?= ($site['scan_day'] ?? 1) == 1 ? 'selected' : '' ?>>Monday</option>
                                            <option value="2" <?= ($site['scan_day'] ?? 1) == 2 ? 'selected' : '' ?>>Tuesday</option>
                                            <option value="3" <?= ($site['scan_day'] ?? 1) == 3 ? 'selected' : '' ?>>Wednesday</option>
                                            <option value="4" <?= ($site['scan_day'] ?? 1) == 4 ? 'selected' : '' ?>>Thursday</option>
                                            <option value="5" <?= ($site['scan_day'] ?? 1) == 5 ? 'selected' : '' ?>>Friday</option>
                                            <option value="6" <?= ($site['scan_day'] ?? 1) == 6 ? 'selected' : '' ?>>Saturday</option>
                                            <option value="0" <?= ($site['scan_day'] ?? 1) == 0 ? 'selected' : '' ?>>Sunday</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4" id="timeSelectGroup" style="display: <?= $showTime ? 'block' : 'none' ?>;">
                                        <label for="scan_time" class="form-label">Preferred Scan Time</label>
                                        <input type="time" id="scan_time" name="scan_time" class="form-control" value="<?= htmlspecialchars($site['scan_time'] ?? '00:00') ?>">
                                    </div>

                                    <div class="col-12 mt-2 text-end">
                                        <a href="#" id="toggleVisualizer" class="small text-decoration-none text-muted border-bottom border-secondary"> Show Schedule Heatmap</a>
                                    </div>

                                    <div class="col-12 mt-2" id="scheduleVisualizer" style="display:none;">
                                        <div class="border rounded p-2 bg-white">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <label class="form-label small fw-bold text-muted mb-0">Weekly Schedule Heatmap (24h x 7d)</label>
                                                <div class="small d-flex align-items-center flex-wrap">
                                                    <strong class="me-2 text-muted">Legend:</strong>
                                                    <span class="badge bg-light text-dark border me-1">0 Jobs</span>
                                                    <span class="badge bg-success-subtle text-dark border me-1">1-2 Jobs</span>
                                                    <span class="badge bg-warning text-dark border me-1">3-5 Jobs</span>
                                                    <span class="badge bg-danger text-white border me-1">6+ Jobs</span>
                                                    <span class="badge bg-transparent text-dark border border-primary border-2">Your Selection</span>
                                                </div>
                                            </div>
                                            
                                            <div id="scheduleGrid" style="display: grid; grid-template-columns: 50px repeat(7, 1fr); gap: 2px; font-size: 0.75rem;">
                                                <div class="text-muted p-3" style="grid-column: 1 / -1;">Loading schedule...</div>
                                            </div>
                                            <div class="mt-3 d-flex justify-content-between align-items-center">
                                                <small class="text-muted fst-italic" id="scheduleMeta">Select a day/time to see conflicts.</small>
                                                <button type="submit" name="action" value="<?= $isNew ? 'create' : 'update' ?>" class="btn btn-success btn-sm px-3 shadow-sm">
                                                    <i class="bi bi-check-circle me-1"></i> Save Schedule Changes
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-12"><hr class="my-2"></div>

                                    <div class="col-12 mt-4">
                                        <div class="card border-warning-subtle shadow-sm">
                                            <div class="card-header bg-light py-2">
                                                <h3 class="mb-0 small fw-bold text-muted text-uppercase"><i class="bi bi-bullseye me-2"></i>Audit Mandate & Compliance Target</h3>
                                            </div>
                                            <div class="card-body">
                                                <p class="small text-muted mb-3">Select the WCAG version and level you are legally or contractually required to meet. Failing criteria within this target will penalize your <strong>primary compliance score</strong>. Issues outside this target are tracked as recommended enhancements.</p>
                                                
                                                <div class="row g-3">
                                                    <div class="col-md-6">
                                                        <label for="target_version" class="form-label fw-bold small">Target WCAG Version</label>
                                                        <select name="target_version" id="target_version" class="form-select" aria-label="Target WCAG Version">
                                                            <option value="2.2" selected>WCAG 2.2 (Current Standard)</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="target_level" class="form-label fw-bold small">Target Compliance Level</label>
                                                        <select name="target_level" id="target_level" class="form-select" aria-label="Target Compliance Level">
                                                            <option value="A" <?= ($site['target_level'] ?? '') === 'A' ? 'selected' : '' ?>>WCAG A (Minimum)</option>
                                                            <option value="AA" <?= ($site['target_level'] ?? 'AA') === 'AA' ? 'selected' : '' ?>>WCAG AA (Standard)</option>
                                                            <option value="AAA" <?= ($site['target_level'] ?? '') === 'AAA' ? 'selected' : '' ?>>WCAG AAA (Optimal)</option>
                                                        </select>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-12 mt-4">
                                        <div class="card border-primary-subtle shadow-sm">
                                            <div class="card-header bg-light py-2">
                                                <h3 class="mb-0 small fw-bold text-muted text-uppercase"><i class="bi bi-box-arrow-up-right me-2 text-primary"></i>Remediation Export &amp; AI Prompt Tools</h3>
                                            </div>
                                            <div class="card-body">
                                                <p class="small text-muted mb-3">Control which remediation export and diagnostic tools are available in the occurrence and issue action menus for this site.</p>
                                                
                                                <div class="row g-3">
                                                    <div class="col-md-6">
                                                        <div class="form-check form-switch mb-1">
                                                            <input class="form-check-input" type="checkbox" id="export_tools_enabled" name="export_tools_enabled" <?= ($site['export_tools_enabled'] ?? 1) ? 'checked' : '' ?>>
                                                            <label class="form-check-label fw-bold small" for="export_tools_enabled">Enable Occurrence Export Menu</label>
                                                        </div>
                                                        <div class="form-text small">Master switch for the occurrence view export dropdown. When turned off, all export action buttons are hidden.</div>
                                                    </div>

                                                    <div class="col-md-6">
                                                        <div class="form-check form-switch mb-1">
                                                            <input class="form-check-input" type="checkbox" id="export_ai_prompts_enabled" name="export_ai_prompts_enabled" <?= ($site['export_ai_prompts_enabled'] ?? 1) ? 'checked' : '' ?>>
                                                            <label class="form-check-label fw-bold small" for="export_ai_prompts_enabled">AI Diagnostic Prompts (JSON)</label>
                                                        </div>
                                                        <div class="form-text small">Provides structured JSON prompts with remediation context formatted for AI assistants (Claude, ChatGPT, Copilot). Turn off if your organization restricts AI prompts.</div>
                                                    </div>

                                                    <div class="col-md-6">
                                                        <div class="form-check form-switch mb-1">
                                                            <input class="form-check-input" type="checkbox" id="export_tickets_enabled" name="export_tickets_enabled" <?= ($site['export_tickets_enabled'] ?? 1) ? 'checked' : '' ?>>
                                                            <label class="form-check-label fw-bold small" for="export_tickets_enabled">Ticket &amp; Slack Exports (Markdown / Plain Text)</label>
                                                        </div>
                                                        <div class="form-text small">Allows copying formatted Markdown tickets (for Jira/GitHub) and plain-text summaries (for Email/Slack).</div>
                                                    </div>

                                                    <div class="col-md-6">
                                                        <div class="form-check form-switch mb-1">
                                                            <input class="form-check-input" type="checkbox" id="export_devtools_enabled" name="export_devtools_enabled" <?= ($site['export_devtools_enabled'] ?? 1) ? 'checked' : '' ?>>
                                                            <label class="form-check-label fw-bold small" for="export_devtools_enabled">DevTools Snippet Copy</label>
                                                        </div>
                                                        <div class="form-text small">Provides the "Copy DevTools Snippet" action to copy JavaScript selectors directly into the browser console.</div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </fieldset>
                        </div>

                        <!-- TAB: DISCOVERY -->
                        <div class="tab-pane fade <?= $activeTab === 'discovery' ? 'show active' : '' ?>" id="discovery">
                            <fieldset class="border-0 p-0 m-0">
                                <legend class="visually-hidden">Discovery and Crawling Settings</legend>
                                <h2 class="mb-3 h5 text-secondary">Discovery & Crawling</h2>
                                
                                <div class="row g-3 mb-4">
                                    <div class="col-md-4">
                                        <label class="form-label">Discovery Method</label>
                                        <select name="discovery_mode" class="form-select" id="discoveryModeSelect">
                                            <option value="sitemap" <?= ($site['discovery_mode'] ?? 'sitemap') === 'sitemap' ? 'selected' : '' ?>>Sitemap XML</option>
                                            <option value="crawl" <?= ($site['discovery_mode'] ?? 'sitemap') === 'crawl' ? 'selected' : '' ?>>Web Crawler</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 crawl-settings" style="display:none;">
                                        <label class="form-label">Max Pages</label>
                                        <input type="number" class="form-control" name="max_pages" value="<?= $site['max_pages'] ?? 100 ?>">
                                    </div>
                                    <div class="col-md-4 crawl-settings" style="display:none;">
                                        <label class="form-label">Throttle (ms)</label>
                                        <input type="number" class="form-control" name="crawl_throttle" value="<?= $site['crawl_throttle'] ?? 2000 ?>">
                                    </div>
                                    <div class="col-12 sitemap-settings">
                                        <label for="sitemap_url" class="form-label fw-bold">Custom Sitemap URL (Optional)</label>
                                        <input type="text" class="form-control font-monospace" id="sitemap_url" name="sitemap_url" value="<?= htmlspecialchars($site['sitemap_url'] ?? '') ?>" placeholder="https://example.com/sitemap.xml (or /wp-sitemap.xml, /sitemap.php)">
                                        <div class="form-text">Specify a dedicated sitemap URL. If left empty, Site Audit defaults to resolving sitemaps from the Base URL. You can update this at any time without deleting your site history.</div>
                                    </div>
                                </div>
                                <div class="row g-3 mb-4">
                                    <div class="col-12">
                                        <label for="crawler_headers" class="form-label fw-bold">Custom HTTP Headers (JSON)</label>
                                        <textarea class="form-control font-monospace" name="crawler_headers" id="crawler_headers" rows="4" placeholder='{"Header-Name": "Header-Value"}'><?= htmlspecialchars($site['crawler_headers'] ?? '') ?></textarea>
                                        <div class="form-text">Specify JSON headers to be sent by the crawler and scanner (e.g. for Shopify Web Bot Auth: <code>{"Signature-Input": "...", "Signature": "...", "Signature-Agent": "\"https://shopify.com\""}</code>). Invalid JSON is ignored.</div>
                                    </div>
                                </div>
                                <div class="row g-3 mb-4">
                                    <div class="col-12">
                                        <div class="card border bg-light shadow-sm">
                                            <div class="card-body">
                                                <h3 class="h6 fw-bold mb-1"><i class="bi bi-funnel me-1 text-primary"></i> File Type Exclusions</h3>
                                                <p class="text-muted small mb-3">Exclude file extensions from sitemap synchronization and automated crawling for this site.</p>
                                                
                                                <?php 
                                                    $siteExclusions = array_values(array_filter(array_map('trim', explode(',', strtolower($site['excluded_extensions'] ?? ''))), function($item) {
                                                        return $item !== '';
                                                    }));
                                                    $presetDocList = ['pdf','doc','docx','xls','xlsx','ppt','pptx'];
                                                    $presetImageList = ['jpg','jpeg','png','gif','svg','webp','ico','tif','tiff'];
                                                    $presetMediaList = ['mp3','mp4','wav','avi','mov'];
                                                    $presetArchiveList = ['zip','rar','7z','tar','gz'];

                                                    $hasDocs = count(array_intersect($presetDocList, $siteExclusions)) > 0;
                                                    $hasImages = count(array_intersect($presetImageList, $siteExclusions)) > 0;
                                                    $hasMedia = count(array_intersect($presetMediaList, $siteExclusions)) > 0;
                                                    $hasArchives = count(array_intersect($presetArchiveList, $siteExclusions)) > 0;
                                                ?>

                                                <div class="row mb-3">
                                                    <div class="col-md-6">
                                                        <div class="form-check">
                                                            <input class="form-check-input exclusion-preset" type="checkbox" id="site_exclude_docs" data-extensions="<?= implode(',', $presetDocList) ?>" <?= $hasDocs ? 'checked' : '' ?>>
                                                            <label class="form-check-label" for="site_exclude_docs">Documents (PDF, Office)</label>
                                                        </div>
                                                        <div class="form-check">
                                                            <input class="form-check-input exclusion-preset" type="checkbox" id="site_exclude_images" data-extensions="<?= implode(',', $presetImageList) ?>" <?= $hasImages ? 'checked' : '' ?>>
                                                            <label class="form-check-label" for="site_exclude_images">Images (JPG, PNG, SVG)</label>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <div class="form-check">
                                                            <input class="form-check-input exclusion-preset" type="checkbox" id="site_exclude_media" data-extensions="<?= implode(',', $presetMediaList) ?>" <?= $hasMedia ? 'checked' : '' ?>>
                                                            <label class="form-check-label" for="site_exclude_media">Media (MP3, MP4, AVI)</label>
                                                        </div>
                                                        <div class="form-check">
                                                            <input class="form-check-input exclusion-preset" type="checkbox" id="site_exclude_archives" data-extensions="<?= implode(',', $presetArchiveList) ?>" <?= $hasArchives ? 'checked' : '' ?>>
                                                            <label class="form-check-label" for="site_exclude_archives">Archives (ZIP, RAR)</label>
                                                        </div>
                                                    </div>
                                                </div>

                                                <div>
                                                    <label for="excluded_extensions" class="form-label fw-bold small text-uppercase">Excluded Extensions</label>
                                                    <input type="text" name="excluded_extensions" id="excluded_extensions" class="form-control form-control-sm font-monospace" placeholder="e.g. pdf, doc, jpg, png, zip" value="<?= htmlspecialchars($site['excluded_extensions'] ?? '') ?>">
                                                    <div class="form-text extra-small">Comma-separated list of file extensions to ignore. Files matching these extensions will not be imported or scanned.</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3 mb-4 crawl-settings" style="display:none;">
                                    <div class="col-12">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="run_crawl_on_import" name="run_crawl_on_import" <?= ($site['run_crawl_on_import'] ?? 0) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="run_crawl_on_import"><strong>Auto-Run Discovery on Import</strong></label>
                                            <div class="form-text">If enabled, the crawler will run automatically during scheduled imports/scans. When off, new pages will only be found via Manual Crawl.</div>
                                        </div>
                                    </div>
                                </div>
                                
                                <?php if (!$isNew): ?>
                                <div class="card bg-light border-0">
                                    <div class="card-body">
                                        <div id="crawlActionInfo" style="display:none;">
                                            <h3 class="h6 fw-bold"><i class="bi bi-robot"></i> Manual Crawl</h3>
                                            <p class="small text-muted mb-2">Manually trigger the crawler to discover pages immediately.</p>
                                            <button type="submit" name="action" value="rescan_sitemap" class="btn btn-primary btn-sm" onclick="return confirm('Start a manual crawl? This may take some time.');">
                                                Run Crawler Now
                                            </button>
                                        </div>
                                        
                                        <div id="sitemapActionInfo">
                                            <h3 class="h6 fw-bold"><i class="bi bi-diagram-3"></i> Sync Sitemap</h3>
                                            <p class="small text-muted mb-2">Sync the database with the current sitemap.xml. Discovers pages, displays live delta differences, and updates inventory immediately.</p>
                                            <button type="button" id="btnOpenSyncSitemapModal" class="btn btn-primary btn-sm">
                                                <i class="bi bi-arrow-repeat me-1"></i> Import & Sync Pages
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </fieldset>
                        </div>

                        <!-- TAB: AUTHENTICATION -->
                        <div class="tab-pane fade <?= $activeTab === 'authentication' ? 'show active' : '' ?>" id="authentication">
                            <fieldset class="border-0 p-0 m-0">
                                <legend class="visually-hidden">Site Authentication Configuration</legend>
                                <h2 class="mb-3 h5 text-secondary"><i class="bi bi-shield-lock text-primary me-2"></i>Site Authentication</h2>
                                <p class="text-muted small mb-4">Configure authentication credentials if the target site is protected by password prompts (.htaccess HTTP Basic Auth) or requires logging in through a web form.</p>
                                
                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <label for="auth_type" class="form-label fw-bold">Authentication Mechanism</label>
                                        <select name="auth_type" id="auth_type" class="form-select">
                                            <option value="none" <?= ($site['auth_type'] ?? 'none') === 'none' ? 'selected' : '' ?>>None (Public Site)</option>
                                            <option value="basic" <?= ($site['auth_type'] ?? 'none') === 'basic' ? 'selected' : '' ?>>HTTP Basic Auth (.htaccess / Server Prompt)</option>
                                            <option value="form" <?= ($site['auth_type'] ?? 'none') === 'form' ? 'selected' : '' ?>>Form-Based Web Login (Cookies / Session)</option>
                                        </select>
                                    </div>
                                </div>

                                <div id="authCredentialsContainer" style="<?= ($site['auth_type'] ?? 'none') === 'none' ? 'display:none;' : '' ?>">
                                    <div class="card bg-light border-0 mb-4">
                                        <div class="card-body">
                                            <h3 class="h6 fw-bold mb-3"><i class="bi bi-key-fill text-primary me-2"></i>Credentials</h3>
                                            <div class="row g-3">
                                                <div class="col-md-6">
                                                    <label for="auth_username" class="form-label">Username / Email</label>
                                                    <input type="text" class="form-control" id="auth_username" name="auth_username" value="<?= htmlspecialchars($site['auth_username'] ?? '') ?>" placeholder="e.g. admin or test@example.com" autocomplete="off">
                                                </div>
                                                <div class="col-md-6">
                                                    <label for="auth_password" class="form-label">Password</label>
                                                    <div class="input-group">
                                                        <input type="password" class="form-control" id="auth_password" name="auth_password" value="<?= htmlspecialchars($site['auth_password'] ?? '') ?>" placeholder="Enter password" autocomplete="new-password">
                                                        <button class="btn btn-outline-secondary" type="button" id="toggleAuthPasswordBtn" title="Toggle password visibility">
                                                            <i class="bi bi-eye" id="toggleAuthPasswordIcon"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Form-Specific Settings -->
                                    <div id="formAuthSettingsContainer" style="<?= ($site['auth_type'] ?? 'none') !== 'form' ? 'display:none;' : '' ?>">
                                        <div class="card bg-light border-0 mb-4">
                                            <div class="card-body">
                                                <h3 class="h6 fw-bold mb-2"><i class="bi bi-box-arrow-in-right text-primary me-2"></i>Form Login Configuration</h3>
                                                <p class="text-muted small mb-3">The scanner will navigate to the login URL, submit these credentials, and preserve authenticated session cookies across all scanned pages.</p>
                                                <div class="row g-3">
                                                    <div class="col-12">
                                                        <label for="auth_login_url" class="form-label">Login Page URL</label>
                                                        <input type="text" class="form-control" id="auth_login_url" name="auth_login_url" value="<?= htmlspecialchars($site['auth_login_url'] ?? '') ?>" placeholder="e.g. https://match-stats.andrewwestley.co.uk/login.php or /login">
                                                        <div class="form-text">If left blank or relative, the base site URL will be used.</div>
                                                    </div>
                                                </div>

                                                <div class="mt-3">
                                                    <a class="text-decoration-none small fw-semibold" data-bs-toggle="collapse" href="#advancedSelectorsCollapse" role="button" aria-expanded="false" aria-controls="advancedSelectorsCollapse">
                                                        <i class="bi bi-gear me-1"></i> Advanced Form Selectors (Optional Overrides)
                                                    </a>
                                                    <div class="collapse mt-2" id="advancedSelectorsCollapse">
                                                        <div class="p-3 bg-white rounded border">
                                                            <p class="small text-muted mb-3">By default, standard input names (<code>username</code>, <code>email</code>, <code>password</code>) and submit buttons are automatically detected.</p>
                                                            <div class="row g-3">
                                                                <div class="col-md-4">
                                                                    <label for="auth_user_selector" class="form-label small">Username Input Selector</label>
                                                                    <input type="text" class="form-control form-control-sm font-monospace" id="auth_user_selector" name="auth_user_selector" value="<?= htmlspecialchars($site['auth_user_selector'] ?? '') ?>" placeholder="input[name='user']">
                                                                </div>
                                                                <div class="col-md-4">
                                                                    <label for="auth_pass_selector" class="form-label small">Password Input Selector</label>
                                                                    <input type="text" class="form-control form-control-sm font-monospace" id="auth_pass_selector" name="auth_pass_selector" value="<?= htmlspecialchars($site['auth_pass_selector'] ?? '') ?>" placeholder="input[type='password']">
                                                                </div>
                                                                <div class="col-md-4">
                                                                    <label for="auth_submit_selector" class="form-label small">Submit Button Selector</label>
                                                                    <input type="text" class="form-control form-control-sm font-monospace" id="auth_submit_selector" name="auth_submit_selector" value="<?= htmlspecialchars($site['auth_submit_selector'] ?? '') ?>" placeholder="button[type='submit']">
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <!-- Test Authentication Card -->
                                    <div class="card border-primary-subtle bg-white shadow-sm mb-4">
                                        <div class="card-body">
                                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                                <div>
                                                    <h3 class="h6 fw-bold mb-1 text-primary"><i class="bi bi-shield-check me-2"></i>Test Authentication</h3>
                                                    <p class="text-muted small mb-0">Verify login credentials, session cookies, and protected page access in real-time.</p>
                                                </div>
                                                <button type="button" class="btn btn-primary btn-sm px-3 shadow-sm d-flex align-items-center gap-1" id="btnTestAuth">
                                                    <i class="bi bi-play-circle-fill" id="btnTestAuthIcon"></i>
                                                    <span id="btnTestAuthText">Test Authentication</span>
                                                </button>
                                            </div>

                                            <div class="row g-2 align-items-center mb-2">
                                                <div class="col-md-8">
                                                    <label for="auth_test_url" class="form-label small fw-semibold text-muted">Protected Test URL (Optional)</label>
                                                    <input type="text" class="form-control form-control-sm" id="auth_test_url" name="auth_test_url" value="<?= htmlspecialchars($site['auth_test_url'] ?? '') ?>" placeholder="e.g. /dashboard or https://example.com/protected">
                                                    <div class="form-text small">Specific protected route to test after authentication. If left blank, site root is tested.</div>
                                                </div>
                                            </div>

                                            <!-- Test Results Container -->
                                            <div id="authTestResultsContainer" class="mt-3" style="display:none;"></div>
                                        </div>
                                    </div>
                                </div>
                            </fieldset>
                        </div>

                        <!-- TAB: SCANNER -->
                        <div class="tab-pane fade <?= $activeTab === 'scanner' ? 'show active' : '' ?>" id="scanner">
                            <fieldset class="border-0 p-0 m-0">
                                <legend class="visually-hidden">Scanning Engine Configuration</legend>
                                <h2 class="mb-3 h5 text-secondary">Scanning Engine Configuration</h2>
                            
                            <div class="card bg-light border-0 mb-4">
                                <div class="card-body py-3">
                                    <h3 class="h6 fw-bold mb-3">Enabled Engines</h3>
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input engine-toggle" type="checkbox" id="engines_static" name="engines_static" value="1" data-target="accordion-static-container" <?= !isset($site['engines_static']) || $site['engines_static'] ? 'checked' : '' ?>>
                                                <label class="form-check-label fw-bold" for="engines_static">Static Accessibility</label>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input engine-toggle" type="checkbox" id="engines_heuristics" name="engines_heuristics" value="1" data-target="accordion-heuristics-container" <?= !isset($site['engines_heuristics']) || $site['engines_heuristics'] ? 'checked' : '' ?>>
                                                <label class="form-check-label fw-bold" for="engines_heuristics">Heuristics Engine</label>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input engine-toggle" type="checkbox" id="engines_lighthouse" name="engines_lighthouse" value="1" data-target="accordion-lighthouse-container" <?= !isset($site['engines_lighthouse']) || $site['engines_lighthouse'] ? 'checked' : '' ?>>
                                                <label class="form-check-label fw-bold" for="engines_lighthouse">Lighthouse Metrics</label>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input engine-toggle" type="checkbox" id="engines_metadata" name="engines_metadata" value="1" data-target="accordion-metadata-container" <?= !isset($site['engines_metadata']) || $site['engines_metadata'] ? 'checked' : '' ?>>
                                                <label class="form-check-label fw-bold" for="engines_metadata">Metadata Insights</label>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input engine-toggle" type="checkbox" id="engines_content" name="engines_content" value="1" data-target="accordion-content-container" <?= !isset($site['engines_content']) || $site['engines_content'] ? 'checked' : '' ?>>
                                                <label class="form-check-label fw-bold" for="engines_content">Content Complexity</label>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input engine-toggle" type="checkbox" id="engines_journey" name="engines_journey" value="1" data-target="" <?= !isset($site['engines_journey']) || $site['engines_journey'] ? 'checked' : '' ?>>
                                                <label class="form-check-label fw-bold" for="engines_journey">Journey Scans</label>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input engine-toggle" type="checkbox" id="values_enabled" name="values_enabled" value="1" data-target="accordion-values-container" <?= !isset($site['values_enabled']) || $site['values_enabled'] ? 'checked' : '' ?>>
                                                <label class="form-check-label fw-bold" for="values_enabled">Brand Values</label>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input engine-toggle" type="checkbox" id="engines_neurodivergence" name="engines_neurodivergence" value="1" data-target="accordion-neurodivergence-container" <?= !isset($site['engines_neurodivergence']) || $site['engines_neurodivergence'] ? 'checked' : '' ?>>
                                                <label class="form-check-label fw-bold" for="engines_neurodivergence">Neurodivergence</label>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input engine-toggle" type="checkbox" id="engines_coga" name="engines_coga" value="1" data-target="accordion-coga-container" <?= !isset($site['engines_coga']) || $site['engines_coga'] ? 'checked' : '' ?>>
                                                <label class="form-check-label fw-bold" for="engines_coga">COGA Accessibility</label>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input engine-toggle" type="checkbox" id="engines_ux" name="engines_ux" value="1" data-target="accordion-ux-container" <?= !isset($site['engines_ux']) || $site['engines_ux'] ? 'checked' : '' ?>>
                                                <label class="form-check-label fw-bold" for="engines_ux">UX & Usability</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="accordion mb-3" id="scannerAccordion">
                                <!-- Cookie Consent & Modal Suppression Settings -->
                                <div class="accordion-item">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#accordion-generic">
                                            <span><i class="bi bi-shield-check me-2 text-primary"></i>Cookie Consent &amp; Modal Handling</span>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-2 fw-normal" style="font-size: 0.75rem;">
                                                <i class="bi bi-robot me-1"></i>Auto-Consent
                                            </span>
                                        </button>
                                    </h2>
                                    <div id="accordion-generic" class="accordion-collapse collapse show" data-bs-parent="#scannerAccordion">
                                        <div class="accordion-body">
                                            
                                            <!-- Auto-Detection / Status Card -->
                                            <?php 
                                                $hasPlatform = !empty($site['detected_cookie_platform']);
                                                $hasCustomSelector = !empty($site['cookie_selector']);
                                                $hasCustomStrategy = ($site['cookie_strategy'] ?? 'default') !== 'default';
                                                $hasExtraCss = !empty($site['extra_css']);
                                                $shouldExpandOverrides = $hasCustomSelector || $hasCustomStrategy || $hasExtraCss;
                                            ?>

                                            <div id="cookieDetectionCard" class="card border-<?= $hasPlatform ? 'success-subtle bg-success-subtle' : 'primary-subtle bg-primary-subtle' ?> bg-opacity-10 mb-3 shadow-none">
                                                <div class="card-body p-3">
                                                    <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap flex-md-nowrap">
                                                        <div class="d-flex gap-3">
                                                            <div class="fs-3 <?= $hasPlatform ? 'text-success' : 'text-primary' ?> mt-1">
                                                                <i class="<?= $hasPlatform ? 'bi bi-check-circle-fill' : 'bi bi-robot' ?>" id="cookieStatusIcon"></i>
                                                            </div>
                                                            <div>
                                                                <h6 class="fw-bold mb-1" id="cookieStatusTitle">
                                                                    <?= $hasPlatform ? 'Auto-Dismiss Profile Configured' : 'Automatic Cookie Banner Dismissal' ?>
                                                                </h6>
                                                                <div id="cookieStatusDetails" class="small text-secondary mb-1">
                                                                    <?php if ($hasPlatform): ?>
                                                                        <span><strong>Detected Platform:</strong> <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?= htmlspecialchars($site['detected_cookie_platform']) ?></span></span>
                                                                        <span class="mx-2 text-muted">&bull;</span>
                                                                        <span><strong>Target Action:</strong> <code class="font-monospace text-dark"><?= htmlspecialchars($site['detected_cookie_selector'] ?? 'Auto-Dismiss') ?></code></span>
                                                                    <?php else: ?>
                                                                        Site Audit automatically identifies and dismisses cookie consent dialogs during audits using <strong>DuckDuckGo Autoconsent</strong> (950+ CMPs) and native <strong>Silktide</strong> rules. No configuration is required.
                                                                    <?php endif; ?>
                                                                </div>
                                                                <div class="text-muted small">
                                                                    <i class="bi bi-info-circle me-1"></i>During every scan, the crawler targets the accept action and suppresses backdrop overlays so your accessibility and performance scores stay clean.
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="text-end ms-auto ms-md-0">
                                                            <button class="btn btn-sm btn-outline-primary text-nowrap" type="button" id="btnDetectCookie">
                                                                <i class="bi bi-magic me-1"></i><?= $hasPlatform ? 'Re-Test Detection' : 'Test Detection' ?>
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <div id="detectStatus" class="small mt-2"></div>
                                                </div>
                                            </div>

                                            <!-- Progressive Disclosure: Manual Overrides & Custom Selectors -->
                                            <div class="border rounded-3 p-3 bg-light-subtle">
                                                <div class="d-flex align-items-center justify-content-between" data-bs-toggle="collapse" data-bs-target="#cookieManualOverrides" style="cursor: pointer;" id="toggleCookieOverridesHeader">
                                                    <div>
                                                        <span class="fw-semibold small text-dark">
                                                            <i class="bi bi-sliders2 me-1 text-primary"></i>Custom Banner &amp; Manual Overrides
                                                        </span>
                                                        <span class="badge bg-secondary-subtle text-secondary ms-2 fw-normal" style="font-size: 0.7rem;">Optional</span>
                                                        <div class="text-muted" style="font-size: 0.8rem;">
                                                            Only needed if your site uses an in-house custom banner not in our 950+ database, or if you wish to override standard behavior.
                                                        </div>
                                                    </div>
                                                    <button class="btn btn-sm btn-link text-decoration-none text-muted" type="button">
                                                        <span id="overrideToggleText"><?= $shouldExpandOverrides ? 'Hide Details' : 'Configure' ?></span>
                                                        <i class="bi bi-chevron-<?= $shouldExpandOverrides ? 'up' : 'down' ?> ms-1" id="overrideToggleIcon"></i>
                                                    </button>
                                                </div>

                                                <div class="collapse <?= $shouldExpandOverrides ? 'show' : '' ?> mt-3 pt-3 border-top" id="cookieManualOverrides">
                                                    <!-- Custom Selector -->
                                                    <div class="mb-3">
                                                        <label for="cookie_selector_input" class="form-label fw-semibold small">Custom "Accept Cookies" Button Selector</label>
                                                        <input type="text" class="form-control font-monospace form-control-sm" name="cookie_selector" id="cookie_selector_input" value="<?= htmlspecialchars($site['cookie_selector'] ?? '') ?>" placeholder="e.g. #accept-cookies-btn, .cookie-banner .btn-accept">
                                                        <div class="form-text small">
                                                            Right-click your website's "Accept Cookies" button in your browser, select <em>Inspect</em>, and paste its CSS ID or class here. Leave blank to let the scanner handle detection automatically.
                                                        </div>
                                                    </div>

                                                    <!-- Cookie Strategy -->
                                                    <div class="mb-3">
                                                        <label for="cookie_strategy" class="form-label fw-semibold small">Handling Strategy</label>
                                                        <select name="cookie_strategy" id="cookie_strategy" class="form-select form-select-sm" aria-label="Cookie Strategy">
                                                            <option value="default" <?= ($site['cookie_strategy'] ?? 'default') === 'default' ? 'selected' : '' ?>>
                                                                Automatic Accept &amp; Suppress (Recommended &mdash; Clicks accept and clears overlays)
                                                            </option>
                                                            <option value="hide" <?= ($site['cookie_strategy'] ?? '') === 'hide' ? 'selected' : '' ?>>
                                                                Force Hide (CSS Only &mdash; Injects CSS to hide popup without clicking accept)
                                                            </option>
                                                            <option value="none" <?= ($site['cookie_strategy'] ?? '') === 'none' ? 'selected' : '' ?>>
                                                                Leave Visible (Passive &mdash; Leaves banner untouched so accessibility engines can audit it)
                                                            </option>
                                                        </select>
                                                        <div class="form-text small">
                                                            Determines how the headless browser handles cookie modals during page crawls.
                                                        </div>
                                                    </div>

                                                    <!-- Extra CSS -->
                                                    <div class="mb-2">
                                                        <label for="extra_css" class="form-label fw-semibold small">Extra CSS (Element Hiding &amp; Tweaks)</label>
                                                        <textarea class="form-control font-monospace form-control-sm" id="extra_css" name="extra_css" rows="3" placeholder="#intercom-container, #newsletter-modal { display: none !important; }"><?= htmlspecialchars($site['extra_css'] ?? '') ?></textarea>
                                                        <div class="form-text small">
                                                            Additional CSS rules injected into every page during audits. Useful for suppressing floating chat widgets, newsletter popups, or sticky promotion banners that obstruct page content.
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                        </div>
                                    </div>
                                </div>

                                <!-- Static -->
                                <div class="accordion-item" id="accordion-static-container">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#accordion-static">
                                            Static Accessibility (Axe-Core) <span class="badge bg-secondary ms-2 fw-normal" style="font-size: 0.7em;">No config required</span>
                                        </button>
                                    </h2>
                                    <div id="accordion-static" class="accordion-collapse collapse" data-bs-parent="#scannerAccordion">
                                        <div class="accordion-body text-muted small">
                                            There is no additional configuration required for this engine. It will run automatically when enabled.
                                        </div>
                                    </div>
                                </div>

                                <!-- Heuristics -->
                                <div class="accordion-item" id="accordion-heuristics-container">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#accordion-heuristics">
                                            Heuristics Engine <span class="badge bg-secondary ms-2 fw-normal" style="font-size: 0.7em;">No config required</span>
                                        </button>
                                    </h2>
                                    <div id="accordion-heuristics" class="accordion-collapse collapse" data-bs-parent="#scannerAccordion">
                                        <div class="accordion-body text-muted small">
                                            There is no additional configuration required for this engine. It will run automatically when enabled.
                                        </div>
                                    </div>
                                </div>

                                <!-- Neurodivergence -->
                                <div class="accordion-item" id="accordion-neurodivergence-container">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#accordion-neurodivergence">
                                            Neurodivergence <span class="badge bg-secondary ms-2 fw-normal" style="font-size: 0.7em;">No config required</span>
                                        </button>
                                    </h2>
                                    <div id="accordion-neurodivergence" class="accordion-collapse collapse" data-bs-parent="#scannerAccordion">
                                        <div class="accordion-body text-muted small">
                                            There is no additional configuration required for this engine. It will run automatically when enabled.
                                        </div>
                                    </div>
                                </div>

                                <!-- COGA -->
                                <div class="accordion-item" id="accordion-coga-container">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#accordion-coga">
                                            COGA Accessibility <span class="badge bg-secondary ms-2 fw-normal" style="font-size: 0.7em;">No config required</span>
                                        </button>
                                    </h2>
                                    <div id="accordion-coga" class="accordion-collapse collapse" data-bs-parent="#scannerAccordion">
                                        <div class="accordion-body text-muted small">
                                            There is no additional configuration required for this engine. It will run automatically when enabled.
                                        </div>
                                    </div>
                                </div>

                                <!-- Lighthouse -->
                                <div class="accordion-item" id="accordion-lighthouse-container">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#accordion-lighthouse">
                                            Lighthouse Quality Metrics <span class="badge bg-secondary ms-2 fw-normal" style="font-size: 0.7em;">No config required</span>
                                        </button>
                                    </h2>
                                    <div id="accordion-lighthouse" class="accordion-collapse collapse" data-bs-parent="#scannerAccordion">
                                        <div class="accordion-body text-muted small">
                                            There is no additional configuration required for this engine. It will run automatically when enabled.
                                        </div>
                                    </div>
                                </div>

                                <!-- Metadata -->
                                <div class="accordion-item" id="accordion-metadata-container">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#accordion-metadata">
                                            Metadata Insights <span class="badge bg-secondary ms-2 fw-normal" style="font-size: 0.7em;">No config required</span>
                                        </button>
                                    </h2>
                                    <div id="accordion-metadata" class="accordion-collapse collapse" data-bs-parent="#scannerAccordion">
                                        <div class="accordion-body text-muted small">
                                            There is no additional configuration required for this engine. It will run automatically when enabled.
                                        </div>
                                    </div>
                                </div>

                                <!-- Content -->
                                <div class="accordion-item" id="accordion-content-container">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#accordion-content">
                                            Content Complexity
                                        </button>
                                    </h2>
                                    <div id="accordion-content" class="accordion-collapse collapse" data-bs-parent="#scannerAccordion">
                                        <div class="accordion-body">
                                            <div class="mb-3">
                                                <label for="content_max_nlp_issues" class="form-label fw-bold">Max Content NLP Issues Saved</label>
                                                <input type="number" id="content_max_nlp_issues" class="form-control" name="content_max_nlp_issues" min="1" max="500" value="<?= htmlspecialchars($site['content_max_nlp_issues'] ?? 20) ?>">
                                                <div class="form-text text-muted">Caps the maximum number of content issues saved per page to avoid database bloat.</div>
                                            </div>
                                            <div class="mb-3">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="content_ignore_ugc" name="content_ignore_ugc" value="1" <?= !empty($site['content_ignore_ugc']) ? 'checked' : '' ?>>
                                                    <label class="form-check-label fw-bold" for="content_ignore_ugc">Exclude User-Generated Content (UGC)</label>
                                                </div>
                                                <div class="form-text text-muted">When enabled, elements marked with <code>[data-ugc]</code>, <code>class="ugc"</code>, <code>[data-user-generated]</code>, <code>[data-audit-ignore="content"]</code>, or <code>.audit-ignore</code> are skipped during readability and filler-word checks.</div>
                                            </div>
                                            <div class="mb-3">
                                                <label for="content_exclude_selectors" class="form-label fw-bold">Custom Content Exclusion Selectors</label>
                                                <input type="text" id="content_exclude_selectors" class="form-control font-monospace" name="content_exclude_selectors" placeholder=".node-card, .user-comment, .review-body" value="<?= htmlspecialchars($site['content_exclude_selectors'] ?? '') ?>">
                                                <div class="form-text text-muted">Comma-separated CSS selectors to strip before running the Cognitive &amp; Readability engine. Useful for ignoring specific user-generated blocks or third-party widgets without altering markup.</div>
                                            </div>
                                            <div class="mb-3">
                                                 <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                                                     <label for="whitelist_input" class="form-label fw-bold mb-0">Allowed Terms (Allowlist)</label>
                                                     <?php if (!empty($site["id"])): ?>
                                                     <button type="button" class="btn btn-sm btn-outline-primary shadow-sm" data-bs-toggle="modal" data-bs-target="#flaggedTermsModal" title="Review complete checkbox list of flagged words across this site">
                                                         <i class="bi bi-card-checklist me-1"></i> Review All Flagged Terms Across Site
                                                     </button>
                                                     <?php endif; ?>
                                                 </div>
                                                 <div class="input-group mb-2">
                                                     <input type="text" id="whitelist_input" class="form-control" placeholder="Type a word or phrase (e.g. poster, stock, Christian)...">
                                                     <select id="whitelist_scope_select" class="form-select" style="max-width: 230px;" aria-label="Rule scope for allowed term">
                                                         <option value="all">All Rules (Global)</option>
                                                         <option value="overuse">Word Overuse</option>
                                                         <option value="equality">Inclusive Language</option>
                                                         <option value="profane">Profanities</option>
                                                         <option value="simplify">Plain Language / Jargon</option>
                                                         <option value="cliches">Clichés</option>
                                                         <option value="intensify">Filler Words</option>
                                                     </select>
                                                     <button type="button" class="btn btn-primary px-3" id="btn_add_whitelist">
                                                         <i class="bi bi-plus-lg me-1"></i> Add Term
                                                     </button>
                                                 </div>
                                                 <?php
                                                 $rawWhitelist = $site['content_whitelist'] ?? '';
                                                 $initialMatrix = [];
                                                 if (!empty($rawWhitelist)) {
                                                     $decoded = json_decode($rawWhitelist, true);
                                                     if (is_array($decoded)) {
                                                         foreach ($decoded as $item) {
                                                             if (is_string($item) && trim($item) !== '') {
                                                                 $initialMatrix[] = ['word' => trim($item), 'scopes' => ['all']];
                                                             } elseif (is_array($item) && !empty($item['word'])) {
                                                                 $initialMatrix[] = [
                                                                     'word' => trim($item['word']),
                                                                     'scopes' => !empty($item['scopes']) && is_array($item['scopes']) ? $item['scopes'] : ['all']
                                                                 ];
                                                             }
                                                         }
                                                     } else {
                                                         $words = array_filter(array_map('trim', preg_split('/[,\r\n]+/', $rawWhitelist)));
                                                         foreach ($words as $w) {
                                                             $initialMatrix[] = ['word' => $w, 'scopes' => ['all']];
                                                         }
                                                     }
                                                 }
                                                 ?>
                                                 <div id="whitelist_tags_container" class="d-flex flex-wrap gap-2 p-3 bg-light rounded border align-items-center" style="min-height: 58px;">
                                                     <?php if (empty($initialMatrix)): ?>
                                                         <div class="text-muted small fst-italic"><i class="bi bi-info-circle me-1"></i>No custom allowed terms configured. Type a word above, pick a rule scope, and click "Add Term".</div>
                                                     <?php else: ?>
                                                         <?php foreach (array_values($initialMatrix) as $idx => $entry): 
                                                             $w = $entry['word'];
                                                             $scopes = $entry['scopes'] ?? ['all'];
                                                         ?>
                                                             <span class="badge bg-white text-dark border shadow-sm px-3 py-2 d-inline-flex align-items-center gap-2 fs-6">
                                                                 <span class="font-monospace fw-bold"><?= htmlspecialchars($w) ?></span>
                                                                 <span class="d-inline-flex gap-1">
                                                                     <?php foreach ($scopes as $sc): 
                                                                         $badgeClass = 'bg-secondary-subtle text-secondary border border-secondary-subtle';
                                                                         $scLabel = ucfirst($sc);
                                                                         if ($sc === 'all') { $badgeClass = 'bg-primary-subtle text-primary border border-primary-subtle'; $scLabel = 'Global'; }
                                                                         elseif ($sc === 'overuse') { $badgeClass = 'bg-info-subtle text-info-emphasis border border-info-subtle'; $scLabel = 'Overuse'; }
                                                                         elseif ($sc === 'equality') { $badgeClass = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'; $scLabel = 'Inclusive'; }
                                                                         elseif ($sc === 'profane') { $badgeClass = 'bg-danger-subtle text-danger-emphasis border border-danger-subtle'; $scLabel = 'Profanity'; }
                                                                         elseif ($sc === 'simplify') { $badgeClass = 'bg-success-subtle text-success-emphasis border border-success-subtle'; $scLabel = 'Jargon'; }
                                                                     ?>
                                                                         <span class="badge <?= $badgeClass ?> fw-normal" style="font-size: 0.7rem;"><?= htmlspecialchars($scLabel) ?></span>
                                                                     <?php endforeach; ?>
                                                                 </span>
                                                                 <button type="button" class="btn-close js-remove-whitelist" data-index="<?= $idx ?>" aria-label="Remove '<?= htmlspecialchars($w) ?>'" style="font-size: 0.65rem;"></button>
                                                             </span>
                                                         <?php endforeach; ?>
                                                     <?php endif; ?>
                                                 </div>
                                                 <input type="hidden" name="content_whitelist" id="content_whitelist_hidden" value="<?= htmlspecialchars($site['content_whitelist'] ?? '') ?>">
                                                 <div class="form-text text-muted">Words and phrases configured here can be approved globally or scoped to specific rules (e.g. Word Overuse, Inclusive Language, or Plain Language).<?php if (!empty($site["id"])): ?> You can also use the <a href="/site/content/terms.php?site_id=<?= (int)$site["id"] ?>" class="text-primary fw-semibold">Flagged Terms Review</a> table to review all unique flagged words across the site, their occurrence counts, and approve or leave them to be fixed.<?php endif; ?></div>
                                             </div>
                                            <div class="mb-3">
                                                <label class="form-label fw-bold">Rule Prioritization & Toggles</label>
                                                <div class="table-responsive">
                                                    <table class="table table-sm table-bordered align-middle" style="font-size: 0.85rem;">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th style="width: 55px;" class="text-center">Active</th>
                                                                <th style="width: 120px;">Priority</th>
                                                                <th>Rule / Description</th>
                                                                <th style="width: 100px;">Severity</th>
                                                                <th style="width: 150px;">WCAG / Type</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody id="contentRulesTableBody">
                                                            <!-- Dynamic Content Rules Rows -->
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                            <input type="hidden" name="content_rules_config" id="content_rules_config_hidden" value="<?= htmlspecialchars($site['content_rules_config'] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>

                                <!-- Brand Values -->
                                <div class="accordion-item" id="accordion-values-container">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#accordion-values">
                                            Brand Values
                                        </button>
                                    </h2>
                                    <div id="accordion-values" class="accordion-collapse collapse" data-bs-parent="#scannerAccordion">
                                        <div class="accordion-body">
                                            <div class="d-flex justify-content-between align-items-center mb-3">
                                                <h3 class="h6 mb-0 fw-bold">Brand Values Dictionary</h3>
                                                <div class="d-flex gap-2">
                                                    <input type="file" id="importValuesFile" accept=".json" style="display:none;" onchange="window.importDictionary(this.files[0])">
                                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="document.getElementById('importValuesFile').click()">
                                                        <i class="bi bi-download me-1"></i> Import JSON
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.exportDictionary()">
                                                        <i class="bi bi-upload me-1"></i> Export JSON
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#addValueModal">
                                                        <i class="bi bi-plus-circle me-1"></i> Add New Value
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="alert alert-info small mb-3">
                                                Define your brand's core values. The custom scanning engine will analyze your content's resonance against these values.
                                            </div>

                                            <!-- Thesaurus expansion hardcoded to ON for accurate recommendations -->
                                            <input type="hidden" name="values_thesaurus" id="values_thesaurus" value="1">

                                            <div class="mb-3">
                                                <label class="form-label fw-bold">Max Brand Value NLP Issues Saved</label>
                                                <input type="number" class="form-control" name="values_max_nlp_issues" min="1" max="500" value="<?= htmlspecialchars($site['values_max_nlp_issues'] ?? 100) ?>">
                                                <div class="form-text text-muted">Caps the maximum number of brand alignment issues saved per page.</div>
                                            </div>
                                            
                                            <div id="valuesListContainer">
                                                <!-- Dynamic Values List -->
                                                <div id="valuesList" class="row g-3"></div>
                                            </div>

                                            <div class="mb-3 mt-4">
                                                <label class="form-label fw-bold">Brand Value Rule Prioritization</label>
                                                <div class="table-responsive">
                                                    <table class="table table-sm table-bordered align-middle" style="font-size: 0.85rem;">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th style="width: 55px;" class="text-center">Active</th>
                                                                <th style="width: 120px;">Priority</th>
                                                                <th>Brand Value</th>
                                                                <th>Key Terms</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody id="valuesRulesTableBody">
                                                            <!-- Dynamic Brand Value Rows -->
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>

                                            <input type="hidden" name="values_dictionary" id="values_dictionary_hidden" value="<?= htmlspecialchars($site['values_dictionary'] ?? "{}") ?>">
                                            <input type="hidden" name="values_rules_config" id="values_rules_config_hidden" value="<?= htmlspecialchars($site['values_rules_config'] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            </fieldset>
                        </div>

                        <!-- TAB: STATEMENT & GOVERNANCE -->
                        <div class="tab-pane fade <?= $activeTab === 'statement' ? 'show active' : '' ?>" id="statement">
                            <fieldset class="border-0 p-0 m-0">
                                <legend class="visually-hidden">Accessibility Statement & Governance</legend>
                                <h2 class="mb-2 h5 text-secondary">Accessibility Statement &amp; Governance</h2>
                                <p class="text-muted small mb-4">Configure formal document sign-off, contact &amp; complaints channels, and testing methodology published in your Accessibility Statement.</p>

                                <!-- Card 0: Statement Format & Audience -->
                                <?php
                                $statementOrgType = (string)($site['statement_org_type'] ?? 'public_sector');
                                $includeAppendix = !isset($site['statement_include_appendix']) || !empty($site['statement_include_appendix']);
                                $showRuleCodes = !empty($site['statement_show_rule_codes']);
                                ?>
                                <div class="card mb-4 border-0 shadow-sm bg-light">
                                    <div class="card-body p-3">
                                        <h3 class="h6 fw-bold text-dark mb-3"><i class="bi bi-sliders text-primary me-2"></i>Statement Format &amp; Audience</h3>
                                        <div class="row g-3 align-items-center">
                                            <div class="col-md-5">
                                                <label for="statement_org_type" class="form-label fw-bold small">Organisation Type &amp; Legal Framing</label>
                                                <select class="form-select form-select-sm" id="statement_org_type" name="statement_org_type">
                                                    <option value="public_sector" <?= $statementOrgType === 'public_sector' ? 'selected' : '' ?>>UK Public Sector (PSBAR 2018 / GOV.UK Model)</option>
                                                    <option value="private" <?= $statementOrgType === 'private' ? 'selected' : '' ?>>Private / Commercial Website (WCAG 2.2 / Equality Act)</option>
                                                </select>
                                                <div class="form-text text-muted">Private mode removes public-sector PSBAR/EHRC boilerplate and uses plain-English limitations.</div>
                                            </div>
                                            <div class="col-md-7">
                                                <div class="form-check form-switch mb-2">
                                                    <input class="form-check-input" type="checkbox" id="statement_include_appendix" name="statement_include_appendix" value="1" <?= $includeAppendix ? 'checked' : '' ?>>
                                                    <label class="form-check-label fw-bold small" for="statement_include_appendix">Include Technical Appendices (Score Breakdown &amp; Methodology)</label>
                                                </div>
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="statement_show_rule_codes" name="statement_show_rule_codes" value="1" <?= $showRuleCodes ? 'checked' : '' ?>>
                                                    <label class="form-check-label fw-bold small" for="statement_show_rule_codes">Show Raw Internal Rule Codes (e.g. COGA_HEURISTIC_*)</label>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Card 1: Formal Document Approval -->
                                <div class="card mb-4 border-0 shadow-sm bg-light">
                                    <div class="card-body p-3">
                                        <h3 class="h6 fw-bold text-dark mb-3"><i class="bi bi-patch-check-fill text-primary me-2"></i>Formal Document Approval &amp; Dates (Sections 7 &amp; 10)</h3>
                                        <div class="row g-3">
                                            <div class="col-md-3">
                                                <label for="statement_approved_by" class="form-label fw-bold small">Approver Name</label>
                                                <input type="text" class="form-control form-control-sm" id="statement_approved_by" name="statement_approved_by" value="<?= htmlspecialchars($site['statement_approved_by'] ?? '') ?>" placeholder="e.g. Jane Doe">
                                                <div class="form-text text-muted">Person authorising the statement.</div>
                                            </div>
                                            <div class="col-md-3">
                                                <label for="statement_approver_role" class="form-label fw-bold small">Approver Role / Title</label>
                                                <input type="text" class="form-control form-control-sm" id="statement_approver_role" name="statement_approver_role" value="<?= htmlspecialchars($site['statement_approver_role'] ?? '') ?>" placeholder="e.g. Head of Digital">
                                                <div class="form-text text-muted">Official job title.</div>
                                            </div>
                                            <div class="col-md-3">
                                                <label for="statement_approver_org" class="form-label fw-bold small">Approver Organisation</label>
                                                <input type="text" class="form-control form-control-sm" id="statement_approver_org" name="statement_approver_org" value="<?= htmlspecialchars($site['statement_approver_org'] ?? '') ?>" placeholder="<?= htmlspecialchars($site['org_name'] ?? $site['name']) ?>">
                                                <div class="form-text text-muted">Defaults to Organisation Name.</div>
                                            </div>
                                            <div class="col-md-3">
                                                <label for="statement_review_date" class="form-label fw-bold small">Last Reviewed Date</label>
                                                <input type="text" class="form-control form-control-sm" id="statement_review_date" name="statement_review_date" value="<?= htmlspecialchars($site['statement_review_date'] ?? '') ?>" placeholder="e.g. <?= date('j F Y') ?>">
                                                <div class="form-text text-muted">Leave blank for last scan date.</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Card 2: Contact, Complaints & PII Channels -->
                                <div class="card mb-4 border-0 shadow-sm bg-light">
                                    <div class="card-body p-3">
                                        <h3 class="h6 fw-bold text-dark mb-3"><i class="bi bi-person-lines-fill text-success me-2"></i>Feedback, Complaints &amp; Contact Channels (Section 8)</h3>
                                        <div class="row g-3 mb-3">
                                            <div class="col-md-4">
                                                <label for="statement_contact_name" class="form-label fw-bold small">Contact Person / Officer</label>
                                                <input type="text" class="form-control form-control-sm" id="statement_contact_name" name="statement_contact_name" value="<?= htmlspecialchars($site['statement_contact_name'] ?? '') ?>" placeholder="e.g. Accessibility Lead">
                                                <div class="form-text text-muted">Named officer or dedicated team.</div>
                                            </div>
                                            <div class="col-md-4">
                                                <label for="statement_contact_email" class="form-label fw-bold small">Primary Contact Email</label>
                                                <input type="email" class="form-control form-control-sm" id="statement_contact_email" name="statement_contact_email" value="<?= htmlspecialchars($site['statement_contact_email'] ?? '') ?>" placeholder="e.g. accessibility@example.com">
                                                <div class="form-text text-muted">Main address for accessibility inquiries.</div>
                                            </div>
                                            <div class="col-md-4">
                                                <label for="statement_contact_phone" class="form-label fw-bold small">Phone Number</label>
                                                <input type="text" class="form-control form-control-sm" id="statement_contact_phone" name="statement_contact_phone" value="<?= htmlspecialchars($site['statement_contact_phone'] ?? '') ?>" placeholder="e.g. +44 (0)20 7946 0123">
                                                <div class="form-text text-muted">Telephone contact (optional).</div>
                                            </div>
                                        </div>
                                        <div class="row g-3 mb-3">
                                            <div class="col-md-6">
                                                <label for="statement_contact_address" class="form-label fw-bold small">Postal Address</label>
                                                <textarea class="form-control form-control-sm" id="statement_contact_address" name="statement_contact_address" rows="2" placeholder="e.g. 100 High Street, London, EC1A 1BB"><?= htmlspecialchars($site['statement_contact_address'] ?? '') ?></textarea>
                                                <div class="form-text text-muted">Physical address for formal postal complaints.</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-2">
                                                    <label for="statement_contact_social" class="form-label fw-bold small">Social / Twitter Handle</label>
                                                    <input type="text" class="form-control form-control-sm" id="statement_contact_social" name="statement_contact_social" value="<?= htmlspecialchars($site['statement_contact_social'] ?? '') ?>" placeholder="e.g. @AccessibilityTeam">
                                                </div>
                                                <div class="row g-2">
                                                    <div class="col-6">
                                                         <label for="statement_response_days" class="form-label fw-bold small">Response SLA (Days)</label>
                                                         <input type="number" class="form-control form-control-sm" id="statement_response_days" name="statement_response_days" min="1" max="90" value="<?= htmlspecialchars($site['statement_response_days'] ?? '14') ?>">
                                                    </div>
                                                    <div class="col-6">
                                                         <label for="statement_fix_date" class="form-label fw-bold small">Target Fix Date</label>
                                                         <input type="text" class="form-control form-control-sm" id="statement_fix_date" name="statement_fix_date" value="<?= htmlspecialchars($site['statement_fix_date'] ?? '') ?>" placeholder="e.g. 7 April 2027">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Card 3: Assessment Approach & Technical Specs -->
                                <div class="card mb-4 border-0 shadow-sm bg-light">
                                    <div class="card-body p-3">
                                        <h3 class="h6 fw-bold text-dark mb-3"><i class="bi bi-file-earmark-code text-info me-2"></i>Assessment Approach &amp; Tech Specs (Sections 2 &amp; 5)</h3>
                                        <div class="mb-3">
                                            <label class="form-label fw-bold small d-block">Assessment Methodologies Used</label>
                                            <div class="row g-2">
                                                <div class="col-md-6">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="statement_assess_automated" name="statement_assess_automated" value="1" <?= !isset($site['statement_assess_automated']) || $site['statement_assess_automated'] ? 'checked' : '' ?>>
                                                        <label class="form-check-label small" for="statement_assess_automated">
                                                            <strong>Automated Continuous Auditing</strong> (WCAG static, cognitive, sensory, heuristics)
                                                        </label>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="statement_assess_manual" name="statement_assess_manual" value="1" <?= !isset($site['statement_assess_manual']) || $site['statement_assess_manual'] ? 'checked' : '' ?>>
                                                        <label class="form-check-label small" for="statement_assess_manual">
                                                            <strong>Manual Heuristic Evaluation</strong> (Keyboard navigation, screen readers, focus tests)
                                                        </label>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="statement_assess_user_testing" name="statement_assess_user_testing" value="1" <?= !empty($site['statement_assess_user_testing']) ? 'checked' : '' ?>>
                                                        <label class="form-check-label small" for="statement_assess_user_testing">
                                                            <strong>Assistive Technology User Testing</strong> (Direct evaluation with users with disabilities)
                                                        </label>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" id="statement_assess_external_audit" name="statement_assess_external_audit" value="1" <?= !empty($site['statement_assess_external_audit']) ? 'checked' : '' ?>>
                                                        <label class="form-check-label small" for="statement_assess_external_audit">
                                                            <strong>External Third-Party Audit</strong> (Formal independent specialist audit)
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label for="statement_assessment_approach" class="form-label fw-bold small">Custom Assessment Notes / Bespoke Methodology (Optional)</label>
                                                <textarea class="form-control form-control-sm" id="statement_assessment_approach" name="statement_assessment_approach" rows="2" placeholder="Optional site-specific notes to accompany the selected methodologies."><?= htmlspecialchars($site['statement_assessment_approach'] ?? '') ?></textarea>
                                                <div class="form-text text-muted">Supplements the selected assessment approach checkboxes above.</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="statement_tech_spec" class="form-label fw-bold small">Relied-Upon Web Technologies</label>
                                                <input type="text" class="form-control form-control-sm" id="statement_tech_spec" name="statement_tech_spec" value="<?= htmlspecialchars($site['statement_tech_spec'] ?? '') ?>" placeholder="HTML, WAI-ARIA, CSS, SVG, JavaScript">
                                                <div class="form-text text-muted">Comma-separated list (defaults to HTML, WAI-ARIA, CSS, SVG, JavaScript).</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Card 4: Third-Party Systems & Embedded Services -->
                                <?php
                                $customVendors = [];
                                if (!empty($site['statement_third_party_systems'])) {
                                    $decoded = json_decode((string)$site['statement_third_party_systems'], true);
                                    if (is_array($decoded)) {
                                        $customVendors = $decoded;
                                    } else {
                                        $customVendors = array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string)$site['statement_third_party_systems'])));
                                    }
                                }
                                $siteThirdPartySystemsText = implode("\n", $customVendors);
                                ?>
                                <div class="card mb-4 border-0 shadow-sm bg-light">
                                    <div class="card-body p-3">
                                <?php
                                $embedEnabled = !empty($site['statement_embed_enabled']);
                                $embedToken = (string)($site['statement_embed_token'] ?? '');
                                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                                $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                                $embedUrl = $embedToken !== '' ? "{$scheme}://{$host}/api/statement_embed.php?site_id=" . (int)($site['id'] ?? 0) . "&token=" . urlencode($embedToken) : '';
                                $shopifySyncEnabled = !empty($site['shopify_sync_enabled']);
                                $shopifyDomain = (string)($site['shopify_shop_domain'] ?? '');
                                $shopifyPageId = (string)($site['shopify_page_id'] ?? '');
                                $shopifyClientId = (string)($site['shopify_client_id'] ?? '');
                                $hasShopifySecret = !empty($site['shopify_client_secret']);
                                $hasShopifyToken = !empty($site['shopify_admin_token']);
                                $shopifyLastSynced = (string)($site['shopify_last_synced_at'] ?? '');
                                $shopifyLastStatus = (string)($site['shopify_last_sync_status'] ?? '');
                                ?>
                                <div class="card mb-4 border-0 shadow-sm bg-light">
                                    <div class="card-body p-3">
                                        <h3 class="h6 fw-bold text-dark mb-1"><i class="bi bi-cloud-upload text-primary me-2"></i>External Publishing &amp; Shopify Sync</h3>
                                        <p class="text-muted small mb-3">Publish your Accessibility Statement directly into WordPress, bespoke PHP/Bootstrap sites, or push it natively into a Shopify Page via the Shopify Admin API.</p>

                                        <!-- 1. Public Embed API (WordPress & PHP/Bootstrap) -->
                                        <div class="p-3 bg-white rounded border mb-3">
                                            <div class="form-check form-switch mb-2">
                                                <input class="form-check-input" type="checkbox" id="statement_embed_enabled" name="statement_embed_enabled" value="1" <?= $embedEnabled ? 'checked' : '' ?>>
                                                <label class="form-check-label fw-bold small" for="statement_embed_enabled">Enable Public Statement Fragment Endpoint (WordPress / PHP / Bootstrap)</label>
                                            </div>
                                            <?php if ($embedUrl !== ''): ?>
                                                <label class="form-label small fw-bold text-muted mb-1">Token-Scoped Fragment URL</label>
                                                <div class="input-group input-group-sm mb-2">
                                                    <input type="text" class="form-control font-monospace" id="statement_embed_url" value="<?= htmlspecialchars($embedUrl) ?>" readonly>
                                                    <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('statement_embed_url').value)"><i class="bi bi-clipboard"></i> Copy</button>
                                                    <button class="btn btn-outline-warning" type="submit" name="action" value="regenerate_embed_token" title="Rotate embed token"><i class="bi bi-arrow-repeat"></i> Rotate</button>
                                                </div>
                                                <details class="small">
                                                    <summary class="text-primary fw-semibold" style="cursor: pointer;">Show PHP / WordPress cached integration snippet</summary>
                                                    <pre class="bg-dark text-light p-2 rounded mt-2 mb-0 small" style="white-space: pre-wrap;">&lt;?php
$cacheFile = __DIR__ . '/cache/a11y_statement_<?= (int)($site['id'] ?? 0) ?>.html';
$ttl = 21600; // 6 hours
if (!file_exists($cacheFile) || (time() - filemtime($cacheFile)) &gt; $ttl) {
    $ctx = stream_context_create(['http' =&gt; ['timeout' =&gt; 2]]);
    $fresh = @file_get_contents(<?= json_encode($embedUrl) ?>, false, $ctx);
    if ($fresh !== false &amp;&amp; str_contains($fresh, 'a11y-statement')) {
        @mkdir(dirname($cacheFile), 0755, true);
        file_put_contents($cacheFile, $fresh);
    }
}
echo file_exists($cacheFile) ? file_get_contents($cacheFile) : '&lt;p&gt;Accessibility statement temporarily unavailable.&lt;/p&gt;';
?&gt;</pre>
                                                </details>
                                            <?php else: ?>
                                                <div class="text-muted small">Save settings with this toggle enabled to generate a secure embed token and URL.</div>
                                            <?php endif; ?>
                                        </div>

                                        <!-- 2. Shopify Admin API Push / Sync (Option A) -->
                                        <div class="p-3 bg-white rounded border">
                                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                                <div class="form-check form-switch mb-0">
                                                    <input class="form-check-input" type="checkbox" id="shopify_sync_enabled" name="shopify_sync_enabled" value="1" <?= $shopifySyncEnabled ? 'checked' : '' ?>>
                                                    <label class="form-check-label fw-bold small" for="shopify_sync_enabled">Shopify Admin API Push / Sync (Native Page HTML)</label>
                                                </div>
                                                <?php if (!$isNew): ?>
                                                    <button type="submit" name="action" value="sync_shopify" class="btn btn-sm btn-outline-primary">
                                                        <i class="bi bi-arrow-repeat me-1"></i>Sync to Shopify Now
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                            <div class="row g-2">
                                                <div class="col-md-6">
                                                    <label for="shopify_shop_domain" class="form-label small fw-bold">Shopify Shop Domain</label>
                                                    <input type="text" class="form-control form-control-sm" id="shopify_shop_domain" name="shopify_shop_domain" value="<?= htmlspecialchars($shopifyDomain) ?>" placeholder="your-store.myshopify.com">
                                                </div>
                                                <div class="col-md-6">
                                                    <label for="shopify_page_id" class="form-label small fw-bold">Shopify Page ID</label>
                                                    <input type="text" class="form-control form-control-sm" id="shopify_page_id" name="shopify_page_id" value="<?= htmlspecialchars($shopifyPageId) ?>" placeholder="e.g. 123456789012">
                                                </div>
                                                <div class="col-md-6">
                                                    <label for="shopify_client_id" class="form-label small fw-bold">Dev Dashboard Client ID</label>
                                                    <input type="text" class="form-control form-control-sm font-monospace" id="shopify_client_id" name="shopify_client_id" value="<?= htmlspecialchars($shopifyClientId) ?>" placeholder="From Settings -> Apps -> Develop apps">
                                                </div>
                                                <div class="col-md-6">
                                                    <label for="shopify_client_secret" class="form-label small fw-bold">Dev Dashboard Client Secret</label>
                                                    <input type="password" class="form-control form-control-sm font-monospace" id="shopify_client_secret" name="shopify_client_secret" value="" autocomplete="new-password" placeholder="<?= $hasShopifySecret ? 'Secret saved (leave blank to keep)' : 'shpss_...' ?>">
                                                </div>
                                            </div>
                                            <details class="mt-2 small">
                                                <summary class="text-muted" style="cursor: pointer;">Legacy Custom App Token (optional fallback)</summary>
                                                <div class="mt-2">
                                                    <label for="shopify_admin_token" class="form-label small fw-bold">Legacy Admin API Token (<code>shpat_...</code>)</label>
                                                    <input type="password" class="form-control form-control-sm font-monospace" id="shopify_admin_token" name="shopify_admin_token" value="" autocomplete="new-password" placeholder="<?= $hasShopifyToken ? 'Token saved (leave blank to keep)' : 'shpat_...' ?>">
                                                </div>
                                            </details>
                                            <?php if ($shopifyLastSynced !== '' || $shopifyLastStatus !== ''): ?>
                                                <div class="mt-2 small <?= str_starts_with($shopifyLastStatus, 'OK:') ? 'text-success' : 'text-danger' ?>">
                                                    <strong>Last Sync (<?= htmlspecialchars($shopifyLastSynced) ?>):</strong> <?= htmlspecialchars($shopifyLastStatus) ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>

                                        <h3 class="h6 fw-bold text-dark mb-1"><i class="bi bi-award text-primary me-2"></i>WCAG 3.0 Organizational Assertions (Silver &amp; Gold Readiness)</h3>
                                        <p class="text-muted small mb-3">WCAG 3.0 Silver and Gold reporting tiers require verifiable organizational processes alongside automated outcomes. Existing Accessibility Statement settings (user testing &amp; statement contact/review) are auto-detected.</p>
                                        <div class="row g-2 mb-4">
                                            <?php $savedAssertions = \App\ScoringService::resolveAssertionsForSite($site ?? []); ?>
                                            <?php foreach (\App\ScoringService::$WCAG3_ASSERTIONS as $aKey => $aMeta):
                                                $aState = $savedAssertions[$aKey] ?? ['verified' => false, 'auto_detected' => false, 'evidence_url' => '', 'notes' => ''];
                                                $isChecked = !empty($aState['verified']);
                                            ?>
                                            <div class="col-12">
                                                <div class="p-2 bg-white rounded border">
                                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                                        <div class="form-check mb-0">
                                                            <input class="form-check-input" type="checkbox" id="assertion_<?= htmlspecialchars($aKey) ?>" name="wcag3_assertions[<?= htmlspecialchars($aKey) ?>][verified]" value="1" <?= $isChecked ? 'checked' : '' ?>>
                                                            <label class="form-check-label fw-bold small" for="assertion_<?= htmlspecialchars($aKey) ?>">
                                                                <?= htmlspecialchars($aMeta['label']) ?>
                                                            </label>
                                                            <?php if (!empty($aState['auto_detected'])): ?>
                                                                <span class="badge bg-info-subtle text-info border ms-1" style="font-size: 0.65rem;">Auto-detected from Statement</span>
                                                            <?php endif; ?>
                                                            <div class="text-muted" style="font-size: 0.72rem;"><?= htmlspecialchars($aMeta['description']) ?></div>
                                                        </div>
                                                        <div style="min-width: 240px; flex: 0 1 320px;">
                                                            <input type="url" class="form-control form-control-sm" name="wcag3_assertions[<?= htmlspecialchars($aKey) ?>][evidence_url]" value="<?= htmlspecialchars((string)($aState['evidence_url'] ?? '')) ?>" placeholder="Evidence URL (policy, test report, SLA)...">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <hr class="my-3">
                                        <h3 class="h6 fw-bold text-dark mb-2"><i class="bi bi-boxes text-primary me-2"></i>Third-Party Systems &amp; Out of Scope Apps (Section 6c)</h3>
                                        <p class="text-muted small mb-3">Custom third-party apps, embeds, and vendor services attributed when remediating issues for this site. New entries added during remediation will automatically be saved here to keep statement naming consistent.</p>
                                        <label for="statement_third_party_systems" class="form-label fw-bold small">Recognised Third-Party Services (One per line or comma-separated)</label>
                                        <textarea class="form-control form-control-sm" id="statement_third_party_systems" name="statement_third_party_systems" rows="3" placeholder="e.g. JudgeMe Product Reviews&#10;Faire Wholesale Widget&#10;Custom Chatbot"><?= htmlspecialchars($siteThirdPartySystemsText) ?></textarea>
                                        <div class="form-text text-muted">These systems appear as suggestions in the remediation dialog and guarantee consistent vendor attribution in your statutory Accessibility Statement.</div>
                                    </div>
                                </div>

                            </fieldset>
                        </div>

                        <!-- TAB: STORAGE -->
                        <?php if (!$isNew): ?>
                        <div class="tab-pane fade <?= $activeTab === 'site-storage' ? 'show active' : '' ?>" id="site-storage">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div>
                                    <h2 class="h5 text-secondary mb-1">Site Deliverables & Storage</h2>
                                    <p class="text-muted small mb-0">Disk usage breakdown for visual evidence screenshots and compressed Lighthouse snapshots.</p>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="loadSiteStorage()">
                                    <i class="bi bi-arrow-clockwise me-1"></i> Refresh Stats
                                </button>
                            </div>
                            
                            <!-- 1. Screenshot Evidence Storage -->
                            <h3 class="h6 fw-bold text-dark text-uppercase small mt-3 mb-2">
                                <i class="bi bi-images me-1 text-primary"></i> Screenshot Evidence Storage
                            </h3>
                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <div class="card bg-light border-0 shadow-sm h-100">
                                        <div class="card-body">
                                            <h4 class="text-muted small text-uppercase fw-bold"><i class="bi bi-map me-2"></i>User Journeys</h4>
                                            <div class="d-flex justify-content-between align-items-end">
                                                <div class="h3 mb-0" id="siteJourneySize">-</div>
                                                <div class="text-muted small" id="siteJourneyCount">- files</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="card bg-light border-0 shadow-sm h-100">
                                        <div class="card-body">
                                            <h4 class="text-muted small text-uppercase fw-bold"><i class="bi bi-file-earmark-image me-2"></i>Static & Heuristic Pages</h4>
                                            <div class="d-flex justify-content-between align-items-end">
                                                <div class="h3 mb-0" id="sitePageSize">-</div>
                                                <div class="text-muted small" id="sitePageCount">- files</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 2. Lighthouse Deliverables & Snapshots -->
                            <h3 class="h6 fw-bold text-dark text-uppercase small mt-3 mb-2">
                                <i class="bi bi-speedometer2 me-1 text-danger"></i> Lighthouse Deliverables & Snapshots
                            </h3>
                            <div class="row g-3 mb-4">
                                <div class="col-md-12">
                                    <div class="card bg-light border-0 shadow-sm">
                                        <div class="card-body">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <h4 class="text-muted small text-uppercase fw-bold mb-0">
                                                    <i class="bi bi-file-earmark-zip text-danger me-2"></i>Compressed LHR Snapshots (.json.gz)
                                                </h4>
                                                <span class="badge bg-secondary-subtle text-secondary small">~20-25 KB/page</span>
                                            </div>
                                            <p class="text-muted extra-small mb-3">
                                                Pruned and gzip-compressed raw Lighthouse results. Powers on-demand HTML, JSON, and CSV exports with zero redundant viewer files stored.
                                            </p>
                                            <div class="d-flex justify-content-between align-items-end flex-wrap gap-2">
                                                <div>
                                                    <div class="h3 mb-0 text-dark" id="siteLighthouseSize">-</div>
                                                    <div class="text-muted small" id="siteLighthouseCount">- snapshots available</div>
                                                </div>
                                                <button type="button" class="btn btn-outline-danger btn-sm" onclick="purgeSiteLighthouse()">
                                                    <i class="bi bi-trash3 me-1"></i> Purge Lighthouse Snapshots
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 3. Total Combined Usage Card -->
                            <div class="card border-primary-subtle bg-primary-subtle bg-opacity-10 shadow-sm mb-4">
                                <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                                    <div>
                                        <h3 class="text-primary-emphasis small text-uppercase fw-bold mb-1">Total Site Deliverables Usage</h3>
                                        <div class="h2 mb-0 text-primary" id="siteTotalSize">-</div>
                                        <div class="text-muted small" id="siteTotalCount">- total deliverables across screenshots & snapshots</div>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="button" class="btn btn-outline-danger btn-sm" onclick="purgeSiteScreenshots()">
                                            <i class="bi bi-eraser-fill me-1"></i> Purge Screenshots Only
                                        </button>
                                        <button type="button" class="btn btn-danger btn-sm" onclick="purgeAllSiteStorage()">
                                            <i class="bi bi-trash-fill me-1"></i> Purge All Deliverables
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="alert alert-info small d-flex mb-0">
                                <i class="bi bi-info-circle-fill me-3 fs-4 flex-shrink-0"></i>
                                <div>
                                    <strong>Storage & Resource Note:</strong> Screenshots provide visual evidence in issue reports. Lighthouse snapshots store compressed point-in-time performance and Best Practice data for on-demand reports and ZIP archives. Purging either will free disk space immediately, and new assets will be captured on the next scan.
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- TAB: DANGER ZONE -->
                        <?php if (!$isNew): ?>
                        <div class="tab-pane fade <?= $activeTab === 'danger' ? 'show active' : '' ?>" id="danger">
                            <h2 class="mb-3 h5 text-danger">Actions & Danger Zone</h2>
                            
                            <?php if (isset($site['rate_limited']) && $site['rate_limited'] == 1): ?>
                            <div class="card border-danger mb-4">
                                <div class="card-body">
                                    <h3 class="h6 fw-bold text-danger"><i class="bi bi-play-circle-fill"></i> Reactivate Scanning</h3>
                                    <p class="text-muted small">This site's automated scanning is currently suspended because the target host returned an error (<?= htmlspecialchars($site['suspension_reason'] ?? '429') ?>).</p>
                                    <button type="submit" form="reactivateFormDanger" class="btn btn-outline-danger btn-sm">Reactivate Site Scanning</button>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <div class="card border-warning mb-4">
                                <div class="card-body">
                                    <h3 class="h6 fw-bold text-warning-emphasis"><i class="bi bi-tools"></i> Maintenance</h3>
                                    <p class="text-muted small">Remove duplicate pages and fix inconsistencies.</p>
                                    <a href="/cleanup_duplicates.php?site_id=<?= $id ?>" class="btn btn-outline-warning text-dark btn-sm" onclick="return confirm('Run cleanup?');">
                                        Fix Duplicates
                                    </a>
                                </div>
                            </div>

                            <div class="card border-danger">
                                <div class="card-body">
                                    <h3 class="h6 fw-bold text-danger"><i class="bi bi-trash"></i> Delete Site</h3>
                                    <p class="text-muted small">Permanently delete this site, all pages, and scan history.</p>
                                    <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#deleteModal">
                                        Delete Site...
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                    </div>
                    
                    <div class="border-top mt-4 pt-3 d-flex justify-content-end align-items-center gap-2">
                         <?php if ($isNew): ?>
                            <div class="form-check form-switch me-3">
                                <input class="form-check-input" type="checkbox" name="initial_scan" id="initial_scan" value="1" checked>
                                <label class="form-check-label" for="initial_scan">Run Initial Scan Successfully</label>
                            </div>
                         <?php endif; ?>
                        <a href="<?= $isNew ? '/' : '/site/' . $id . '/' ?>" class="btn btn-light">Cancel</a>
                        <button type="submit" name="action" value="<?= $isNew ? 'create' : 'update' ?>" class="btn btn-success px-4"><?= $isNew ? 'Create Site' : 'Save Changes' ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Delete Modal -->
<?php if (!$isNew): ?>
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5">Confirm Deletion</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-danger"><strong>Warning:</strong> This will permanently delete the site <strong><?= htmlspecialchars($site['name']) ?></strong> and all its pages, issues, and scan history.</p>
                <p>Are you sure you want to proceed?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="post" action="/site/<?= $id ?>/settings.php">
                    <input type="hidden" name="action" value="delete">
                    <button type="submit" class="btn btn-danger">Yes, Delete Everything</button>
                </form>
            </div>
        </div>
    </div>
</div>
<form id="reactivateFormDanger" method="post" action="/site/<?= $id ?>/settings.php" style="display:none;">
    <input type="hidden" name="action" value="reactivate">
</form>
<?php endif; ?>

<!-- Add Value Modal -->
<div class="modal fade" id="addValueModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white">
                <h2 class="modal-title h5 fw-bold"><i class="bi bi-patch-plus me-2"></i>Add Brand Value</h2>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-bold small text-uppercase">Value Term</label>
                    <input type="text" id="newValueTerm" class="form-control" placeholder="e.g. Innovation, Trust, Sustainability">
                </div>
                <div class="mb-0">
                    <label class="form-label fw-bold small text-uppercase">Brand Representation Notes</label>
                    <textarea id="newValueNotes" class="form-control" rows="3" placeholder="How should this value feel? Any non-language hints?"></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary px-4" id="btnConfirmAddValue">Add Value</button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Value Modal -->
<div class="modal fade" id="editValueModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-dark text-white">
                <h2 class="modal-title h5 fw-bold"><i class="bi bi-pencil-square me-2"></i>Edit Brand Value</h2>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="editOldTerm">
                <div class="mb-3">
                    <label class="form-label fw-bold small text-uppercase">Value Term</label>
                    <input type="text" id="editValueTerm" class="form-control">
                </div>
                <div class="mb-0">
                    <label class="form-label fw-bold small text-uppercase">Brand Representation Notes</label>
                    <textarea id="editValueNotes" class="form-control" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary px-4" id="btnConfirmEditValue">Save Changes</button>
            </div>
        </div>
    </div>
</div>

<!-- SITEMAP SYNC MODAL -->
<div class="modal fade" id="syncSitemapModal" tabindex="-1" aria-labelledby="syncSitemapModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-light border-bottom">
                <h2 class="modal-title h5 fw-bold d-flex align-items-center gap-2 mb-0" id="syncSitemapModalLabel">
                    <i class="bi bi-diagram-3 text-primary"></i> Sitemap Import & Inventory Sync
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                    <div>
                        <span class="text-muted small">Target Site:</span>
                        <strong class="ms-1"><?= htmlspecialchars($site['name'] ?? '') ?></strong>
                    </div>
                    <div id="syncStatusBadge">
                        <span class="badge bg-secondary">Ready</span>
                    </div>
                </div>

                <!-- Live Progress Steps -->
                <div id="syncStepsContainer" class="list-group list-group-flush border rounded mb-3 small" style="display:none;"></div>

                <!-- Stats Summary Cards -->
                <div id="syncStatsContainer" class="row g-2 mb-3 text-center" style="display:none;">
                    <div class="col-6 col-md-3">
                        <div class="p-2 border rounded bg-light">
                            <div class="small text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">Sitemap URLs</div>
                            <div class="fs-4 fw-bold text-primary" id="statTotalParsed">0</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 border rounded bg-light">
                            <div class="small text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">New Pages Added</div>
                            <div class="fs-4 fw-bold text-success" id="statNewAdded">0</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 border rounded bg-light">
                            <div class="small text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">Unchanged Pages</div>
                            <div class="fs-4 fw-bold text-secondary" id="statExistingKept">0</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 border rounded bg-light">
                            <div class="small text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">Stale Pruned</div>
                            <div class="fs-4 fw-bold text-danger" id="statStaleRemoved">0</div>
                        </div>
                    </div>
                </div>

                <!-- Exclusions Note -->
                <div id="syncExclusionNotice" class="alert alert-info py-2 px-3 small mb-3" style="display:none;">
                    <i class="bi bi-info-circle me-1"></i> <span id="syncExclusionText"></span>
                </div>

                <!-- Delta Changes Preview -->
                <div id="syncDeltaContainer" style="display:none;">
                    <h3 class="h6 fw-bold mb-2"><i class="bi bi-list-check me-1"></i> Inventory Delta Details</h3>
                    <div class="border rounded p-2 bg-light font-monospace small" style="max-height: 200px; overflow-y: auto;" id="syncDeltaList">
                    </div>
                </div>

                <!-- Loading State / Initial Prompt -->
                <div id="syncLoadingState" class="text-center py-4">
                    <div class="spinner-border text-primary mb-3" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <div class="fw-semibold text-dark">Connecting to sitemap and discovering pages...</div>
                    <div class="text-muted small mt-1">Fetching XML payload, checking accessibility, and calculating inventory delta.</div>
                </div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" id="btnCloseSyncModal">Close</button>
                <button type="button" class="btn btn-outline-primary" id="btnRetrySyncModal" style="display:none;">
                    <i class="bi bi-arrow-repeat me-1"></i> Retry Sync
                </button>
                <a href="/site/<?= (int)($id ?? 0) ?>/pages/" class="btn btn-success" id="btnViewSyncedPages" style="display:none;">
                    <i class="bi bi-arrow-right-circle me-1"></i> View Site Pages
                </a>
            </div>
        </div>
    </div>
</div>

<!-- AUTHENTICATION TEST MODAL -->
<div class="modal fade" id="testAuthModal" tabindex="-1" aria-labelledby="testAuthModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-light border-bottom">
                <h2 class="modal-title h5 fw-bold d-flex align-items-center gap-2 mb-0" id="testAuthModalLabel">
                    <i class="bi bi-shield-check text-primary"></i> Authentication Verification
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom flex-wrap gap-2">
                    <div>
                        <span class="text-muted small">Target Site:</span>
                        <strong class="ms-1"><?= htmlspecialchars($site['name'] ?? '') ?></strong>
                        <span class="badge bg-light text-secondary border ms-2" id="authModalTypeBadge">Form Login</span>
                    </div>
                    <div id="authStatusBadge">
                        <span class="badge bg-secondary">Ready</span>
                    </div>
                </div>

                <!-- Stats Summary Cards -->
                <div id="authStatsContainer" class="row g-2 mb-3 text-center" style="display:none;">
                    <div class="col-6 col-md-3">
                        <div class="p-2 border rounded bg-light">
                            <div class="small text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">HTTP Status</div>
                            <div class="fs-4 fw-bold" id="statAuthHttpCode">-</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 border rounded bg-light">
                            <div class="small text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">Session Cookies</div>
                            <div class="fs-4 fw-bold text-primary" id="statAuthCookies">0</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 border rounded bg-light">
                            <div class="small text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">Target Route</div>
                            <div class="fs-4 fw-bold" id="statAuthRouteStatus">-</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 border rounded bg-light">
                            <div class="small text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">Chrome Profile</div>
                            <div class="fs-4 fw-bold text-success" id="statAuthProfile">Persistent</div>
                        </div>
                    </div>
                </div>

                <!-- Live Progress Steps -->
                <div id="authStepsContainer" class="list-group list-group-flush border rounded mb-3 small" style="display:none;"></div>

                <!-- Active In-Flight Progress / Loading State -->
                <div id="authLoadingState" class="text-center py-4">
                    <div class="spinner-border text-primary mb-3" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <div class="fw-semibold text-dark" id="authLoadingTitle">Initializing authentication diagnostic...</div>
                    <div class="text-muted small mt-1" id="authLoadingSubtitle">Launching headless browser and mounting persistent site profile.</div>
                    
                    <!-- Visual Progress Phases Bar -->
                    <div class="mt-4 px-3">
                        <div class="progress" style="height: 6px;">
                            <div class="progress-bar progress-bar-striped progress-bar-animated bg-primary" id="authProgressBar" role="progressbar" style="width: 20%;"></div>
                        </div>
                        <div class="d-flex justify-content-between text-muted small mt-2" style="font-size: 0.75rem;">
                            <span id="authPhase1" class="fw-bold text-primary">1. Mount Profile</span>
                            <span id="authPhase2">2. Load Login</span>
                            <span id="authPhase3">3. Submit Auth</span>
                            <span id="authPhase4">4. Verify Target</span>
                        </div>
                    </div>
                </div>

                <!-- Status Message Alert -->
                <div id="authMessageAlert" class="alert mb-3 small" style="display:none;"></div>

                <!-- Session Cookies Detail -->
                <div id="authCookiesContainer" class="mb-3" style="display:none;">
                    <h3 class="h6 fw-bold mb-2"><i class="bi bi-cookie me-1"></i> Session Cookies Acquired</h3>
                    <div class="d-flex flex-wrap gap-1 p-2 border rounded bg-light font-monospace small" id="authCookiesList"></div>
                </div>

                <!-- Screenshot Preview Container -->
                <div id="authScreenshotContainer" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h3 class="h6 fw-bold mb-0"><i class="bi bi-camera me-1"></i> Browser Viewport Snapshot</h3>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnToggleAuthScreenshot">
                            <i class="bi bi-arrows-expand me-1"></i> Expand Snapshot
                        </button>
                    </div>
                    <div class="card card-body p-2 bg-dark text-center overflow-hidden" id="authScreenshotCard" style="max-height: 250px; transition: max-height 0.3s ease;">
                        <img id="authScreenshotImg" src="" class="img-fluid rounded border border-secondary mx-auto" alt="Browser Snapshot" style="max-height: 100%; object-fit: contain;">
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" id="btnCloseAuthModal">Close</button>
                <button type="button" class="btn btn-primary" id="btnRetryAuthModal" style="display:none;">
                    <i class="bi bi-arrow-repeat me-1"></i> Retry Test
                </button>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . "/../includes/flagged_terms_modal.php"; ?>

<script>
    window.SiteFormConfig = {
        isNew: <?= $isNew ? 'true' : 'false' ?>,
        siteId: <?= (int)($id ?? 0) ?>,
        valuesDictionary: <?= json_encode($site['values_dictionary'] ?? '{}') ?>
    };
</script>
<script src="/assets/js/site_form.js?v=<?= file_exists(__DIR__ . '/../assets/js/site_form.js') ? filemtime(__DIR__ . '/../assets/js/site_form.js') : time() ?>"></script>
