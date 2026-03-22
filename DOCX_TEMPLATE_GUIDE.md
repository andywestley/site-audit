# Word Report Template Guide

This guide describes how to create professional `.docx` templates for use with the FourCore report generator. By using a template, you can design your score cards, tables, and branding directly in Microsoft Word and let the system "mail merge" the data into your design.

## Placeholder Format
All placeholders must follow the format `${placeholder_name}`. You can apply any formatting (color, bold, font size) to the placeholder in Word, and it will be preserved in the final report.

---

## 1. Global Site Metrics (Omni-Score)
Use these for your header, main score card, and high-level summaries.

| Placeholder | Description | Example Output |
| :--- | :--- | :--- |
| `${site_name}` | The name of the audit site | "IET PEMD" |
| `${site_url}` | The base URL of the site | "https://example.com" |
| `${date}` | Report generation date | "21 March 2026" |
| `${audit_target}` | The compliance target | "WCAG 2.2 AA" |
| `${health_score}` | SevenCore Omni-Score (0-100) | "64" |
| `${status}` | Score-based status | "POOR", "FAIR", "EXCELLENT" |
| `${total_issues}` | Grand total instances (all engines) | "1157" |
| `${total_unique_issues}` | Grand total unique issue types | "58" |
| `${pages_scanned}` | Count of pages scanned | "17" |

---

## 2. WCAG 2.2 Compliance Summary
Detailed counts for the three main WCAG 2.2 compliance levels.

| Level | Unique Placeholder | Total Placeholder |
| :--- | :--- | :--- |
| **Level A (Critical)** | `${unique_a}` | `${count_a}` |
| **Level AA (Serious)** | `${unique_aa}` | `${count_aa}` |
| **Level AAA (Best Practice)** | `${unique_aaa}` | `${count_aaa}` |

---

## 3. Granular WCAG 2.2 Criteria Tags
Use these to show counts for specific WCAG 2.2 levels.

| Level | Unique Placeholder | Total Placeholder |
| :--- | :--- | :--- |
| **WCAG 2.2 A** | `${wcag22a_unique}` | `${wcag22a_total}` |
| **WCAG 2.2 AA** | `${wcag22aa_unique}` | `${wcag22aa_total}` |
| **WCAG 2.2 AAA** | `${wcag22aaa_unique}` | `${wcag22aaa_total}` |

---

## 4. Engine Breakdown Table (Repeating)
To replicate the "Scan Quality Summary" table from the dashboard, create a table in Word with a header row and **one data row**. Put these placeholders in the data row:

| Placeholder | Description |
| :--- | :--- |
| `${e_label}` | The name of the engine (e.g., "Static Accessibility") |
| `${e_unique}` | Count of unique issues found by this engine |
| `${e_total}` | Total instances found by this engine |
| `${e_coverage}` | "X Pages" or "X Journeys" coverage |
| `${e_score}` | The specific engine score (0-100) |

---

## 5. Section Tables (Repeating)
**Note**: All repeating tables are limited to the **Top 20** most frequent/critical items by default to prevent excessively long documents.

### Top Priority Issues Table
Place these in a single row of a table:
*   `${ti_message}`: The description of the issue.
*   `${ti_code}`: The internal rule code (e.g., `color-contrast`).
*   `${ti_level}`: The WCAG level (e.g., `Level AA`).
*   `${ti_page_count}`: Number of pages affected.
*   `${ti_total_count}`: Total occurrences across all pages.

### Page Inventory Table
Place these in a single row of a table:
*   `${p_url}`: The URL path of the page.
*   `${p_total_count}`: Total issues on this specific page.
*   `${p_resonance}`: The Brand Alignment score (%).

---

## Best Practices
1.  **Repeating Rows**: For all tables using `${ti_...}`, `${p_...}`, `${e_...}` or `${bv_...}`, the system expects to find them in a single row which it will then duplicate.
2.  **Color Formatting**: You can apply color formatting to the placeholders in your template (e.g., making `${health_score}` red) and the generator will preserve it.
3.  **File Location**: Save your template as `templates/audit_template.docx`.
