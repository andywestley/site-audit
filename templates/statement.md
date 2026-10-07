# Accessibility statement for {{site_name}}

This accessibility statement applies to {{site_url}}.

This website is run by {{org_name}}. We want as many people as possible to be able to use this website. For example, that means you should be able to:

* Change colours, contrast levels and fonts using browser settings or assistive extensions
* Zoom in up to 300% without the text spilling off the screen
* Navigate most of the website using just a keyboard
* Navigate most of the website using speech recognition software
* Listen to most of the website using a screen reader (including the most recent versions of JAWS, NVDA and VoiceOver)

We've also made the website text as simple as possible to understand.

[AbilityNet](https://mcmw.abilitynet.org.uk/) has advice on making your device easier to use if you have a disability.

## Feedback and contact information

If you need information on this website in a different format like accessible PDF, large print, easy read, audio recording or braille:

* **Email:** {{contact_email}}
{{#if has_phone}}* **Call:** {{contact_phone}}
{{/if}}

We'll consider your request and get back to you in {{response_days}} days.

## Reporting accessibility problems with this website

We're always looking to improve the accessibility of this website. If you find any problems not listed on this page or think we're not meeting accessibility requirements, contact: {{feedback_details}}.

## Enforcement procedure

The Equality and Human Rights Commission (EHRC) is responsible for enforcing the Public Sector Bodies (Websites and Mobile Applications) (No. 2) Accessibility Regulations 2018 (the 'accessibility regulations'). If you're not happy with how we respond to your complaint, [contact the Equality Advisory and Support Service (EASS)](https://www.equalityadvisoryservice.com/). If you are in Northern Ireland, contact the [Equality Commission for Northern Ireland (ECNI)](https://www.equalityni.org/).

## Technical information about this website's accessibility

{{org_name}} is committed to making its website accessible, in accordance with the Public Sector Bodies (Websites and Mobile Applications) (No. 2) Accessibility Regulations 2018 and the European Accessibility Act (Directive 2019/882).

## Compliance status

This website is **{{compliance_status}}** with the {{standard_name}} standard{{#if has_non_compliance}}, due to the non-compliances and exemptions listed below{{/if}}.

## Non-accessible content

The content listed below is non-accessible for the following reasons.

### (a) Non-compliance with the accessibility regulations

{{#if has_non_compliance}}
{{#foreach non_compliance_items}}
* **{{title}}** ({{criterion}} - `{{code}}`): {{user_impact}}
  * *Remediation:* {{remediation}}
  * *Scope:* Found on {{page_count}} page(s) ({{total_instances}} total instance(s)).
  * *Target fix date:* {{fix_date}}

{{/foreach}}
{{/if}}
{{^has_non_compliance}}
No active non-compliance issues were identified during testing.
{{/if}}

### (b) Disproportionate burden

{{#if has_disproportionate_burden}}
{{#foreach disproportionate_burden_items}}
* **{{title}}** (`{{code}}`): {{justification}} (Scope: {{scope}} - {{display_url}})
{{/foreach}}
{{/if}}
{{^has_disproportionate_burden}}
We do not currently claim disproportionate burden for any content on this website.
{{/if}}

### (c) Content that’s not within the scope of the accessibility regulations

{{#if has_out_of_scope}}
{{#if has_third_party}}
#### Third-party services
{{#foreach third_party_items}}
* **{{title}}** (`{{code}}`): {{justification}} (Scope: {{scope}})
{{/foreach}}
{{/if}}

{{#if has_user_generated}}
#### User-generated content and historical archives
{{#foreach user_generated_items}}
* **{{title}}** (`{{code}}`): {{justification}} (Scope: {{scope}})
{{/foreach}}
{{/if}}
{{/if}}
{{^has_out_of_scope}}
All tested content falls within the scope of the accessibility regulations.
{{/if}}

## Preparation of this accessibility statement

This statement was prepared on {{date_prepared}}. It was last reviewed on {{date_reviewed}}.

This website was last tested on {{date_tested}} across {{total_pages_scanned}} pages. The test was carried out using the Site Audit comprehensive multi-engine evaluation suite (covering static WCAG, interaction heuristics, simulated user journeys, cognitive accessibility, and neurodivergence).

{{#if has_appendix}}
## Appendix: WCAG 2.2 Compliance Evaluation Checklist

| Criterion | Success Criterion | Level | Status | Notes |
|:---|:---|:---:|:---:|:---|
{{#foreach appendix_rows}}
| **{{id}}** | {{name}} | {{level}} | **{{status}}** | {{notes}} |
{{/foreach}}
{{/if}}
