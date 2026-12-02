# Site Audit Production Deployment Guide

This guide details the steps required to set up automated production deployment for **Site Audit** on a new domain using GitHub Actions.

---

## 📋 1. Production Server Prerequisites

Ensure your target server (VPS, Dedicated, or SSH-enabled Plesk/cPanel) satisfies the following environment specifications:

### PHP & Extensions
- **PHP Version**: `8.1` or newer.
- **Required Extensions**:
  - `pdo_sqlite` (essential for SQLite data storage)
  - `mbstring` (for multi-byte text rendering)
  - `curl` (for network crawler requests)
  - `xml` & `zip` (required by PHPWord for DOCX/PDF export generation)
  - `json` & `gd` (general requirements)

### Node.js & NPM
- **Node.js**: `18.x` or newer (Active LTS recommended).
- **NPM**: `9.x` or newer.

### Puppeteer Dependencies (Important)
Since the scanning worker uses Puppeteer to render and inspect dynamic pages in Chrome, the server must have Chromium system libraries installed.
On **Ubuntu/Debian**, run the following to install all necessary browser-rendering packages:
```bash
sudo apt-get update
sudo apt-get install -y \
  ca-certificates \
  fonts-liberation \
  libasound2 \
  libatk-bridge2.0-0 \
  libatk1.0-0 \
  libc6 \
  libcairo2 \
  libcups2 \
  libdbus-1-3 \
  libexpat1 \
  libfontconfig1 \
  libgbm1 \
  libgcc1 \
  libglib2.0-0 \
  libgtk-3-0 \
  libnspr4 \
  libnss3 \
  libpango-1.0-0 \
  libpangocairo-1.0-0 \
  libstdc++6 \
  libx11-6 \
  libx11-xcb1 \
  libxcb1 \
  libxcomposite1 \
  libxcursor1 \
  libxdamage1 \
  libext6 \
  libxfixes3 \
  libxi6 \
  libxrandr2 \
  libxrender1 \
  libxss1 \
  libxtst6 \
  lsb-release \
  xdg-utils \
  wget
```

---

## 🌐 2. Domain & Web Server Setup

For security and proper path resolution, your web server **must** serve the application with its Document Root pointing directly to the `/public` subdirectory of Site Audit. This prevents external users from downloading your SQLite database file (`db/database.sqlite`), accessing raw configuration profiles, or seeing your system logs.

### Domain Pointer (DNS)
1. In your domain registrar, add an **A Record** pointing your new domain (e.g., `accessibility.yourdomain.com`) to the IP address of your production server.
2. Set a low TTL (e.g., 3600 seconds) so the pointer propagates quickly.

### SSL Encryption (Let's Encrypt / Certbot)
To run scans on secure targets and load administrative interfaces safely, secure your domain with SSL.
Run Certbot on Ubuntu/Debian:
```bash
sudo apt install certbot python3-certbot-nginx
sudo certbot --nginx -d accessibility.yourdomain.com
```

### Web Server Configuration Examples

#### Option A: Nginx Configuration
Add this block to your `/etc/nginx/sites-available/site-audit` directory (remember to symlink to `/etc/nginx/sites-enabled/` and reload nginx):

```nginx
server {
    listen 80;
    listen 443 ssl http2;
    server_name accessibility.yourdomain.com;

    # POINT DOCUMENT ROOT TO /public SUBFOLDER
    root /var/www/site-audit/public;
    index index.php index.html;

    # SSL Config (If managed by Certbot, this will auto-populate)
    ssl_certificate /etc/letsencrypt/live/accessibility.yourdomain.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/accessibility.yourdomain.com/privkey.pem;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # Pass PHP scripts to FastCGI server
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/var/run/php/php8.1-fpm.sock; # Adjust PHP version socket
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    # Strictly block direct access to database, backups, or logs if served directly
    location ~* \.(sqlite|log|sql)$ {
        deny all;
        return 404;
    }

    location ~ /\.ht {
        deny all;
    }
}
```

#### Option B: Apache Configuration (`.htaccess`)
If you use Apache, the root directory of the repository includes an `.htaccess` file that automatically rewrites all requests to the `public/` folder. Ensure your Apache virtual host file has `AllowOverride All` enabled:

```apache
<VirtualHost *:80>
    ServerName accessibility.yourdomain.com
    DocumentRoot /var/www/site-audit
    
    <Directory /var/www/site-audit>
        Options Indexes FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

---

## 🔑 3. GitHub Action Parameters Setup

To configure automated deployments via the revamped **GitHub Action** workflow, your GitHub Repository uses your pre-existing secrets and variables.

### Step-by-Step GitHub Setup
1. In your GitHub repository, click on **Settings** -> **Secrets and variables** -> **Actions**.
2. Verify or register the following **Repository Secrets** (under the "Secrets" tab):
   - `VPS_HOST`: The public IP or domain name of your production server (e.g., your VPS IP).
   - `VPS_USERNAME`: The SSH deployment user (e.g., `ubuntu`, `deploy`, or your server account user).
   - `VPS_SSH_KEY`: The **private key** of your deployment SSH keypair.
     - *Note: Ensure the matching public key is added to the `/home/YOUR_USER/.ssh/authorized_keys` file on the production server.*
   - `VPS_PORT`: (Optional) The SSH port (usually `22`, but can be customized).
   - `VPS_TARGET_DIR`: The absolute file path on your server where the project is placed, e.g., `/var/www/site-audit`.
   - `PLESK_WEBHOOK_URL`: (Only if using Webhook mode) Your Plesk or server Git sync Webhook URL.

3. *(Optional)* Register **Repository Variables** (under the "Variables" tab):
   - `DEPLOY_METHOD`: Set to `ssh` (recommended) or `webhook`. If not provided, it defaults to `ssh`.

---

## 🗄️ 4. Production Environment & SQLite Initialization

For security and standard practice, the GitHub Action deployment workflow **strictly excludes** `.env` configuration files and SQLite databases (`db/*.sqlite`) from being overwritten or synced. This guarantees your production data remains isolated.

### Step 1: Initialize the Production `.env`
Log into your production server via SSH, navigate to your target deployment folder, copy the example template, and set up your production flags:
```bash
cd /var/www/site-audit
cp .env.example .env
```
Open `.env` in an editor (like `nano .env`) and configure:
```env
# Disable authentication for development (ALWAYS FALSE in production!)
DISABLE_LOGIN=false
```

### Step 2: Headless Database Schema Initialization
During your initial deployment, you must initialize the database and install the baseline tables. Since we created the headless migration utility `scripts/migrate_cli.php`, you can do this securely right from the CLI:
```bash
php scripts/migrate_cli.php --init
```
This command:
1. Creates the `db/` folder structure if it is missing.
2. Injects the initial tables from `db/schema.sql`.
3. Checks for and executes any incremental database update scripts located in `db/updates/`.
4. Successfully creates your default administrator credentials:
   - **Username**: `admin`
   - **Password**: `password`

> [!WARNING]
> **Change the Default Password Immediately**: Log in to `https://accessibility.yourdomain.com/` using the default credentials, go to **Admin Settings** -> **Access Control**, and change your administrator password to a secure, unique password.

---

## ⚙️ 5. Setting up the Background Schedulers (Cron Jobs)

To process page scans, execute dynamic user journeys, compute compliance scores, and compile exportable reports, you must set up the recurrent background workers on the server using **cron**.

Log in to the server as your deployment user and open the system crontab editor:
```bash
crontab -e
```

```cron
# 1. Queue Scanner Worker (Runs every 5 or 10 minutes)
# Claims jobs, starts headless Chrome, scans rules, and logs outcomes.
*/5 * * * * /var/www/site-audit/scripts/run_cron_worker.sh 5m

# 2. Report Exporter Worker (Runs every 2 minutes)
# Builds native MS Word (.docx), PDF, and Markdown whitepapers in a separate thread.
*/2 * * * * /var/www/site-audit/scripts/run_cron_exporter.sh 2m
```

### How the Script Runners Work:
The runner scripts (`scripts/run_cron_worker.sh` and `scripts/run_cron_exporter.sh`) automatically discover your Node.js binary, resolve project paths dynamically, pass the `--cron` timing flag, and redirect all logs to `logs/cron-scanner.log` and `logs/cron-export.log`.

### How Post-Deployment Recycling Works:
When the GitHub Action completes a deploy, it runs `scripts/deploy.sh`. 
This script locates any currently active worker processes and terminates them gracefully. Because the cron job runs every few minutes, the system will automatically launch a fresh worker instance on the next cron cycle, instantly running your newly deployed code with zero downtime.

---

## 🛡️ 6. Troubleshooting & Permissions

### Permissions Issues
If you encounter database write lock warnings or "log not writable" errors, verify directory permissions on the server:
```bash
cd /var/www/site-audit
chmod -R 775 db logs temp_report_page
```

### Puppeteer Sandbox Issues (VPS environments)
In some containerized or VPS Linux environments (like OpenVZ or root containers), Puppeteer's Chrome sandbox might throw permission errors. 
If workers fail to start with a sandbox-related error:
1. Ensure the user running the cron job has proper permissions.
2. If necessary, you can configure Puppeteer to run without the sandbox flag inside your custom worker startup commands by adding `--no-sandbox` to the launch arguments in `worker/BrowserManager.js`.

---

## 📊 7. Web Analytics, Google Tag Manager & Silktide Cookie Consent

Site Audit features native integration with **Google Consent Mode v2**, **Google Tag Manager (GTM)**, **Google Analytics 4 (GA4)**, and the free, open-source **Silktide Cookie Consent Manager** (which requires zero accounts or subscriptions).

### Architecture & Consent Lifecycle

```
Visitor Enters Site
       │
       ▼
1. Default Consent State Initialized
   └── gtag('consent', 'default', { analytics_storage: 'denied', ... })
   └── GA4 / tracking tags are held in queue.
       │
       ▼
2. Free Silktide Consent Banner Displays
   └── Modal prompts visitor for opt-in consent.
       │
       ├── User Declines / Ignores ──> No analytics cookies set; tracking remains blocked.
       │
       └── User Clicks "Allow Cookies"
                 │
                 ▼
3. Silktide Dispatches Consent Event
   ├── gtag('consent', 'update', { analytics_storage: 'granted' })
   └── dataLayer.push({ event: 'cookie_consent_update', consent_status: 'granted' })
                 │
                 ▼
4. GTM Evaluates Firing Triggers
   └── GA4 Google Tag fires and collects privacy-compliant analytics data.
```

### Step-by-Step GTM & GA4 Setup

1. **Create GTM Web Container**:
   - Go to [Google Tag Manager](https://tagmanager.google.com/) and create a Web container.
   - Note your Container ID: `GTM-XXXXXXX`.
2. **Create the Consent Event Trigger in GTM**:
   - Click **Triggers**  &rarr;  **New**  &rarr;  Name: `Event - Cookie Consent Granted`.
   - Trigger Type: **Custom Event**.
   - Event Name: `cookie_consent_update`.
   - Save the trigger.
3. **Configure the GA4 Google Tag in GTM**:
   - Click **Tags**  &rarr;  **New**  &rarr;  Name: `GA4 - Measurement Configuration`.
   - Tag Configuration: **Google Tag**.
   - Tag ID: Your GA4 Measurement ID (`G-XXXXXXXXXX`).
   - Triggering: Attach `Initialization - All Pages` (or your custom `Event - Cookie Consent Granted` trigger).
   - Under **Consent Settings**, verify Consent Mode v2 is active (`analytics_storage`).
4. **Publish Container**:
   - Click **Submit**  &rarr;  **Publish**.

### Environment Configuration (`.env`)

Add the following to your server's `.env` file:

```ini
# Web Analytics & Tag Management
GA4_MEASUREMENT_ID=G-XXXXXXXXXX
GTM_CONTAINER_ID=GTM-XXXXXXX

# Free Silktide Cookie Consent Manager (Zero login/registration required)
SILKTIDE_COOKIE_CONSENT=true
SILKTIDE_CONSENT_MESSAGE="This website uses cookies and analytics to ensure you get the best experience."
SILKTIDE_POLICY_URL=
```

---

## ⚙️ 8. Multi-Instance VPS Architecture & Process Isolation

When hosting multiple Site Audit environments (e.g. `production.yourdomain.com` and `staging.yourdomain.com`, or multiple tenant domains) on the same VPS, Site Audit enforces strict **Application Instance Isolation**:

1. **PID & Worker Registry Isolation**:
   - Each instance records its active worker PIDs into its own isolated database registry (`workers` table).
   - Process validation queries verify whether specific PIDs are alive on the OS without blanket process name matches.
2. **Targeted Process Termination & Pruning**:
   - The **Kill Instance Workers** command inspects only the PIDs registered to the current application instance and terminates child Chrome trees spawned by those specific workers (`kill -9 <child_pids> <worker_pid>`).
   - The **Prune Instance Chrome** command targets only browser subprocesses whose parent process tree belongs to this instance's active workers. Other instances running on the same host machine continue running unaffected.
3. **RAM & Database Footprint Tracking**:
   - Worker RSS memory is individually measured per instance worker PID and aggregated into **Instance Footprint** metrics alongside local database size.
   - Host-wide load average and overall server memory are displayed side-by-side for VPS health monitoring.
4. **Automated Cron Schedule & UI Pulse Countdown**:
   - Configure a standard Plesk or system crontab per instance:
     ```bash
     */5 * * * * cd /var/www/vhosts/accessibility.yourdomain.com && php run_worker.php >> logs/cron.log 2>&1
     ```
   - The monitoring dashboards feature a live synchronized countdown timer to the next scheduled cron pulse, with an instant **Spawn Now** bypass.

---

## 🛡️ 9. VPS Memory Stability, Swap & Scheduled Maintenance Windows

When running multi-engine Puppeteer and Google Lighthouse audits on complex websites (e.g. Shopify stores, large dynamic SPAs) on a 4 GB RAM VPS, concurrent page audits and automated server jobs (such as nightly database dumps, disk backups, or malware scans) can spike memory and disk I/O.

### 1. Emergency 4 GB Swap Buffer Setup
Most cloud VPS providers provision default Linux images with **zero swap space**, meaning an unexpected memory peak can trigger kernel Out-Of-Memory (OOM) lockups.

Run the bundled setup script on your VPS:
```bash
sudo bash scripts/setup_swap_and_limits.sh
```
* **What it does:** Creates a 4 GB `/swapfile`, configures `vm.swappiness=15` (ensuring Linux uses fast RAM during normal operation and only touches swap during emergency peaks), and persists the setting across reboots via `/etc/fstab` and `/etc/sysctl.conf`.

### 2. Scheduled Maintenance Windows
Configure locked maintenance windows in **Admin &rarr; Configuration &rarr; Scheduled Maintenance Windows**:
* **Visual 24-Hour Selector:** Select specific hours (e.g. `00:00 - 02:00 UTC` for nightly server backup windows).
* **Active Queue Pause:** If an extensive scan is in progress when the clock reaches a protected hour, the worker finishes its current page, cleanly closes Chromium, and **pauses the queue**.
* **Automatic Resume:** When the maintenance window concludes (e.g. at `02:00`), the worker automatically wakes up and continues scanning remaining queued pages with zero progress loss.
* **Schedule Collision Protection:** The **Visual Schedule Manager** hatched-out locked rows with 🔒 badges, disables drag-and-drop into locked hours, and provides a single-click **Auto-Move to Next Available Hour** button for any conflicting site schedules.
* **Monitor Telemetry:** Both the **Scan Queue Monitor** (`/monitor/index.php`) and **Export Monitor** (`/monitor/exports.php`) render a live maintenance status banner and badge when a window is active, indicating the exact time processing will resume.




