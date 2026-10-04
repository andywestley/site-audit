# Visual Heuristics & Cognitive Accessibility Gallery

Certain WCAG 2.2 criteria cannot be verified reliably through automated code assertions alone. Site Audit bridges this gap with dedicated visual inspection tools.

---

## 1. Reflow Verification (WCAG 1.4.10)
- **The Mandate**: Content must reflow into a single column at a viewport width of **320 CSS pixels** without horizontal scrolling or loss of information.
- **Site Audit Visualizer**: Captures an authentic 320px viewport screenshot displayed side-by-side with desktop view.
- **Pass Condition**: Content stacks vertically, navigation collapses cleanly into a mobile menu.
- **Fail Condition**: Truncated text, overlapping containers, or horizontal scrollbars.

---

## 2. Text Spacing Override (WCAG 1.4.12)
- **The Mandate**: Users must be able to adjust spacing without losing content:
  - Line height: at least 1.5x font size.
  - Paragraph spacing: at least 2x font size.
  - Letter spacing: at least 0.12x font size.
  - Word spacing: at least 0.16x font size.
- **Site Audit Visualizer**: Automatically injects forced WCAG text spacing stylesheets and captures side-by-side "Before" and "After" screenshots.
- **Fail Condition**: Text overflowing fixed-height containers, overlapping adjacent headings, or truncated buttons.

---

## 3. Non-Text Contrast (WCAG 1.4.11)
- **The Mandate**: Visual information used to identify user interface components and states (button borders, form focus outlines, toggles) must have a contrast ratio of at least **3:1** against adjacent colors.
- **Site Audit Visualizer**: Draws high-visibility bounding box overlays around failing interactive controls with computed contrast indicators.

---

## 4. Touch Target Visualizer (WCAG 2.5.8)
- **The Mandate**: Interactive pointer targets must measure at least **24x24 CSS pixels** (or have sufficient spacing).
- **Site Audit Visualizer**: Injects 24px and 44px dashed target perimeter overlays around links, buttons, and icons to spot undersized touch areas.
