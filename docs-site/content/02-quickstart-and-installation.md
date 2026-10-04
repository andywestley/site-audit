# Quickstart & Installation

This guide walks you through deploying and configuring Site Audit on your server.

---

## System Requirements

- **PHP**: 7.4 or 8.x with `pdo_sqlite` and `pdo_mysql` extensions.
- **Node.js**: 16+ or 18+ (installed on the same host).
- **Web Server**: Apache or Nginx (Plesk VPS recommended).
- **File Permissions**: Write access to `db/` and `logs/` directories.

---

## 5-Step Installation

### 1. Clone & Extract
Upload the repository files to your server directory (e.g. `/var/www/vhosts/example.com/httpdocs/`).

> [!WARNING]
> Do **NOT** upload local `node_modules/` or `vendor/` directories from your workstation. Dependencies must be installed directly in the server environment.

### 2. Install Dependencies
Run Composer and NPM on your server:
```bash
composer install --no-dev --optimize-autoloader
npm install --production
```

### 3. Initialize Database
Navigate to `/` in your browser. The system will detect the missing database and prompt you to run migrations:
- Click **"Run Migrations"** to generate the schema.
- Default Admin credentials:
  - **Username**: `admin`
  - **Password**: `password`
  - *(Change this immediately in **Admin -> Access Control**!)*

### 4. Verify Background Worker
Navigate to **Admin -> Maintenance -> Test Worker Configuration**:
- Ensure the output displays `Syntax: OK` and confirms database connectivity.

### 5. Configure Scheduled Tasks (Cron)
Configure background cron jobs in Plesk or Linux crontab:

```bash
# Main Crawl & Audit Scanner (Run every 10-15 minutes)
/usr/bin/node /var/www/vhosts/example.com/httpdocs/worker/index.js >> /var/www/vhosts/example.com/httpdocs/logs/cron-scanner.log 2>&1

# Asynchronous Export Worker (Run every 1-5 minutes)
/usr/bin/node /var/www/vhosts/example.com/httpdocs/worker/export_worker.js >> /var/www/vhosts/example.com/httpdocs/logs/cron-export.log 2>&1
```

---

## Local Development Server
To run Site Audit locally for development and testing:

```bash
php -S localhost:8000 -t public router.php
```

Then visit `http://localhost:8000` in your browser.
