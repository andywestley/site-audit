# Accessibility Analyser

A lightweight, self-hosted PHP tool to monitor website accessibility compliance. It uses XML sitemaps to discover pages and performs server-side WCAG audits on the static HTML.

## Features

- **Sitemap Parser**: Automatically discovers all pages on your site from an XML sitemap.
- **Best Practice & ARIA Checks**: Goes beyond WCAG to check for:
  - Broken ARIA references (e.g., `aria-labelledby` pointing to non-existent IDs).
  - Redundant ARIA roles (e.g., `<nav role="navigation">`).
  - Suspicious link text ("click here").
  - "Skip to Content" link presence.
- **Accessibility Engine**: Uses `p1ho/accessibility-checker` to test against WCAG 2.0/2.1 standards.
- **Sequential Scanning**: Uses a smart AJAX queue to scan pages one-by-one, preventing server timeouts on large sites.
- **Reporting & Exports**:
  - **Criteria Report (CSV)**: A breakdown of every unique pass/fail criteria and how many pages are affected.
  - **Accessibility Statement**: Auto-generates a [GDS-compliant](https://www.gov.uk/guidance/model-accessibility-statement-for-public-sector-bodies) markdown statement based on your scan results.
- **SQLite Database**: Zero-configuration handling of data.
- **Bootstrap UI**: Simple, responsive dashboard.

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

## Technical Notes

*   **Scanning Engine**: This tool runs a **Static Analysis** on the HTML returned by the server. It does **not** execute JavaScript. Issues present only in dynamic client-side content (like Single Page Apps) will not be detected.
*   **Performance**: Scanning is handled via client-side requests to the API (`api/scan_page.php`) to distribute the load and provide real-time progress updates.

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

