# Site Audit

**Comprehensive accessibility, powered by eight distinct engines.**

A hybrid PHP/Node.js self-hosted tool to monitor website accessibility compliance. It uses **Axe-core** (industry standard) for high-accuracy auditing and a lightweight PHP frontend for reporting and management.

## Table of Contents
- [Features](#features)
    - [Scanning Engine (Node.js)](#scanning-engine-nodejs)
    - [User Journey Recording & Analysis](#user-journey-recording--analysis)
    - [Real-Time Monitoring](#real-time-monitoring)
    - [Discovery Crawler](#discovery-crawler)
    - [Document & Report Exporting System](#document--report-exporting-system)
    - [Target Compliance & Audit Mandates](#target-compliance--audit-mandates)
    - [Issue Categories Glossary](#issue-categories-glossary)
    - [In-Tool Remediation & Flagging](#in-tool-remediation--flagging)
    - [Advanced Scanning Logic](#advanced-scanning-logic)
    - [The Site Audit Analysis Model](#the-sevencore-analysis-model)
    - [Scoring Algorithm](#scoring-algorithm-the-composite-score)
    - [Interaction Heuristics Engine](#interaction-heuristics-engine-implemented--planned)
    - [Modular PHP Architecture](#modular-php-architecture)
    - [Administration](#administration)
- [Regression Testing](#regression-testing)
- [Branching & Release Strategy](#branching--release-strategy)
- [AI-Assisted Development](#ai-assisted-development)
- [Requirements](#requirements)
- [Installation / Deployment](#installation--deployment)
- [Background Scheduling (Cron)](#background-scheduling-cron)
- [Troubleshooting](#troubleshooting)
- [Future Roadmap](#future-roadmap)
- [Manual Testing & Visual Validation](#manual-testing--visual-validation)
- [Local Accessibility Self-Auditing & Remediation Testing](#local-accessibility-self-auditing--remediation-testing)

## Features

### Scanning Engine (Node.js)
The Node.js worker processing the queue features a modular, separation-of-concerns architecture designed for robustness and maintainability:
*   **BrowserManager**: Encapsulates all Puppeteer logic, maintaining a **Shared Browser instance** to significantly reduce memory and CPU overhead compared to per-page launches. It handles robust timeouts and navigation safeguards to prevent complex pages from stalling the queue.
*   **Crawler**: An autonomous discovery engine that finds new pages by executing JavaScript (SPA aware) and following links.
*   **StaticScanner**: Powered by **Axe-core**, it audits the DOM state exactly as users see it for static compliance (Contrast, ARIA, structure).
*   **Heuristics Engine**: Pluggable modules (`InteractionHeuristics`) that passively monitor the page for complex dynamic issues like focus loss, ghost states, and layout shifts during interactions.
*   **Content Complexity Engine**: An advanced NLP pipeline powered by `retext` and `Puppeteer` to evaluate readability, cognitive accessibility, sentiment, jargon, and language mismatches.
*   **Brand Resonance Engine**: A specialized NLP scanner (`ValuesScanner`) that identifies alignment with brand-specific keyword dictionaries. It uses thesaurus expansion and contextual fuzzy matching to evaluate how well page content resonates with defined core values.
*   **Neurodivergent Accessibility Engine**: An advanced Puppeteer scanner (`NeurodivergenceHeuristics`) that detects obstacles affecting readers with cognitive, visual, sensory, or learning impairments (e.g. justified text, absolute font sizing, click target sizes, and paste blocking).
*   **Hybrid Weighted Scoring**: Uses a sophisticated Site Audit algorithm combining Static Compliance, Heuristics, Journeys, Metadata, Content, Neurodivergent Accessibility, Brand Resonance, and Lighthouse Insights.
*   **Self-Healing Worker**: Includes a real-time heartbeat to prevent pileups, auto-reset for zombie jobs, and an auto-restart **Memory Guard** if memory exceeds 800MB.
*   **[Technical Deep Dive: Scan Lifecycle](SCAN_PATH.md)**: A detailed walkthrough of how jobs are processed from queue to completion by these engines.

*   **Standardized 3-Layer Drill-Down**: Consistent navigation and branding across all analytical engines.
    *   **Level 1: Index**: Section-wide summary and issue inventory (e.g., `/site/1/issues/`).
    *   **Level 2: Detail**: Cross-site violation depth (e.g., `/site/1/issues/CODE/`).
    *   **Level 3: Occurrence**: Specific page-level instance analysis with visual evidence, queue status estimations, last scanned timestamps, and page rescan triggers (e.g., `/site/1/issues/CODE/PAGE_ID/`).
*   **Detailed Context**:
    *   Exact HTML source code and CSS selectors.
    *   **Smart Contrast Analysis**: Visualizes foreground/background color combinations with pass/fail ratios.
    *   **Touch Target Visualizer**: Dashed 24px/44px overlays to verify WCAG 2.5.8 (Target Size).
    *   **Heading Hierarchy Map**: Visualizes the page structure to identify skipped heading levels.
    *   **Line Number Detection**: Automatically pinpoints the line number of the error.
    *   Remediation advice via Deque University links.
*   **Exportable Accessibility Statements**:
    *   **Compliance Ready**: Generates formal statements (WCAG 2.2) with dynamic placeholders for organization details.
    *   **Professional Whitepaper Theme**: Clean, typography-focused design optimized for print and high-level reporting.
    *   **Multi-Format Export**: One-click generation of **MS Word (.docx)** and **PDF** formats using native rendering engines.
    *   **Smart Structure**: Includes auto-generated Table of Contents, Executive Summaries for both Static Page Compliance and User journey analysis, and automated appendices.

### User Journey Recording & Analysis
*   **Interactive Logic**: Records and replays complex user flows (clicks, forms, navigation) to scan dynamic states.
*   **Silent Update Detection**: Monitors the page for significant content changes (text updates, new elements) following user interactions. If dynamic content appears without an appropriate `aria-live` announcement, it is flagged as a critical accessibility failure.
*   **State Integrity Verification**: Detects "Ghost States" where interactive controls (e.g., toggles) update their ARIA state (`aria-expanded`) but fail to trigger any visible change in the page content.
*   **Master-Detail Reporting**:
    *   **Dashboard**: Fast, high-level overview of the entire journey score and step breakdown.
    *   **Step Inspector**: Deep-dive into each interactions's state.
*   **Visual Debugging**:
    *   **Time-Travel Functionality**: Review screenshots and source code for every step.
    *   **Live Inspector**: Interactive "Visual" and "Source" tabs for every issue, powered by PrismJS.

### Real-Time Monitoring
*   **Live Status Dashboard**: (`/monitor.php`) A dedicated view for ops/admins to watch the system in real-time.
*   **System Resource Tracking**: Watch **Load Average**, **System Memory**, and total **Node/Chrome processes** directly from the dashboard.
*   **Worker State**: See if the background worker is IDLE, PROCESSING, or OFFLINE with heartbeat detection.
*   **Live Logs**: Stream the last 20 lines of the application and worker logs directly in the browser.
*   **Queue Health**: Visual indicators for pending jobs and average scan times.
*   **Crawler Control**: Manually trigger the discovery crawler and watch its progress via the output stream.
*   **Emergency Pruning**: One-click tool to kill orphaned Chrome processes and free system resources.

### Discovery Crawler
For sites without a standardized `sitemap.xml`, the system includes a **Discovery Crawler** that autonomously builds the page list.

*   **Behavior**:
    *   Starts at the configured Base URL.
    *   Follows all internal links (same domain) using a Breadth-First strategy.
    *   Respects `robots.txt` rules and `crawl_throttle` settings.
    *   Executes JavaScript to find links injected by client-side frameworks (SPA aware).
    *   **Smart Sitemap Fallback**: Falls back to an autonomous Puppeteer crawler to discover pages when XML sitemap parser formats fail.
*   **Configuration**:
    *   **Max Pages**: Limits the crawl depth (Default: 100).
    *   **Throttle**: Delays between requests to prevent server overload (Default: 2000ms).
    *   **Mode**: Toggle between "Sitemap" and "Crawl" in the Site Settings.
*   **Trigger**: Automatically runs during the import phase if "Crawl" mode is enabled, or can be manually triggered via the CLI or Monitor dashboard.

### Document & Report Exporting System
Site Audit features an asynchronous, enterprise-grade document export and reporting engine capable of transforming complex multi-engine accessibility audits into executive whitepapers, technical developer backlogs, and legal compliance declarations.

```
┌───────────────────────────┐      ┌───────────────────────────┐
│  Web UI / Export Wizard   │ ───► │   export_jobs DB Queue    │
└───────────────────────────┘      └─────────────┬─────────────┘
                                                 │
                                                 ▼
                                   ┌───────────────────────────┐
                                   │  worker/export_worker.js  │
                                   └─────────────┬─────────────┘
                                                 │
                   ┌─────────────────────────────┴─────────────────────────────┐
                   ▼                                                           ▼
    ┌──────────────────────────────┐                            ┌──────────────────────────────┐
    │     bin/render_report.php    │                            │     worker/export_pdf.js     │
    │   (PHPWord / HTML / MD / CSV)│                            │    (Headless Chrome PDF)     │
    └──────────────────────────────┘                            └──────────────────────────────┘
```

#### 1. Core Report Orientations
The system supports four distinct report orientations tailored to different organizational stakeholders:

*   **Executive Overview Report** (`report_overview.docx` / PDF / HTML / MD):
    *   **Audience**: Executive leadership, product owners, and non-technical stakeholders.
    *   **Content**: High-level Site Audit health score, composite score breakdown, target WCAG compliance summary (Level A, AA, AAA), radar chart distribution, and high-impact systemic priority issues.
*   **Engine Technical Audit Report** (`report_engine.docx` / PDF / HTML / MD):
    *   **Audience**: Technical leads, QA engineers, and accessibility specialists.
    *   **Content**: Deep-dive findings organized across the 8 scanning engines (Static, Heuristic, Journey, Metadata, Content Complexity, Brand Resonance, Neurodivergence, Lighthouse). Includes remediation dictionary advice, code context, and "Top Affected Pages" tables.
*   **Page & Journey Developer Inventory** (`report_page.docx` / PDF / HTML / MD):
    *   **Audience**: Frontend engineers and remediation developers.
    *   **Content**: Granular, URL-by-URL and user-flow breakdown of every discovered violation. Contains exact DOM context, CSS selectors, line numbers, impact levels, and step-by-step fix guides.
*   **Formal Accessibility Statement** (WCAG 2.2 Compliant):
    *   **Audience**: Public compliance, procurement, and legal auditing.
    *   **Content**: Standardized public accessibility declaration with organization details, automated conformance level assessment, known non-compliance disclosures, alternative format contact links, and formal feedback mechanisms.

#### 2. Supported Export Formats
| Format | Engine / Technology | Description & Capabilities |
| :--- | :--- | :--- |
| **MS Word (`.docx`)** | **PHPWord** (Native) | Native document builder preserving corporate typography, automated Tables of Contents, header/footer page numbers, and custom XML block looping. |
| **PDF (`.pdf`)** | **Puppeteer / Headless Chrome** | High-fidelity print rendering with CSS `@media print` pagination, zero-layout-shift charts, and running headers. |
| **Standalone HTML (`.html`)** | **TemplateRenderer** | Self-contained, responsive single-file whitepapers with embedded styles for offline presentation. |
| **Markdown (`.md`)** | **TemplateRenderer** | Clean, GitHub-flavored markdown documentation ideal for committing audit findings directly into engineering wikis or repos. |
| **CSV Spreadsheet (`.csv`)** | **ExportRepository** | Raw tabular export of pages, scores, violation counts, and issue metadata for importing into Jira, Linear, or Excel. |
| **AI Prompt Export (`.json`/Modal)** | **PromptExportService** | Structured diagnostic prompt ready to copy-paste into AI coding assistants (Antigravity, Claude, ChatGPT, Cursor) with full DOM snippet context and fix rules. |

#### 3. Native Word Template Engine
Rather than converting HTML to Word (which often breaks table layouts and styles), Site Audit uses a native template cloning engine.

*   **Template Files**: Located in `templates/` (e.g. `templates/report_overview.docx`, `templates/report_engine.docx`, `templates/report_page.docx`).
*   **Block Tokens**: Supports repeating loops such as `${ENGINE_BLOCK}`, `${PAGE_BLOCK}`, `${EI_BLOCK}`, `${EIP_BLOCK}`, `${JOURNEY_BLOCK}`, and `${PV_BLOCK}`.
*   **Template Customization**: For comprehensive instructions on customizing fonts, tables, callout boxes, and dynamic row cloning in Microsoft Word, refer to the **[Word Template Guide](DOCX_TEMPLATE_GUIDE.md)**.

#### 4. Asynchronous Queue Architecture & Memory Safety
*   **Decoupled Processing**: Export requests are queued into the `export_jobs` table via `/api/export_audit.php` or `/api/export_statement.php`. The queue is monitored by `worker/export_worker.js`, ensuring long-running document renders never block active website scans.
*   **Memory Guards & Health Checks**: The worker inspects available system memory before initiating large multi-page reports to prevent OOM termination on resource-constrained servers.
*   **Indexed Data Aggregation**: Backed by optimized database indexes on `issues`, `pages`, and `page_stats` tables, allowing thousands of page violations to aggregate in seconds.

#### 5. Interactive UI & Live Monitoring
*   **Export Wizard** (`/site/{id}/export_wizard/`): A guided modal interface allowing users to choose report orientation, format, and target parameters in one click.
*   **Live Toast Notifications** (`public/js/export_manager.js`): Background polling automatically notifies users with a download prompt once document rendering completes.
*   **Export Monitor** (`/monitor/exports.php`): Ops dashboard displaying worker pool health, active jobs, queue depth, execution times, and downloadable artifact histories.

#### 6. CLI Execution & Cron Automation
**Direct CLI Rendering:**
You can render any queued job directly from the terminal for testing or scheduled batch pipelines:
```bash
php bin/render_report.php --job_id=<JOB_ID> --output=/path/to/output.docx
```

**Export Worker Cron Setup:**
Schedule `export_worker.js` to run frequently (every 1-5 minutes):
```bash
/path/to/node /path/to/project/worker/export_worker.js >> /path/to/project/logs/cron-export.log 2>&1
```

### Target Compliance & Audit Mandates
The system is designed to audit against specific legal mandates while simultaneously tracking overall accessibility "Excellence".

*   **WCAG 2.2 Baseline**: The application is standardized to **WCAG 2.2** as the minimum required version. Legacy 2.0 and 2.1 options remain compatible but 2.2 is the recommended audit baseline.
*   **Custom Compliance Levels**: Sites can be configured to target **Level A**, **Level AA** (Standard), or **Level AAA** (Optimal).
*   **Dynamic Visual Highlighting**: The dashboard automatically dims ("lowlights") issues that fall outside the current audit scope, allowing teams to focus on their primary legal requirements first.

### Issue Categories Glossary

Site Audit classifies discovered issues into several core categories. These categories reflect both established standards (like WCAG) and our own custom interaction and journey heuristics.

| Category | Source | Description |
| :--- | :--- | :--- |
| **Level A** | Static & Heuristic | Critical accessibility barriers that prevent many assistive technology users from accessing content. |
| **Level AA** | Static & Heuristic | Significant barriers that impact usability. Standard compliance target for most modern web applications. |
| **Level AAA** | Static | The highest standard of accessibility. Excellent enhancements for cognitive and sensory limitations. |
| **Best Practice** | Static | Recommendations that go beyond strict WCAG conformance but significantly improve the user experience. |
| **Section 508** | Static | Rules specifically mapped to US Federal Government accessibility requirements. |
| **Needs Review** | Static | Issues where automated tools cannot definitively determine pass/fail (e.g. contrast with background gradients). Requires human validation. |
| **Visual Stability** | Heuristic Engine | Identifies unexpected visual movement (Cumulative Layout Shift) when content updates synchronously without warning, which can disorient users. |
| **Interaction Problem** | Heuristic Engine | Covers issues like focus management failures, keyboard traps, unstoppable motion, vanishing content, and ARIA state mismatches. |
| **Journey Error** | User Journeys | Logged when the scanner is entirely blocked from progressing (e.g., unable to find an expected button). Indicates severe functional blockers. |
| **Brand Resonance** | Brand Values | Contextual matches found against defined brand value dictionaries. Uses NLP to identify alignment even with non-exact keyword matches. |

### In-Tool Remediation & Flagging

Maintains clean, actionable reports by allowing practitioners to flag issues that cannot or should not be fixed, without deleting the historical data.

*   **Stable Hashing Architecture**: Every issue is assigned a unique **SHA-256 fingerprint** based on its Violation Code, CSS Selector, and Normalized HTML Context. Decisions remain "pinned" to the element even if the page content shifts or the scanner re-crawls the site.
*   **Hierarchical Decision Scoping**:
    *   **Instance**: Flags one specific element on one specific page.
    *   **Page**: Flags all occurrences of an issue type on a specific page.
    *   **Site-wide (Global)**: Flags systemic issues (e.g., third-party widgets) across the entire domain.
*   **User Experience (UX) Flow**:
    *   **Justification Log**: Practitioners can record the rationale for every decision (e.g., "Accepted risk: Legacy widget slated for replacement Q3") to maintain an audit trail.
    *   **Scoring Integrity**: Remediated items are automatically excluded from Weighted Scores and "To-Do" counts. The UI maintains transparency by showing both the "Raw Score" and the "Target Score".
    *   **Audit Trail**: A dedicated "Remediated & Ignored" log allows compliance officers to review and revoke decisions.
*   **Status Types**: Supports `False Positive`, `Won't Fix`, `Misidentified`, `Needs Review`, and `Third-Party Issue`.
*   **Centralized Remediation Dictionary**:
    *   **Unified Support**: A central registry (`config/remediation_dictionary.json`) provides technical descriptions and fix advice for all engines (Static, Heuristic, Metadata, and Content).
    *   **Failure Examples**: Integrated links to real-world "Compliance Failure Examples" (e.g., via `inaccessible.andrewwestley.co.uk`) to help developers visualize the triggers for specific violations.
    *   **Structured References**: Includes direct links to WCAG Success Criteria and Deque University for in-depth technical guidance.

### Advanced Scanning Logic

#### Interactive Interactivity Metrics
The tool calculates a comprehensive **Interactivity Score** to prioritize pages that require deeper testing.
*   **Universal Support**: Metrics are collected across all scan types, including standard Puppeteer scans, **User Journeys**, and **JSDOM fallbacks**.
*   **Advanced Detection**: Identifies interactive potential by analyzing buttons (including Bootstrap `.btn` classes), inputs, ARIA states, and complex event handlers (React, Vue, HTMX).
*   **Discovery Gate**: The score acts as a threshold for the **Passive Explorer**, focusing autonomous discovery on highly interactive applications while remaining efficient on static content.
*   **Manual Override**: 
    *   **UI**: Enable the **"Always Force Passive Explorer"** toggle on any Page Report to ensure exploratory scanning runs during the next manual scan.
    *   **Automation**: Set `options.forcePassive = true` in API calls to manually trigger the explorer via custom scripts.

#### Smart Issue Deduplication
To prevent "alert fatigue" during user journeys, the scanner employs sophisticated deduplication:
*   **Contextual Fingerprinting**: Issues are hashed by rule, selector, and DOM context.
*   **Signature Awareness**: If a user action (like a click) doesn't change the page structure (e.g., a tab switch), repeating issues are automatically suppressed.
*   **Global vs Page Scope**: Systemic issues (like header errors) are identified and can be addressed site-wide.

### The Site Audit Analysis Model

The tool employs an eight-engine approach to ensure comprehensive coverage, combining static code analysis, dynamic behavioral testing, exploratory discovery, cognitive language analysis, neurodivergent compliance, and brand value resonance.

#### 1. Static Page Compliance (Breadth)
*   **Method**: Crawls public pages and parses the DOM state.
*   **Technique**: Uses `axe-core` for rule-based testing (HTML, ARIA, Contrast) and **Passive Heuristics** (Layout Shift, Auto-playing Motion, Ghost Modals).
*   **Coverage**: 100% of discovered pages.
*   **Goal**: Ensure the technical foundation is accessible.

#### 2. User Journey Analysis (Depth)
*   **Method**: Replays scripted, linear user flows (e.g., "Login -> Add to Cart -> Checkout").
*   **Technique**: Monitors interactions for defects (Focus Loss, silent updates, trapping) and **Memory Burden** (ensuring past user input is visible).
*   **Coverage**: Critical business paths.
*   **Goal**: Verify that key tasks can be completed by assistive technology users without cognitive overload.

#### 3. Heuristic Discovery (Exploratory)
*   **Method**: **Passive Heuristics & Explorer** - Systematic and automated exploration of page interactions.
*   **Technique**: The scanner identifies interactive elements (buttons, tabs, inputs) and triggers dynamic states to find issues that static analysis misses and linear journeys might overlook. 
*   **Passive Coverage**: Automatically checks for visual and focus defects (e.g., focus occlusion) during every static scan.
*   **Goal**: Find "unknown unknowns" like focus traps in non-critical widgets or logic errors in complex applications.

#### 4. Lighthouse Performance & SEO (Insight)
*   **Method**: Integrated Google Lighthouse auditing.
*   **Goal**: Benchmark page load speed, SEO readiness, and general web vitals as a complement to accessibility.

#### 5. Social & Metadata (Context)
*   **Method**: Advanced validation of Open Graph, Twitter Cards, Schema markup (JSON-LD), and SEO metadata.
*   **Technique**: Scans for 12+ critical factors including canonical URL consistency, absolute URL enforcement for social media images, accessibility (`og:image:alt`), valid Twitter card types, robots visibility (`noindex`), and branding components (favicons, mobile touch icons, and web manifests).
*   **Goal**: Ensure the page is represented clearly, securely, and accessibly when shared on social platforms or discovered by search engines.

#### 6. Content Complexity Analysis (Language)
*   **Method**: Extracts readable text exclusively from prose-heavy semantic elements (e.g., `<p>`, `<h1>`-`<h6>`, `<li>`, `<blockquote>`), aggressively filtering out UI microcopy (buttons, tooltips, form labels) and boilerplate navigation.
*   **Technique**: Integrates an advanced NLP pipeline utilizing the `retext` ecosystem (the industry standard for static language analysis), `franc`, and `flesch-kincaid`.
*   **Coverage**: 100% of discovered page content.
*   **Goal**: Calculate readability (Grade Level), detect unexpanded jargon, flag insensitive or profane language, ensure accurate `lang` attributes, and output keyword and sentiment metadata for cognitive accessibility adherence (WCAG 3.1.2, 3.1.3, 3.1.4, 3.1.5).

#### 7. Brand Value Resonance (Alignment)
*   **Method**: Specialized NLP pipeline (`ValuesScanner`) matching content against defined brand value dictionaries.
*   **Technique**: Uses `retext-values` with thesaurus expansion to find both exact and contextual matches (e.g., matching "Human Warmth" via terms like "Empathy" or "Connection").
*   **Goal**: Quantify how well the site's copy reflects the organization's core values, providing a percentage-based resonance score.

#### 8. Neurodivergent Accessibility (Impairments)
*   **Method**: Evaluates visual stability, sizing restrictions, and functional predictability.
*   **Technique**: Detects layout justification, inline absolute typography, viewport scale restrictions, rapid animation frequencies, form paste restrictions, small touch zones, and readability word counts.
*   **Coverage**: 100% of scanned pages.
*   **Goal**: Ensure visual comfort and low cognitive stress for users with learning or cognitive differences.

### Scoring Algorithm (The "Composite Score")

The final score is a weighted average of the Site Audit engines, providing a holistic view of site health:
- **Static Compliance (20%)**: Baseline technical accessibility and WCAG 2.2 criteria.
- **Interactive Heuristics (10%)**: Dynamic UX behaviors and focus management.
- **User Journeys (15%)**: Completion of critical business flows.
- **Metadata & Social (10%)**: External representation and SEO.
- **Content Quality (15%)**: Readability, cognitive load, and language accuracy.
- **Neurodivergent Accessibility (10%)**: Readability, predictability, and visual comfort.
- **Brand Resonance (10%)**: Alignment with predefined core values.
- **Lighthouse Insights (10%)**: Performance and general web vitals.

#### 1. Component Scoring (Smart Density)
Both Static and Interactive analyses produce a score (0-100) based on three factors:
1.  **Issue Density (60%)**: Measures how "clean" the code is.
    *   **Smart Weighting**: `Unique Issues` (Violation Types) count for **80%** of the penalty density, while `Total Instances` count for only **20%**.
    *   *Result*: Fixing a single template error (that appears on 1,000 pages) substantially improves the score, accurately reflecting the ease of remediation.
2.  **Criteria Breadth (20%)**: Measures the "scope" of failure.
    *   Penalizes the score based on the percentage of total WCAG Success Criteria failed. A site failing 20 different criteria scores worse than a site failing just one repeated criterion.
3.  **Excellence (20%)**: Bonus points for adherence to WCAG AAA and Best Practices.

### Interaction Heuristics Engine (Implemented & Planned)

The scanner's journey and monkey testing logic uses a modular "Plugin" system to validate user experience. These heuristics run **passively** during static scans and **actively** during journey/monkey scans.

#### Currently Implemented:

1.  **Focus Visibility (WCAG 2.4.7)**
    *   **Logic**: Checks computed styles of the active element.
    *   **Detection**: Flags controls with `outline: none` and no alternative `box-shadow` indicator.

2.  **Focus Management (WCAG 2.4.3)**
    *   **Logic**: Monitors `document.activeElement` after every click/type interaction.
    *   **Detection**: Flags an error if focus is unexpectedly reset to the document `<body>`.

3.  **Silent Status Updates (WCAG 4.1.3)**
    *   **Logic**: Uses a `MutationObserver` to track meaningful DOM changes following a user trigger.
    *   **Detection**: Flags significant content changes without a corresponding `aria-live` region announcement.

4.  **State Integrity Verification (WCAG 4.1.2)**
    *   **Logic**: Correlates ARIA attribute changes (e.g., `aria-expanded`) with visual DOM mutations.
    *   **Detection**: Flags "Ghost States" where a screen reader is told a widget opened, but no visual change occurred.

5.  **Keyboard Trap Detection (WCAG 2.1.2)**
    *   **Logic**: Tracks the history of focused elements during navigation.
    *   **Detection**: Identifies cyclic focus loops (e.g., A -> B -> A -> B) that prevent escape.

6.  **Layout Shift Analysis (CLS)**
    *   **Logic**: Uses a `PerformanceObserver` to capture `layout-shift` entries.
    *   **Detection**: Flags unexpected shifts that occur > 500ms after an interaction.

7.  **Ghost Modal Detection (User Hostile Pattern)**
    *   **Logic**: Checks for dialogs that overlay content but fail to trap focus.
    *   **Detection**: Flags modals that allow background interaction.

8.  **Unstoppable Motion (WCAG 2.2.2)**
    *   **Logic**: Detects continuous visual mutations without user interaction.
    *   **Detection**: Flags auto-playing carousels or animations > 5 seconds.

9.  **Vanishing Content (WCAG 2.2)**
    *   **Logic**: Monitors content that appears and disappears automatically within a configurable window (standard: 5 seconds).
    *   **Detection**: Uses a rolling history of visual mutations and interaction logs to identify auto-hiding toasts, alerts, or messages that vanish too quickly for users to read or interact with.

10. **Focus Occlusion (WCAG 2.4.11)**
    *   **Logic**: Checks if the focused element is physically obscured by sticky headers, footers, or cookie banners.
    *   **Detection**: Flags controls that are hidden behind other elements when focused.

11. **Color Dependency (WCAG 1.4.1)**: Analysis of DOM and styles to detect potential color-coded information.
12. **Pointer Gestures (WCAG 2.5.1)**: Detection of complex touch handlers (drag/pinch) without click alternatives.
13. **Motion Actuation (WCAG 2.5.4)**: Detection of device motion listeners (shake/tilt).
14. **Timed Session Expiry (WCAG 2.2.1)**: Monitoring for meta-refresh or JS timers without extension options.
15. **Visual-Only CAPTCHA (WCAG 1.1.1)**: Identification of image-based CAPTCHAs lacking audio/text alternatives.
16. **Memory Burden (WCAG 3.3.7)**: Verification that previously entered form data during a user journey is not lost or required to be recalled.
17. **Overwhelming Visuals (WCAG 2.2.2)**: Detection of uncontrollable autoplay media and CSS animations lacking `prefers-reduced-motion` fallbacks.

### Modular PHP Architecture

The backend code has been refactored into a modular service-oriented architecture to ensure maintainability and testability.

#### 1. Repository Layer (`src/`)
*   **`ReportRepository.php` (Facade)**: The main entry point for data access. It acts as a Facade, delegating requests to specialized repositories.
*   **`StatsRepository.php`**: Manages numerical data, snapshots, history, and live score calculations.
*   **`ViolationRepository.php`**: Handles checking, filtering, and mapping of accessibility violations (Issues).
*   **`PageRepository.php`**: Manages Page and Journey entities, including run status and queues.
*   **`ScoringService.php`**: Pure logic class for calculating the composite accessibility score. It contains no database dependencies, allowing for isolated unit testing of the scoring algorithm.

#### 2. Controller Layer (`public/`)
*   **`site.php`**: A thin controller that routes requests, handles actions (like Rescans), and renders views.
*   **Views (`public/views/`)**:
    *   `site_issues.php`: Static analysis results.
    *   `site_journeys.php`: Interactive journey results.
    *   `site_pages.php`: List of scanned pages.
    *   `section_header.php`: Unified branding and navigation component.
    *   `issue_occurrence_view.php`: Shared engine for high-fidelity instance reporting.

This separation ensures that business logic (Scoring), data access (Repositories), and presentation (Views) are decoupled.

### Administration
*   **Secure Authentication**:
    *   Multi-user support with hashed passwords.
    *   "Stay Logged In" functionality.
*   **Maintenance Tools** (in Admin UI):
    *   **Test Worker**: Debug Node.js startup issues directly from the browser.
    *   **Re-Install Dependencies**: Fix "Invalid ELF Header" errors caused by OS mismatches.
    *   **Migrate DB**: Safely update database schema without data loss.
    *   **Scan Performance**: Analyze historical scans and check scheduler efficiency using trend charts.
    *   **Scanner Configuration**:
        *   **Cookie Consent**: Define a CSS selector (e.g., `#accept-cookies`) to automatically click cookie banners before scanning.
            *   **Built-in Support**: The scanner automatically detects and hides banners from:
                *   **Silktide**
                *   **Cookiebot**
                *   **OneTrust**
                *   **Cookie Consent (Osano)**
                *   **Quantcast Choice**
                *   **Generic** implementations (using `#cookie-consent`, `.cookie-banner`, `[aria-label="cookie"]`, etc.)
        *   **Extra CSS**: Inject custom CSS to hide sticky headers, chatbots, or overlays that might block accessibility checks.

    *   **Remediation Management**:
        *   **Dictionary Admin**: (`/admin/remediation/index.php`) A searchable interface to manage the 180+ accessibility rules, descriptions, and reference links across all scanning engines.
        *   **Rich Text Editor**: Update technical guidance and remediation steps directly via the UI, with support for formatted code blocks and internal/external references.

    *   **Journey-Specific Overrides**:
        *   **Default**: Uses the site-wide Cookie Consent settings (clicks "Accept").
        *   **Force Hide**: Injects CSS to aggressively hide known cookie banner elements (useful for "Ghost Modal" issues).
        *   **Force Hide**: Injects CSS to aggressively hide known cookie banner elements (useful for "Ghost Modal" issues).
        *   **Leave Visible**: Does nothing (useful if you want to test the banner itself).
    *   **Log Management**:
        *   **Log Rotation**: Automatically rotates log files (to `.bak`) when they exceed a configurable size limit (Default: 5MB), ensuring server disk space is protected.
    *   **System Resource Monitoring**: 
        *   **Real-time Stats**: Watch CPU Load, Memory usage, and process counts from the Monitor dashboard.
        *   **Chrome Pruning**: Manually kill orphaned browser instances if they accumulate during server crashes.

### Regression Testing
Site Audit includes a comprehensive automated regression test suite covering the entire stack.

*   **PHP (Backend)**: PHPUnit 11 for isolation and integration testing of repositories and services.
*   **Node.js (Worker)**: Vitest for fast heuristic and engine logic validation.
*   **End-to-End (E2E)**: Playwright for full-browser user journey and accessibility testing.
*   **Test Database**: Automated SQLite integration testing with clean schema resets.

For detailed setup and usage instructions, see **[TESTING.md](TESTING.md)**.

## Branching & Release Strategy

To ensure stability across production deployments and maintain clear release versioning for public and private instances, all development follows this standard:

```
┌─────────────────────────────────────────────────────────────────┐
│                      main (Production Stable)                   │
│         (Always passing tests, deployed to Plesk VPS)           │
└───────┬─────────────────────────────────────────────────▲───────┘
        │                                                 │
        ▼ (Branch for new work)                           │ (Merge / PR)
┌───────────────────────────────┐                 ┌───────┴───────────────┐
│   feature/<feature-name>      │                 │    fix/<bug-name>     │
│  (e.g. feature/coga-engine)   │                 │  (e.g. fix/ssrf-auth) │
└───────────────────────────────┘                 └───────────────────────┘
```

### 1. Branching Conventions
*   **`main`**: Always releasable, stable, and covered by automated test suites.
*   **`feature/<name>`**: Dedicated branches for new scanning engines, export templates, and UI components.
*   **`fix/<name>`**: Dedicated branches for bug fixes, security patches, and edge-case handling.

### 2. Semantic Versioning (`vMAJOR.MINOR.PATCH`)
*   **`MAJOR`** (e.g. `v2.0.0`): Breaking database schema changes, major engine overhauls, or breaking API refactors.
*   **`MINOR`** (e.g. `v1.3.0`): New scanning engines, export formats, or major UI views.
*   **`PATCH`** (e.g. `v1.2.1`): Security hardenings, bug fixes, and documentation updates.

### 3. Release Process & Documentation Synchronization
1.  **Run Test Suites**: Confirm 100% pass on PHPUnit (`composer test`) and Vitest/Playwright (`npm test`).
2.  **Documentation Discipline**: Every feature or UI change must be updated in both `ReadMe.md` and the **[Brochureware Sister Site](docs-site/)**.
3.  **Tag Release**: Create an annotated tag:
    ```bash
    git tag -a v1.2.0 -m "Release v1.2.0: Multi-format report export & visualizers"
    git push origin v1.2.0
    ```

## AI-Assisted Development
This project uses **[Antigravity](https://gemini.google.com/antigravity)** or other AI coding assistants. 

To ensure the AI understands the critical infrastructure (Local vs Production), we maintain an **`.agentrules`** file in the root directory. 
- **Guideline**: Always tell your AI assistant to *"read .agentrules and ReadMe.md"* before starting a task to prevent local database corruption or incorrect deployment suggestions.

## Requirements

- **PHP 7.4 or 8.x** (with `pdo_sqlite` extension).
- **Node.js 16+** (on the same server).
- **Write Access** to `db/` and `logs/` folders.

## Installation / Deployment

### 1. File Setup
1.  **Upload** the repository to your web server (e.g., `public_html`).
    *   **CRITICAL**: Do **NOT** upload the `node_modules/` folder. It must be built on the server.
2.  Ensure `db/` and `logs/` directories are **writable** (755 or 777 permissions).

### 2. Database Initialization
1.  Navigate to `/` in your browser.
2.  If the database is missing, you will be redirected to the **Migration** tool.
3.  Click **"Run Migrations"** to create the database and tables.
    *   **Note**: The `db/schema.sql` file contains the latest aggregated database structure for fresh installs.
    *   **Updates**: Incremental update scripts are stored in `db/updates/` and can be run via the **Admin -> Maintenance** panel to upgrade existing installations.
4.  A default admin user will be created:
    *   **Username**: `admin`
    *   **Password**: `password` (Change this immediately in Admin -> Access Control!)

### 3. Worker Setup
The Node.js worker runs in the background to process scans.
1.  **Install Dependencies**:
    *   Go to **Admin -> Maintenance** and click **"Re-Install Node Dependencies"**.
    *   (Or run `npm install` in the root directory via SSH).
2.  **Verify Worker**:
    *   Go to **Admin -> Maintenance** and click **"Test Worker Configuration"**.
    *   Ensure it says "Syntax: OK" and connects to the DB.

#### Worker Concurrency & Multi-Instance Support
The system is designed for high-throughput concurrency. While a single cron job launches one worker, you can run multiple instances simultaneously to process the queue faster. 

- **Manual Spawning**: Use the **"Spawn Worker"** button on the [Monitor Dashboard](/monitor/) to launch additional instances instantly.
- **Concurrency Limit**: Managed in **Admin -> Workers**. The system will automatically prevent more than the configured number of instances from claiming slots.
- **Auto-Recycling**: Workers are designed to process a batch of jobs (Default: 10) and then exit gracefully to prevent memory leaks. Cron jobs will pick up the next batch.

## Background Scheduling (Cron)

Set up a **Cron Job** (Linux) or **Scheduled Task** (Plesk) to run the worker **every 10 minutes**. The worker handles batch processing efficiently and avoids overlapping runs.

### Visual 24/7 Scheduler
Each site can be configured with a specific scan frequency and preferred time.
*   **Frequencies**: Support for `Hourly`, `Nightly (Daily)`, `Weekly`, and `Continuous (Every CRON)`.
*   **Heatmap Visualization**: An interactive 24/7 grid helps admins identify scheduling conflicts and optimize resource usage across multiple sites.
*   **Conflict Detection**: Real-time indicators show how many jobs are already scheduled in a specific slot.

**Scanner Worker (Queue & Schedules):**
Run every 10-15 minutes. The application automatically manages detailed logs in `logs/worker.log`. We redirect shell output to `cron-scanner.log` to catch startup errors.
```bash
/path/to/node /path/to/project/worker/index.js >> /path/to/project/logs/cron-scanner.log 2>&1
```

**Export Worker (Report Generation):**
Run every 1-5 minutes. Application logs are stored in `logs/worker-exporter-X.log`.
```bash
/path/to/node /path/to/project/worker/export_worker.js >> /path/to/project/logs/cron-export.log 2>&1
```

> [!TIP]
> **Why two log files?** The application uses an internal `Logger` class to create structured, rotated logs in the `logs/` directory. The shell redirection (`>>`) in your cron job is a "safety net" that catches system-level errors (like "Node not found") that occur before the application can even start its own logger.

*Example (Plesk):*
*   **Scanner**: `/opt/plesk/node/24/bin/node /var/www/vhosts/example.com/httpdocs/worker/index.js` (Redirect to `logs/cron-scanner.log`)
*   **Exporter**: `/opt/plesk/node/24/bin/node /var/www/vhosts/example.com/httpdocs/worker/export_worker.js` (Redirect to `logs/cron-export.log`)

## Troubleshooting

### Worker Not Starting?
*   Check **Admin -> Maintenance -> Test Worker**.
*   If you see `Invalid ELF Header`, you uploaded Windows `node_modules` to Linux. Click **"Re-Install Node Dependencies"**.
*   If logs are empty, check file permissions on `logs/worker.log`.

### Pages Stuck in "Processing"?
*   The worker automatically cleans these up on its next restart. Just wait for the next Cron run (or click "Test Worker" to force a run).

### Database Errors?
*   Go to **Admin -> Maintenance -> Verify DB Schema**.
*   Run **"Run Migrations"** to add any missing columns.

### Debugging Journeys
The project includes a standalone script to test and debug user journeys without running the full worker fleet.

**Usage:**
1.  **Prepare Input**: Create a JSON file (e.g., `debug_input.json`) with the journey steps you want to test.
    ```json
    {
        "title": "My Test Journey",
        "steps": [
             { "type": "navigate", "url": "https://example.com" },
             { "type": "click", "target": "main", "selectors": [["#submit"]] }
        ]
    }
    ```
2.  **Run Script**:
    ```bash
    node worker/debug_journey.js
    ```
    *   By default, it looks for `worker/debug_input.json`.
    *   It mimics the full scanning process, including the `interaction-observer` and providing detailed logs to the console or `worker/output.txt`.
    *   Useful for verifying selector logic, cookie consent handling, and event capture (clicks/submits) in a controlled environment.

## Future Roadmap

The following features are planned for future releases. Items are prioritized by technical feasibility and impact.

### Phase 4: Cognitive & Pattern Analysis
 *(Note: Most User Hostile Patterns and Cognitive heuristics such as Memory Burden and Overwhelming Visuals have now been implemented. See "Currently Implemented" above.)*

2.  **Cognitive Checks (Remaining)**:
    *   **Dragging Movements (WCAG 2.5.7)**: Identify interfaces requiring path-based gestures.
    *   **Accessible Authentication (WCAG 3.3.8)**: Identify logic puzzles or memory-based requirements in login forms.
    *   **Consistent Navigation (WCAG 3.2.3)**: Compare header/footer structure across multiple journey steps.

### Phase 5: Reporting Intelligence
1.  **Compliance Metrics Visualization**:
    *   **Goal**: Provide clear visibility of WCAG compliance levels (A, AA, AAA).
    *   **Implementation**: 
        *   Visualise the percentage of criteria met for each level in the report header.
        *   Include this data in the Accessibility Statement export.

### Planned Crawler Features
1.  **Deep Crawl (Authenticated Static Scan)**:
    *   **Mechanic**: Merge "hidden" pages (Dashboard, Settings) into the global Site Score by using a "Login Journey" to pre-authenticate the crawler.
2.  **Broken Link Checker**:
    *   Report 404s found during static crawls.
3.  **PDF Scanning**:
    *   Basic accessibility tag analysis for PDF documents.

## Manual Testing & Visual Validation

The tool now includes specific visualizers to assist with manual confirmation of WCAG 2.2 criteria:

### 1. Reflow (WCAG 1.4.10)
*   **What it does**: The scanner captures a dedicated screenshot at **320px width**.
*   **How to test**: Open any "Reflow" issue in the report. Look for the **"Reflow Verification (320px Viewport)"** card.
*   **Pass Condition**: Content should stack vertically.
*   **Fail Condition**: If you see horizontal scrollbars or cut-off content, the page fails.

### 2. Text Spacing (WCAG 1.4.12)
*   **What it does**: The scanner injects a custom stylesheet enforcing WCAG-mandated line height, letter spacing, and paragraph spacing.
*   **How to test**: Open a "Text Spacing" issue. Compare the **"Before (Standard)"** and **"After (Forced Spacing)"** screenshots side-by-side.
*   **Fail Condition**: If text in the "After" image overlaps, is cut off, or becomes unreadable, the component fails.

### 3. Non-Text Contrast (WCAG 1.4.11)
*   **What it does**: The scanner records the bounding box of failing elements.
*   **How to test**: Look for the **"Element Highlight"** card working in tandem with the "Visual Preview". A red box will verify exactly which button or input border is failing contrast requirements.

> [!NOTE]
> **Modular Code Testing**: The visualization components (Reflow, Spacing, Highlight) share a common backend in `public/includes/issue_card_visuals.php`. When updating these visualizations, please ensure you verify both **Static Page Reports** (`issue_details.php`) and **Journey Step Reports** (`journey_step.php`) to prevent regressions in either view.

## Local Accessibility Self-Auditing & Remediation Testing

Site Audit includes an autonomous, standalone self-auditing suite (`scripts/audit_self.js`) that audits the application's own UI across static (Axe), COGA/neurodivergence, and interaction heuristics engines without risk of recursive crawler loops or database worker contention.

### 🌟 Key Capabilities
* **Prioritized Standard Mapping**: Automatically maps findings to standard criteria with high-priority weighting for **WCAG 2.2 Level AA**.
* **Matrix of 11 Core UI Views**: Evaluates login, dashboards, forms, logs, journey management, engine sections, issue drilldowns, and occurrence inspector views.
* **Persistent Historical Ledger**: Saves all run results into `logs/self_audit_history.json` to monitor remediation progression and verify compliance improvements over time.
* **Granular Remediation Detections**: Automatically identifies fully resolved rules (eliminated to 0), partial reductions, newly detected issues, and 100% compliant clean pages.
* **Interactive Markdown Reporting**: Automatically updates `logs/self_accessibility_report.md` with trend timelines, remediation logs, and detailed selector findings.

### 🚀 Usage

1. **Start the local development server** (if not already running):
   ```bash
   php -S localhost:8000 -t public router.php
   ```

2. **Run Full Headless Self-Audit**:
   ```bash
   npm run audit:self
   ```

3. **Inspect History & Remediation Progression Anytime**:
   ```bash
   npm run audit:history
   ```

4. **CLI Options**:
   * `--url=http://localhost:8000`: Set custom target host (default: `http://localhost:8000`).
   * `--no-headless`: Launch visible Chromium window for visual debugging.
   * `--history-view`: Print the historical progress table and remediation ledger directly.
   * `--clear-history`: Reset the historical ledger to establish a new baseline.


