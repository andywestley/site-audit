# Site Audit — Documentation & Brochureware Sister Site

A lightweight, high-performance public documentation and marketing portal for **Site Audit**.

Built with:
- **PHP**
- **HTML5**
- **Bootstrap 5 (CDN)**
- **Vanilla JavaScript (ES6+)**
- **Self-contained Markdown Engine**

---

## Running Locally

To test the documentation and marketing site locally:

```bash
cd docs-site
php -S localhost:8080 -t public
```

Then navigate to `http://localhost:8080` in your web browser.

---

## Adding / Editing Documentation

All documentation content is stored as standard Markdown files in the `content/` folder:

- `content/01-introduction.md`
- `content/02-quickstart-and-installation.md`
- `content/03-the-8-scanning-engines.md`
- `content/04-user-journey-and-dynamic-testing.md`
- `content/05-visual-heuristics-and-coga-gallery.md`
- `content/06-in-tool-remediation-and-sha256.md`
- `content/07-document-and-report-exports.md`
- `content/08-plesk-vps-deployment-and-ops.md`

Any new `.md` file added to `content/` will automatically appear in the documentation sidebar!

---

## Deploying to Plesk VPS Subdomain

1. Create a subdomain in Plesk (e.g. `docs.yourdomain.com`).
2. Point the document root to `public/`.
3. Set up the GitHub Action using `deploy.yml.dist`.
