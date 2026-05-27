# Word Report Template Guide

This guide describes how to create professional `.docx` templates for the Three standard Site Audit report orientations.

## Placeholder Format
All placeholders follow the format `${placeholder_name}`. You can apply any formatting (color, bold, font size) to the placeholder in Word, and it will be preserved.

---

## 1. Overview Report (Executive Summary)
*File naming convention: `templates/report_overview.docx`*

The Overview report is designed for non-technical stakeholders. It focuses on high-level scores and site-wide summaries.

| Category | Recommended Structure |
| :--- | :--- |
| **Header** | Place `${site_name}`, `${site_url}`, `${health_score}`, and `${date}` at the top. |
| **Score Card** | Use `${health_score}` and `${status}` in a prominent callout. |
| **Audit Coverage** | Use the `${ENGINE_BLOCK}` table (see below) to show per-engine scores and stats. |
| **WCAG Summary** | Use a table for `${count_a}`, `${count_aa}`, and `${count_aaa}`. |
| **Top Priority Issues** | Create a table with a row for `${i_message}`, `${i_level}`, and `${i_total}`. |

### 📊 Global Engine Summary Table
A repeating summary table of all audit engines. Works in **Overview**, **Engine**, and **Page** orientations.
1.  Create a table with 5 columns: Label, Score, Unique, Total, and Coverage.
2.  Surround the table row with `${ENGINE_BLOCK}` and `${/ENGINE_BLOCK}`.
3.  Use these tags in the row: `${e_label}`, `${e_score}`, `${e_unique}`, `${e_total}`, `${e_coverage}`.

---

## 2. Engine Report (Technical Audit)
*File naming convention: `templates/report_engine.docx`*

The Engine report provides a deep dive into each analysis engine.

### Option A: Standard Table (Recommended)
1.  Surround your section with `${ENGINE_BLOCK}` and `${/ENGINE_BLOCK}`.
2.  Inside, create a table. Place `${ei_message}` in the data row you wish to repeat.

### ⚠️ Important: Rules for Stability (Avoid Corruption)
To prevent your exported documents from becoming "corrupt" or failing to open, follow these three critical rules:

#### 1. The "Rule of Tables"
**Never place a block marker (`${PAGE_BLOCK}`, `${PI_BLOCK}`, etc.) inside a table cell if the block is intended to repeat that table.**
*   **Correct (Block)**: Put the marker in a plain paragraph *above* the table (repeats the whole table).
*   **Correct (Row)**: Put `${EIP_BLOCK}` and `${/EIP_BLOCK}` **inside the table cells** of the row you want to repeat (repeats ONLY the row).
*   **Incorrect**: Putting a block marker in the first cell but forgetting to close it in the last cell of the same row.

#### 2. Clear Paragraphs
Always place block markers on their **own line** (in their own paragraph). Do not mix them with other text or placeholders on the same line.

#### 3. Trailing Space
Always add **one or two empty lines (paragraphs)** at the very end of your document, *after* the final `${/PAGE_BLOCK}` tag. This ensures the tag doesn't get "stuck" to the document's internal section properties, which can cause truncation.

#### 4. Use Native Word
Avoid editing templates in **Google Docs** or other online editors if possible. These editors often "clean" the XML in ways that can break the technical markers used for repetitive data. Use the Microsoft Word desktop app for best results.

### Option B: Detailed Technical Audit (Comprehensive)
The most in-depth report, mimicking the dashboard's **Issue Details** view.
1.  Surround your engine section with `${ENGINE_BLOCK}` and `${/ENGINE_BLOCK}`.
2.  Inside, use `${engine_name}` as a header.
3.  Surround each issue with `${EI_BLOCK}` and `${/EI_BLOCK}`.
4.  Inside `${EI_BLOCK}`, use `${ei_label}`, `${ei_description}`, and `${ei_solution}`.
5.  To list affected pages, create a table and surround the row with `${EIP_BLOCK}` and `${/EIP_BLOCK}`.
6.  Use `${eip_path}` and `${eip_count}` in that row.
7.  **Limit Rows**: Use `${EIP_BLOCK:5}` to only show the Top 5 affected pages. The system will automatically truncate the dataset for you.

---

## 3. Page Report (Developer Inventory)
*File naming convention: `templates/report_page.docx`*

The Page report breaks down findings by individual URL. NOTE: Journeys (interaction steps) are now excluded from `${PAGE_BLOCK}` and have their own section below.

### Recommended Structure:
1.  Surround your page section with `${PAGE_BLOCK}` and `${/PAGE_BLOCK}`.
2.  **Section Title**: Use `${p_url}` as your heading.
3.  **Metrics**: Use placeholders like `${p_score}`, `${p_grade}`, and `${p_words}` for page-level data.
4.  **Findings**: 
    -   **Table**: Use a table with a row for `${pi_message}`.
    -   **Detailed Cards**: Use the `${PI_BLOCK}` ... `${/PI_BLOCK}` tags around a section of text/headings for each violation.

---

## 4. Journey Report (Interaction Audit)
*File naming convention: `templates/report_page.docx` (included in Page orientation)*

Journeys simulate user flows and are reported separately from static URLs.

### Recommended Structure:
1.  Surround your journey section with `${JOURNEY_BLOCK}` and `${/JOURNEY_BLOCK}`.
2.  **Section Title**: Use `${j_name}` as your heading.
3.  **Findings**: 
    -   **Detailed Cards**: Use the `${JI_BLOCK}` ... `${/JI_BLOCK}` tags around a section of text/headings for each violation.
    -   **Placeholders**: Use `${ji_message}`, `${je_label}`, `${ji_count}`, and `${ji_remediation}` inside the inner block.

---

## Pro Tips for Advanced Layouts

> [!TIP]
> **Borderless Tables for "Cards"**
> If you want a complex layout for each issue (e.g. description on top, remediation in a bullet list below) but still want to use simple Row Cloning, create a **single-cell table with no borders**. 
> Place all your placeholders (`${pi_message}`, `${pi_remediation}`, etc.) inside that one cell, arranged however you like. 
> The system will clone the "cell" as a single unit, creating a clean "card" look without requiring technical block nesting.

> [!NOTE]
> **Placeholder Suffixes**
> When using nested blocks (like `${PI_BLOCK}` inside `${PAGE_BLOCK}`), the system internally adds suffixes like `${p_url#1}` and `${pi_message#1#1}`. You do NOT need to add these in your Word template; just use the base names.

---

# Data Dictionary (Reference)

## A. Global Site Metadata
| Placeholder | Description | Example Output |
|:---|:---|:---|
| `${site_name}` | The name of the audit site | "IET PEMD" |
| `${site_url}` | The base URL of the site | "https://example.com" |
| `${health_score}` | Site Audit Omni-Score (0-100) | "64%" |
| `${status}` | Score-based status | "POOR", "FAIR", "EXCELLENT" |

## B. Engine Report Details (Technical)
*Requires `${ENGINE_BLOCK}`. Issue level supports `${EI_BLOCK}` or Row Cloning.*

| Placeholder | Description | Scope |
|:---|:---|:---|
| `${engine_name}` | Name of the current engine section | Block Scope |
| `${ei_label}` | **[Repeat Block]** Human-readable name of the issue type | `EI_BLOCK` |
| `${ei_category}` | The severity level (Error, Warning, etc.) | `EI_BLOCK` |
| `${ei_description}` | In-depth technical explanation of the issue | `EI_BLOCK` |
| `${ei_impact}` | Description of the user impact of the issue | `EI_BLOCK` |
| `${ei_solution}` | Step-by-step remediation instructions | `EI_BLOCK` |
| `${ei_references}` | List of WCAG or technical reference links | `EI_BLOCK` |
| `${eip_path}` | **[Repeat Row]** Root-relative path of an affected page | `EIP_BLOCK` |
| `${eip_count}` | Instance count for this issue on this specific page | `EIP_BLOCK` |

## C. Page & Journey Details (Inventory)

### Page-Level Data (Requires `${PAGE_BLOCK}`)
| Placeholder | Description | Scope |
|:---|:---|:---|
| `${p_url}` | Formatted URL for the page section | Block Scope |
| `${p_score}` | Page-level Accessibility Score (0-100) | Block Scope |
| `${p_interactivity}` | Interactivity & JS Health Score | Block Scope |
| `${p_metadata}` | SEO & Social Metadata Health Score | Block Scope |
| `${p_grade}` | Content Readability Grade Level (Flesch-Kincaid) | Block Scope |
| `${p_words}` | Total Word Count on page | Block Scope |
| `${p_reading_time}` | Estimated reading time | Block Scope |
| `${pi_message}` | **[Repeat Row/Block]** Issue description (`PI_BLOCK`) | Inner Table/Block |
| `${pe_label}` | Engine that found the issue | Inner Table/Block |
| `${pi_count}` | Instance count on this page | Inner Table/Block |
| `${pi_remediation}` | Recommended fix | Inner Table/Block |
| `${pi_impact}` | User impact of this specific issue | Inner Table/Block |
| `${pi_references}` | Reference links for remediation | Inner Table/Block |

### Journey-Level Data (Requires `${JOURNEY_BLOCK}`)
| Placeholder | Description | Scope |
|:---|:---|:---|
| `${j_url}` | The technical identifier for the journey | Block Scope |
| `${j_name}` | Human-readable name for the journey | Block Scope |
| `${j_score}` | Overall accessibility score for the journey | Block Scope |
| `${j_issues}` | Total count of issues in the journey | Block Scope |
| `${ji_message}` | **[Repeat Block]** Issue description (`JI_BLOCK`) | Inner Block |
| `${je_label}` | Engine that found the issue | Inner Block |
| `${ji_count}` | Instance count in this journey | Inner Block |
| `${ji_remediation}` | Recommended fix | Inner Block |

### Page Brand Values (Nested in PAGE_BLOCK)
Used within `${PV_BLOCK}` / `${/PV_BLOCK}` to list resonance per value.
| Placeholder | Description | Example |
| :--- | :--- | :--- |
| `${pv_name}` | Name of the brand value | `Trust` |
| `${pv_score}` | Resonance score percentage for this value | `85%` |
| `${pv_core}` | List of core keywords matched | `safe, secure` |
| `${pv_expanded}` | List of expanded/thesaurus keywords matched | `reliable` |

**Site-wide Metrics (Available in ALL Page/Engine reports):**
You can also use global metrics like `${health_score}`, `${total_issues}`, `${wcag22a_total}`, and all `${wcag3_*}` placeholders in your Page and Engine reports.
