<?php
/**
 * @file export_wizard.php
 * @description Configuration UI for the SixCore Website Audit Report.
 * Allows users to customize engines, orientations, and audience targets.
 */
require_once __DIR__ . '/../includes/init.php';

use App\Database;
use App\ReportRepository;

$db = new Database(__DIR__ . '/../../db/database.sqlite');
$repo = new ReportRepository($db);

$site_id = $_GET['id'] ?? null;
if (!$site_id) die("Site ID required");

$site = $repo->getSite($site_id);
if (!$site) die("Site not found");

$view = 'overview'; // For header context
$title = "Audit Export Wizard";
$subtitle = "Configure your comprehensive website audit report.";

require_once __DIR__ . '/../includes/header.php';
require __DIR__ . '/../views/section_header.php';
?>

<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card shadow-sm border-0">
                <div class="card-body p-4">
                    <form id="exportWizardForm">
                        <input type="hidden" name="id" value="<?= $site_id ?>">

                        <!-- 1. ENGINE SELECTION -->
                        <h5 class="fw-bold mb-3"><i class="bi bi-cpu me-2"></i>1. Analysis Pillars</h5>
                        <p class="text-muted small">Select the analysis engines to include in this report.</p>
                        
                        <div class="row g-3 mb-4">
                            <?php 
                            $engines = [
                                ['id' => 'static', 'label' => 'Static Accessibility', 'icon' => 'bi-code-slash', 'desc' => 'WCAG A/AA/AAA violations.', 'checked' => true],
                                ['id' => 'journey', 'label' => 'Journey Flows', 'icon' => 'bi-diagram-3', 'desc' => 'Interactive user journeys.', 'checked' => true],
                                ['id' => 'heuristic', 'label' => 'Heuristic Interaction', 'icon' => 'bi-robot', 'desc' => 'Focus, traps & stability.', 'checked' => true],
                                ['id' => 'insights', 'label' => 'Lighthouse Insights', 'icon' => 'bi-lightbulb', 'desc' => 'Performance & Best Practices.', 'checked' => true],
                                ['id' => 'metadata', 'label' => 'Metadata & Social', 'icon' => 'bi-tags', 'desc' => 'OG, Twitter & SEO tags.', 'checked' => true],
                                ['id' => 'content', 'label' => 'Content Complexity', 'icon' => 'bi-chat-left-text', 'desc' => 'Readability & NLP analysis.', 'checked' => true]
                            ];
                            foreach ($engines as $en): ?>
                            <div class="col-md-6">
                                <div class="form-check card p-3 h-100 border-light-subtle">
                                    <input class="form-check-input ms-0 me-2" type="checkbox" name="engines[]" value="<?= $en['id'] ?>" id="en_<?= $en['id'] ?>" <?= $en['checked'] ? 'checked' : '' ?>>
                                    <label class="form-check-label d-block ms-4" for="en_<?= $en['id'] ?>">
                                        <div class="fw-bold"><?= $en['label'] ?></div>
                                        <div class="text-muted extra-small"><?= $en['desc'] ?></div>
                                    </label>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <hr class="my-4">

                        <!-- 2. ORIENTATION -->
                        <h5 class="fw-bold mb-3"><i class="bi bi-layout-text-sidebar-reverse me-2"></i>2. Report Orientation</h5>
                        <div class="btn-group w-100 mb-4" role="group">
                            <input type="radio" class="btn-check" name="orientation" id="orient_pillar" value="pillar" checked>
                            <label class="btn btn-outline-primary p-3" for="orient_pillar">
                                <i class="bi bi-columns-gap d-block fs-4 mb-2"></i>
                                <strong>Pillar-by-Pillar</strong>
                                <div class="small opacity-75">Group issues by Engine (Agency standard)</div>
                            </label>

                            <input type="radio" class="btn-check" name="orientation" id="orient_page" value="page">
                            <label class="btn btn-outline-primary p-3" for="orient_page">
                                <i class="bi bi-file-earmark-text d-block fs-4 mb-2"></i>
                                <strong>Page-by-Page</strong>
                                <div class="small opacity-75">Group issues by URL (Developer standard)</div>
                            </label>
                        </div>

                        <!-- 3. AUDIENCE -->
                        <h5 class="fw-bold mb-3"><i class="bi bi-people me-2"></i>3. Target Audience</h5>
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <input type="radio" class="btn-check" name="audience" id="aud_mgmt" value="management" checked>
                                <label class="btn btn-outline-secondary w-100 p-3 text-start" for="aud_mgmt">
                                    <div class="fw-bold">Management Summary</div>
                                    <div class="small opacity-75">Focus on scores, CAP, and high-level trends. Hides code selectors.</div>
                                </label>
                            </div>
                            <div class="col-md-6">
                                <input type="radio" class="btn-check" name="audience" id="aud_tech" value="technical">
                                <label class="btn btn-outline-secondary w-100 p-3 text-start" for="aud_tech">
                                    <div class="fw-bold">Technical Briefing</div>
                                    <div class="small opacity-75">Includes code selectors, context lines, and remediation help.</div>
                                </label>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col">
                                <select name="format" id="exportFormat" class="form-select form-select-lg">
                                    <option value="html">Interactive Web Report (HTML)</option>
                                    <option value="pdf">Print Ready Document (PDF)</option>
                                    <option value="word">Microsoft Word (.docx)</option>
                                    <option value="md">Raw Markdown (.md)</option>
                                </select>
                            </div>
                            <div class="col-auto">
                                <button type="submit" id="generateBtn" class="btn btn-primary btn-lg px-5">
                                    Generate Report
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <div class="row justify-content-center mt-4 mb-5">
        <div class="col-lg-8">
            <!-- Site Specific History (Restored) -->
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-clock-history me-2"></i>Recent Exports</h5>
                </div>
                <div class="card-body p-0">
                    <div id="recentExportsList" class="list-group list-group-flush">
                        <!-- Populated by JS -->
                        <div class="p-5 text-center text-muted">
                            <div class="spinner-border spinner-border-sm text-primary me-2"></div> Loading site history...
                        </div>
                    </div>
                </div>
            </div>

            <!-- Global Monitor Link -->
            <div class="d-flex justify-content-between align-items-center p-3 bg-light border rounded shadow-sm">
                <div class="d-flex align-items-center">
                    <div id="workerStatusIndicator" class="me-3">
                        <span class="spinner-border spinner-border-sm text-secondary" role="status"></span>
                    </div>
                    <div>
                        <div class="fw-bold">Global Export Monitor</div>
                        <div class="text-muted small">View system-wide activity and success rates.</div>
                    </div>
                </div>
                <a href="/monitor/exports.php" class="btn btn-outline-primary btn-sm px-4 fw-bold">Open Monitor</a>
            </div>
        </div>
    </div>
<!-- Progress Modal -->
<div class="modal fade" id="exportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <!-- Close button for user control -->
            <button type="button" class="btn-close position-absolute top-0 end-0 m-3" data-bs-dismiss="modal" aria-label="Close"></button>
            
            <div class="modal-body p-5 text-center">
                <div id="exportLoader">
                    <div class="spinner-border text-primary mb-4" style="width: 3rem; height: 3rem;" role="status"></div>
                    <h4 class="fw-bold">Generating Report</h4>
                    <p class="text-muted">Preparing report content and assets...</p>
                    <button type="button" class="btn btn-sm btn-outline-secondary mt-3" data-bs-dismiss="modal">Run in Background</button>
                </div>

                <div id="exportSuccess" style="display: none;">
                    <div class="mb-4 text-success display-1"><i class="bi bi-check-circle-fill"></i></div>
                    <h4 class="fw-bold">Export Complete!</h4>
                    <p class="text-muted">Your document is ready for download.</p>
                    <div class="d-grid gap-2 mt-4">
                        <a href="#" id="downloadBtn" class="btn btn-primary btn-lg" target="_blank">Download Now</a>
                        <button type="button" class="btn btn-link text-muted" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>

                <div id="exportError" style="display: none;">
                    <div class="mb-4 text-danger display-1"><i class="bi bi-exclamation-circle-fill"></i></div>
                    <h4 class="fw-bold">Export Failed</h4>
                    <p class="text-muted" id="errorMsg">An error occurred during report generation.</p>
                    <div class="d-grid gap-2 mt-4">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('exportWizardForm');
    const generateBtn = document.getElementById('generateBtn');
    
    form.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData(form);
        const format = formData.get('format');
        const extraParams = {};
        formData.forEach((value, key) => {
            if (key !== 'id' && key !== 'format') {
                if (key.endsWith('[]')) {
                    const k = key.replace('[]', '');
                    if (!extraParams[k]) extraParams[k] = [];
                    extraParams[k].push(value);
                } else {
                    extraParams[key] = value;
                }
            }
        });

        ExportManager.start('audit', '<?= $site_id ?>', format, extraParams);
    });
});
</script>

<style>
.extra-small { font-size: 0.75rem; }
.form-check.card:hover { border-color: var(--bs-primary) !important; cursor: pointer; }
.form-check-input:checked + .form-check-label { color: inherit; }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
