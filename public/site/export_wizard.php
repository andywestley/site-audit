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

                        <!-- TEMPLATE SELECTION -->
                        <h5 class="fw-bold mb-3"><i class="bi bi-file-earmark-richtext me-2"></i>1. Select Report Template</h5>
                        <p class="text-muted small">Choose one of our standardized report formats.</p>
                        
                        <div class="row g-3 mb-4">
                            <div class="col-md-4">
                                <input type="radio" class="btn-check" name="template" id="tpl_overview" value="overview" checked>
                                <label class="btn btn-outline-primary w-100 p-4 text-center h-100 border-2" for="tpl_overview">
                                    <i class="bi bi-speedometer2 d-block fs-1 mb-2"></i>
                                    <strong>Overview Report</strong>
                                    <div class="small opacity-75 mt-2">Executive summary, WCAG counts, and page inventory.</div>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <input type="radio" class="btn-check" name="template" id="tpl_engine" value="engine">
                                <label class="btn btn-outline-primary w-100 p-4 text-center h-100 border-2" for="tpl_engine">
                                    <i class="bi bi-cpu d-block fs-1 mb-2"></i>
                                    <strong>Engine Report</strong>
                                    <div class="small opacity-75 mt-2">Detailed issues grouped by analysis engine with remediation.</div>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <input type="radio" class="btn-check" name="template" id="tpl_page" value="page">
                                <label class="btn btn-outline-primary w-100 p-4 text-center h-100 border-2" for="tpl_page">
                                    <i class="bi bi-file-earmark-text d-block fs-1 mb-2"></i>
                                    <strong>Page Report</strong>
                                    <div class="small opacity-75 mt-2">URLs walkthrough with engine-specific issue lists.</div>
                                </label>
                            </div>
                        </div>

                        <hr class="my-4">

                        <!-- 2. FORMAT -->
                        <h5 class="fw-bold mb-3"><i class="bi bi-file-earmark-arrow-down me-2"></i>2. Output Format</h5>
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

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('exportWizardForm');
    const generateBtn = document.getElementById('generateBtn');
    
    form.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData(form);
        const format = formData.get('format');
        const extraParams = {
            orientation: formData.get('template'),
            audience: 'technical', // Defaulting to technical since simplified templates include remediation
            engines: ['static', 'journey', 'heuristic', 'insights', 'metadata', 'content'] // All engines included by default in standardized reports
        };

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
