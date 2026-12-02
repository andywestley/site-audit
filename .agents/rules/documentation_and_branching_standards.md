# Documentation, Branching & Release Standards

## 1. Documentation Discipline & Explicit Triggers (Mandatory)
Every significant feature, analytical engine enhancement, security hardening, or UI workflow change MUST be documented in the appropriate location BEFORE closing a task or committing changes.

### Explicit Trigger Matrix:
| Trigger Event | Files Modified | Mandatory Documentation Actions |
| :--- | :--- | :--- |
| **UI Presentation / Visualizers** | `public/views/`, `public/includes/`, CSS/JS | Update `site-audit-docs` (`content/*.md`) guides & summarize in [ReadMe.md](file:///c:/Users/Andrew/Documents/github/site-audit/ReadMe.md). |
| **Scan & Heuristic Engines** | `worker/engines/`, `worker/scanner.js`, `remediation_dictionary.json` | Update [docs/scan-lifecycle.md](file:///c:/Users/Andrew/Documents/github/site-audit/docs/scan-lifecycle.md) & engine architecture in `site-audit-docs`. |
| **Export & Reporting Tokens** | `src/PromptExportService.php`, `WordRenderer.php`, Export APIs | Update Word/PDF token reference tables & AI diagnostic export guides in `site-audit-docs`. |
| **Server & Deployment Config** | `.github/workflows/`, server scripts, `.htaccess` | Update [docs/deployment-guide.md](file:///c:/Users/Andrew/Documents/github/site-audit/docs/deployment-guide.md) & hosting config docs in `site-audit-docs`. |

### Dedicated Documentation Repository (`site-audit-docs`):
- All detailed user walkthroughs, visualizer diagrams, screenshots, and token references belong in `../site-audit-docs/content/*.md`.
- **No Undocumented Features:** Never complete or commit a functional addition or UI overhaul without synchronizing `site-audit-docs`.

---

## 2. Active Git Branching Lifecycles

### Pre-Implementation Requirement (BEFORE Any Code Changes):
- **`main` Branch is Protected:** Never make code modifications directly on `main` for new features or bug fixes.
- **Immediate Branch Creation:** At the very start of any task involving feature additions, UI redesigns, or bug fixes:
  - Check current branch via `git branch --show-current`.
  - If on `main`, immediately create and switch to the dedicated branch **before editing or creating any files**:
    - Features & UI Overhauls: `git checkout -b feature/<feature-name>`
    - Bug Fixes & Patches: `git checkout -b fix/<issue-name>`
  - Inform/confirm the branch name with the user.

### Pre-Commit Checklist (Mandatory Gateway):
Before executing `git commit` or `git push`, the agent must verify:
1. **Branch Verification:** Confirm we are on a `feature/*` or `fix/*` branch, NOT `main`.
2. **Test Suite:** Execute and pass test suite (`vendor/bin/phpunit`).
3. **Docs Check:** Ensure all triggered documentation files (`site-audit-docs`, `ReadMe.md`, `docs/scan-lifecycle.md`) have been updated in lockstep with the code changes.
4. **Clean Diff:** Verify `git status` contains no untracked scratch files or local debug scripts.

---

## 3. Semantic Versioning & Release Strategy
- **Semantic Versioning (`vMAJOR.MINOR.PATCH`)**:
  - `MAJOR`: Breaking changes to database schema or engine APIs.
  - `MINOR`: New scanning engines, export formats, or major UI views.
  - `PATCH`: Bug fixes, security hardenings, and documentation updates.
- **Tagged Releases:** Production milestones must be tagged with annotated Git tags (e.g. `git tag -a v1.3.0 -m "Release v1.3.0: Lighthouse waterfall trees & infrastructure scoping"`).

---

## 4. Public Demo & Multi-Instance Safeguards
- When operating in public demo mode (`DEMO_MODE=true` / `PUBLIC_READONLY=true`), all write, mutate, delete, and crawler-triggering endpoints must be strictly disabled.
- Zero production customer domains or private test data must ever be present in public demo instances.
