# Code Reuse, Anti-Duplication & Technical Debt Guardrails

## Purpose & Scope
This rule enforces strict architectural discipline across the codebase to prevent code duplication, reduce technical debt, and maximize code reuse across all engines and views.

## Key Principles & Guardrails

1. **Unified Handlers Over Per-Engine Clones**:
   - Never duplicate entire endpoint files across engines (e.g., creating 8 separate `occurrence.php` or `details.php` files for each engine).
   - Use centralized router mappings (`router.php`) pointing to single parameterized handlers (e.g. `public/site/issues/occurrence.php` driven by dynamic `$lensConfigMap`).
   - Only create dedicated sub-handlers when a domain has truly distinct, specialized workflows (e.g., `journeys/` multi-step flows or `values/` resonance filtering).

2. **Shared View Components as Single Sources of Truth**:
   - Layout elements, cards, and toolbars (e.g., `views/section_header.php`, `views/issue_occurrence_header.php`, `views/issue_occurrence_view.php`, `views/remediation_references.php`) must be shared components.
   - Avoid duplicating HTML/CSS structure in multiple view templates.

3. **Pre-Implementation Refactoring Assessment**:
   - When asked to add or modify features across engines or views, proactively review existing files for duplication and technical debt.
   - Prefer consolidating redundant logic before or alongside new changes rather than copy-pasting code into multiple files.

4. **Consistency Across Engine Lenses**:
   - Shared data dictionaries (`config/remediation_dictionary.json`), severity mappings, impact explanations, and visual feedback must stay aligned and unified across all 9 engines.
