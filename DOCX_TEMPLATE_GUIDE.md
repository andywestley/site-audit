# Word Report Template Guide

This guide describes how to create professional `.docx` templates for the Three standard FourCore report orientations.

## Placeholder Format
All placeholders follow the format `${placeholder_name}`. You can apply any formatting (color, bold, font size) to the placeholder in Word, and it will be preserved.

---

## 1. Overview Report (Executive Summary)
*File naming convention: `templates/report_overview.docx`*

The Overview report is designed for non-technical stakeholders. It focuses on high-level scores and site-wide summaries.

| Category | Recommended Structure |
| :--- | :--- |
| **Header** | Place `${site_name}`, `${site_url}`, and `${date}` at the top. |
| **Score Card** | Use `${health_score}` and `${status}` in a prominent callout. |
| **WCAG Summary** | Use a table for `${count_a}`, `${count_aa}`, and `${count_aaa}`. |
| **Top Priority Issues** | Create a table with a row for `${i_message}`, `${i_level}`, and `${i_total}`. |
| **Engine Quality** | Create a table with a row for `${e_label}`, `${e_coverage}`, and `${e_score}`. |

---

## 2. Engine Report (Technical Audit)
*File naming convention: `templates/report_engine.docx`*

The Engine report provides a deep dive into each analysis engine (Static, Journey, Heuristic, etc.). This requires **nested repeating blocks**.

### Recommended Structure:
1.  **Engine Section**: Surround your entire section (Title, Summary, Table) with `${ENGINE_BLOCK}` and `${/ENGINE_BLOCK}`.
2.  **Section Title**: Use `${engine_name}` as your heading within the block.
3.  **Issue Table**: Create a table within the block. Place these in the repeating data row:
    -   `${ei_message}`: The issue description.
    -   `${ei_code}`: The rule code.
    -   `${ei_remediation}`: The technical fix.
    -   `${ei_total_instances}`: Total count for this engine.

---

## 3. Page Report (Developer Inventory)
*File naming convention: `templates/report_page.docx`*

The Page report breaks down findings by individual URL. This also uses **nested repeating blocks**.

### Recommended Structure:
1.  **Page Section**: Surround your section with `${PAGE_BLOCK}` and `${/PAGE_BLOCK}`.
2.  **Section Title**: Use `${p_url}` as your heading within the block.
3.  **Findings Table**: Create a table within the block. Place these in the repeating data row:
    -   `${pe_label}`: The engine that found the issue.
    -   `${pi_message}`: The specific violation.
    -   `${pi_count}`: Instances on this page.
    -   `${pi_remediation}`: How to fix it.

---

## Best Practices
1.  **Naming Convention**: The system looks for `report_overview.docx`, `report_engine.docx`, and `report_page.docx` in your `templates/` folder.
2.  **Repeating Rows**: Standard repeating rows MUST be in a single standard table row.
3.  **Repeating Blocks**: Blocks (marked `${BLOCK_NAME}`) can span multiple paragraphs or tables.

---

# Data Dictionary (Reference)

This section serves as the single source of truth for all available placeholders.

## A. Global Site Metadata
*Available in ALL report types.*

| Placeholder | Description | Example Output |
|:---|:---|:---|
| `${site_name}` | The name of the audit site | "IET PEMD" |
| `${site_url}` | The base URL of the site | "https://example.com" |
| `${date}` | Report generation date | "21 March 2026" |
| `${audit_target}` | The compliance target | "WCAG 2.2 AA" |
| `${health_score}` | SevenCore Omni-Score (0-100) | "64%" |
| `${status}` | Score-based status | "POOR", "FAIR", "EXCELLENT" |
| `${total_issues}` | Grand total instances (all engines) | "1157" |
| `${total_unique_issues}` | Grand total unique issue types | "58" |
| `${pages_scanned}` | Count of pages scanned | "17" |

## B. WCAG 2.2 Compliance Summary
*Typically used in the Overview report.*

| Placeholder | Description | Level |
|:---|:---|:---|
| `${count_a}` | Total instances of Level A issues | A |
| `${count_aa}` | Total instances of Level AA issues | AA |
| `${count_aaa}` | Total instances of Level AAA issues | AAA |
| `${unique_a}` | Unique types of Level A issues | A |
| `${unique_aa}` | Unique types of Level AA issues | AA |
| `${unique_aaa}` | Unique types of Level AAA issues | AAA |

## C. WCAG 3.0 Preview (Experimental)
| Placeholder | Description | Example |
|:---|:---|:---|
| `${wcag3_avg_score}` | Average score across categories (0-4) | "3.2" |
| `${wcag3_status}` | Eligibility status | "Bronze", "Below Bronze" |
| `${wcag3_vision}` | Vision category score (0-4) | "3.2" |
| `${wcag3_visual}` | Visual category score (0-4) | "2.8" |
| `${wcag3_hearing}` | Hearing category score (0-4) | "4.0" |
| `${wcag3_motor}` | Motor category score (0-4) | "3.5" |
| `${wcag3_keyboard}` | Keyboard category score (0-4) | "3.0" |
| `${wcag3_cognitive}` | Cognitive category score (0-4) | "2.5" |
| `${wcag3_language}` | Language category score (0-4) | "3.8" |

## D. Engine Report Details
*Requires `${ENGINE_BLOCK}`.*

| Placeholder | Description | Scope |
|:---|:---|:---|
| `${engine_name}` | Name of the current engine section | Block Scope |
| `${ei_message}` | **[Repeat Row]** Issue description | Inner Table |
| `${ei_code}` | Rule code for the issue | Inner Table |
| `${ei_remediation}` | Recommended fix | Inner Table |
| `${ei_page_count}` | Count of pages affected | Inner Table |
| `${ei_total_instances}` | Total instances for this engine | Inner Table |

## E. Page Report Details
*Requires `${PAGE_BLOCK}`.*

| Placeholder | Description | Scope |
|:---|:---|:---|
| `${p_url}` | Formatted URL for the page section | Block Scope |
| `${pe_label}` | **[Repeat Row]** Engine that found the issue | Inner Table |
| `${pi_message}` | **[Repeat Row]** Issue description | Inner Table |
| `${pi_count}` | Instance count on this page | Inner Table |
| `${pi_code}` | Rule code for the issue | Inner Table |
| `${pi_wcag}` | WCAG Criteria mapping | Inner Table |
| `${pi_remediation}` | Recommended fix | Inner Table |
