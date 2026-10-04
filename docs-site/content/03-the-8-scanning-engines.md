# The 8 Scanning Engines

Site Audit evaluates every page across eight distinct, specialized engines to deliver a complete assessment of accessibility, UX health, and brand consistency.

---

## 1. Static Compliance Engine
- **Underlying Technology**: `Axe-core` + Puppeteer.
- **Coverage**: 100% of discovered pages.
- **Standards**: WCAG 2.0, 2.1, 2.2 (Level A, AA, AAA) and Section 508.
- **Key Capabilities**:
  - Validates DOM structure, ARIA attributes, semantic landmarks, and form labeling.
  - **Smart Color Contrast Analyzer**: Checks foreground against background gradients and images with calculated pass/fail ratios.
  - **Heading Hierarchy Map**: Flags skipped heading levels (e.g. `<h1>` followed by `<h4>`).

---

## 2. Interaction Heuristics Engine
- **Underlying Technology**: `InteractionHeuristics` plugin pipeline.
- **Coverage**: Active during static scans and interactive journeys.
- **Rules Monitored**:
  - **Focus Visibility (WCAG 2.4.7)**: Flags controls with `outline: none` without alternative focus indicators.
  - **Focus Management (WCAG 2.4.3)**: Detects unexpected focus resets to `<body>`.
  - **Silent Status Updates (WCAG 4.1.3)**: Flags dynamic content updates lacking `aria-live` region announcements.
  - **Keyboard Trap Detection (WCAG 2.1.2)**: Flags cyclic focus loops.
  - **Layout Shift Analysis (CLS)**: Flags unexpected layout shifts > 500ms after user interactions.
  - **Vanishing Content**: Detects auto-hiding toasts or notifications that disappear before users can read them.
  - **Focus Occlusion (WCAG 2.4.11)**: Detects focused elements hidden behind fixed sticky headers or cookie banners.

---

## 3. User Journey Analysis Engine
- **Underlying Technology**: Multi-step Puppeteer flow replayer (`JourneyScanner`).
- **Coverage**: Critical business paths (Checkout, Signup, Account Management).
- **Capabilities**:
  - Simulates dynamic user actions (clicking, typing, selecting).
  - Detects **Ghost States** (where `aria-expanded="true"` updates but no visual content appears).
  - Detects **Memory Burden (WCAG 3.3.7)** failures (requiring users to re-enter information from previous steps).

---

## 4. Lighthouse & Core Web Vitals
- **Underlying Technology**: Google Lighthouse CLI integration.
- **Capabilities**: Measures First Contentful Paint (FCP), Largest Contentful Paint (LCP), Cumulative Layout Shift (CLS), and SEO readiness.

---

## 5. Social & Metadata Engine
- **Underlying Technology**: `OpenGraphScanner`.
- **Key Capabilities**:
  - Audits Open Graph (`og:title`, `og:description`, `og:image`, `og:image:alt`).
  - Audits Twitter Card formats (`summary_large_image`).
  - Verifies Schema.org structured data (JSON-LD) and canonical URL consistency.

---

## 6. Content Complexity & NLP Engine
- **Underlying Technology**: `retext`, `franc`, `flesch-kincaid`.
- **Target Standards**: WCAG 3.1.2, 3.1.3, 3.1.4, 3.1.5.
- **Capabilities**:
  - Isolates prose content from navigation boilerplate.
  - Calculates Flesch-Kincaid Reading Ease and Grade Level.
  - Detects unexpanded technical acronyms and jargon.

---

## 7. Brand Value Resonance Engine
- **Underlying Technology**: `ValuesScanner` + `retext-values`.
- **Capabilities**:
  - Scans page content against custom corporate value dictionaries.
  - Performs thesaurus expansion and contextual fuzzy matching.
  - Computes a percentage-based resonance score per value.

---

## 8. Neurodivergent Accessibility Engine
- **Underlying Technology**: `NeurodivergenceHeuristics`.
- **Target Audience**: Users with ADHD, dyslexia, visual stress, and cognitive processing differences.
- **Checks Performed**:
  - **Text Justification**: Flags `text-align: justify` (which creates distracting "rivers of white space").
  - **Absolute Sizing**: Flags non-scalable `px` typography.
  - **Viewport Locks**: Flags `user-scalable=no` meta tags.
  - **Paste Restrictions**: Flags password or form inputs blocking paste events.
  - **Click Target Sizing**: Identifies buttons and interactive targets smaller than 24x24px.
