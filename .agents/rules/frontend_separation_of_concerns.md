# Frontend Separation of Concerns (CSS & JavaScript Factoring)

## Purpose & Scope
This rule enforces strict architectural discipline across all views and templates (`.php`, `.html`) to ensure clean separation of concerns. Inline CSS (`<style>` tags or inline component styling) and embedded JavaScript (`<script>` tags containing application logic) are strictly prohibited in view files.

## Key Principles & Guardrails

1. **No Embedded CSS in PHP/HTML Templates**:
   - Never inject `<style>` blocks directly into `.php` view templates.
   - Component styles, table modifications, animations, and custom utility classes must be placed in external CSS files under `public/assets/css/` (e.g., `app.css` or dedicated feature stylesheets like `site_form.css`, `issue_occurrence.css`).
   - Use Bootstrap utility classes directly in markup instead of inline `style="..."` rules wherever possible.

2. **No Embedded JavaScript in PHP/HTML Templates**:
   - Never write application logic, API polling functions, event handlers, or page state inside inline `<script>` blocks in `.php` files.
   - All interactive logic, DOM event listeners, pagination, and API fetch calls must reside in external modular JS files (e.g., `public/js/` or `public/assets/js/`).
   - Include external scripts using cache-busted paths with `filemtime()`:
     ```php
     <script src="/js/feature_name.js?v=<?= filemtime(__DIR__ . '/../js/feature_name.js') ?>"></script>
     ```

3. **Refactoring Rule on Modification**:
   - When modifying an existing PHP view template containing legacy embedded `<style>` or `<script>` tags, proactively extract and refactor the styles and scripts into their respective external files.
