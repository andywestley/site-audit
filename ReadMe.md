# Accessibility Analyser

A lightweight, self-hosted PHP tool to monitor website accessibility compliance. It uses XML sitemaps to discover pages and performs server-side WCAG audits on the static HTML.

## Features

- **Automated Scheduling**: Configure sites to be scanned Hourly, Nightly, Weekly, or Continuously.
- **Background Worker**: A robust PHP worker process handles scans in the background.
- **Immediate Import**: Sitemaps are parsed and pages imported immediately upon site addition.
- **Best Practice & ARIA Checks**: Goes beyond WCAG to check for:
  - Broken ARIA references.
  - Redundant ARIA roles.
  - Suspicious link text.
  - "Skip to Content" link presence.
- **Accessibility Engine**: Uses `p1ho/accessibility-checker` to test against WCAG standards.
- **Reporting & Exports**:
  - **Criteria Report (CSV/Markdown)**: Breakdown of issues.
  - **Accessibility Statement**: Auto-generates a Markdown statement.
- **Scan History**: Keeps a log of previous scan attempts.
- **Tiered Logging**: Comprehensive server-side and client-side logging.
- **Bootstrap UI**: Simple, responsive dashboard with dark mode support.

## Requirements

- PHP 7.4 or 8.x
- Composer
- `pdo_sqlite` PHP extension enabled
- `json` PHP extension enabled

## Installation

1.  **Clone the repository**
    ```bash
    git clone https://github.com/andywestley/accessibility-analyser.git
    cd accessibility-analyser
    ```

    ```

2.  **Install Dependencies**
    *   Dependencies are already included in the `vendor/` directory, so you do **not** need to run `composer install` on the server.
    *   (Optional) If you are developing locally, you can run `composer install` to ensure everything is fresh.

3.  **Database**
    *   The `db/database.sqlite` file is included in the repository.
    *   **Permission Check**: Ensure the web server (e.g., `www-data`) has **write access** to:
        *   The `db/` directory.
        *   The `db/database.sqlite` file.
    *   If you need to reset the database, run: `php init_db.php`
    *   **Updates**: 
        *   Run `php update_db_v2.php` for scan history.
        *   Run `php update_db_v3.php` for compliance metrics (error/warning counts).
        *   Run `php update_db_v4.php` for settings table.


4.  **Web Server Setup**
    *   **Apache**: The project includes `.htaccess` files to automatically route requests to the `public/` directory. Ensure `mod_rewrite` is enabled.
    *   **Nginx/Other**: Point your web server document root to the `public/` directory.
    *   **Security Note**: Ensure the `/db` directory is **not** publicly accessible, but allow the web server user write access to `db/` and `db/database.sqlite`.

## Usage

1.  Open the application in your browser (e.g., `http://localhost/`).
2.  Click **Add New Site**.
3.  Enter a name for the project and the **full URL** to the sitemap (e.g., `https://example.com/sitemap.xml`).
4.  The system will parse the sitemap and import all URLs.
5.  On the Site Report page, click **Start Scan** to begin checking pages.

## Technical Architecture

- **Backend**: PHP 8+ (Vanilla, no heavy frameworks).
- **Frontend**: Bootstrap 5, shared header/footer includes.
- **Database**: SQLite (`db/database.sqlite`).
- **Scanning Engine**: Custom `Scanner` class using `p1ho/accessibility-checker`.
- **Worker**: CLI-based `worker.php` with built-in scheduler and heartbeat monitoring.
- **Logging**: `src/Logger.php` for server logs (`logs/worker.log`, `logs/app.log`).

## Usage

1.  Open the application in your browser.
2.  Click **Add New Site**, enter the Name, Sitemap URL, and select a **Scan Frequency**.
3.  The system will parse the sitemap and queue all pages immediately.
4.  Run the **Background Worker** (`php worker.php`) to process the queue.

## Background Scanning & Scheduling
To scan large sites and respect the schedule, you must run the worker script.

**Manual Run**:
`php worker.php`

**Cron Job (Recommended)**:
Run the worker every minute. The script checks the schedule and processes any due scans.
`* * * * * /usr/bin/php /path/to/accessibility-analyser/worker.php >> /dev/null 2>&1`

## Background Scanning
To scan large sites without keeping your browser open, use the "Queue Background Scan" button. You must run the worker script on your server to process the queue.

**Manual Run**:
`php worker.php`

**Cron Job (Recommended)**:
Run the worker every minute to process pages in the background.
`* * * * * /usr/bin/php /path/to/accessibility-analyser/worker.php >> /dev/null 2>&1`

### Plesk Scheduled Tasks
If you are using Plesk, you can schedule the worker via the UI:
1.  Go to **Websites & Domains** > **Scheduled Tasks** (on the right sidebar).
2.  Click **Add Task**.
3.  **Task type**: Select **Run a PHP script**.
4.  **Script path**: Browse and select `worker.php` in your site root (e.g. `httpdocs/worker.php`).
5.  **With arguments**: Leave empty.
6.  **Use PHP version**: Select your site's PHP version (e.g. 8.0+).
7.  **Run**: Select **Cron style** and enter `* * * * *` (run every minute).
8.  **Description**: "Accessibility Worker".
9.  Click **Run Now** to test, then **OK** to save.

