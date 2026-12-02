# Content & Editorial Remediation Report: {{site_name}}

Actionable Copywriting, Readability, and Content Accessibility Backlog

| Property | Details |
| :--- | :--- |
| **Site Name** | {{site_name}} |
| **Target URL** | {{site_url}} |
| **Organization** | {{org_name}} |
| **Audit Date** | {{generated_date}} |
| **Total Editorial Issues** | **{{total_editorial_issues}}** |
| **Pages Requiring Copy Edits** | **{{affected_pages_count}}** |

---

## 1. Executive Summary & Purpose

This report isolates all issues across the site audit scan that require **editorial copy, content restructuring, or text rewriting**. Unlike technical developer backlogs focusing on HTML/CSS frameworks and ARIA attributes, these findings can be resolved directly inside your content management system (CMS) by writers, editors, and marketing teams.

### Editorial Pillars Covered
1. **Page Titles & Metadata:** Search engine snippets, page `<title>` tags, and social cards that require concise, compelling descriptions.
2. **Links & Calls to Action:** Vague links (such as "click here" or "read more") and unlabelled interactive icons needing clear destination text.
3. **Images & Media Descriptions:** Images lacking alternative text (alt text), redundant filenames used as descriptions, and video frame titles.
4. **Readability & Plain English:** High reading ages, passive voice, complex sentence syntax, and jargon that should be simplified to plain English.
5. **Content Structure & Clarity:** Dense walls of text exceeding 150 words, skipped heading hierarchies, and instructions relying solely on visual characteristics.

---

{{#if quick_wins}}
## 2. Priority Quick Wins (High Impact / Immediate Fixes)

The following items can typically be rewritten in seconds inside the CMS and provide immediate accessibility and SEO gains:

{{#foreach quick_wins}}
### {{page_title}} (`{{page_path}}`)
* **Category:** {{category_label}}
* **Issue Rule:** {{title}} (`{{code}}`)
* **Current Text:** `{{current_text}}`
* **Editorial Recommendation:** {{guidance}}

---
{{/foreach}}
{{/if}}

## 3. Page-by-Page Editorial Worksheets

Review each page below, identify the flagged copy snippets, and update the text in your CMS using the provided editorial recommendations.

{{#foreach pages}}
### {{page_index}}. {{title}}
* **Page URL:** [{{url}}]({{url}})
* **Total Copy Updates Needed:** {{issue_count}}

{{#foreach categories}}
#### {{label}} ({{count}})

{{#foreach items}}
##### [ ] {{title}}
* **Severity:** {{severity}} &bull; **Rule Code:** `{{code}}`{{#if wcag_criteria}} &bull; **Criteria:** `{{wcag_criteria}}`{{/if}}
* **CMS Location / Selector:** `{{selector}}`
* **Current Copy / Context:**
> {{current_text}}

* **Editorial Action / How to Rewrite:**
> {{guidance}}

---
{{/foreach}}
{{/foreach}}

---
{{/foreach}}

*Report generated automatically by Site Audit for {{site_name}} on {{generated_date}}.*
