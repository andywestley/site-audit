# Accessibility Analyser

A hybrid PHP/Node.js self-hosted tool to monitor website accessibility compliance. It uses **Axe-core** (industry standard) for high-accuracy auditing and a lightweight PHP frontend for reporting and management.

## Features

- **Hybrid Architecture**:
  - **Frontend (PHP)**: Dashboard, Reporting, Site Management.
  - **Scanning Engine (Node.js)**: Runs **Axe-core** via JSDOM for superior accuracy.
- **Automated Scheduling**: Configure sites to be scanned Hourly, Nightly, Weekly, or Continuously.
- **Immediate Import**: Sitemaps are parsed and pages imported immediately upon site addition.
- **Axe-core Powered**: Checks for:
  - WCAG 2.0, 2.1, 2.2 violations.
  - Best Practices.
  - Detailed issue reporting with official WCAG tags (e.g., `wcag2aa`, `wcag1.1.1`).
- **Reporting & Exports**:
  - **Criteria Report (CSV/Markdown)**: Breakdown of issues.
  - **Accessibility Statement**: Auto-generates a Markdown statement.
- **Scan History**: Keeps a log of previous scan attempts.
- **Bootstrap UI**: Simple, responsive dashboard with dark mode support.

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
The application relies on `worker.js` for all scanning and scheduling.
1.  **Install Dependencies**:
    ```bash
    npm install
    # Installs axe-core, jsdom, axios, sqlite3
    ```
    *(On Plesk: Go to **Websites & Domains** -> **Node.js** -> **NPM Install**)*.

2.  **Test the Worker**:
    ```bash
    node worker.js
    ```
    It should connect to the database and look for jobs.

### 3. Database Initialization
*   The `db/database.sqlite` is included.
*   To reset: `php init_db.php`.
*   To update schema (migrating from older versions): Run the highest numbered `update_db_vX.php` script.

## Background Scheduling (Cron)

To enable automated scanning, you must run `worker.js` periodically.

**Recommended: Run Every Minute**
The worker handles frequency logic (Hourly/Daily check) internally.

**Linux / Crontab**:
```bash
* * * * * /usr/bin/node /path/to/project/worker.js >> /dev/null 2>&1
```

**Plesk Scheduled Tasks**:
1.  Go to **Websites & Domains** > **Scheduled Tasks**.
2.  **Add Task** -> **Run a command**.
3.  **Command**: `/opt/plesk/node/20/bin/node /var/www/vhosts/YOUR_DOMAIN/httpdocs/worker.js`
    *(Check your actual Node binary path via the Node.js dashboard)*.
4.  **Run**: `* * * * *` (Cron style).
5.  **Description**: "Accessibility Worker (Node)".

## Usage

1.  Open the web interface.
2.  **Add New Site**: Enter Name, Sitemap URL, and **Scan Frequency**.
3.  **Status**:
    - **New/Queued**: Waiting for the Node worker.
    - **Processing**: Currently being analyzed by Axe-core.
    - **Scanned**: Results available.

## Troubleshooting

- **"Worker Status: Offline" in Monitor**:
  - Ensure the cron job is actually running `worker.js`.
  - Check `db/database.sqlite` permissions (Node must be able to write to it).
- **"No queued jobs found"**:
  - Check the site's frequency setting.
  - Use **Re-scan Site** to force pages back to the queue.
