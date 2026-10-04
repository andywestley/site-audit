<?php
/**
 * Site Audit - Brochureware & Documentation Portal
 * Landing Page
 */
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Site Audit — Enterprise Multi-Engine Accessibility & Compliance Platform</title>
    <meta name="description" content="Comprehensive web accessibility and compliance monitoring powered by 8 specialized testing engines. Built for developers, compliance leads, and leadership.">
    <!-- Bootstrap 5 CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

    <!-- Header Navigation -->
    <nav class="navbar navbar-expand-lg border-bottom sticky-top bg-body shadow-sm">
        <div class="container-xl">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
                <i class="bi bi-shield-check text-primary fs-3"></i>
                <span>Site Audit</span>
                <span class="brand-badge ms-1">WCAG 2.2</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navMain">
                <ul class="navbar-nav ms-auto mb-2 mb-lg-0 align-items-lg-center gap-1">
                    <li class="nav-item"><a class="nav-link" href="#engines">8 Scanning Engines</a></li>
                    <li class="nav-item"><a class="nav-link" href="#features">Key Features</a></li>
                    <li class="nav-item"><a class="nav-link" href="#exports">Export System</a></li>
                    <li class="nav-item"><a class="nav-link" href="#gallery">Visual Gallery</a></li>
                    <li class="nav-item ms-lg-2"><a class="btn btn-primary btn-sm px-3 rounded-pill" href="docs.php"><i class="bi bi-book me-1"></i> Documentation</a></li>
                    <li class="nav-item ms-lg-2">
                        <button class="btn btn-sm btn-outline-secondary rounded-circle" onclick="toggleTheme()" title="Toggle Dark/Light Mode">
                            <i id="theme-icon" class="bi bi-moon-stars-fill"></i>
                        </button>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero-section text-center">
        <div class="container-xl">
            <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill border bg-body-tertiary mb-3 shadow-sm">
                <span class="badge bg-success rounded-pill">Self-Hosted</span>
                <span class="small fw-semibold">Continuous Multi-Engine Compliance for Production Websites</span>
            </div>
            <h1 class="hero-title mx-auto">
                Next-Generation Web Accessibility<br>
                <span class="text-gradient">Powered by 8 Specialized Engines</span>
            </h1>
            <p class="hero-lead text-secondary mx-auto">
                Beyond static checks. Site Audit combines industry-standard Axe-core, dynamic interaction heuristics, scripted user journeys, NLP content readability, and neurodivergent accessibility into one unified platform.
            </p>
            <div class="d-flex justify-content-center gap-3 flex-wrap">
                <a href="docs.php" class="btn btn-primary btn-lg px-4 rounded-pill shadow">
                    <i class="bi bi-journal-text me-2"></i> Read the Documentation
                </a>
                <a href="docs.php?page=02-quickstart-and-installation" class="btn btn-outline-secondary btn-lg px-4 rounded-pill">
                    <i class="bi bi-play-circle me-2"></i> 5-Minute Quickstart
                </a>
            </div>
        </div>
    </section>

    <!-- 8-Engine Matrix Section -->
    <section id="engines" class="py-5 border-bottom">
        <div class="container-xl">
            <div class="text-center mb-5">
                <span class="text-primary fw-bold text-uppercase small tracking-wider">Comprehensive Coverage</span>
                <h2 class="fw-bold fs-1 mt-1">The 8-Engine Analysis Model</h2>
                <p class="text-secondary max-w-600 mx-auto">Why rely on a single static validator when user accessibility spans dynamic state, cognitive readability, visual stability, and interaction flows?</p>
            </div>

            <div class="row g-4">
                <!-- Engine 1 -->
                <div class="col-md-6 col-lg-3">
                    <div class="feature-card p-4 h-100">
                        <div class="icon-box mb-3"><i class="bi bi-code-slash"></i></div>
                        <h5 class="fw-bold">1. Static Page Engine</h5>
                        <p class="small text-secondary mb-0">Powered by <strong>Axe-core</strong>. Crawls and audits 100% of discovered DOM states for HTML semantics, ARIA roles, and smart color contrast ratios.</p>
                    </div>
                </div>
                <!-- Engine 2 -->
                <div class="col-md-6 col-lg-3">
                    <div class="feature-card p-4 h-100">
                        <div class="icon-box mb-3"><i class="bi bi-lightning-charge"></i></div>
                        <h5 class="fw-bold">2. Interaction Heuristics</h5>
                        <p class="small text-secondary mb-0">Detects focus traps, silent dynamic updates, vanishing toast notifications, unstoppable animations, and layout shifts during user actions.</p>
                    </div>
                </div>
                <!-- Engine 3 -->
                <div class="col-md-6 col-lg-3">
                    <div class="feature-card p-4 h-100">
                        <div class="icon-box mb-3"><i class="bi bi-signpost-split"></i></div>
                        <h5 class="fw-bold">3. User Journey Analysis</h5>
                        <p class="small text-secondary mb-0">Simulates multi-step interactive workflows (Login, Checkout, Forms) verifying ARIA state integrity and memory burden requirements.</p>
                    </div>
                </div>
                <!-- Engine 4 -->
                <div class="col-md-6 col-lg-3">
                    <div class="feature-card p-4 h-100">
                        <div class="icon-box mb-3"><i class="bi bi-speedometer2"></i></div>
                        <h5 class="fw-bold">4. Lighthouse & Vitals</h5>
                        <p class="small text-secondary mb-0">Integrated Google Lighthouse auditing for core Web Vitals, page rendering velocity, and search engine optimization readiness.</p>
                    </div>
                </div>
                <!-- Engine 5 -->
                <div class="col-md-6 col-lg-3">
                    <div class="feature-card p-4 h-100">
                        <div class="icon-box mb-3"><i class="bi bi-share"></i></div>
                        <h5 class="fw-bold">5. Social & Metadata</h5>
                        <p class="small text-secondary mb-0">Scans 12+ critical factors including Open Graph, Twitter Cards, Schema JSON-LD, robots directives, and accessible social card alt text.</p>
                    </div>
                </div>
                <!-- Engine 6 -->
                <div class="col-md-6 col-lg-3">
                    <div class="feature-card p-4 h-100">
                        <div class="icon-box mb-3"><i class="bi bi-chat-left-quote"></i></div>
                        <h5 class="fw-bold">6. Content Readability</h5>
                        <p class="small text-secondary mb-0">Advanced NLP pipeline evaluating Flesch-Kincaid grade levels, unexpanded jargon, language mismatches, and cognitive clarity.</p>
                    </div>
                </div>
                <!-- Engine 7 -->
                <div class="col-md-6 col-lg-3">
                    <div class="feature-card p-4 h-100">
                        <div class="icon-box mb-3"><i class="bi bi-gem"></i></div>
                        <h5 class="fw-bold">7. Brand Value Resonance</h5>
                        <p class="small text-secondary mb-0">Contextual NLP keyword thesaurus engine that quantifies how well copy aligns with defined corporate mission and core values.</p>
                    </div>
                </div>
                <!-- Engine 8 -->
                <div class="col-md-6 col-lg-3">
                    <div class="feature-card p-4 h-100">
                        <div class="icon-box mb-3"><i class="bi bi-eye"></i></div>
                        <h5 class="fw-bold">8. Neurodivergent Engine</h5>
                        <p class="small text-secondary mb-0">Detects justified text, absolute font sizing, viewport scaling locks, rapid animations, paste blocking, and small touch zones.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Export & Reporting Section -->
    <section id="exports" class="py-5 bg-body-tertiary border-bottom">
        <div class="container-xl">
            <div class="row align-items-center g-5">
                <div class="col-lg-6">
                    <span class="text-primary fw-bold text-uppercase small">Asynchronous Reporting</span>
                    <h2 class="fw-bold fs-1 mt-1">Multi-Format Document Export Engine</h2>
                    <p class="text-secondary">Transform complex audits into executive whitepapers, technical developer backlogs, and legal compliance declarations—without blocking your crawl queues.</p>
                    <div class="d-flex flex-column gap-3 mt-4">
                        <div class="d-flex align-items-start gap-3">
                            <i class="bi bi-file-earmark-word text-primary fs-4"></i>
                            <div>
                                <h6 class="fw-bold mb-1">Native Microsoft Word (.docx)</h6>
                                <p class="small text-secondary mb-0">Built from scratch using native PHPWord templates with automated Tables of Contents, page numbers, and dynamic block loops.</p>
                            </div>
                        </div>
                        <div class="d-flex align-items-start gap-3">
                            <i class="bi bi-file-earmark-pdf text-danger fs-4"></i>
                            <div>
                                <h6 class="fw-bold mb-1">High-Fidelity PDF Export</h6>
                                <p class="small text-secondary mb-0">Rendered via headless Chrome with `@media print` pagination, clean page breaks, and embedded color contrast charts.</p>
                            </div>
                        </div>
                        <div class="d-flex align-items-start gap-3">
                            <i class="bi bi-robot text-info fs-4"></i>
                            <div>
                                <h6 class="fw-bold mb-1">AI Diagnostic Prompt Export</h6>
                                <p class="small text-secondary mb-0">One-click formatted context tailored for AI coding assistants (Antigravity, Claude, ChatGPT, Cursor) to automate code remediation.</p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6 text-center">
                    <div class="p-4 rounded-4 bg-body border shadow-sm">
                        <h6 class="text-muted text-uppercase small mb-3">Report Orientations Available</h6>
                        <div class="row g-3 text-start">
                            <div class="col-6">
                                <div class="p-3 rounded-3 border bg-body-tertiary">
                                    <span class="badge bg-primary mb-2">Executive</span>
                                    <h6 class="fw-bold mb-1">Overview Report</h6>
                                    <p class="small text-secondary mb-0">High-level scores, radar charts, and top systemic priorities.</p>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-3 rounded-3 border bg-body-tertiary">
                                    <span class="badge bg-info mb-2">Technical Lead</span>
                                    <h6 class="fw-bold mb-1">Engine Report</h6>
                                    <p class="small text-secondary mb-0">Grouped by testing engine with fix guides and top affected pages.</p>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-3 rounded-3 border bg-body-tertiary">
                                    <span class="badge bg-warning text-dark mb-2">Developer</span>
                                    <h6 class="fw-bold mb-1">Page Inventory</h6>
                                    <p class="small text-secondary mb-0">URL-by-URL audit trail with CSS selectors and line numbers.</p>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-3 rounded-3 border bg-body-tertiary">
                                    <span class="badge bg-success mb-2">Legal Ready</span>
                                    <h6 class="fw-bold mb-1">WCAG Statement</h6>
                                    <p class="small text-secondary mb-0">Public accessibility declaration with contact links and disclosures.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Visual Validation Gallery Section -->
    <section id="gallery" class="py-5 border-bottom">
        <div class="container-xl text-center">
            <span class="text-primary fw-bold text-uppercase small">Visual Evidence</span>
            <h2 class="fw-bold fs-1 mt-1 mb-4">Manual Validation & Visualizers</h2>
            <p class="text-secondary max-w-600 mx-auto mb-5">Verify tricky WCAG 2.2 criteria with specialized built-in visualizers designed to prevent false alarms.</p>

            <div class="row g-4 text-start">
                <div class="col-md-4">
                    <div class="feature-card p-3 h-100">
                        <div class="p-4 bg-body-tertiary rounded-3 text-center mb-3">
                            <i class="bi bi-phone fs-1 text-primary"></i>
                            <div class="fw-bold mt-2">Reflow Verification</div>
                            <span class="badge bg-secondary">WCAG 1.4.10 (320px)</span>
                        </div>
                        <h6 class="fw-bold">320px Viewport Simulation</h6>
                        <p class="small text-secondary mb-0">Captures dedicated screenshots at mobile width to verify responsive vertical stacking without horizontal scrollbars.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="feature-card p-3 h-100">
                        <div class="p-4 bg-body-tertiary rounded-3 text-center mb-3">
                            <i class="bi bi-fonts fs-1 text-success"></i>
                            <div class="fw-bold mt-2">Text Spacing Override</div>
                            <span class="badge bg-secondary">WCAG 1.4.12</span>
                        </div>
                        <h6 class="fw-bold">Forced Spacing Side-by-Side</h6>
                        <p class="small text-secondary mb-0">Injects mandated line height and letter spacing stylesheets to identify text overlap and clipped content containers.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="feature-card p-3 h-100">
                        <div class="p-4 bg-body-tertiary rounded-3 text-center mb-3">
                            <i class="bi bi-bounding-box-circles fs-1 text-warning"></i>
                            <div class="fw-bold mt-2">Non-Text Contrast</div>
                            <span class="badge bg-secondary">WCAG 1.4.11</span>
                        </div>
                        <h6 class="fw-bold">Bounding Box Highlight</h6>
                        <p class="small text-secondary mb-0">Highlights exact UI component boundaries (button borders, input states, toggles) failing the 3:1 graphical contrast ratio.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="py-5 bg-body border-top mt-auto">
        <div class="container-xl text-center text-md-start">
            <div class="row align-items-center">
                <div class="col-md-6 mb-3 mb-md-0">
                    <div class="d-flex align-items-center justify-content-center justify-content-md-start gap-2 mb-2">
                        <i class="bi bi-shield-check text-primary fs-4"></i>
                        <span class="fw-bold fs-5">Site Audit</span>
                    </div>
                    <p class="small text-secondary mb-0">Self-hosted, multi-engine website accessibility & compliance auditing system.</p>
                </div>
                <div class="col-md-6 text-center text-md-end">
                    <a href="docs.php" class="btn btn-sm btn-outline-primary me-2">Documentation</a>
                    <a href="docs.php?page=08-plesk-vps-deployment-and-ops" class="btn btn-sm btn-outline-secondary">Plesk Deployment</a>
                </div>
            </div>
            <hr class="my-4 border-secondary opacity-25">
            <p class="small text-muted text-center mb-0">&copy; <?= date('Y') ?> Site Audit. Built for WCAG 2.2 Level A, AA, and AAA Compliance.</p>
        </div>
    </footer>

    <!-- Bootstrap Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/app.js"></script>
</body>
</html>
