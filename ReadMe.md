# Site Audit

**Self-Hosted Web Accessibility, Cognitive Usability & Content Governance Platform**

Site Audit is an open-source, multi-engine auditing suite that monitors websites for WCAG 2.2 accessibility compliance, WCAG 3.0 (Working Draft) readiness, cognitive friction, visual heuristics, performance, plain English readability, and brand tone resonance.

It operates entirely self-hosted with zero external SaaS dependencies—deployable on local development machines, private corporate intranets behind firewalls, or standard Linux/Plesk web servers.

> [!NOTE]
> **Project Status — Active Development (`v0.9.0`):** Site Audit is functional and used in live environments, but it is still a work in progress under active development. Features, database schemas, and UI workflows will continue to evolve ahead of a formal `v1.0.0` release. Questions, suggestions, and bug reports are welcome.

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

* **9 Specialized Scanning Engines**: 
  1. **Static Accessibility (axe-core)**: Automated static DOM WCAG 2.2 rules engine.
  2. **Journey Accessibility (Puppeteer)**: Headless multi-step user flow testing replay.
  3. **Interaction Heuristics**: Smarter dynamic visual heuristics (focus rings, target sizes, dynamic state transitions).
  4. **Neurodivergent Accessibility**: Sensory overload, excessive movement, cognitive timers, and visual clutter analysis.
  5. **Cognitive Accessibility (COGA)**: Ambiguous links, navigation density, unlabelled icon triggers, and simplified UI patterns.
  6. **UX & Usability Heuristics**: Form input friction (`inputmode`, `autocomplete`), password toggles, modal escapes, wayfinding, and deceptive design detection.
  7. **Lighthouse Quality & Performance**: Core Web Vitals, server configuration, compression, and asset delivery diagnostics.
  8. **Metadata & Social Graph**: OpenGraph, Twitter cards, meta tags, and structured JSON-LD validation.
  9. **Content Quality & NLP**: Flesch-Kincaid readability (WCAG 3.1.5), active voice, plain language, and inclusive terminology.
* **Multi-Viewport Visual Evidence & Image Capture**:
  * **Desktop Capture (1280px)**: Full-page high-definition WebP screenshots for bounding-box bounding overlays and visual occurrence verification.
  * **Mobile & Reflow Capture (320px)**: Automated full-page rendering at 320px CSS viewport width to audit WCAG 1.4.10 Reflow compliance without horizontal scrolling.
  * **Text Spacing Stress-Test (WCAG 1.4.12)**: Automated stylesheet override injection (`line-height: 1.5`, `letter-spacing: 0.12em`, `word-spacing: 0.16em`, `margin-bottom: 2em`) to verify that text containers do not truncate or collide under user styling.
  * **Journey Step Traceability**: Captures sequential screenshots at every user interaction step throughout recorded end-to-end flows.
* **Smart Scoping & Infrastructure Diagnostics**: Distinguishes between DOM template elements, global asset/build pipelines, and site-wide server/hosting configurations (Gzip compression, cache TTLs, HTTP/2, TTFB). Features dedicated visualizers including critical request chain waterfall trees, asset savings tables, and copyable server configuration snippets (`.htaccess` / Nginx).
* **Smart Component Deduplication**: Identifies shared template and component signatures to collapse thousands of repetitive page violations into single, actionable template fixes.
* **Chrome DevTools Journey Orchestration**: Record multi-step interactive user journeys directly in Chrome DevTools Recorder, export as standard JSON, and import into Site Audit for automated headless replay.
* **In-Situ Visual Inspector**: Sandbox inspector highlighting failing DOM nodes in real time with an interactive 320px / 1280px viewport switcher for instant WCAG reflow verification.
* **Instance-Isolated Worker & Monitoring Suite**: Dedicated real-time monitoring suite with 4 focused views: Scan Queue & Concurrency Scaler, Completed Scan History, Discovery Crawler & Sitemap Overview, and Export/Report Generation. Enforces strict process isolation for multi-instance deployments on shared VPS environments with live cron pulse countdowns.
* **Compliance Statement & Export Suite**: Generates semantic HTML Public Web Accessibility Statements, customizable Microsoft Word (`.docx`) executive reports, PDF certificates, token-scoped HTML fragment embeds (WordPress / PHP / Bootstrap), and direct Shopify Admin API page sync.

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
npm install

# Set up local configuration
cp .env.example .env
```

### 3. Run Locally
```bash
# Terminal 1: Start the PHP application server
php -S localhost:8000 -t public router.php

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
npm test
```

For full details on testing environments, see [docs/testing.md](docs/testing.md).

---

## Internal Developer & Vibe-Coding Documentation

This repository contains focused technical specifications to guide local development, CI/CD, and AI-assisted engineering sessions:

| Document | Description |
| :--- | :--- |
| [docs/deployment-guide.md](docs/deployment-guide.md) | Production deployment via GitHub Actions to Plesk / Linux VPS. |
| [docs/local-setup.md](docs/local-setup.md) | Step-by-step local developer environment configuration. |
| [docs/testing.md](docs/testing.md) | PHPUnit, Vitest, and Playwright testing strategy and instructions. |
| [docs/engine-blueprint.md](docs/engine-blueprint.md) | Architectural standards and contracts for implementing new scanning engines. |
| [docs/scan-lifecycle.md](docs/scan-lifecycle.md) | Lifecycle walkthrough of scan jobs through the queue and worker runtime. |
| [docs/content-scanning-rules.md](docs/content-scanning-rules.md) | NLP metrics, readability thresholds, and vocabulary rules. |
| [docs/heuristics-scanner-logic.md](docs/heuristics-scanner-logic.md) | Technical logic for dynamic DOM mutation and focus heuristics. |
| [docs/neurodivergence-testbed-triggers.md](docs/neurodivergence-testbed-triggers.md) | Testbed HTML/CSS trigger recipes for neurodivergent heuristics. |
| [docs/docx-template-guide.md](docs/docx-template-guide.md) | Reference guide for editing Microsoft Word `.docx` report placeholders. |
| [docs/statement-publishing.md](docs/statement-publishing.md) | Setup guide for publishing statements to Shopify, WordPress, and bespoke PHP sites. |
| [.agents/rules/](.agents/rules/) | Behavioral guidelines and coding standards for AI-assisted development. |

---

## Full Documentation Portal

For complete end-user guides, architecture deep dives, compliance workflows, and API references, visit the official documentation portal:

👉 **[https://site-audit-docs.andrewwestley.co.uk/index.php](https://site-audit-docs.andrewwestley.co.uk/index.php)**
