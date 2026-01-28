# Accessibility Analyser

A hybrid PHP/Node.js self-hosted tool to monitor website accessibility compliance. It uses **Axe-core** (industry standard) for high-accuracy auditing and a lightweight PHP frontend for reporting and management.

## Features

### Scanning Engine (Node.js)
*   **Powered by Puppeteer**: Uses **Headless Chrome** and `axe-core` to scan pages exactly as users see them, including full support for JavaScript-rendered content (SPA/React/Vue).
*   **Hybrid Weighted Scoring**: Uses a sophisticated algorithm combining Compliance (60%), Best Practices (20%), and Excellence (20%). Critical errors (WCAG A/AA) carry heavy weight using logarithmic decay, ensuring a fair score that highlights serious issues without being skewed by minor suggestions.
*   **Self-Healing Worker**: 
    *   **Auto-Reset**: Automatically clears "zombie" jobs if the worker crashes.
    *   **Auto-Import**: Automatically discovers new pages from sitemaps before every scan.
    *   **Anti-Hang**: Includes timeouts to prevent complex pages from stalling the queue.
*   **Hybrid Architecture**: Node.js worker handles browsing/scanning; PHP handles reporting and UI.

### Dashboard & Reporting (PHP)
*   **Site-Wide Summary**: Prioritizes issues that affect multiple pages.
*   **Drill-Down**: Click violations to see affected pages; click pages to see specific code.
*   **Detailed Context**:
    *   Exact HTML source code and CSS selectors.
    *   **Smart Contrast Analysis**: Visualizes foreground/background color combinations with pass/fail ratios.
    *   **Touch Target Visualizer**: Dashed 24px/44px overlays to verify WCAG 2.5.8 (Target Size).
    *   **Heading Hierarchy Map**: Visualizes the page structure to identify skipped heading levels.
    *   **Line Number Detection**: Automatically pinpoints the line number of the error.
    *   Remediation advice via Deque University links.
*   **Exportable Accessibility Statements**:
    *   **Compliance Ready**: Generates formal statements (WCAG 2.2) with dynamic placeholders for organization details.
    *   **Print-Optimized**: Designed with CSS Print Media for perfect "Print to PDF" output.
    *   **Automated Appendices**: Builds accurate compliance checklists based on actual scan data.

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

### Analysis Types & Methodology

The tool uses two distinct analysis methods that complement each other without double-counting scores:

1.  **Static Analysis** (The "Breadth" Scan):
    *   Crawls public, scannable pages from sitemaps/links.
    *   Checks for purely technical compliance (HTML validation, ARIA syntax, contrast).
    *   **Score Contribution**: 100% of the Site Score comes from these pages.

2.  **Journey Analysis** (The "Depth" Scan):
    *   Follows specific, scripted user paths (e.g., "Login -> Add to Cart -> Checkout").
    *   Checks for interaction defects (Focus loss, Ghost States, Silent Updates).
    *   **Score Contribution**: Scores are isolated to the specific Journey Report. *Issues found on pages typically "hidden" behind logins (e.g., Checkout) are NOT added to the global static issue list to prevent data pollution and double-counting.*

### Interactivity Scanner Architecture
The scanner's journey logic (`scanJourney`) has been modularized to allow for easier extension and robust testing. It orchestrates a series of specialized helper methods to validate different aspects of the user experience:

1.  **`checkIntegrityFailures`**: Validates ARIA integrity based on real-time browser events (e.g., ensuring a button doesn't have invalid ARIA attributes).
2.  **`checkFocusManagement`**: Verifies that focus is not lost to the document `<body>` after interactions, implementing a key accessibility test for keyboard users.
3.  **`checkFormValidation`**: Ensures that if a form submission is blocked, focus moves to the error message or invalid field, rather than remaining static.
4.  **`checkSilentUpdates`**: Uses an enhanced `MutationObserver` to detect if significant content changes occur without a corresponding `aria-live` announcement.
5.  **`checkStateIntegrity`** (New): Verifies that interactive controls (like toggles or accordions) with state attributes (e.g., `aria-expanded`, `aria-pressed`) actually produce a visual change in the DOM when activated. It distinguishes between **State Mutations** (ARIA changes) and **Visual Mutations** (content/style changes) to identify broken controls or misleading state indicators.

All checks now utilize **Robust Selector Resolution**, iterating through every available selector captured by the Chrome Recorder (ID, CSS, XPath, ARIA) to ensure the correct element is targeted, even if the primary ID changes.

### Administration
*   **Secure Authentication**:
    *   Multi-user support with hashed passwords.
    *   "Stay Logged In" functionality.
*   **Maintenance Tools** (in Admin UI):
    *   **Test Worker**: Debug Node.js startup issues directly from the browser.
    *   **Re-Install Dependencies**: Fix "Invalid ELF Header" errors caused by OS mismatches.
    *   **Migrate DB**: Safely update database schema without data loss.
    *   **Scanner Configuration**:
        *   **Cookie Consent**: Define a CSS selector (e.g., `#accept-cookies`) to automatically click cookie banners before scanning.
        *   **Extra CSS**: Inject custom CSS to hide sticky headers, chatbots, or overlays that might block accessibility checks.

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

## Background Scheduling (Cron)

Set up a **Cron Job** (Linux) or **Scheduled Task** (Plesk) to run the worker **every minute**. The worker manages its own frequency logic, so running it often ensures fast response times.

**Command:**
```bash
/path/to/node /path/to/project/worker/index.js >> /path/to/project/logs/worker.log 2>&1
```

*Example (Plesk):*
*   **Command**: `/opt/plesk/node/24/bin/node /var/www/vhosts/example.com/httpdocs/worker/index.js`
*   **Schedule**: `* * * * *`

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

The following features are planned for future releases:

1.  **User Journey Recording**:
1.  **User Journey Recording & Deep Analysis**:
    *   **Phase 1 (Completed)**: Record and replay usage flows (clicks, forms, navigation) with "Snapshot" accessibility analysis at every step.
    *   **Phase 2: Interaction Dynamics (The "In-Between" Spaces)**:
        *   **Focus Path Tracking**: Record the exact history of active elements during interactions to detect "Focus Drop" (reset to body) or unexpected jumping.
        *   **Live Region Monitor**: Capture and log all `aria-live` announcements to verify that screen readers are alerted to dynamic content changes (e.g., "Item added to cart").
        *   **State Integrity Check**: verify that ARIA states (`aria-expanded`, `aria-selected`) actually match the visible DOM state (e.g., did the menu *actually* appear when the button said `true`?).
    *   **Phase 3: Advanced Heuristics**:
        *   **Keyboard Trap Detection**: Auto-detect loops where focus cannot escape a container.
        *   **Layout Shift Analysis (CLS)**: Measure layout instability triggered specifically by user interactions (disorienting movement).
    *   **Long Term**: Federated SSO support and multi-site flows.

3.  **Remediation Workflow**:
    *   "Mark as Fixed" button for developers.
    *   "False Positive" flagging to permanently ignore specific rules on specific elements.
    *   Jira/Trello integration to push issues directly to project management tools.

4.  **Advanced Crawler Features**:
    *   **Broken Link Checker**: Report 404s found during the crawl.
    *   **PDF Scanning**: Analyze PDF documents for accessibility tags (requires basic text extraction).
    *   **Deep Crawl (Authenticated Scan)**:
186:         *   **Goal**: Safely merge "hidden" pages (Dashboard, Account Settings) into the global Site Score without manual Journey scripting.
187:         *   **Mechanism**: Allow the crawler to login via a provided "Authentication Journey" cookie, then spider the authenticated area as if it were a static site. This solves the "Hidden Pages" gap in static analysis.

5.  **Custom Rule Builder**:
    *   Interface to define custom organization-specific rules.

6.  **Smart Issue Previews (Visual Context)**:
    *   **Element Screenshots**: Capture small screenshots of failing elements during the scan to show exactly what the user sees.
    *   **Image Asset Preview**: Automatically render the source image for "Missing Alt Text" errors to help editors identify the image instantly.

    *   **Focus Order Visualizer**: For tab-order issues, draw a path overlay on a screenshot to show the jumping cursor flow.

    *   **Focus Occlusion Detector (WCAG 2.2)**: For 2.4.11 (Focus Not Obscured), take a screenshot with the element focused and highlight any sticky headers or footers that are physically covering the element.

7.  **Comprehensive WCAG 2.2 Visualization Goals**:
    *   **Dragging Movements (2.5.7)**: Detect drag-and-drop interfaces and overlay a "pointer path" simulation to show if single-pointer alternatives (taps/clicks) exist.
    *   **Accessible Authentication (3.3.8)**: Identify login forms and highlight fields that block pasting or password managers, visually flagging them as "Cognitive Barriers".
    *   **Redundant Entry (3.3.7)**: Detect multi-step forms and visually link repeated fields, verifying if the user has to re-type data.
    *   **Text Spacing (1.4.12)**: Automatically inject the "text spacing stylesheet" properties and capture a "Before/After" screenshot comparison to reveal broken layouts/overlapping text.
    *   **Non-Text Contrast (1.4.11)**: Auto-detect UI components (buttons, inputs) and draw bounding boxes with their calculated contrast checking against the background, similar to text contrast.
    *   **Reflow (1.4.10)**: Capture a screenshot of the page at 320px width to instantly show if horizontal scrolling (the failure condition) occurs.
    *   **Consistent Navigation (3.2.3)**: visually highlight the header/footer across multiple pages to detect shifts in order or layout.

8.  **Statement Export Enhancements**:
    *   **PDF & MS Word Export**: Ability to download the accessibility statement in portable formats (PDF, DOCX) for easier distribution.
    *   **Table of Contents**: Auto-generated Table of Contents (TOC) for the accessibility statement to improve navigability of long reports.
