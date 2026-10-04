# Documentation, Branching & Release Standards

## 1. Documentation Discipline (Mandatory)
Every significant feature, analytical engine enhancement, security hardening, or UI workflow change MUST be documented and flagged in the appropriate location:
1. **Repository ReadMe (`ReadMe.md`)**: High-level capability updates, configuration flags, quickstart steps, and changelog highlights.
2. **Dedicated Documentation Repository (`site-audit-docs`)**: All detailed architectural walkthroughs, screenshot references, visualizer guides, Word/PDF export template tokens, and deployment guides must be documented in the separate `site-audit-docs` repo (`../site-audit-docs/content/*.md`).
3. **No Undocumented Features**: Never close a user request involving a functional addition or UI overhaul without synchronizing documentation in `site-audit-docs`. Do not maintain a redundant `docs-site/` folder in this repository.

## 2. Git Branching & Release Strategy
All code modifications must follow a disciplined, predictable branching lifecycle:
- **`main` Branch**: Production-ready, stable, and always passing test suites (`phpunit`, `vitest`, `playwright`).
- **Feature Branches (`feature/<feature-name>`)**: All new scanning engines, export templates, and UI components are developed on isolated feature branches before merging.
- **Bugfix Branches (`fix/<issue-name>`)**: Security patches, regression fixes, and edge-case handling.
- **Semantic Versioning (`vMAJOR.MINOR.PATCH`)**:
  - `MAJOR`: Breaking changes to the database schema or scan engine APIs.
  - `MINOR`: New scanning engines, export formats, or major UI views.
  - `PATCH`: Bug fixes, security hardenings, and documentation updates.
- **Tagged Releases**: Every production milestone is tagged with an annotated Git tag (e.g. `git tag -a v1.2.0 -m "Release v1.2.0: Multi-format report export & visualizers"`).

## 3. Public Demo & Multi-Instance Safeguards
- When operating in public demo mode (`DEMO_MODE=true` / `PUBLIC_READONLY=true`), all write, mutate, delete, and crawler-triggering endpoints must be strictly disabled.
- Zero production customer domains or private test data must ever be present in public demo instances.
