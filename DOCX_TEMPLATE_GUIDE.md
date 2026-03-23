# Word Report Template Guide

This guide describes how to create professional `.docx` templates for use with the FourCore report generator.

## Placeholder Format
All placeholders must follow the format `${placeholder_name}`. You can apply any formatting (color, bold, font size) to the placeholder in Word, and it will be preserved.

---

## 1. Global Site Metrics
Used for headers, score cards, and high-level summaries.

| Placeholder | Description | Example Output |
|:---|:---|:---|
| `${site_name}` | The name of the audit site | "IET PEMD" |
| `${site_url}` | The base URL of the site | "https://example.com" |
| `${date}` | Report generation date | "23 March 2026" |
| `${audit_target}` | The compliance target | "WCAG 2.2 AA" |
| `${health_score}` | SevenCore Omni-Score (0-100) | "64%" |
| `${status}` | Score-based status | "POOR", "FAIR", "EXCELLENT" |
| `${total_issues}` | Grand total instances (all engines) | "1157" |
| `${total_unique_issues}` | Grand total unique issue types | "58" |
| `${pages_scanned}` | Count of pages scanned | "17" |

---

## 2. WCAG 2.2 Compliance Summary
Detailed counts for the three main WCAG 2.2 compliance levels.

| Level | Unique Placeholder | Total Placeholder |
| :--- | :--- | :--- |
| **Level A** | `${unique_a}` | `${count_a}` |
| **Level AA** | `${unique_aa}` | `${count_aa}` |
| **Level AAA** | `${unique_aaa}` | `${count_aaa}` |

*Note: For granular 2.2 specific tags, use `${wcag22a_total}`, `${wcag22aa_total}`, etc.*

---

## 3. WCAG 3.0 Preview (Experimental)
Experimental metrics based on the WCAG 3.0 draft.

| Placeholder | Description | Example |
|:---|:---|:---|
| `${wcag3_avg_score}` | Average score across categories (0-4) | "3.2" |
| `${wcag3_status}` | Eligibility status | "Bronze", "Below Bronze" |
| `${wcag3_is_bronze}` | Simple Yes/No for Bronze eligibility | "Yes" |
| `${wcag3_vision}` | Vision category score (0-4) | "3.2" |
| `${wcag3_visual}` | Visual category score (0-4) | "2.8" |
| `${wcag3_hearing}` | Hearing category score (0-4) | "4.0" |
| `${wcag3_motor}` | Motor category score (0-4) | "3.5" |
| `${wcag3_keyboard}` | Keyboard category score (0-4) | "3.0" |
| `${wcag3_cognitive}` | Cognitive category score (0-4) | "2.5" |
| `${wcag3_language}` | Language category score (0-4) | "3.8" |

---

## 4. Repeating Tables
To create a repeating table, add a table in Word with a header row and **exactly one data row**. Place the placeholders in the data row.

### Top Priority Issues Table
| Placeholder | Description |
| :--- | :--- |
| `${i_message}` | **[Repeat Trigger]** The issue description |
| `${i_code}` | The rule code (e.g. `image-alt`) |
| `${i_level}` | The WCAG level (e.g. `Level A`) |
| `${i_pages}` | Number of pages affected |
| `${i_total}` | Total occurrences found |

### Engine Breakdown Table
| Placeholder | Description |
| :--- | :--- |
| `${e_label}` | **[Repeat Trigger]** Engine name (Static, Journey, etc.) |
| `${e_unique}` | Count of unique issue types |
| `${e_total}` | Total instances found |
| `${e_coverage}` | Scan coverage (e.g. "15 Pages") |
| `${e_score}` | Performance score (0-100) |

### Page Inventory Table
| Placeholder | Description |
| :--- | :--- |
| `${p_url}` | **[Repeat Trigger]** The URL path |
| `${p_issues}` | Total issues on this page |
| `${p_resonance}` | Brand resonance score (%) |

---

## Best Practices
1.  **Repeating Rows**: Ensure repeating placeholders (marked with `[Repeat Trigger]`) are in a single standard table row.
2.  **Data Dictionary**: For a full list of all 40+ available placeholders, see the [DOCX_DATA_DICTIONARY.md](file:///c:/Users/Andrew/Documents/github/fourcore/DOCX_DATA_DICTIONARY.md).
