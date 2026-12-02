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
if (!$site_id) {
    abort404("Site ID is required.", "Site Not Specified", "bi-globe");
}

$site = $repo->getSite($site_id);
if (!$site) {
    abort404("The site with ID #{$site_id} could not be found.", "Site Not Found", "bi-globe");
}

$view = 'overview';
$title = "Export & Reports Hub";
$subtitle = "Generate statutory accessibility statements, developer remediation backlogs, and multi-engine audit reports.";

require_once __DIR__ . '/../includes/header.php';
require __DIR__ . '/../views/section_header.php';
$lhDir = realpath(__DIR__ . '/../../data/lighthouse');
$stmtPages = $db->getPdo()->prepare("SELECT id FROM pages WHERE site_id = ?");
$stmtPages->execute([$site_id]);
$allSitePageIds = $stmtPages->fetchAll(PDO::FETCH_COLUMN);
$availableLhCount = 0;
if ($lhDir && is_dir($lhDir)) {
    foreach ($allSitePageIds as $pid) {
        if (file_exists($lhDir . DIRECTORY_SEPARATOR . $pid . '.json.gz')) {
            $availableLhCount++;
        }
    }
}
$totalPagesCount = count($allSitePageIds);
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
            <button class="nav-link fw-bold py-3" id="tab-editorial-btn" data-bs-toggle="tab" data-bs-target="#tab-editorial" type="button" role="tab">
                <i class="bi bi-pencil-square me-2 fs-5"></i>Editorial Report
                <span class="badge bg-warning-subtle text-dark ms-1 small">Word / CSV / HTML</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold py-3" id="tab-reports-btn" data-bs-toggle="tab" data-bs-target="#tab-reports" type="button" role="tab">
                <i class="bi bi-file-earmark-bar-graph me-2 fs-5"></i>Audit Reports
                <span class="badge bg-info-subtle text-info ms-1 small">Overview / Engine / Page</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold py-3" id="tab-lighthouse-btn" data-bs-toggle="tab" data-bs-target="#tab-lighthouse" type="button" role="tab">
                <i class="bi bi-speedometer2 me-2 fs-5"></i>Lighthouse Archive
                <span class="badge bg-danger-subtle text-danger ms-1 small">ZIP / JSON</span>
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
                            <strong>Statutory Exemption Handling:</strong> Remediation decisions marked as <em>Disproportionate Burden (PSBAR Reg 7)</em> automatically appear in the <strong>Disproportionate Burden</strong> section with their justification. Decisions marked as <em>Third-Party Component</em> (with vendor attribution) or <em>User-Generated Content</em> appear under <strong>Out of Scope Content</strong>. Decisions marked as <em>Internal Accepted Risk</em> are discounted from active audit findings without publishing false claims in the public statement.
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

        <!-- 3. CONTENT & EDITORIAL REPORT TAB -->
        <div class="tab-pane fade" id="tab-editorial" role="tabpanel">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-4 p-md-5">
                    <div class="row align-items-center mb-4">
                        <div class="col-md-8">
                            <h4 class="fw-bold text-dark mb-1">
                                <i class="bi bi-pencil-square text-warning me-2"></i>Content & Editorial Remediation Report
                            </h4>
                            <p class="text-muted mb-0">
                                Curated report isolating all issues across the scanning engines that specifically require website copy, headings, alt text, or metadata to be authored or rewritten. Tailored for copywriters, editors, and content managers.
                            </p>
                        </div>
                        <div class="col-md-4 text-md-end mt-3 mt-md-0">
                            <span class="badge bg-warning-subtle text-dark border border-warning-subtle px-3 py-2 fs-6">
                                <i class="bi bi-person-check-fill me-1"></i>Copywriters & Editors
                            </span>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-3">
                            <div class="border rounded-3 p-3 h-100 bg-light text-center d-flex flex-column">
                                <i class="bi bi-browser-chrome fs-1 text-primary mb-2 d-block"></i>
                                <h6 class="fw-bold">Web Preview</h6>
                                <p class="text-muted extra-small mb-3">Live printable HTML document with executive scorecard and page worksheets.</p>
                                <div class="mt-auto d-flex flex-column gap-2">
                                    <a href="/api/export_editorial.php?id=<?= $site_id ?>&format=html" target="_blank" class="btn btn-outline-primary btn-sm w-100">
                                        <i class="bi bi-box-arrow-up-right me-1"></i>Open Preview
                                    </a>
                                    <a href="/api/export_editorial.php?id=<?= $site_id ?>&format=html&download=1" class="btn btn-primary btn-sm w-100">
                                        <i class="bi bi-download me-1"></i>Download HTML
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="border rounded-3 p-3 h-100 bg-light text-center d-flex flex-column">
                                <i class="bi bi-file-earmark-word fs-1 text-primary mb-2 d-block"></i>
                                <h6 class="fw-bold">Microsoft Word (.docx)</h6>
                                <p class="text-muted extra-small mb-3">Formatted Word document for editorial markups, comments, and client sign-offs.</p>
                                <div class="mt-auto">
                                    <a href="/api/export_editorial.php?id=<?= $site_id ?>&format=word" class="btn btn-outline-primary btn-sm w-100">
                                        <i class="bi bi-file-word me-1"></i>Download Word
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="border rounded-3 p-3 h-100 bg-light text-center d-flex flex-column">
                                <i class="bi bi-file-earmark-spreadsheet fs-1 text-success mb-2 d-block"></i>
                                <h6 class="fw-bold">Spreadsheet (.csv)</h6>
                                <p class="text-muted extra-small mb-3">RFC 4180 format with UTF-8 BOM for bulk import into Shopify, WordPress, or Excel.</p>
                                <div class="mt-auto">
                                    <a href="/api/export_editorial.php?id=<?= $site_id ?>&format=csv" class="btn btn-outline-success btn-sm w-100">
                                        <i class="bi bi-download me-1"></i>Download CSV
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="border rounded-3 p-3 h-100 bg-light text-center d-flex flex-column">
                                <i class="bi bi-markdown fs-1 text-dark mb-2 d-block"></i>
                                <h6 class="fw-bold">Markdown (.md)</h6>
                                <p class="text-muted extra-small mb-3">Portable documentation for Notion, GitHub wikis, or headless CMS docs.</p>
                                <div class="mt-auto">
                                    <a href="/api/export_editorial.php?id=<?= $site_id ?>&format=md&download=1" class="btn btn-outline-dark btn-sm w-100">
                                        <i class="bi bi-download me-1"></i>Download .md
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-warning border-0 shadow-sm d-flex align-items-center mb-0">
                        <i class="bi bi-lightbulb-fill fs-4 text-warning me-3"></i>
                        <div class="small text-dark">
                            <strong>Separation of Concerns:</strong> By separating copywriting issues (reading grade level, vague "click here" links, missing alt text, dense walls of text, and meta descriptions) from technical developer tasks (ARIA attributes, keyboard trap timing, color contrast ratios), content teams can review and remediate copy directly in their CMS without waiting on engineering release cycles.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. COMPREHENSIVE AUDIT REPORTS TAB -->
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

        <!-- 5. LIGHTHOUSE BULK SNAPSHOT ARCHIVE TAB -->
        <div class="tab-pane fade" id="tab-lighthouse" role="tabpanel">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-4 p-md-5">
                    <div class="row align-items-center mb-4">
                        <div class="col-md-8">
                            <h4 class="fw-bold text-dark mb-1">
                                <i class="bi bi-speedometer2 text-danger me-2"></i>Official Google Lighthouse Scan Archive
                            </h4>
                            <p class="text-muted mb-0">
                                Download consolidated ZIP archives of official Google Lighthouse audit reports across all scanned pages on this site.
                            </p>
                        </div>
                        <div class="col-md-4 text-md-end mt-3 mt-md-0">
                            <span class="badge <?= $availableLhCount > 0 ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-warning-subtle text-warning border border-warning-subtle' ?> px-3 py-2 fs-6">
                                <i class="bi <?= $availableLhCount > 0 ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill' ?> me-1"></i>
                                <?= $availableLhCount ?> of <?= $totalPagesCount ?> Pages Available
                            </span>
                        </div>
                    </div>

                    <!-- Prominent Caveat Notice Callout -->
                    <div class="alert alert-warning border-warning-subtle d-flex align-items-start gap-3 p-3 mb-4 shadow-sm" style="background-color: #fff8e6;">
                        <i class="bi bi-exclamation-triangle-fill fs-3 text-warning flex-shrink-0 mt-1"></i>
                        <div>
                            <h6 class="fw-bold text-dark mb-1">Important Caveat: Point-in-Time Engine Snapshots</h6>
                            <p class="mb-0 text-secondary small">
                                These files represent <strong>raw, unmodified audit results</strong> produced directly by Google Lighthouse during crawler page scans.
                                <strong>Manual remediations, status overrides (e.g. marked as remediated or ignored), custom developer notes, and statutory exemptions managed within Site Audit are not reflected in these files.</strong>
                                To generate reports reflecting active remediations and compliance claims, use the Accessibility Statement, Editorial Report, or Developer Backlog tabs above.
                            </p>
                        </div>
                    </div>

                    <div class="row g-4 mb-3">
                        <div class="col-md-6">
                            <div class="border rounded-3 p-4 h-100 bg-light d-flex flex-column justify-content-between">
                                <div>
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <i class="bi bi-file-earmark-zip fs-2 text-danger"></i>
                                        <h5 class="fw-bold mb-0">All Pages HTML Archive (.zip)</h5>
                                    </div>
                                    <p class="text-muted small mb-4">
                                        Generates a ZIP archive containing the official, standalone interactive Google Lighthouse report web pages for each scanned URL on this site.
                                    </p>
                                </div>
                                <div>
                                    <?php if ($availableLhCount > 0): ?>
                                        <a href="/api/export_lighthouse_bulk.php?id=<?= $site_id ?>&format=html" class="btn btn-outline-danger w-100 py-2 fw-semibold">
                                            <i class="bi bi-download me-1"></i>Download HTML Archive (.zip)
                                        </a>
                                    <?php else: ?>
                                        <button class="btn btn-outline-secondary w-100 py-2" disabled>
                                            <i class="bi bi-slash-circle me-1"></i>No Stored Snapshots (Scan Required)
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="border rounded-3 p-4 h-100 bg-light d-flex flex-column justify-content-between">
                                <div>
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <i class="bi bi-filetype-json fs-2 text-primary"></i>
                                        <h5 class="fw-bold mb-0">All Pages Raw JSON Archive (.zip)</h5>
                                    </div>
                                    <p class="text-muted small mb-4">
                                        Generates a ZIP archive containing the raw Lighthouse Result (LHR) JSON objects for all scanned pages, suitable for import into Google's Lighthouse Viewer or CI/CD pipelines.
                                    </p>
                                </div>
                                <div>
                                    <?php if ($availableLhCount > 0): ?>
                                        <a href="/api/export_lighthouse_bulk.php?id=<?= $site_id ?>&format=json" class="btn btn-outline-primary w-100 py-2 fw-semibold">
                                            <i class="bi bi-download me-1"></i>Download JSON Archive (.zip)
                                        </a>
                                    <?php else: ?>
                                        <button class="btn btn-outline-secondary w-100 py-2" disabled>
                                            <i class="bi bi-slash-circle me-1"></i>No Stored Snapshots (Scan Required)
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="text-muted extra-small mt-3">
                        <i class="bi bi-info-circle me-1"></i>
                        Archives are assembled Just-In-Time from compressed snapshots without keeping uncompressed HTML copies permanently on the server.
                    </div>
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
