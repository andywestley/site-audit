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
            <div class="card-header bg-white p-0">
                <ul class="nav nav-tabs card-header-tabs m-0 p-2 bg-light border-bottom-0" id="siteTabs" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active fw-bold" data-bs-toggle="tab" data-bs-target="#general" type="button">General</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#discovery" type="button">Discovery</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#authentication" type="button"><i class="bi bi-shield-lock me-1"></i> Authentication</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#scanner" type="button">Scanning engine configuration</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#statement" type="button">Statement</button>
                    </li>
                    <?php if (!$isNew): ?>
                    <li class="nav-item">
                        <button class="nav-link fw-bold" id="site-storage-tab" data-bs-toggle="tab" data-bs-target="#site-storage" type="button"><i class="bi bi-hdd-fill me-1"></i> Storage</button>
                    </li>
                    <li class="nav-item ms-auto">
                        <button class="nav-link text-danger fw-bold" data-bs-toggle="tab" data-bs-target="#danger" type="button">Danger Zone</button>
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
                    <div class="tab-content">
                        
                        <!-- TAB: GENERAL -->
                        <div class="tab-pane fade show active" id="general">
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
                                        <div class="form-text" style="font-size: 0.8rem;">When disabled, cron schedules will skip this site, but manual scans from the UI remain active.</div>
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
                                                        <div class="form-text small">Master switch for the occurrence view export dropdown. When disabled, all export action buttons are hidden.</div>
                                                    </div>

                                                    <div class="col-md-6">
                                                        <div class="form-check form-switch mb-1">
                                                            <input class="form-check-input" type="checkbox" id="export_ai_prompts_enabled" name="export_ai_prompts_enabled" <?= ($site['export_ai_prompts_enabled'] ?? 1) ? 'checked' : '' ?>>
                                                            <label class="form-check-label fw-bold small" for="export_ai_prompts_enabled">AI Diagnostic Prompts (JSON)</label>
                                                        </div>
                                                        <div class="form-text small">Provides structured JSON prompts with remediation context formatted for AI assistants (Claude, ChatGPT, Copilot). Disable if your organization restricts AI prompts.</div>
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
                        <div class="tab-pane fade" id="discovery">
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
                                <div class="row g-3 mb-4 crawl-settings" style="display:none;">
                                    <div class="col-12">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="run_crawl_on_import" name="run_crawl_on_import" <?= ($site['run_crawl_on_import'] ?? 0) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="run_crawl_on_import"><strong>Auto-Run Discovery on Import</strong></label>
                                            <div class="form-text">If enabled, the crawler will run automatically during scheduled imports/scans. If disabled, new pages will only be found via Manual Crawl.</div>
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
                                            <p class="small text-muted mb-2">Sync the database with the current sitemap.xml. Adds new pages and removes missing ones.</p>
                                            <button type="submit" name="action" value="rescan_sitemap" class="btn btn-primary btn-sm" onclick="return confirm('Sync with sitemap?');">
                                                Import & Sync Pages
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </fieldset>
                        </div>

                        <!-- TAB: AUTHENTICATION -->
                        <div class="tab-pane fade" id="authentication">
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
                                                    <input type="text" class="form-control form-control-sm" id="auth_test_url" placeholder="e.g. /dashboard or https://example.com/protected">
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
                        <div class="tab-pane fade" id="scanner">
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
                                    </div>
                                </div>
                            </div>

                            <div class="accordion mb-3" id="scannerAccordion">
                                <!-- Generic / Cookie Settings -->
                                <div class="accordion-item">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#accordion-generic">
                                            Generic Configuration (Cookies)
                                        </button>
                                    </h2>
                                    <div id="accordion-generic" class="accordion-collapse collapse show" data-bs-parent="#scannerAccordion">
                                        <div class="accordion-body">
                                            <div class="mb-3">
                                                <div class="input-group">
                                                    <input type="text" class="form-control" name="cookie_selector" id="cookie_selector_input" value="<?= htmlspecialchars($site['cookie_selector'] ?? '') ?>" placeholder="e.g. #accept-cookies-btn">
                                                    <button class="btn btn-outline-secondary" type="button" id="btnDetectCookie">
                                                        <i class="bi bi-magic"></i> Detect
                                                    </button>
                                                </div>
                                                <div class="form-text">CSS selector for the "Accept" button.</div>
                                                <div id="detectStatus" class="small mt-1"></div>
                                                
                                                <?php if (!empty($site['detected_cookie_platform'])): ?>
                                                    <div class="alert alert-info d-flex align-items-center mt-2 py-2">
                                                        <i class="bi bi-robot me-2 fs-4"></i>
                                                        <div class="flex-grow-1 small">
                                                            <strong>Auto-Detected:</strong> <?= htmlspecialchars($site['detected_cookie_platform']) ?>
                                                            <div class="text-muted">Selector: <code><?= htmlspecialchars($site['detected_cookie_selector'] ?? 'N/A') ?></code></div>
                                                        </div>
                                                        <?php if (!empty($site['detected_cookie_selector']) && ($site['cookie_selector'] ?? '') !== $site['detected_cookie_selector']): ?>
                                                            <button type="button" class="btn btn-sm btn-primary" onclick="document.getElementById('cookie_selector_input').value = '<?= htmlspecialchars($site['detected_cookie_selector']) ?>';">
                                                                Use This
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="mb-3">
                                                <label for="cookie_strategy" class="form-label">Cookie Strategy</label>
                                                <select name="cookie_strategy" id="cookie_strategy" class="form-select" aria-label="Cookie Strategy">
                                                    <option value="default" <?= ($site['cookie_strategy'] ?? 'default') === 'default' ? 'selected' : '' ?>>Default (Click + Safety Hide)</option>
                                                    <option value="hide" <?= ($site['cookie_strategy'] ?? '') === 'hide' ? 'selected' : '' ?>>Force Hide (CSS injection only)</option>
                                                    <option value="none" <?= ($site['cookie_strategy'] ?? '') === 'none' ? 'selected' : '' ?>>None (Leave visible)</option>
                                                </select>
                                                <div class="form-text">How the scanner should handle cookie banners.</div>
                                            </div>
                                            <div class="mb-3">
                                                <label for="extra_css" class="form-label">Extra CSS (Hide Elements)</label>
                                                <textarea class="form-control font-monospace" id="extra_css" name="extra_css" rows="4" placeholder="#cookie-banner { display: none !important; }"><?= htmlspecialchars($site['extra_css'] ?? '') ?></textarea>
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
                                                 <label for="whitelist_input" class="form-label fw-bold">Allowed Terms (Allowlist)</label>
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
                                                 <div class="form-text text-muted">Words and phrases configured here can be approved globally or scoped to specific rules (e.g. Word Overuse, Inclusive Language, or Plain Language).</div>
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

                        <!-- TAB: STORAGE -->
                        <?php if (!$isNew): ?>
                        <div class="tab-pane fade" id="site-storage">
                            <h2 class="mb-3 h5 text-secondary">Screenshot Storage</h2>
                            <p class="text-muted small">Visual assets captured during scans for this site.</p>
                            
                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <div class="card bg-light border-0 shadow-sm">
                                        <div class="card-body">
                                            <h3 class="text-muted small text-uppercase fw-bold"><i class="bi bi-map me-2"></i>User Journeys</h3>
                                            <div class="d-flex justify-content-between align-items-end">
                                                <div class="h3 mb-0" id="siteJourneySize">-</div>
                                                <div class="text-muted small" id="siteJourneyCount">- files</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="card bg-light border-0 shadow-sm">
                                        <div class="card-body">
                                            <h3 class="text-muted small text-uppercase fw-bold"><i class="bi bi-file-earmark-image me-2"></i>Static & Heuristic Pages</h3>
                                            <div class="d-flex justify-content-between align-items-end">
                                                <div class="h3 mb-0" id="sitePageSize">-</div>
                                                <div class="text-muted small" id="sitePageCount">- files</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <div class="card border-primary-subtle bg-primary-subtle bg-opacity-10 shadow-sm">
                                        <div class="card-body d-flex justify-content-between align-items-center">
                                            <div>
                                                <h3 class="text-primary-emphasis small text-uppercase fw-bold mb-1">Total Site Usage</h3>
                                                <div class="h2 mb-0 text-primary" id="siteTotalSize">-</div>
                                            </div>
                                            <button type="button" class="btn btn-outline-danger" onclick="purgeSiteScreenshots()">
                                                <i class="bi bi-eraser-fill me-1"></i> Purge All Screenshots for Site
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="alert alert-info small d-flex">
                                <i class="bi bi-info-circle-fill me-3 fs-4"></i>
                                <div>
                                    Deleting screenshots will free up server space but will remove visual evidence from existing issue reports. 
                                    New screenshots will be captured during the next scheduled scan.
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- TAB: DANGER ZONE -->
                        <?php if (!$isNew): ?>
                        <div class="tab-pane fade" id="danger">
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

<script>
    window.SiteFormConfig = {
        isNew: <?= $isNew ? 'true' : 'false' ?>,
        siteId: <?= (int)($id ?? 0) ?>,
        valuesDictionary: <?= json_encode($site['values_dictionary'] ?? '{}') ?>
    };
</script>
<script src="/assets/js/site_form.js?v=<?= file_exists(__DIR__ . '/../assets/js/site_form.js') ? filemtime(__DIR__ . '/../assets/js/site_form.js') : time() ?>"></script>
