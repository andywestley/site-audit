<?php
/**
 * @file export_wizard.php
 * @description Export Hub for Site Audit: Statutory Accessibility Statements, Developer Remediation Backlogs, and Comprehensive Audit Reports.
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

$view = 'overview';
$title = "Export & Reports Hub";
$subtitle = "Generate statutory accessibility statements, developer remediation backlogs, and multi-engine audit reports.";

require_once __DIR__ . '/../includes/header.php';
require __DIR__ . '/../views/section_header.php';
?>

<div class="container py-4">
    <!-- Navigation Pills / Tabs -->
    <ul class="nav nav-pills nav-fill bg-white p-2 rounded-3 shadow-sm mb-4 border" id="exportTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active fw-bold py-3" id="tab-statement-btn" data-bs-toggle="tab" data-bs-target="#tab-statement" type="button" role="tab">
                <i class="bi bi-shield-check me-2 fs-5"></i>Accessibility Statement
                <span class="badge bg-primary-subtle text-primary ms-1 small">GOV.UK / EAA</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold py-3" id="tab-backlog-btn" data-bs-toggle="tab" data-bs-target="#tab-backlog" type="button" role="tab">
                <i class="bi bi-code-square me-2 fs-5"></i>Developer Backlog
                <span class="badge bg-secondary-subtle text-secondary ms-1 small">CSV / JSON</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold py-3" id="tab-reports-btn" data-bs-toggle="tab" data-bs-target="#tab-reports" type="button" role="tab">
                <i class="bi bi-file-earmark-bar-graph me-2 fs-5"></i>Audit Reports
                <span class="badge bg-info-subtle text-info ms-1 small">Overview / Engine / Page</span>
            </button>
        </li>
    </ul>

    <div class="tab-content" id="exportTabsContent">
        <!-- 1. ACCESSIBILITY STATEMENT TAB -->
        <div class="tab-pane fade show active" id="tab-statement" role="tabpanel">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-4 p-md-5">
                    <div class="row align-items-center mb-4">
                        <div class="col-md-8">
                            <h4 class="fw-bold text-dark mb-1">
                                <i class="bi bi-shield-check text-primary me-2"></i>Statutory Accessibility Statement
                            </h4>
                            <p class="text-muted mb-0">
                                Conforms strictly to the <strong>GOV.UK Model Accessibility Statement</strong> for UK PSBAR 2018 and European Accessibility Act (EAA 2025) compliance. Automatically aggregates accessibility engines (Static WCAG, Journeys, COGA, Neurodivergent, and Heuristics) and statutory exemption rules.
                            </p>
                        </div>
                        <div class="col-md-4 text-md-end mt-3 mt-md-0">
                            <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 fs-6">
                                <i class="bi bi-check-circle-fill me-1"></i>Template Decoupled
                            </span>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-3">
                            <div class="border rounded-3 p-3 h-100 bg-light text-center">
                                <i class="bi bi-browser-chrome fs-1 text-primary mb-2 d-block"></i>
                                <h6 class="fw-bold">Web Preview</h6>
                                <p class="text-muted extra-small mb-3">Live accessible HTML document with navigable table of contents.</p>
                                <a href="/api/export_statement.php?id=<?= $site_id ?>&format=html" target="_blank" class="btn btn-outline-primary btn-sm w-100">
                                    <i class="bi bi-box-arrow-up-right me-1"></i>Open Preview
                                </a>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="border rounded-3 p-3 h-100 bg-light text-center">
                                <i class="bi bi-markdown fs-1 text-dark mb-2 d-block"></i>
                                <h6 class="fw-bold">Markdown (.md)</h6>
                                <p class="text-muted extra-small mb-3">Clean GitHub Flavored Markdown for static site generators.</p>
                                <a href="/api/export_statement.php?id=<?= $site_id ?>&format=md&download=1" class="btn btn-outline-dark btn-sm w-100">
                                    <i class="bi bi-download me-1"></i>Download .md
                                </a>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="border rounded-3 p-3 h-100 bg-light text-center">
                                <i class="bi bi-file-earmark-pdf fs-1 text-danger mb-2 d-block"></i>
                                <h6 class="fw-bold">Print PDF</h6>
                                <p class="text-muted extra-small mb-3">High-fidelity PDF document generated via headless rendering engine.</p>
                                <button type="button" class="btn btn-outline-danger btn-sm w-100" onclick="ExportManager.start('statement', '<?= $site_id ?>', 'pdf')">
                                    <i class="bi bi-file-pdf me-1"></i>Queue PDF
                                </button>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="border rounded-3 p-3 h-100 bg-light text-center">
                                <i class="bi bi-file-earmark-word fs-1 text-primary mb-2 d-block"></i>
                                <h6 class="fw-bold">Microsoft Word</h6>
                                <p class="text-muted extra-small mb-3">Native editable .docx format conforming to template placeholders.</p>
                                <button type="button" class="btn btn-outline-primary btn-sm w-100" onclick="ExportManager.start('statement', '<?= $site_id ?>', 'word')">
                                    <i class="bi bi-file-word me-1"></i>Queue Word
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-info border-0 shadow-sm d-flex align-items-center mb-0">
                        <i class="bi bi-info-circle-fill fs-4 text-info me-3"></i>
                        <div class="small">
                            <strong>Statutory Exemption Handling:</strong> Remediation decisions marked as <em>Won't Fix</em> in the Remediation Log automatically appear in the <strong>Disproportionate Burden</strong> section with their justification. Decisions marked as <em>Third Party</em> or <em>User Generated</em> are classified under <strong>Out of Scope Statutory Exemptions</strong>.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. DEVELOPER REMEDIATION BACKLOG TAB -->
        <div class="tab-pane fade" id="tab-backlog" role="tabpanel">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-4 p-md-5">
                    <h4 class="fw-bold text-dark mb-1">
                        <i class="bi bi-code-square text-secondary me-2"></i>Developer Remediation Backlog
                    </h4>
                    <p class="text-muted mb-4">
                        Actionable, machine-readable inventory of all technical violations with exact CSS selectors, DOM snippets, match hashes, and ready-to-paste AI fix prompts.
                    </p>

                    <div class="row g-4 align-items-center">
                        <div class="col-md-6">
                            <div class="card border h-100 p-3">
                                <div class="d-flex align-items-center mb-3">
                                    <i class="bi bi-file-earmark-spreadsheet fs-2 text-success me-3"></i>
                                    <div>
                                        <h5 class="fw-bold mb-0">CSV & Microsoft Excel (.csv)</h5>
                                        <div class="text-muted extra-small">RFC 4180 format with UTF-8 BOM for Excel, Jira, and Linear imports.</div>
                                    </div>
                                </div>
                                <div class="d-flex gap-2 mt-auto">
                                    <a href="/api/export_backlog.php?id=<?= $site_id ?>&format=csv" class="btn btn-success btn-sm w-100">
                                        <i class="bi bi-download me-1"></i>Download Active Backlog
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card border h-100 p-3">
                                <div class="d-flex align-items-center mb-3">
                                    <i class="bi bi-filetype-json fs-2 text-primary me-3"></i>
                                    <div>
                                        <h5 class="fw-bold mb-0">Structured JSON (.json)</h5>
                                        <div class="text-muted extra-small">Full schema payload with rich metadata, remediation advice, and AI prompts.</div>
                                    </div>
                                </div>
                                <div class="d-flex gap-2 mt-auto">
                                    <a href="/api/export_backlog.php?id=<?= $site_id ?>&format=json" target="_blank" class="btn btn-primary btn-sm w-100">
                                        <i class="bi bi-download me-1"></i>Download JSON
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. COMPREHENSIVE AUDIT REPORTS TAB -->
        <div class="tab-pane fade" id="tab-reports" role="tabpanel">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-4 p-md-5">
                    <form id="exportWizardForm">
                        <input type="hidden" name="id" value="<?= $site_id ?>">

                        <h5 class="fw-bold mb-3"><i class="bi bi-file-earmark-richtext me-2"></i>1. Select Report Template</h5>
                        <p class="text-muted small">Choose one of our standardized report orientations.</p>
                        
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
    </div>

    <!-- Site Specific Recent History -->
    <div class="row justify-content-center mt-2 mb-5">
        <div class="col-lg-12">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-clock-history me-2"></i>Recent Exports & Background Jobs</h5>
                    <button class="btn btn-outline-secondary btn-sm" onclick="ExportManager.refreshRecentExports()">
                        <i class="bi bi-arrow-clockwise me-1"></i>Refresh
                    </button>
                </div>
                <div class="card-body p-0">
                    <div id="recentExportsList" class="list-group list-group-flush">
                        <div class="p-4 text-center text-muted">
                            <div class="spinner-border spinner-border-sm text-primary me-2"></div> Loading export history...
                        </div>
                    </div>
                </div>
            </div>

            <!-- Global Monitor Link -->
            <div class="d-flex justify-content-between align-items-center p-3 bg-white border rounded shadow-sm">
                <div class="d-flex align-items-center">
                    <div id="workerStatusIndicator" class="me-3">
                        <span class="spinner-border spinner-border-sm text-secondary" role="status"></span>
                    </div>
                    <div>
                        <div class="fw-bold">Background Export Worker Monitor</div>
                        <div class="text-muted small">View system-wide rendering status and queue metrics.</div>
                    </div>
                </div>
                <a href="/monitor/exports.php" class="btn btn-outline-primary btn-sm px-4 fw-bold">Open Monitor</a>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('exportWizardForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(form);
            const format = formData.get('format');
            const extraParams = {
                orientation: formData.get('template'),
                audience: 'technical',
                engines: ['static', 'journey', 'heuristic', 'insights', 'metadata', 'content']
            };
            ExportManager.start('audit', '<?= $site_id ?>', format, extraParams);
        });
    }

    if (window.ExportManager) {
        ExportManager.init();
    }
});
</script>

<style>
.extra-small { font-size: 0.78rem; }
.nav-pills .nav-link {
    color: #495057;
    border-radius: 0.5rem;
    transition: all 0.2s ease-in-out;
}
.nav-pills .nav-link.active {
    background-color: var(--bs-primary);
    color: #fff;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
}
.nav-pills .nav-link.active .badge {
    background-color: rgba(255, 255, 255, 0.25) !important;
    color: #fff !important;
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
