# Website Audit Report: {{site_name}}
**URL:** {{site_url}}
**Date:** {{date}}

---

## Report Specifications
- **Target Audience:** {{audience_label}}
- **Report Orientation:** {{orientation_label}}
- **Analysis Engines:** {{active_engines}} of 6 active
- **Compliance Target:** {{audit_target}}

---

## Table of Contents
1. [Executive Summary & Outlook](#1-executive-summary--outlook)
2. [Consolidated Action Plan (CAP)](#2-consolidated-action-plan-cap)
3. [Detailed Analysis Breakdown](#3-detailed-analysis-breakdown)
{{#foreach sections}}
   - [{{section_title}}](#{{section_title}})
{{/foreach}}

---

## 1. Executive Summary & Outlook
The current site health is **{{compliance_status}} Compliant** against **{{audit_target}}**.

| Metric | Value |
| :--- | :--- |
| **Health Score** | {{health_score}}% |
| **Total Issues** | {{total_issues}} |
| **Pages Scanned** | {{pages_scanned}} |
| **Active Engines** | {{active_engines}}/6 |

---

## 2. Consolidated Action Plan (CAP)
The following items have been prioritized based on impact and volume.

{{#foreach cap}}
### {{index}}. {{message}}
- **Engine:** {{engine_id}}
- **Issue Code:** `{{code}}`
- **Impact:** {{page_count}} Pages / {{total_count}} Instances
{{/foreach}}

---

## 3. Detailed Analysis Breakdown
*Orientation: {{orientation_label}}*
*Audience: {{audience_label}}*

{{#foreach sections}}
### {{section_title}}

{{#foreach issues}}
#### {{message}}
- **Type:** {{type}}
- **Code:** `{{code}}`
- **WCAG:** {{wcag}}
- **Instances:** {{total_count}}
{{#if has_remediation}}

> **Why it matters:** {{rem_impact}}
>
> **How to fix:** {{rem_fix}}
{{/if}}

{{#if page_list_html}}
**Sample URLs:**
{{page_list_html}}
{{/if}}

{{/foreach}}
---
{{/foreach}}

*End of Audit Report.*
