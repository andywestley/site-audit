# Site Audit Docs Architecture & Chapter Mapping

## Repository Reference: `site-audit-docs`
* **Path:** `../site-audit-docs/` (sibling directory)
* **Production URL:** `https://site-audit-docs.andrewwestley.co.uk/`
* **Framework:** Zero-database PHP 8.2+ Markdown renderer with Bootstrap 5.

## 10-Chapter Content Mapping
| Chapter File | Topics Covered | When to Update |
| :--- | :--- | :--- |
| `01-system-overview-and-philosophy.md` | Core philosophy, privacy, alert fatigue, SaaS comparison | New high-level product pillars |
| `02-architecture-and-deployment.md` | PHP + Node hybrid, MariaDB, Plesk, GitHub Actions | Infrastructure, DB schema, or CI/CD changes |
| `03-the-8-scanning-engines.md` | All 8 scanning engines, check catalogs, thresholds | New engines, rules, or Lighthouse visualizers |
| `04-user-journey-orchestration.md` | Chrome DevTools Recorder workflows & step schemas | Journey recorder or step changes |
| `05-testbed-case-studies.md` | 3 live testbeds (`inaccessible`, `coga`, `content`) | New testbed trigger cases |
| `06-issue-triage-and-remediation.md` | Smart deduplication, multi-scope triage, In-Situ inspector | Triage UI, inspector, or scoping updates |
| `07-content-quality-and-readability.md` | Retext NLP pipeline, reading grade, vocabulary rules | Readability engine or dictionary additions |
| `08-brand-values-resonance.md` | Brand value pillars, tone consistency, resonance scoring | Brand engine scoring updates |
| `09-compliance-statements-and-reporting.md` | HTML statements, Word (`.docx`), PDF certificates | Export tokens, templates, or statement layout |
| `10-cli-and-api-reference.md` | CLI crawler flags, worker daemon, REST endpoints | CLI options, worker flags, API routes |

## Operational Rules for Updating Docs
1. **Asset Minification:** When modifying `public/css/style.css` or `public/js/app.js` in `site-audit-docs`, run `npm run minify` to update `*.min.css` and `*.min.js`.
2. **Screenshot Automation:** Managed via `scripts/screenshots.config.json` and `scripts/capture_screenshots.js`.
3. **Synchronization Check:** Before completing any feature or UI overhaul in `site-audit`, update the corresponding `content/*.md` file in `../site-audit-docs/`.
