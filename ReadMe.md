# Accessibility Analyser

A hybrid PHP/Node.js self-hosted tool to monitor website accessibility compliance. It uses **Axe-core** (industry standard) for high-accuracy auditing and a lightweight PHP frontend for reporting and management.

## Features

### Scanning Engine (Node.js)
*   **Powered by Axe-core**: Uses the industry-standard `axe-core` library via JSDOM for deep, accurate accessibility audits.
*   **Line Number Detection**: Automatically calculates line numbers for issues by analyzing the source HTML.
*   **Hybrid Architecture**: Node.js worker handles scanning; PHP handles reporting and simple UI.

### Dashboard & Reporting (PHP)
*   **Site-Wide Summary**: "Violations" tab prioritizes issues that affect multiple pages.
*   **Drill-Down**:
    *   Click a violation to see all affected pages (`site_issue.php`).
    *   Click a page to see detailed instances (`issue_details.php`).
*   **Detailed Context**:
    *   See the exact HTML code and CSS selector for every error.
    *   Includes calculated **Line Numbers** to help developers find the bug.
    *   Direct links to **Deque University** for remediation advice.
    *   **Open Page** & **View Source** buttons.

### Management & Security
*   **Secure Authentication**:
    *   Login system protected by hashed passwords.
    *   **"Stay Logged In"** (Remember Me) for 30 days.
    *   Admin dashboard to change passwords.
*   **Automated Scheduling**: Configure sites to be scanned Hourly, Nightly, Weekly, or Continuously.
*   **Immediate Import**: Sitemaps are parsed and pages imported immediately upon site addition.

## Requirements

- **PHP 7.4 or 8.x** (with `pdo_sqlite` and `json` extensions).
- **Node.js 16+** (on the same server).
- **Composer** (optional, vendor files included).
- **Write Access** to `db/` folder.

## Installation

### 1. File Setup
1.  **Clone/Upload** the repository to your web server (e.g., `public_html` or `httpdocs`).
2.  Ensure the `db/` directory and `db/database.sqlite` file are **writable** by both the web server user (PHP) and the Node.js user.

### 2. Node.js Worker Setup (Critical)
The application relies on the modular worker for all scanning and scheduling.
1.  **Install Dependencies**:
    ```bash
    npm install
    # Installs axe-core, jsdom, axios, sqlite3
    ```
    *(On Plesk: Go to **Websites & Domains** -> **Node.js** -> **NPM Install**)*.

2.  **Test the Worker**:
    ```bash
    node worker/index.js
    ```
    It should connect to the database and look for jobs.

### 3. Database Initialization
*   The `db/database.sqlite` is included.
*   To reset: `php init_db.php`.
*   To update schema: Run the highest numbered `update_db_vX.php` script (Currently `v9`).

### 4. Admin User Setup
*   Run the creation script to set your initial password:
    ```bash
    php create_admin.php admin mysecretpassword
    ```

## Background Scheduling (Cron)

**Recommended: Run Every Minute**
The worker handles frequency logic internally.

**Linux / Crontab**:
```bash
* * * * * /usr/bin/node /path/to/project/worker/index.js >> /dev/null 2>&1
```

**Plesk Scheduled Tasks**:
1.  **Command**: `/opt/plesk/node/20/bin/node /var/www/vhosts/YOUR_DOMAIN/httpdocs/worker/index.js`
2.  **Run**: `* * * * *` (Cron style).
3.  **Description**: "Accessibility Worker".

## Future Roadmap

The following features are planned for future releases:

1.  **Exportable Reports**:
    *   Re-introduce PDF/CSV exports for client delivery.
    *   Allow specific issue exports (e.g., "Critical Issues Only").

2.  **User Journey Recording**:
    *   Ability to record a specific sequence of interactions (click, type, navigate).
    *   Run accessibility scans on the dynamic state after each interaction.
    *   Useful for scanning "Add to Cart" flows or multi-step forms.

3.  **Advanced Filtering**:
    *   Filter issues by specific WCAG criteria (e.g., "Show only 2.1 AA failures").
    *   Ignore rules by CSS selector (false positives).

4.  **Trend Analysis & Charts**:
    *   Visual graphs showing compliance over time (e.g., "Issues Fixed vs. New Issues").
    *   Score tracking (0-100) based on issue severity and density.

5.  **CI/CD Integration**:
    *   REST API to trigger scans from GitHub Actions or GitLab CI.
    *   Fail build support if critical accessibility errors are found.

6.  **Remediation Workflow**:
    *   "Mark as Fixed" button for developers.
    *   "False Positive" flagging to permanently ignore specific rules on specific elements.
    *   Jira/Trello integration to push issues directly to project management tools.

7.  **Advanced Crawler Features**:
    *   **Broken Link Checker**: Report 404s found during the crawl.
    *   **PDF Scanning**: Analyze PDF documents for accessibility tags (requires basic text extraction).
    *   **Authenticated Scanning**: Allow the crawler to log in to the target site to scan behind-the-scenes pages.

8.  **Custom Rule Builder**:
    *   Interface to define custom organization-specific rules (e.g., "All buttons must use the `.brand-btn` class").
