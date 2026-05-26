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
    <style>
        .hover-lift { transition: transform 0.2s ease, box-shadow 0.2s ease; }
        .hover-lift:hover { transform: translateY(-3px); box-shadow: 0 10px 20px rgba(0,0,0,0.1) !important; }
        .cursor-pointer { cursor: pointer; }
    </style>
    <div class="col-md-10 mx-auto">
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

                <form method="post" action="<?= $isNew ? '/add_site.php' : '/site/' . $id . '/settings.php' ?>" id="siteForm">
                    <div class="tab-content">
                        
                        <!-- TAB: GENERAL -->
                        <div class="tab-pane fade show active" id="general">
                            <h5 class="mb-3 text-secondary"><?= $isNew ? 'Add New Site' : 'Edit Site Settings' ?></h5>
                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label for="name" class="form-label">Site Name</label>
                                    <input type="text" class="form-control" id="name" name="name" value="<?= htmlspecialchars($site['name']) ?>" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Status</label>
                                    <div class="form-check form-switch mt-2">
                                        <input class="form-check-input" type="checkbox" id="enabled" name="enabled" <?= $site['enabled'] ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="enabled">Enable Scanning</label>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <label for="base_url" class="form-label">Base URL / Sitemap</label>
                                    <input type="text" class="form-control <?= !$isNew ? 'bg-light' : '' ?>" id="base_url" name="base_url" value="<?= htmlspecialchars($site['base_url']) ?>" <?= !$isNew ? 'readonly' : '' ?> placeholder="https://example.com/sitemap.xml">
                                    <?php if (!$isNew): ?>
                                        <div class="form-text">To change the URL, verify a new site and delete this one.</div>
                                    <?php else: ?>
                                        <div class="form-text">Enter the homepage URL or full sitemap XML URL.</div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="col-12"><hr class="my-2"></div>
                                
                                <div class="col-md-4">
                                    <label class="form-label">Scan Frequency</label>
                                    <select name="frequency" id="freqSelect" class="form-select">
                                        <option value="hourly" <?= ($site['frequency'] ?? '') === 'hourly' ? 'selected' : '' ?>>Hourly</option>
                                        <option value="daily" <?= ($site['frequency'] ?? '') === 'daily' ? 'selected' : '' ?>>Nightly (Daily)</option>
                                        <option value="weekly" <?= ($site['frequency'] ?? '') === 'weekly' ? 'selected' : '' ?>>Weekly</option>
                                        <option value="cron" <?= ($site['frequency'] ?? '') === 'cron' ? 'selected' : '' ?>>Continuous (Every CRON)</option>
                                    </select>
                                </div>
                                <div class="col-md-4" id="daySelectGroup" style="display:none;">
                                    <label class="form-label">Day of Week</label>
                                    <select name="scan_day" class="form-select">
                                        <option value="1" <?= ($site['scan_day'] ?? 1) == 1 ? 'selected' : '' ?>>Monday</option>
                                        <option value="2" <?= ($site['scan_day'] ?? 1) == 2 ? 'selected' : '' ?>>Tuesday</option>
                                        <option value="3" <?= ($site['scan_day'] ?? 1) == 3 ? 'selected' : '' ?>>Wednesday</option>
                                        <option value="4" <?= ($site['scan_day'] ?? 1) == 4 ? 'selected' : '' ?>>Thursday</option>
                                        <option value="5" <?= ($site['scan_day'] ?? 1) == 5 ? 'selected' : '' ?>>Friday</option>
                                        <option value="6" <?= ($site['scan_day'] ?? 1) == 6 ? 'selected' : '' ?>>Saturday</option>
                                        <option value="0" <?= ($site['scan_day'] ?? 1) == 0 ? 'selected' : '' ?>>Sunday</option>
                                    </select>
                                </div>
                                <div class="col-md-4" id="timeSelectGroup">
                                    <label class="form-label">Preferred Scan Time</label>
                                    <input type="time" name="scan_time" class="form-control" value="<?= htmlspecialchars($site['scan_time'] ?? '00:00') ?>">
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
                                            <h6 class="mb-0 small fw-bold text-muted text-uppercase"><i class="bi bi-bullseye me-2"></i>Audit Mandate & Compliance Target</h6>
                                        </div>
                                        <div class="card-body">
                                            <p class="small text-muted mb-3">Select the WCAG version and level you are legally or contractually required to meet. Failing criteria within this target will penalize your <strong>primary compliance score</strong>. Issues outside this target are tracked as recommended enhancements.</p>
                                            
                                            <div class="row g-3">
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold small">Target WCAG Version</label>
                                                    <select name="target_version" class="form-select">
                                                        <option value="2.2" selected>WCAG 2.2 (Current Standard)</option>
                                                    </select>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold small">Target Compliance Level</label>
                                                    <select name="target_level" class="form-select">
                                                        <option value="A" <?= ($site['target_level'] ?? '') === 'A' ? 'selected' : '' ?>>WCAG A (Minimum)</option>
                                                        <option value="AA" <?= ($site['target_level'] ?? 'AA') === 'AA' ? 'selected' : '' ?>>WCAG AA (Standard)</option>
                                                        <option value="AAA" <?= ($site['target_level'] ?? '') === 'AAA' ? 'selected' : '' ?>>WCAG AAA (Optimal)</option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- TAB: DISCOVERY -->
                        <div class="tab-pane fade" id="discovery">
                            <h5 class="mb-3 text-secondary">Discovery & Crawling</h5>
                            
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
                                        <h6 class="fw-bold"><i class="bi bi-robot"></i> Manual Crawl</h6>
                                        <p class="small text-muted mb-2">Manually trigger the crawler to discover pages immediately.</p>
                                        <button type="submit" name="action" value="rescan_sitemap" class="btn btn-primary btn-sm" onclick="return confirm('Start a manual crawl? This may take some time.');">
                                            Run Crawler Now
                                        </button>
                                    </div>
                                    
                                    <div id="sitemapActionInfo">
                                        <h6 class="fw-bold"><i class="bi bi-diagram-3"></i> Sync Sitemap</h6>
                                        <p class="small text-muted mb-2">Sync the database with the current sitemap.xml. Adds new pages and removes missing ones.</p>
                                        <button type="submit" name="action" value="rescan_sitemap" class="btn btn-primary btn-sm" onclick="return confirm('Sync with sitemap?');">
                                            Import & Sync Pages
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- TAB: SCANNER -->
                        <div class="tab-pane fade" id="scanner">
                            <h5 class="mb-3 text-secondary">Scanning Engine Configuration</h5>
                            
                            <div class="card bg-light border-0 mb-4">
                                <div class="card-body py-3">
                                    <h6 class="fw-bold mb-3">Enabled Engines</h6>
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
                                                <label class="form-label">Cookie Strategy</label>
                                                <select name="cookie_strategy" class="form-select">
                                                    <option value="default" <?= ($site['cookie_strategy'] ?? 'default') === 'default' ? 'selected' : '' ?>>Default (Click + Safety Hide)</option>
                                                    <option value="hide" <?= ($site['cookie_strategy'] ?? '') === 'hide' ? 'selected' : '' ?>>Force Hide (CSS injection only)</option>
                                                    <option value="none" <?= ($site['cookie_strategy'] ?? '') === 'none' ? 'selected' : '' ?>>None (Leave visible)</option>
                                                </select>
                                                <div class="form-text">How the scanner should handle cookie banners.</div>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Extra CSS (Hide Elements)</label>
                                                <textarea class="form-control font-monospace" name="extra_css" rows="4" placeholder="#cookie-banner { display: none !important; }"><?= htmlspecialchars($site['extra_css'] ?? '') ?></textarea>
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
                                            Content Complexity <span class="badge bg-secondary ms-2 fw-normal" style="font-size: 0.7em;">No config required</span>
                                        </button>
                                    </h2>
                                    <div id="accordion-content" class="accordion-collapse collapse" data-bs-parent="#scannerAccordion">
                                        <div class="accordion-body text-muted small">
                                            There is no additional configuration required for this engine. It will run automatically when enabled.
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
                                                <h6 class="mb-0 fw-bold">Brand Values Dictionary</h6>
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

                                            <div class="card bg-light border-0 mb-4">
                                                <div class="card-body py-2">
                                                    <div class="form-check form-switch mb-0">
                                                        <input class="form-check-input" type="checkbox" name="values_thesaurus" id="values_thesaurus" value="1" <?= ($site['values_thesaurus'] ?? 0) ? 'checked' : '' ?>>
                                                        <label class="form-check-label small fw-bold" for="values_thesaurus">
                                                            Enable Thesaurus Expansion for "Keywords & Phrases"
                                                        </label>
                                                        <div class="form-text mt-0" style="font-size: 0.7rem;">
                                                            Automatically detect synonyms of your defined terms to catch a broader range of brand-aligned language.
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div id="valuesListContainer">
                                                <!-- Dynamic Values List -->
                                                <div id="valuesList" class="row g-3"></div>
                                            </div>

                                            <input type="hidden" name="values_dictionary" id="values_dictionary_hidden" value="<?= htmlspecialchars($site['values_dictionary'] ?? "{}") ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- TAB: STORAGE -->
                        <?php if (!$isNew): ?>
                        <div class="tab-pane fade" id="site-storage">
                            <h5 class="mb-3 text-secondary">Screenshot Storage</h5>
                            <p class="text-muted small">Visual assets captured during scans for this site.</p>
                            
                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <div class="card bg-light border-0 shadow-sm">
                                        <div class="card-body">
                                            <h6 class="text-muted small text-uppercase fw-bold"><i class="bi bi-map me-2"></i>User Journeys</h6>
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
                                            <h6 class="text-muted small text-uppercase fw-bold"><i class="bi bi-file-earmark-image me-2"></i>Static & Heuristic Pages</h6>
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
                                                <h6 class="text-primary-emphasis small text-uppercase fw-bold mb-1">Total Site Usage</h6>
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
                            <h5 class="mb-3 text-danger">Actions & Danger Zone</h5>
                            
                            <div class="card border-warning mb-4">
                                <div class="card-body">
                                    <h6 class="fw-bold text-warning-emphasis"><i class="bi bi-tools"></i> Maintenance</h6>
                                    <p class="text-muted small">Remove duplicate pages and fix inconsistencies.</p>
                                    <a href="/cleanup_duplicates.php?site_id=<?= $id ?>" class="btn btn-outline-warning text-dark btn-sm" onclick="return confirm('Run cleanup?');">
                                        Fix Duplicates
                                    </a>
                                </div>
                            </div>

                            <div class="card border-danger">
                                <div class="card-body">
                                    <h6 class="fw-bold text-danger"><i class="bi bi-trash"></i> Delete Site</h6>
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
                <h5 class="modal-title">Confirm Deletion</h5>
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
<?php endif; ?>

<!-- Add Value Modal -->
<div class="modal fade" id="addValueModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-patch-plus me-2"></i>Add Brand Value</h5>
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
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Edit Brand Value</h5>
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
    const freqSelect = document.getElementById('freqSelect');
    const dayGroup = document.getElementById('daySelectGroup');
    const timeGroup = document.getElementById('timeSelectGroup');
    const visualizer = document.getElementById('scheduleVisualizer');
    const toggleBtn = document.getElementById('toggleVisualizer');
    const grid = document.getElementById('scheduleGrid');
    
    function updateFreqUI() {
        const val = freqSelect.value;
        if (val === 'weekly') {
            dayGroup.style.display = 'block';
            timeGroup.style.display = 'block';
        } else if (val === 'daily') {
            dayGroup.style.display = 'none';
            timeGroup.style.display = 'block';
        } else {
            dayGroup.style.display = 'none';
            timeGroup.style.display = 'none';
        }
    }

    function toggleVisualizer(forceShow = null) {
        const isHidden = visualizer.style.display === 'none';
        const shouldShow = forceShow !== null ? forceShow : isHidden;
        if (shouldShow) {
            visualizer.style.display = 'block';
            toggleBtn.innerText = 'Hide Schedule Heatmap';
            loadSchedules();
        } else {
            visualizer.style.display = 'none';
            toggleBtn.innerText = 'Show Schedule Heatmap';
        }
    }

    toggleBtn.addEventListener('click', (e) => { e.preventDefault(); toggleVisualizer(); });
    freqSelect.addEventListener('change', updateFreqUI);
    setTimeout(updateFreqUI, 100);

    function selectSlot(day, hour) {
        const daySelect = document.querySelector('select[name="scan_day"]');
        const timeInput = document.querySelector('input[name="scan_time"]');
        if (daySelect) { daySelect.value = day; daySelect.dispatchEvent(new Event('change')); }
        if (timeInput) { timeInput.value = `${hour.toString().padStart(2, '0')}:00`; timeInput.dispatchEvent(new Event('change')); }
    }

    function loadSchedules() {
        fetch('/api/schedules.php')
            .then(r => r.json())
            .then(data => { if(data.success) renderGrid(data.schedules); });
    }

    function renderGrid(schedules) {
        const days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
        let html = '';
        html += '<div></div>';
        days.forEach(d => html += `<div class="text-center fw-bold pb-1 border-bottom">${d}</div>`);
        for (let h = 0; h < 24; h++) {
            const timeLabel = `${h.toString().padStart(2, '0')}:00`;
            html += `<div class="text-end pe-2 text-muted align-self-center" style="font-size:0.7em;">${timeLabel}</div>`;
            for (let d = 0; d < 7; d++) {
                const jobs = schedules.filter(s => {
                    const sHour = parseInt(s.time.split(':')[0]);
                    if (s.frequency === 'daily') return sHour === h;
                    if (s.frequency === 'weekly') return s.day === d && sHour === h;
                    return false;
                });
                const count = jobs.length;
                let bgClass = 'bg-light';
                if (count > 0) bgClass = 'bg-success-subtle';
                if (count > 2) bgClass = 'bg-warning';
                if (count > 5) bgClass = 'bg-danger text-white';
                const selDayStart = parseInt(document.querySelector('select[name="scan_day"]').value);
                const selTime = document.querySelector('input[name="scan_time"]').value;
                const selHour = selTime ? parseInt(selTime.split(':')[0]) : 0;
                let borderClass = 'border-light';
                const isWeekly = freqSelect.value === 'weekly';
                const isDaily = freqSelect.value === 'daily';
                let isSelected = false;
                if (isWeekly && d === selDayStart && h === selHour) isSelected = true;
                if (isDaily && h === selHour) isSelected = true;
                if (isSelected) borderClass = 'border-primary border-2';
                const title = jobs.length > 0 ? `${count} Jobs:\n` + jobs.map(j => `- ${j.name} (${j.mode})`).join('\n') : 'No jobs scheduled';
                html += `<div class="rounded border ${bgClass} ${borderClass} text-center" style="height: 20px; cursor: pointer;" title="${title}" onclick="selectSlot(${d}, ${h})" data-bs-toggle="tooltip">${count > 0 ? count : ''}</div>`;
            }
        }
        grid.innerHTML = html;
        var tooltips = [].slice.call(document.querySelectorAll('#scheduleGrid [data-bs-toggle="tooltip"]'));
        tooltips.map(function (t) { return new bootstrap.Tooltip(t); });
        document.getElementById('scheduleMeta').innerText = `${schedules.length} schedules found. Click a cell to set time.`;
    }

    const dSelect = document.querySelector('select[name="scan_day"]');
    const tInput = document.querySelector('input[name="scan_time"]');
    if(dSelect) dSelect.addEventListener('change', () => loadSchedules());
    if(tInput) tInput.addEventListener('change', () => loadSchedules());

    document.getElementById('discoveryModeSelect').addEventListener('change', function() {
        const mode = this.value;
        document.querySelectorAll('.crawl-settings').forEach(el => el.style.display = (mode === 'crawl') ? 'block' : 'none');
        const sitemapInfo = document.getElementById('sitemapActionInfo');
        const crawlInfo = document.getElementById('crawlActionInfo');
        if(sitemapInfo) sitemapInfo.style.display = (mode === 'crawl') ? 'none' : 'block';
        if(crawlInfo) crawlInfo.style.display = (mode === 'crawl') ? 'block' : 'none';
    });
    document.getElementById('discoveryModeSelect').dispatchEvent(new Event('change'));

    document.getElementById('btnDetectCookie').addEventListener('click', function() {
        const urlField = document.getElementById('base_url');
        const status = document.getElementById('detectStatus');
        const input = document.getElementById('cookie_selector_input');
        if (!urlField.value) { if (typeof window.showToast !== 'undefined') window.showToast('Please enter a site URL first.', 'warning'); return; }
        
        let targetUrl = urlField.value;
        if (targetUrl.endsWith('.xml') || targetUrl.includes('sitemap')) {
            try {
                const urlObj = new URL(targetUrl);
                targetUrl = urlObj.origin + '/';
            } catch (e) {
                targetUrl = targetUrl.replace(/\/sitemap\.xml.*$/, '/');
            }
        }

        this.disabled = true; this.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        status.innerHTML = 'Detecting...';
        fetch('/api/detect_cookies.php?url=' + encodeURIComponent(targetUrl))
            .then(r => r.json())
            .then(data => {
                this.disabled = false; this.innerHTML = '<i class="bi bi-magic"></i> Detect';
                if (data.success && data.selector) {
                    input.value = data.selector;
                    status.innerHTML = '<span class="text-success">Detected ' + (data.platform || 'unknown platform') + '!</span>';
                } else {
                    status.innerHTML = '<span class="text-danger">Detection failed. ' + (data.error || data.message || '') + '</span>';
                }
            })
            .catch(e => {
                this.disabled = false; this.innerHTML = '<i class="bi bi-magic"></i> Detect';
                status.innerHTML = '<span class="text-danger">Error contacting API.</span>';
            });
    });

    // --- SITE STORAGE LOGIC ---
    <?php if (!$isNew): ?>
    function loadSiteStorage() {
        const siteId = <?= (int)$id ?>;
        fetch('/api/storage.php?action=stats')
            .then(r => r.json())
            .then(data => {
                if (data.success && data.sites) {
                    const siteData = data.sites.find(s => s.id == siteId);
                    if (siteData) {
                        const fmtSize = (bytes) => {
                            if (!bytes || bytes === 0) return '0 B';
                            const units = ['B', 'KB', 'MB', 'GB', 'TB'];
                            let b = Math.max(bytes, 0);
                            let p = b > 0 ? Math.floor(Math.log(b) / Math.log(1024)) : 0;
                            p = Math.min(p, units.length - 1);
                            b /= Math.pow(1024, p);
                            return b.toFixed(2) + ' ' + units[p];
                        };

                        document.getElementById('siteJourneySize').innerText = fmtSize(siteData.journey_size);
                        document.getElementById('siteJourneyCount').innerText = (siteData.journey_count || 0).toLocaleString() + ' files';
                        document.getElementById('sitePageSize').innerText = fmtSize(siteData.page_size);
                        document.getElementById('sitePageCount').innerText = (siteData.page_count || 0).toLocaleString() + ' files';
                        document.getElementById('siteTotalSize').innerText = siteData.total_size_fmt || '0 B';
                    }
                }
            })
            .catch(err => {
                if (typeof window.Logger !== 'undefined') window.Logger.error('Error loading storage stats', { error: err.message });
            });
    }

    window.purgeSiteScreenshots = function() {
        if (confirm("Delete all screenshots for this site? Visual evidence will be removed until the next scan.")) {
            fetch('/api/storage.php?action=clear_site&site_id=<?= (int)$id ?>')
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        loadSiteStorage();
                        if (typeof window.showToast !== 'undefined') window.showToast("Screenshots purged successfully.", 'success');
                    }
                });
        }
    };

    const storageTabBtn = document.getElementById('site-storage-tab');
    if (storageTabBtn) {
        storageTabBtn.addEventListener('shown.bs.tab', loadSiteStorage);
        // Load immediately if already active
        if (storageTabBtn.classList.contains('active')) {
            loadSiteStorage();
        }
    }
    <?php endif; ?>

    document.addEventListener('DOMContentLoaded', () => {
        // --- BRAND VALUES MANAGER LOGIC ---
        const valuesList = document.getElementById('valuesList');
        const valuesHidden = document.getElementById('values_dictionary_hidden');
        const btnConfirmAddValue = document.getElementById('btnConfirmAddValue');
        const newValueTermInput = document.getElementById('newValueTerm');
        const newValueNotesInput = document.getElementById('newValueNotes');
        
        const btnConfirmEditValue = document.getElementById('btnConfirmEditValue');
        const editOldTermInput = document.getElementById('editOldTerm');
        const editValueTermInput = document.getElementById('editValueTerm');
        const editValueNotesInput = document.getElementById('editValueNotes');
        
        let addValueModal, editValueModal;
        try {
            addValueModal = new bootstrap.Modal(document.getElementById('addValueModal'));
            editValueModal = new bootstrap.Modal(document.getElementById('editValueModal'));
        } catch (e) {
            if (typeof window.Logger !== 'undefined') window.Logger.error('Bootstrap Modal initialization failed', { error: e.message });
        }

    let dictionary = {};
    try {
        dictionary = JSON.parse(valuesHidden.value || '{}');
        if (Array.isArray(dictionary)) dictionary = {}; // Ensure object
        
        // Migration: Convert old array-based entries to object-based
        Object.keys(dictionary).forEach(term => {
            if (Array.isArray(dictionary[term])) {
                dictionary[term] = {
                    keywords: dictionary[term],
                    notes: ''
                };
            }
        });
    } catch (e) {
        dictionary = {};
    }

        window.renderValues = function() {
            valuesList.innerHTML = '';
            const keys = Object.keys(dictionary);
            if (keys.length === 0) {
                valuesList.innerHTML = '<div class="col-12 text-center py-4 text-muted fst-italic">No values defined. Click the button below to add your first brand value.</div>';
                syncHidden();
                return;
            }

            keys.forEach(term => {
                const entry = dictionary[term];
                const keywords = entry.keywords || [];
                const notes = entry.notes || '';
                
                const col = document.createElement('div');
                col.className = 'col-md-6';
                col.innerHTML = `
                <div class="card h-100 shadow-sm border-0 border-top border-3 border-primary bg-white rounded-3 hover-lift">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center border-0 px-3 pt-3">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-star-fill text-warning me-2" style="font-size: 0.8rem;"></i>
                            <h6 class="mb-0 fw-bold text-dark">${term}</h6>
                            <button type="button" class="btn btn-link btn-sm text-muted p-0 ms-2 text-decoration-none" onclick="window.openEditModal('${term.replace(/'/g, "\\'")}')" title="Edit Value & Notes">
                                <i class="bi bi-pencil-square" style="font-size: 0.75rem;"></i>
                            </button>
                        </div>
                        <button type="button" class="btn btn-link text-danger p-0 text-decoration-none" onclick="window.removeValue('${term.replace(/'/g, "\\'")}')" title="Delete Value">
                            <i class="bi bi-trash3"></i>
                        </button>
                    </div>
                    <div class="card-body px-3 pb-3">
                        ${notes ? `<p class="text-muted small mb-3 border-start ps-2" style="font-size: 0.7rem; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.4;">${notes}</p>` : ''}
                        <div class="mb-0">
                            <label class="form-label small fw-bold text-muted text-uppercase mb-1" style="font-size: 0.65rem;">Keywords & Phrases</label>
                            <div class="keywords-list d-flex flex-wrap gap-2 mb-2">
                                 ${keywords.length > 0 ? keywords.map((kw, i) => `
                                    <span class="badge rounded-pill bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 d-flex align-items-center py-1 ps-2 pe-1">
                                        <span class="me-1">${kw}</span>
                                        <button type="button" class="btn-close" style="font-size: 0.5rem;" onclick="window.removeKeyword('${term.replace(/'/g, "\\'")}', ${i})"></button>
                                    </span>
                                `).join('') : '<span class="text-muted small">No keywords added yet</span>'}
                            </div>
                            <div class="input-group input-group-sm">
                                <input type="text" class="form-control bg-light border-0 shadow-none py-2 px-3 rounded-start-2" placeholder="Add keyword/phrase..." onkeydown="if(event.key==='Enter'){ event.preventDefault(); window.addKeyword('${term.replace(/'/g, "\\'")}', this.value); this.value=''; }">
                                <button class="btn btn-primary px-3 rounded-end-2" type="button" onclick="const input=this.previousElementSibling; window.addKeyword('${term.replace(/'/g, "\\'")}', input.value); input.value='';">
                                    <i class="bi bi-plus-lg"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
                valuesList.appendChild(col);
            });
            syncHidden();
        }

    window.addKeyword = function(term, kw) {
        kw = kw.trim();
        if (!kw) return;
        if (!dictionary[term]) dictionary[term] = { keywords: [], notes: '' };
        if (!dictionary[term].keywords.includes(kw)) {
            dictionary[term].keywords.push(kw);
            renderValues();
        }
    };

    window.removeKeyword = function(term, index) {
        dictionary[term].keywords.splice(index, 1);
        renderValues();
    };



    window.removeValue = function(term) {
        if (confirm(`Remove the brand value "${term}" and all its keywords?`)) {
            delete dictionary[term];
            renderValues();
        }
    };

    window.openEditModal = function(term) {
        if (!dictionary[term]) return;
        editOldTermInput.value = term;
        editValueTermInput.value = term;
        editValueNotesInput.value = dictionary[term].notes || '';
        editValueModal.show();
    };

    btnConfirmEditValue?.addEventListener('click', () => {
        const oldTerm = editOldTermInput.value;
        const newTerm = editValueTermInput.value.trim();
        const newNotes = editValueNotesInput.value.trim();
        
        if (!newTerm) return;
        
        if (newTerm !== oldTerm && dictionary[newTerm]) {
            if (typeof window.showToast !== 'undefined') window.showToast("A value with this name already exists.", 'warning');
            return;
        }
        
        const entry = dictionary[oldTerm];
        entry.notes = newNotes;
        
        if (newTerm !== oldTerm) {
            dictionary[newTerm] = entry;
            delete dictionary[oldTerm];
        }
        
        editValueModal.hide();
        renderValues();
    });

    btnConfirmAddValue?.addEventListener('click', () => {
        const term = newValueTermInput.value.trim();
        const notes = newValueNotesInput.value.trim();
        if (!term) return;
        if (dictionary[term]) {
            if (typeof window.showToast !== 'undefined') window.showToast("This value term already exists.", 'warning');
            return;
        }
        dictionary[term] = { keywords: [], notes: notes };
        newValueTermInput.value = '';
        newValueNotesInput.value = '';
        addValueModal.hide();
        renderValues();
    });

    window.exportDictionary = function() {
        const dataStr = "data:text/json;charset=utf-8," + encodeURIComponent(JSON.stringify(dictionary, null, 2));
        const downloadAnchorNode = document.createElement('a');
        downloadAnchorNode.setAttribute("href",     dataStr);
        downloadAnchorNode.setAttribute("download", "brand_values_dictionary.json");
        document.body.appendChild(downloadAnchorNode);
        downloadAnchorNode.click();
        downloadAnchorNode.remove();
    };

    window.importDictionary = function(file) {
        if (!file) return;
        const reader = new FileReader();
        reader.onload = function(e) {
            try {
                const imported = JSON.parse(e.target.result);
                if (typeof imported !== 'object' || imported === null) throw new Error("Invalid format");
                
                // Confirm replacement
                if (confirm("Replace current dictionary with imported file? This will overwrite all existing values for this site.")) {
                    dictionary = imported;
                    // Reset file input so same file can be imported again if needed
                    document.getElementById('importValuesFile').value = '';
                    renderValues();
                }
            } catch (err) {
                if (typeof window.showToast !== 'undefined') window.showToast("Error importing JSON: " + err.message, 'danger');
                document.getElementById('importValuesFile').value = '';
            }
        };
        reader.readAsText(file);
    };

    function syncHidden() {
        valuesHidden.value = JSON.stringify(dictionary, null, 2);
    }

    // Engine Toggles Logic
    document.querySelectorAll('.engine-toggle').forEach(toggle => {
        toggle.addEventListener('change', function() {
            const targetId = this.getAttribute('data-target');
            const targetEl = document.getElementById(targetId);
            if (targetEl) {
                if (this.checked) {
                    targetEl.classList.remove('opacity-50');
                    targetEl.style.pointerEvents = 'auto';
                    targetEl.querySelectorAll('input, select, textarea, button').forEach(el => el.disabled = false);
                } else {
                    targetEl.classList.add('opacity-50');
                    targetEl.style.pointerEvents = 'none';
                    targetEl.querySelectorAll('input, select, textarea, button').forEach(el => el.disabled = true);
                }
            }
        });
        // trigger on load
        toggle.dispatchEvent(new Event('change'));
    });

        // Initialize UI
        renderValues();
    });
</script>
