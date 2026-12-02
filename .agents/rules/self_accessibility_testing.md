# Local Accessibility Self-Audit Workflow

## Purpose & Scope
This workflow provides automated, headless accessibility self-auditing of Site Audit's own UI across all core views without risking recursive crawling loops or database queue interference.

## Key Principles & Guardrails
1. **Target Standard**: Strict focus on **WCAG 2.2 Level AA** compliance, followed by COGA / Cognitive Accessibility guidelines and advisory best practices.
2. **Multi-Engine Evaluation**: Runs Axe-core static scanner, COGA/neurodivergence scanner, and interaction heuristics scanner on all views.
3. **Safe Execution**: Never run discovery crawlers against the running instance; always use the standalone runner (`scripts/audit_self.js`).
4. **Historical Tracking**: Every audit snapshot is automatically preserved in `logs/self_audit_history.json` and rendered to `logs/self_accessibility_report.md`.

## Standard Commands
- **Run Full Self-Audit**:
  ```bash
  npm run audit:self
  ```
- **Inspect Historical Ledger & Remediation Trend**:
  ```bash
  npm run audit:history
  ```
- **Custom Target / Non-Headless Debugging**:
  ```bash
  node scripts/audit_self.js --url=http://localhost:8000 --no-headless
  ```

## Routine Verification Cycle
1. Ensure the local PHP development server is active:
   ```bash
   php -S localhost:8000 -t public router.php
   ```
2. Run `npm run audit:self` to evaluate the 11 key application views:
   - Login / Authentication (`/login.php`)
   - Global Dashboard (`/index.php`)
   - Add Site Form (`/add_site.php`)
   - Admin & System Logs (`/admin_logs.php`)
   - Journeys Management (`/journeys.php`)
   - Site Overview Dashboard (`/site/1/`)
   - Site Settings Form (`/site/settings.php?id=1`)
   - Engine: Neurodivergence (`/site/1/neurodivergence/`)
   - Engine: Static WCAG AA (`/site/1/static/`)
   - Issue Details Drilldown (`/site/1/issues/`)
   - Occurrence Detail Drilldown (`/site/static/occurrence.php`)
3. Review net deltas in the console output and `logs/self_audit_history.json`.
4. Prioritize template-level fixes (e.g., `header.php`, `app.css`, shared components) to maximize return on remediation.
