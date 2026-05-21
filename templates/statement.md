# Accessibility statement for {{site_name}}

This accessibility statement applies to {{site_url}}.

This website is run by [Organisation Name]. We want as many people as possible to be able to use this website. For example, that means you should be able to:
* change colours, contrast levels and fonts
* zoom in up to 300% without the text spilling off the screen
* navigate most of the website using just a keyboard
* navigate most of the website using speech recognition software
* listen to most of the website using a screen reader (including the most recent versions of JAWS, NVDA and VoiceOver)

We've also made the website text as simple as possible to understand.

[AbilityNet](https://mcmw.abilitynet.org.uk/) has advice on making your device easier to use if you have a disability.

## Feedback and contact information

If you need information on this website in a different format like accessible PDF, large print, easy read, audio recording or braille:
* email [email address]
* call [phone number]

We'll consider your request and get back to you in [number] days.

## Reporting accessibility problems with this website

We're always looking to improve the accessibility of this website. If you find any problems not listed on this page or think we're not meeting accessibility requirements, contact: [contact details].

## Enforcement procedure

The Equality and Human Rights Commission (EHRC) is responsible for enforcing the Public Sector Bodies (Websites and Mobile Applications) (No. 2) Accessibility Regulations 2018 (the 'accessibility regulations'). If you're not happy with how we respond to your complaint, [contact the Equality Advisory and Support Service (EASS)](https://www.equalityadvisoryservice.com/).

## Technical information about this website's accessibility

[Organisation Name] is committed to making its website accessible, in accordance with the Public Sector Bodies (Websites and Mobile Applications) (No. 2) Accessibility Regulations 2018.

## Compliance status

This website is {{compliance_status}} with the Web Content Accessibility Guidelines version 2.1 AA standard.

{{#if issues}}
## Non-accessible content

The content listed below is non-accessible for the following reasons.

### Issues arising from interactivty and user journey analysis

{{journey_overview}}

{{journey_details}}
{{/if}}

### Issues arising from heuristic and interaction analysis

Observable heuristics measure interaction stability and follow-through. Our automated engines test for issues like keyboard traps, disappearing focus indicators, and visual anomalies during common interactions.

{{heuristic_overview}}

{{heuristic_details}}

### Non-compliance with the accessibility regulations

{{#foreach issues}}
* **{{message}}** ({{code}}).
{{/foreach}}

We plan to fix these issues by [Date].
{{/if}}

## Preparation of this accessibility statement

This statement was prepared on {{date_prepared}}. It was last reviewed on {{date_reviewed}}.

This website was last tested on {{date_tested}}. The test was carried out by [Organisation Name] using the Site Audit tool.
