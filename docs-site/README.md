# Site Audit — Documentation & Product Portal

A lightweight, ultra-fast, zero-database documentation portal and marketing brochureware site for the **Site Audit** multi-engine accessibility and digital governance platform.

Built strictly according to traditional, robust web architecture principles:
* **Backend:** PHP 8.0+
* **Markup:** Semantic HTML5
* **Styling:** Bootstrap 5 (via CDN)
* **Interactivity:** Vanilla JavaScript (ES6+)
* **Engine:** Custom zero-dependency Markdown parser with GitHub-flavored alerts, code syntax highlighting, and auto-indexed navigation.

---

## 🚀 Key Features

* ⚡ **Blazing Fast & Zero Database:** Runs entirely on static Markdown files parsed on-the-fly with zero database overhead.
* 📚 **Automatic Navigation & Sitemaps:** Drops in `.md` files under `content/` to automatically generate sidebar menus, breadcrumbs, and next/previous page pagination.
* 🎨 **GitHub-Flavored Markdown & Alerts:** Full support for `[!NOTE]`, `[!TIP]`, `[!IMPORTANT]`, `[!WARNING]`, and `[!CAUTION]` callout blocks.
* 📱 **Fully Responsive:** Bootstrap 5 mobile navigation drawer, dark/light contrast styling, and responsive tables.
* 🔒 **Plesk & Linux VPS Ready:** Pre-configured for SSH deployment via GitHub Actions (`appleboy/ssh-action`) with `open_basedir` safe execution.

---

## 📁 Repository Structure

```text
docs-site/
├── .github/
│   └── workflows/
│       └── deploy.yml          # GitHub Actions CI/CD deployment to Plesk VPS
├── content/                    # All documentation markdown articles
│   ├── 01-introduction.md
│   ├── 02-quickstart-and-installation.md
│   ├── 03-the-8-scanning-engines.md
│   ├── 04-user-journey-and-dynamic-testing.md
│   ├── 05-visual-heuristics-and-coga-gallery.md
│   ├── 06-in-tool-remediation-and-sha256.md
│   ├── 07-document-and-report-exports.md
│   └── 08-plesk-vps-deployment-and-ops.md
├── public/                     # Public web root (point your web server here)
│   ├── .htaccess               # Clean URL rewriting & security headers
│   ├── index.php               # Front controller & documentation renderer
│   ├── css/                    # Optional custom CSS overrides
│   └── js/                     # Vanilla JS search and UI enhancements
├── src/
│   └── MarkdownRenderer.php    # Self-contained, lightweight Markdown parser
├── composer.json               # Optional Composer dependencies
└── README.md                   # Project documentation
```

---

## 💻 Local Development

### Prerequisites
* PHP 8.0 or higher installed locally (`php -v`)

### Start Local Web Server
To spin up a local instance using PHP's built-in web server:

```bash
# Navigate to the docs repository root
cd docs-site

# Run the local server pointing to the public/ directory
php -S localhost:8080 -t public
```

Open your browser and navigate to:
```
http://localhost:8080
```

---

## ✍️ Content Authoring & Markdown Guide

### Adding New Articles
1. Create a new `.md` file in the `content/` folder.
2. Prefix filename with numbers for desired ordering (e.g. `09-api-reference.md`).
3. The renderer automatically uses the top `# Heading 1` as the page title in navigation sidebars.

### Callout Alert Syntax
You can use standard GitHub Markdown alerts in any document:

```markdown
> [!NOTE]
> Background context or helpful explanation.

> [!TIP]
> Best practice recommendation or time-saving shortcut.

> [!IMPORTANT]
> Essential requirement or critical instruction.

> [!WARNING]
> Potential problem, deprecation, or configuration gotcha.

> [!CAUTION]
> High-risk action or destructive behavior warning.
```

### Code Blocks with Syntax Highlighting
Fenced code blocks with language identifiers format cleanly:

````markdown
```php
<?php
$report = new \App\ReportRepository($db);
$issues = $report->getAggregatedIssues($siteId);
```
````

---

## 🚢 Continuous Deployment (Plesk VPS & GitHub Actions)

All deployments are handled via GitHub Actions using SSH.

### 1. Plesk VPS Setup
1. Create a new subdomain or domain in Plesk (e.g. `docs.yourdomain.co.uk`).
2. Set the **Document Root** in Plesk hosting settings to:
   ```text
   /var/www/vhosts/yourdomain.co.uk/docs.yourdomain.co.uk/public
   ```
3. Enable PHP 8.2 or 8.3 and set FastCGI/PHP-FPM.

### 2. GitHub Repository Secrets
Under your GitHub Repository **Settings → Secrets and variables → Actions**, configure:

| Secret Name | Description | Example |
| :--- | :--- | :--- |
| `SSH_HOST` | VPS IP address or hostname | `vps123.yourhost.com` |
| `SSH_USERNAME` | SSH user with write access to target directory | `plesk_deploy_user` |
| `SSH_PRIVATE_KEY` | Private SSH Key (ed25519 or RSA) | `-----BEGIN OPENSSH PRIVATE KEY...` |
| `SSH_PORT` | SSH Port (default: 22) | `22` |
| `DEPLOY_PATH` | Absolute path on VPS | `/var/www/vhosts/yourdomain.co.uk/docs.yourdomain.co.uk` |

### 3. GitHub Actions Workflow
Add `.github/workflows/deploy.yml`:

```yaml
name: Deploy Documentation Portal to Plesk VPS

on:
  push:
    branches: [ main ]

jobs:
  deploy:
    runs-on: ubuntu-latest
    steps:
      - name: Deploy to Plesk VPS via SSH
        uses: appleboy/ssh-action@master
        with:
          host: ${{ secrets.SSH_HOST }}
          username: ${{ secrets.SSH_USERNAME }}
          key: ${{ secrets.SSH_PRIVATE_KEY }}
          port: ${{ secrets.SSH_PORT || 22 }}
          script: |
            cd ${{ secrets.DEPLOY_PATH }}
            git fetch origin main
            git reset --hard origin/main
            if [ -f composer.json ]; then
              composer install --no-dev --optimize-autoloader
            fi
            echo "✅ Documentation Portal deployment completed successfully."
```

---

## 🔒 Security & Performance Best Practices

* **No SQL / DB Security Risks:** Pure file-based rendering eliminates SQL injection vectors.
* **Strict Path Sanitization:** The front controller strictly sanitizes URL slugs to prevent directory traversal attacks.
* **open_basedir Compliant:** File operations stay bounded within the site root.
* **Cache-Friendly:** HTTP headers and asset versions support aggressive CDN caching.

---

## 📄 License & Attribution

Internal Documentation & Brochureware Portal for **Site Audit**.  
All rights reserved © 2026.
