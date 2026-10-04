# Document & Report Exporting Engine

Site Audit includes an asynchronous document generation engine designed to transform audit findings into executive presentations, technical work orders, and legal statements.

---

## 4 Standard Report Orientations

1. **Executive Overview Report** (`report_overview.docx` / PDF / HTML / MD):
   - Health score, radar chart, WCAG Level A/AA/AAA adherence summary, and top systemic priority issues.
2. **Engine Technical Audit Report** (`report_engine.docx` / PDF / HTML / MD):
   - Findings categorized across the 8 scanning engines with remediation advice and Top Affected Pages tables.
3. **Page & Journey Developer Inventory** (`report_page.docx` / PDF / HTML / MD):
   - Comprehensive URL-by-URL audit breakdown with exact selectors, HTML context, and line numbers.
4. **Formal Accessibility Statement** (WCAG 2.2 Compliant):
   - Public compliance declaration with organization metadata, contact details, and structured non-compliance disclosures.

---

## Word Template Engine (`.docx`)

Unlike converters that output messy HTML inside a Word wrapper, Site Audit uses **PHPWord** to clone native `.docx` templates.

### Dynamic Block Tokens
- `${ENGINE_BLOCK}` ... `${/ENGINE_BLOCK}`: Iterates across all active audit engines.
- `${PAGE_BLOCK}` ... `${/PAGE_BLOCK}`: Loops through all audited page URLs.
- `${EI_BLOCK}` ... `${/EI_BLOCK}`: Iterates over engine issues.
- `${EIP_BLOCK}` ... `${/EIP_BLOCK}`: Repeats rows of affected pages.
- `${JOURNEY_BLOCK}` ... `${/JOURNEY_BLOCK}`: Iterates through recorded user journeys.

---

## AI Diagnostic Prompt Export

Site Audit formats complete diagnostic contexts tailored for AI coding assistants (Antigravity, Claude, ChatGPT, Cursor).

### Output Includes:
- Target URL and page context.
- Exact failing HTML source snippets and line numbers.
- Unique CSS selector path.
- Specific WCAG Success Criteria and remediation guidelines.
- Target framework coding constraints.
