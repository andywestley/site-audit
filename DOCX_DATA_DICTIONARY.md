# DOCX Report Data Dictionary

This document serves as the single source of truth for all available placeholders when creating or modifying Word (.docx) report templates.

## 1. Global Site Metadata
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

## 2. WCAG 2.2 Compliance Summary
*Typically used in the Overview report.*

| Placeholder | Description | Level |
|:---|:---|:---|
| `${count_a}` | Total instances of Level A issues | A |
| `${count_aa}` | Total instances of Level AA issues | AA |
| `${count_aaa}` | Total instances of Level AAA issues | AAA |
| `${unique_a}` | Unique types of Level A issues | A |
| `${unique_aa}` | Unique types of Level AA issues | AA |
| `${unique_aaa}` | Unique types of Level AAA issues | AAA |

## 3. WCAG 2.2 Granular Metrics
*Detailed counts specifically categorized under 2.2 logic.*

| Placeholder | Description | Level |
|:---|:---|:---|
| `${wcag22a_total}` | Total instances (A) | A |
| `${wcag22aa_total}` | Total instances (AA) | AA |
| `${wcag22aaa_total}` | Total instances (AAA) | AAA |
| `${wcag22a_unique}` | Unique issues (A) | A |
| `${wcag22aa_unique}` | Unique issues (AA) | AA |
| `${wcag22aaa_unique}` | Unique issues (AAA) | AAA |

## 4. WCAG 3.0 Preview (Draft)
*Experimental metrics based on the WCAG 3.0 draft.*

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

## 5. Dynamic Table: Top Priority Issues
*Requires a table with a row containing these tags.*

| Placeholder | Description |
|:---|:---|
| `${i_message}` | **[Repeat Trigger]** The human-readable issue message |
| `${i_code}` | The rule code (e.g. `image-alt`) |
| `${i_level}` | The WCAG level (e.g. `Level A`) |
| `${i_pages}` | Number of pages affected |
| `${i_total}` | Total instances found |

## 6. Dynamic Table: Engine/Scan Quality Summary
*Summary of all active analysis engines.*

| Placeholder | Description |
|:---|:---|
| `${e_label}` | **[Repeat Trigger]** Engine Name (e.g. `Static Accessibility`) |
| `${e_unique}` | Unique issues found by this engine |
| `${e_total}` | Total instances found by this engine |
| `${e_coverage}` | Number of pages or journeys analyzed |
| `${e_score}` | Performance score (0-100) |

## 7. Dynamic Table: Page Inventory
*List of all scanned pages.*

| Placeholder | Description |
|:---|:---|
| `${p_url}` | **[Repeat Trigger]** Formatted URL path |
| `${p_issues}` | Total issues on this page |
| `${p_resonance}` | Brand Resonance score for this page |

## 8. Engine/Page Report Specifics
*Context-specific tags for more granular reports. (Experimental)*

-   **Engine Report**: Uses dynamic tables for Issue Lists and Affected Pages.
-   **Page Report**: Uses dynamic tables for Engine Groups and Remediation Lists.
