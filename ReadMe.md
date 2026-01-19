# Accessibility Analyser

A hybrid PHP/Node.js self-hosted tool to monitor website accessibility compliance. It uses **Axe-core** (industry standard) for high-accuracy auditing and a lightweight PHP frontend for reporting and management.

## Features

### Scanning Engine (Node.js)
*   **Powered by Puppeteer**: Uses **Headless Chrome** and `axe-core` to scan pages exactly as users see them, including full support for JavaScript-rendered content (SPA/React/Vue).
*   **Logarithmic Scoring**: Uses a fair, density-based scoring algorithm (Logarithmic Decay) that doesn't penalize complex pages too harshly, allowing for meaningful progress tracking even on large sites.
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
    *   **Smart Contrast Analysis**: extracted colors and expected ratios for contrast failures.
    *   **Line Number Detection**: Automatically pinpoints the line number of the error.
    *   Remediation advice via Deque University links.
*   **Exportable Accessibility Statements**:
    *   **Compliance Ready**: Generates formal statements (WCAG 2.2) with dynamic placeholders for organization details.
    *   **Print-Optimized**: Designed with CSS Print Media for perfect "Print to PDF" output.
    *   **Automated Appendices**: Builds accurate compliance checklists based on actual scan data.

### Administration
*   **Secure Authentication**:
    *   Multi-user support with hashed passwords.
    *   "Stay Logged In" functionality.
*   **Maintenance Tools** (in Admin UI):
    *   **Test Worker**: Debug Node.js startup issues directly from the browser.
    *   **Re-Install Dependencies**: Fix "Invalid ELF Header" errors caused by OS mismatches.
    *   **Migrate DB**: Safely update database schema without data loss.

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

## Future Roadmap

The following features are planned for future releases:

1.  **User Journey Recording**:
    *   Ability to record a specific sequence of interactions (click, type, navigate).
    *   Run accessibility scans on the dynamic state after each interaction.
    *   Useful for scanning "Add to Cart" flows or multi-step forms.

3.  **Remediation Workflow**:
    *   "Mark as Fixed" button for developers.
    *   "False Positive" flagging to permanently ignore specific rules on specific elements.
    *   Jira/Trello integration to push issues directly to project management tools.

4.  **Advanced Crawler Features**:
    *   **Broken Link Checker**: Report 404s found during the crawl.
    *   **PDF Scanning**: Analyze PDF documents for accessibility tags (requires basic text extraction).
    *   **Authenticated Scanning**: Allow the crawler to log in to the target site to scan behind-the-scenes pages.

5.  **Custom Rule Builder**:
    *   Interface to define custom organization-specific rules.
