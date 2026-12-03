# Accessibility statement for {{site_name}}

This is an accessibility statement from **{{org_name}}**. This statement covers the following site(s):

| Property | Details |
| :--- | :--- |
| **Site name** | {{site_name}} |
| **Most recent automated testing score** | **{{accessibility_score}}%** |
| **Site URL** | {{site_url}} |
| **Last reviewed date** | {{date_reviewed}} |

{{#if is_public_sector}}*This statement and its format were created using the W3C Accessibility Statement Generator Tool and align with the [GOV.UK Model Accessibility Statement](https://www.gov.uk/government/publications/sample-accessibility-statement/sample-accessibility-statement-for-a-fictional-public-sector-website) standard under the Public Sector Bodies (Websites and Mobile Applications) (No. 2) Accessibility Regulations 2018.*{{/if}}{{#if is_private_sector}}*This accessibility statement follows the [W3C WAI Accessibility Statement](https://www.w3.org/WAI/planning/statements/) guidance and measures conformance against {{standard_name}}.*{{/if}}

> **At a glance:** {{at_a_glance_summary}}

---

## Table of contents

* [1. Measures to support accessibility](#1-measures-to-support-accessibility)
* [2. Technical specifications](#2-technical-specifications)
* [3. Compatibility with browsers and assistive technology](#3-compatibility-with-browsers-and-assistive-technology)
* [4. Conformance status](#4-conformance-status)
* [5. Assessment approach](#5-assessment-approach)
* [6. Limitations and alternatives](#6-limitations-and-alternatives)
* [7. Formal approval of this accessibility statement](#7-formal-approval-of-this-accessibility-statement)
* [8. Feedback and formal complaints](#8-feedback-and-formal-complaints)
* [{{#if is_public_sector}}9. Enforcement procedure{{/if}}{{#if is_private_sector}}9. Escalation and further support{{/if}}](#9-enforcement-procedure)
* [10. Preparation of this accessibility statement](#10-preparation-of-this-accessibility-statement)
{{#if has_appendix}}* [Appendix 1 – Detailed breakdown of compliance score](#appendix-1--detailed-breakdown-of-compliance-score){{/if}}
{{#if include_appendix}}* [Appendix 2 – Accessibility score methodology & engine breakdown](#appendix-2--accessibility-score-methodology--engine-breakdown){{/if}}

---

## 1. Measures to support accessibility

{{org_name}} wants as many people as possible to be able to use its websites. In this site you should be able to:

* Change colours, contrast levels and fonts using browser settings or assistive extensions
* Zoom in up to 300% without the text spilling off the screen
* Navigate most of the website using just a keyboard
* Navigate most of the website using speech recognition software
* Listen to most of the website using a screen reader (including the most recent versions of JAWS, NVDA and VoiceOver)

We also aim to make text as easy as possible to understand, although some of our content is necessarily of a technical or specialized nature.

{{org_name}} aims to ensure accessibility of its websites by:
* Including accessibility in our internal development and procurement policies
* Integrating automated and manual accessibility testing into continuous release cycles
* Having clear accessibility goals and accountabilities across our digital teams
* Continuously monitoring our web estates for accessibility conformance

[AbilityNet](https://mcmw.abilitynet.org.uk/) provides advice on making your device easier to use if you have a disability.

---

## 2. Technical specifications

Accessibility of {{site_name}} relies on the following technologies to work with the web browser, and any assistive technologies or plugins, installed on your computer:

{{#foreach tech_spec_items}}* {{name}}
{{/foreach}}

These technologies are relied upon for conformance with our stated accessibility standards.

---

## 3. Compatibility with browsers and assistive technology

Our sites are designed to be compatible with:
* Current and recent versions of Chrome, Edge, Firefox, and Safari browsers on Windows, macOS, Android, and iOS operating systems.
* Commonly used screen readers (including NVDA, JAWS, VoiceOver, and TalkBack).

---

## 4. Conformance status

{{#if is_public_sector}}This website is designed to comply with the technical standard for websites and mobile apps, **EN 301 549 v3.2.1** and the Public Sector Bodies Accessibility Regulations 2018. This closely follows level “AA” of the Web Content Accessibility Guidelines (WCAG) version 2.2.{{/if}}{{#if is_private_sector}}This website aims to conform with **{{standard_name}}** in line with our commitment to digital inclusion and applicable equality standards.{{/if}}

This website is **{{compliance_status}}** with the {{standard_name}} standard. See ‘Limitations and alternatives’ for more details.

---

## 5. Assessment approach

{{org_name}} assesses the accessibility of this site using the following approaches:

{{#foreach assessment_approaches}}* **{{name}}:** {{description}}
{{/foreach}}

---

## 6. Limitations and alternatives

Despite our ongoing efforts to ensure accessibility of our sites, there are some limitations. Below is a description of known issues, and potential solutions. This list is unlikely to be exhaustive; please contact us if you observe an accessibility issue not described here.

### (a) Non-Compliance with the Accessibility Regulations

{{#if has_non_compliance}}
The following issues do not comply with the accessibility regulations. We are actively working to remediate these barriers and plan to resolve them by **{{fix_date}}**.

| Issue / Barrier | Severity | Success criteria | Instances | Pages affected | Abilities affected |
| :--- | :--- | :--- | :---: | :---: | :--- |
{{#foreach non_compliance_items}}| **{{title}}** | {{conformance}} | {{success_criteria}} | {{total_instances}} | {{page_count}} | {{abilities_affected}} |
{{/foreach}}
{{/if}}

{{^has_non_compliance}}
No active non-compliance issues were identified during automated and manual testing of the evaluated sample.
{{/if}}

### {{#if is_public_sector}}(b) Disproportionate Burden{{/if}}{{#if is_private_sector}}(b) Known Limitations and Planned Improvements{{/if}}

{{#if is_public_sector}}Under Regulation 7 of the Public Sector Bodies Accessibility Regulations 2018 (PSBAR), organisations may claim an exemption if fully fixing certain accessibility barriers would place a disproportionate financial or operational burden on the organisation. This requires a formal assessment evaluating the benefit to disabled users against the resources required to remediate the barrier.{{/if}}{{#if is_private_sector}}We are aware of the following limitations and are reviewing practical improvements alongside our ongoing site updates:{{/if}}

{{#if has_disproportionate_burden}}
| Issue / Barrier | Severity | Success criteria | Scope / Location | Justification |
| :--- | :--- | :--- | :--- | :--- |
{{#foreach disproportionate_burden_items}}| **{{title}}**{{#if show_rule_codes}} ({{code}}){{/if}} | {{conformance}} | {{success_criteria}} | {{scope_formatted}} | {{justification}} |
{{/foreach}}
{{/if}}

{{^has_disproportionate_burden}}
We do not currently claim disproportionate burden for any content on this website.
{{/if}}

### (c) Content Not Within the Scope of the Accessibility Regulations

The accessibility regulations do not apply to certain types of content and legacy systems under Regulation 4, including:
* Pre-recorded time-based media (video/audio) published before 23 September 2020.
* Office file formats (PDFs, spreadsheets, word documents) published before 23 September 2018, unless required for active administrative processes.
* Live video and audio streams.
* Online maps and mapping services (provided essential navigational info is provided in an accessible format).
* Third-party content, widgets, or integrations neither funded nor developed by {{org_name}}, and not under its direct control.
* Heritage collections and archived materials.

{{#if has_third_party}}
#### Third-Party Systems and External Integrations

Some of our services integrate third-party components or platforms that are not under our direct control:

| Third-Party Service / Barrier | Severity | Success criteria | Scope / Location | Details |
| :--- | :--- | :--- | :--- | :--- |
{{#foreach third_party_items}}| {{#if vendor}}**{{vendor}}** – {{/if}}**{{title}}**{{#if show_rule_codes}} ({{code}}){{/if}} | {{conformance}} | {{success_criteria}} | {{scope_formatted}} | {{justification}} |
{{/foreach}}
{{/if}}

{{#if has_user_generated}}
#### User-Generated and Archive Content

The following items consist of historical archives or user-contributed content exempt under the regulations:

| Archived / User Content | Severity | Success criteria | Scope / Location | Details |
| :--- | :--- | :--- | :--- | :--- |
{{#foreach user_generated_items}}| **{{title}}**{{#if show_rule_codes}} ({{code}}){{/if}} | {{conformance}} | {{success_criteria}} | {{scope_formatted}} | {{justification}} |
{{/foreach}}
{{/if}}

{{^has_out_of_scope}}
All evaluated content and components on this website fall within the scope of the accessibility regulations.
{{/if}}

---

## 7. Formal approval of this accessibility statement

{{#if has_approval}}
This Accessibility Statement is approved by:

{{{approver_title_md}}}  
{{approver_org}}
{{/if}}
{{^has_approval}}
*Formal organizational sign-off has not been specified in site configuration.*
{{/if}}

---

## 8. Feedback and formal complaints

We’re working continuously to improve the accessibility of our sites. If you find any problems not listed on this page, need information in a different format (such as accessible PDF, large print, easy read, audio recording, or braille), or think we’re not meeting accessibility requirements, please let us know:

{{#if has_contact_details}}
{{#if has_contact_name}}* **Contact:** {{contact_name}}
{{/if}}{{#if has_email}}* **Email:** [{{contact_email}}](mailto:{{contact_email}})
{{/if}}{{#if has_phone}}* **Phone:** {{contact_phone}}
{{/if}}{{#if has_address}}* **Postal Address:** {{contact_address}}
{{/if}}{{#if has_social}}* **Social / Online:** {{contact_social}}
{{/if}}
{{/if}}
{{^has_contact_details}}
Please contact our customer support team or site administrator via our website contact page if you experience any accessibility barriers or require information in an alternative format.
{{/if}}

We will consider your request and get back to you within **{{response_days}} days**.

---

## {{#if is_public_sector}}9. Enforcement procedure{{/if}}{{#if is_private_sector}}9. Escalation and further support{{/if}}

{{#if is_public_sector}}The Equality and Human Rights Commission (EHRC) is responsible for enforcing the Public Sector Bodies (Websites and Mobile Applications) (No. 2) Accessibility Regulations 2018 (the 'accessibility regulations').

If you are not happy with how we respond to your complaint, you can [contact the Equality Advisory and Support Service (EASS)](https://www.equalityadvisoryservice.com/). If you are in Northern Ireland, you can contact the [Equality Commission for Northern Ireland (ECNI)](https://www.equalityni.org/).{{/if}}{{#if is_private_sector}}If you are not satisfied with how we respond to your accessibility feedback, please reply to us so we can escalate your request. You can also seek independent advice from the [Equality Advisory and Support Service (EASS)](https://www.equalityadvisoryservice.com/).{{/if}}

---

## 10. Preparation of this accessibility statement

This statement was prepared on **{{date_prepared}}**, last reviewed on **{{date_reviewed}}**, and last updated on **{{date_updated}}**.

This website was last tested on **{{date_tested}}** across {{total_pages_scanned}} representative scanned pages using the Site Audit comprehensive automated and heuristic audit suite.

{{#if has_appendix}}
---

## Appendix 1 – Detailed breakdown of compliance score

> **How individual issue scores work:** Each evaluated accessibility check is scored based on its page pass rate across all {{total_pages_scanned}} scanned pages: `((total_pages - pages_with_failures) / total_pages) * 100`. An issue score of **100/100** indicates that zero violations for that specific check were found on any scanned page. A score below 100 reflects the proportion of scanned pages where that check failed.

| Level | Evaluation method | Issue / Criterion name | Success criteria | Abilities affected | Score / Status |
| :--- | :--- | :--- | :--- | :--- | :---: |
{{#foreach appendix_score_rows}}| {{conformance}} | {{evaluation_method}} | **{{name}}** | {{success_criteria}} | {{abilities_affected}} | {{score}} |
{{/foreach}}
{{/if}}

{{#if include_appendix}}
---

## Appendix 2 – Accessibility score methodology & engine breakdown

The overall **Accessibility Score ({{accessibility_score}}%)** is calculated by combining active accessibility testing engines using a multi-layered density and severity weighting model:

| Engine | Weight | Score | Status | Scope / Focus |
| :--- | :---: | :---: | :---: | :--- |
{{#foreach engine_breakdown_items}}| **{{name}}** | {{weight}} | **{{score}}** | {{status}} | {{description}} |
{{/foreach}}

### Individual Engine Scoring Algorithm (Smart Density Model)

`EngineScore = (Smart Density * 0.6) + (Criteria Breadth * 0.2) + (Excellence * 0.2)`

* **Smart Density (60%):** Penalties are weighted by barrier severity (Level A, AA, AAA). To avoid disproportionately penalising repetitive template-level elements, **80%** of the density penalty derives from unique violation types and **20%** from total repeat instances.
* **Criteria Breadth (20%):** Evaluates the spread and diversity of distinct WCAG criteria passed.
* **Excellence (20%):** Adherence to Level AAA standards and cognitive best practices.
* **Tiered Safety Valves:** If critical user journeys fail (Score < 40), overall score is capped at 60. If critical heuristics fail (Score < 50), overall score is capped at 75.
{{/if}}
