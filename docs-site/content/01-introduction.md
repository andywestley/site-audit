# Executive Introduction to Site Audit

Site Audit is a self-hosted, enterprise-grade accessibility, usability, and compliance testing platform built for organizations that require continuous oversight across their production digital estate.

Unlike traditional validators that only perform static DOM string-checks, Site Audit evaluates websites through **8 specialized scanning engines**, combining static compliance, dynamic user interactions, cognitive readability, neurodivergent accessibility, and brand resonance.

---

## Why Site Audit?

Modern websites are complex, client-side web applications loaded with dynamic states, modal dialogs, cookie banners, and interactive forms. Traditional single-pass validators suffer from three critical shortcomings:

1. **They miss dynamic state**: Accessibility failures (e.g. lost keyboard focus, unannounced live updates, ghost modals) only manifest when users interact.
2. **They produce alert fatigue**: Repeating identical header/footer failures across 5,000 pages hides urgent blockers.
3. **They ignore cognitive & sensory needs**: Compliance is more than contrast; it encompasses reading grade level, sensory overstimulation, justified text obstacles, and memory burden.

> [!NOTE]
> Site Audit solves this with **SHA-256 issue fingerprinting**, **Composite weighted scoring**, and **8 specialized analytical engines**.

---

## The 8-Engine Matrix

| Engine | Core Standard | Primary Focus |
| :--- | :--- | :--- |
| **1. Static Scanner** | WCAG 2.2 (A/AA/AAA) | Axe-core rule compliance, ARIA markup, contrast ratios, heading hierarchy |
| **2. Heuristic Engine** | WCAG 2.1 & 2.2 UX | Focus traps, vanishing alerts, layout shifts (CLS), unstoppable motion |
| **3. User Journeys** | Critical Flows | Scripted end-to-end task completion, ARIA state integrity, memory burden |
| **4. Lighthouse & Vitals** | Web Vitals & SEO | Core Web Vitals, page speed benchmarks, and search readiness |
| **5. Social & Metadata** | Open Graph / Schema | Social preview accessibility (`og:image:alt`), canonical URL validation |
| **6. Content Complexity** | WCAG 3.1 & COGA | Flesch-Kincaid grade level, unexpanded jargon, language accuracy |
| **7. Brand Values** | Corporate Mission | Contextual NLP keyword thesaurus matching against brand dictionaries |
| **8. Neurodivergence** | Cognitive / Sensory | Text justification, absolute font sizing, click targets, paste blocking |

---

## 3-Layer Analytical Drill-Down

Site Audit maintains a standardized 3-level navigation paradigm across all testing views:

1. **Level 1: Index View**: High-level inventory of violation categories and site-wide statistics (e.g. `/site/1/issues/`).
2. **Level 2: Detail View**: Cross-site violation depth, impact ratings, and Deque University fix advice (e.g. `/site/1/issues/color-contrast/`).
3. **Level 3: Occurrence View**: Page-level instance inspector with live DOM snippets, CSS selectors, line numbers, and rescan triggers (e.g. `/site/1/issues/color-contrast/124/`).
