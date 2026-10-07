# Site Audit

**Self-Hosted Web Accessibility, Cognitive Usability & Content Governance Platform**

Site Audit is an open-source, multi-engine auditing suite that monitors websites for WCAG 2.2 accessibility compliance, cognitive friction, visual heuristics, performance, plain English readability, and brand tone resonance.

It operates entirely self-hosted with zero external SaaS dependencies—deployable on local development machines, private corporate intranets behind firewalls, or standard Linux/Plesk web servers.

---

## Quick Links

* **Live Documentation & User Guide:** [https://site-audit-docs.andrewwestley.co.uk/index.php](https://site-audit-docs.andrewwestley.co.uk/index.php)
* **Public Access Demo:** [https://site-audit-demo.andrewwestley.co.uk/](https://site-audit-demo.andrewwestley.co.uk/)
* **Live Testbed Harnesses:**
  * [Inaccessible WCAG 2.2 Testbed](https://inaccessible.andrewwestley.co.uk/)
  * [Cognitive Accessibility (COGA) Testbed](https://coga.andrewwestley.co.uk/)
  * [Content Quality & Plain English Testbed](https://content-testbed.andrewwestley.co.uk/)

---

## Core Capabilities

* **8 Specialized Scanning Engines**: Combines static DOM analysis (axe-core), dynamic Chrome user journeys (Puppeteer), smarter visual heuristics (focus rings, target sizes, alpha contrast), Lighthouse Core Web Vitals, metadata/JSON-LD validation, plain English readability (retext NLP), sensory heuristics (flashing, reduced motion), and cognitive accessibility (COGA).
* **Smart Scoping & Infrastructure Diagnostics**: Distinguishes between DOM template elements, global asset/build pipelines, and site-wide server/hosting configurations (Gzip compression, cache TTLs, HTTP/2, TTFB). Features dedicated visualizers including critical request chain waterfall trees, asset savings tables, and copyable server configuration snippets (`.htaccess` / Nginx).
* **Smart Component Deduplication**: Identifies shared template and component signatures to collapse thousands of repetitive page violations into single, actionable template fixes.
* **Chrome DevTools Journey Orchestration**: Record multi-step interactive user journeys directly in Chrome DevTools Recorder, export as standard JSON, and import into Site Audit for automated headless replay.
* **In-Situ Visual Inspector**: Sandbox inspector highlighting failing DOM nodes in real time with a 320px viewport switcher for instant WCAG 1.4.10 reflow verification.
* **Instance-Isolated Worker & Monitoring Suite**: Dedicated real-time monitoring suite with 4 focused views: Scan Queue & Concurrency Scaler, Completed Scan History, Discovery Crawler & Sitemap Overview, and Export/Report Generation. Enforces strict process isolation for multi-instance deployments on shared VPS environments with live cron pulse countdowns.
* **Compliance Statement & Export Suite**: Generates semantic HTML Public Web Accessibility Statements, customizable Microsoft Word (`.docx`) executive reports, and PDF certificates.

---

## Tech Stack

* **Frontend & Backend Management**: PHP 8.2+, MariaDB / MySQL / SQLite, Vanilla JavaScript (ES6+), Bootstrap 5.
* **Headless Worker Queue**: Node.js 18+, Puppeteer, Chrome DevTools Protocol (CDP), axe-core, retext NLP pipeline, Google Lighthouse.

---

## Local Development Quickstart

### 1. Prerequisites
* PHP 8.2+ with `pdo_mysql` / `pdo_sqlite` and `mbstring` extensions.
* Node.js 18+ and npm.
* Composer.

### 2. Installation
```bash
# Clone the repository
git clone https://github.com/andywestley/site-audit.git
cd site-audit

# Install PHP dependencies
composer install

# Install Node.js worker dependencies
cd worker
npm install
cd ..

# Set up local configuration
cp config/config.example.php config/config.php
```

### 3. Run Locally
```bash
# Terminal 1: Start the PHP application server
php -S localhost:8000 -t public

# Terminal 2: Start the background scanning worker
node worker/index.js
```

Open `http://localhost:8000` in your web browser.

---

## Testing & Quality Assurance

```bash
# Run PHP backend unit and integration tests (PHPUnit 11)
composer test

# Run Node.js worker and heuristics tests (Vitest)
cd worker && npm test
```

For full details on testing environments, see [TESTING.md](TESTING.md).

---

## Internal Developer & Vibe-Coding Documentation

This repository contains focused technical specifications to guide local development, CI/CD, and AI-assisted engineering sessions:

| Document | Description |
| :--- | :--- |
| [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md) | Production deployment via GitHub Actions to Plesk / Linux VPS. |
| [LOCAL_SETUP.md](LOCAL_SETUP.md) | Step-by-step local developer environment configuration. |
| [TESTING.md](TESTING.md) | PHPUnit and Vitest testing strategy and testbed execution. |
| [ENGINE_BLUEPRINT.md](ENGINE_BLUEPRINT.md) | Architectural standards and contracts for implementing new scanning engines. |
| [SCAN_PATH.md](SCAN_PATH.md) | Lifecycle walkthrough of scan jobs through the queue and worker runtime. |
| [content_scanning_rules.md](content_scanning_rules.md) | NLP metrics, readability thresholds, and vocabulary rules. |
| [heuristics_scanner_logic.md](heuristics_scanner_logic.md) | Technical logic for dynamic DOM mutation and focus heuristics. |
| [neurodivergence_testbed_triggers.md](neurodivergence_testbed_triggers.md) | Testbed HTML/CSS trigger recipes for neurodivergent heuristics. |
| [DOCX_TEMPLATE_GUIDE.md](DOCX_TEMPLATE_GUIDE.md) | Reference guide for editing Microsoft Word `.docx` report placeholders. |
| [.agents/rules/](.agents/rules/) | Behavioral guidelines and coding standards for AI-assisted development. |

---

## Full Documentation Portal

For complete end-user guides, architecture deep dives, compliance workflows, and API references, visit the official documentation portal:

👉 **[https://site-audit-docs.andrewwestley.co.uk/index.php](https://site-audit-docs.andrewwestley.co.uk/index.php)**
