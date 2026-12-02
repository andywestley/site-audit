# Heuristics Scanner Logic Review

This document explains the logic used by the Site Audit Heuristics Scanner to identify accessibility issues demonstrated in the [Accessibility Testbed](https://inaccessible.andrewwestley.co.uk/heuristics/index.php).

## Overview
The scanner employs a combination of **Static Analysis** (inspecting the DOM and computed styles) and **Dynamic Analysis** (monitoring mutations and browser events during simulated user interactions).

### Outcomes: Failing vs. Succeeding
Heuristics are designed to spot specific inaccessible patterns and "traps".
- **Fails (`error`)**: The scanner detects a definitive violation of WCAG (e.g. an invisible focus indicator, or a meta-refresh under 10 seconds).
- **Requires further testing (`warning`)**: The scanner detects a pattern that is highly correlated with an accessibility barrier, but requires human context to verify (e.g. text saying a session will expire, or missing form data on a subsequent page).
- **Succeeding (No Issue)**: If a heuristic does not fire, it simply means that specific inaccessible pattern was not found. It does **not** guarantee the component is fully accessible. Accessibility success is defined by the absence of failures and manual verification.

---

## 1. Critical Failures & Traps

### Invisible Focus Indicator
- **Logic**: The scanner iterates through all interactive elements (buttons, links, inputs) and inspects their computed CSS styles.
- **Detection**: It flags an error if both `outline-style` is `none` (or `width: 0px`) **and** `box-shadow` is `none`. This identifies elements where focus rings have been suppressed without providing a custom visual alternative.
- **Outcome**: **Fail (`error`)** if the focus ring is hidden without alternative styling. **Success** if the element retains default focus styles or provides custom visual focus rings.

### Keyboard Trap
- **Logic**: During a dynamic scan, the engine maintains a "Focus History" (a sequence of selectors for every element that receives focus).
- **Detection**: It uses **Cycle Detection** algorithms to look for repeating patterns. If the focus moves in a loop (e.g., `A -> B -> C -> A -> B -> C`) without escaping to the rest of the document, it is flagged as a Trap. This is particularly effective for catching date pickers or custom widgets that capture the Tab key.
- **Outcome**: **Fail (`error`)** if a repeating focus loop is detected that the user cannot escape. **Success** if focus moves through all interactive elements and exits normally.

### Motion Actuation Failure
- **Logic**: The scanner inspects the global `window` object and its event listeners.
- **Detection**: It flags a warning if listeners for `devicemotion` or `deviceorientation` are registered. It then cross-references the page text to see if an alternative (like a "Reset" or "Submit" button) is mentioned to satisfy WCAG 2.5.4 requirements.
- **Outcome**: **Requires further testing (`warning`)** if motion listeners are detected, to verify the user can disable them or achieve the same result via UI controls. **Success** if no motion listeners are found or alternative controls are definitively linked.

### Complex Pointer Gestures
- **Logic**: The scanner looks for touch-specific event listeners (`touchstart`, `touchmove`) on elements that lack a corresponding `click` handler or keyboard-accessible interface.
- **Detection**: Elements requiring a specific "path" (like a pattern unlock) are identified by high-frequency `touchmove` events followed by a state change without a discrete click event.
- **Outcome**: **Requires further testing (`warning`)** if touch events appear to require a specific path/gesture without a simple click alternative. **Success** if touch events are straightforward or have discrete click alternatives.

---

## 2. Interactive & State Failures

### Focus Management Failure
- **Logic**: The engine monitors the target of the `document.activeElement` after any interaction (click, keypress, form submission).
- **Detection**: If focus drops to the `<body>` element immediately after an interaction that wasn't intended to trigger a page reload or "Top" navigation, it is flagged as a context loss or focus reset.
- **Outcome**: **Requires further testing (`warning`)** if focus drops to the body after an interaction, indicating potential context loss. **Success** if focus is maintained on the triggering element or correctly moved to new content.

### Silent Status Updates
- **Logic**: The scanner pairs user actions with subsequent visual mutations.
- **Detection**: If a significant change occurs in the DOM (e.g., text update, new element appearance) within 3 seconds of a user action, but NO `aria-live` announcement or `focus` event is recorded, it flags a "Silent Update."
- **Outcome**: **Fail (`error`)** if visual changes occur without ARIA live region announcements or focus management. **Success** if visual changes are accompanied by appropriate screen reader announcements or focus shifts.

### State Mismatch (Ghost & Broken)
- **Logic**: Compares ARIA attributes (`aria-expanded`, `aria-selected`, `aria-pressed`) with actual visual changes.
- **Detection**:
    - **Ghost State**: The ARIA attribute toggles (e.g., `aria-expanded="true"`), but no visual mutation is detected in the UI.
    - **Broken Interaction**: A click is registered on an ARIA-enabled control, but neither the ARIA attribute nor the visual layout changes.
- **Outcome**: **Fail (`error`)** if ARIA attributes toggle without visual change or if interactions occur but neither ARIA nor UI updates. **Success** if ARIA states reliably match visual rendering.

### Meaning by Color Alone
- **Logic**: Scans for small elements (indicators/dots) that use color-based classes (e.g., `.bg-danger`, `.status-red`) or inline background styles.
- **Detection**: If such an element has no child text content, no `aria-label`, and no `title` attribute, it is flagged as relying solely on color to convey information.
- **Outcome**: **Requires further testing (`warning`)** if purely color-based status indicators lack text or ARIA attributes. **Success** if indicators include visually hidden text labels or ARIA descriptions.

---

## 3. Layout & Content Dynamics

### The Sticky Tooltip (Focus Occlusion)
- **Logic**: For every focused element, the scanner calculates its center point and uses `document.elementFromPoint(x, y)` to see what is "on top."
- **Detection**: If the element returned is NOT the focused element but is a child of a `fixed` or `sticky` container, it signals that the focus is occluded (hidden) by an overlay, violating WCAG 2.4.11.
- **Outcome**: **Fail (`error`)** if the focused element is entirely obscured by sticky/fixed content. **Success** if focused items remain visible.

### Layout Shift (CLS)
- **Logic**: The scanner leverages the Performance Observer API to capture `layout-shift` performance entries.
- **Detection**: It filters for "Unexpected" shifts—those with `hadRecentInput: false`. Any shift with a score > 0.005 is flagged, while scores > 0.1 (standard CLS threshold) are marked as critical errors.
- **Outcome**: **Fail (`error`)** if an unexpected shift score > 0.1 is detected. **Requires further testing (`warning`)** if the shift is > 0.005. **Success** if no unexpected layout shifts occur.

### Accordion "Yo-Yo"
- **Logic**: This is a specific subset of Layout Shift detection.
- **Detection**: When an interaction (opening one accordion) triggers a layout shift on another part of the page (closing another accordion), the temporal link between the user's click and the resulting shift in non-target content is flagged.
- **Outcome**: **Fail (`error`)** if an interaction causes layout shifts in non-target content. **Success** if interactions only affect the explicitly targeted content region.

---

## 4. User Hostile Patterns

### The "Ghost" Modal
- **Logic**: The scanner identifies visually prominent, centered, high-z-index overlays that cover a significant portion of the viewport.
- **Detection**: If such an element does not have `role="dialog"` (or `alertdialog`) and `aria-modal="true"`, it is flagged. This identifies "faked" modals that often fail to trap focus correctly.
- **Outcome**: **Fail (`error`)** if a large overlay lacks correct dialog/modal ARIA roles. **Success** if modals use proper ARIA roles or if no such overlays exist.

### Unstoppable Carousel
- **Logic**: The engine monitors "background noise"—visual mutations that occur without user interaction.
- **Detection**: If mutations persist for more than 2.5 seconds, the scanner searches all interactive elements on the page for keywords like "Pause," "Stop," "Stop Animation," or "Freeze." If no such control exists, it flags the motion as unstoppable.
- **Outcome**: **Fail (`error`)** if continuous visual mutations > 2.5s lack a "Pause" or "Stop" mechanism. **Success** if motion stops automatically or user controls are provided.

### The Vanishing Toast
- **Logic**: Tracks the lifespan of elements with `role="alert"`, `role="status"`, or "toast" classes.
- **Detection**: If an element appears and disappears automatically within a short window (typically < 10 seconds), and no user interaction (like clicking a 'Close' button) was recorded between appearance and disappearance, it is flagged as a time-limit failure.
- **Outcome**: **Fail (`error`)** if temporary status messages disappear automatically without a user interaction or extension mechanism. **Success** if messages persist or can be controlled by the user.

### Mouse-Only Sortable
- **Logic**: Checks for interactivity parity between mouse and keyboard.
- **Detection**: If an element responds to `mousedown/drag` events but has no `tabindex` or keyboard listeners to permit the same reordering logic, it is flagged as inaccessible to keyboard users.
- **Outcome**: **Fail (`error`)** if drag-and-drop interfaces lack keyboard equivalents. **Success** if sortable items can be operated fully via keyboard controls.

### Timed Session Expiry
- **Logic**: Scans both the `<head>` for `meta-refresh` tags and the `<body>` for specific text patterns.
- **Detection**: Flags the use of `http-equiv="refresh"` with a time limit under 10 seconds as a critical failure. Refreshes above 10 seconds, or the presence of phrases like "session will expire", are flagged as warnings requiring manual verification that the user can extend the time limit.
- **Outcome**: **Fail (`error`)** for meta-refreshes < 10s. **Requires further testing (`warning`)** for longer timeouts or text warnings. **Success** if no forced timeouts are found.

### Visual-Only CAPTCHA
- **Logic**: Keyword and pattern matching in selectors and source attributes.
- **Detection**: Flags elements with names, classes, or `src` attributes containing "captcha," "recaptcha," or "hcaptcha." It specifically looks for images in these containers that lack text alternatives or audio bypasses.
- **Outcome**: **Requires further testing (`warning`)** if CAPTCHA elements are found, to verify they include non-visual fallback options. **Success** if no CAPTCHAs are detected.

---

## 5. Cognitive & Learning

### Memory Burden Wizard
- **Logic**: Automatically tracks the values of text inputs, textareas, and `<select>` elements entered by a user during a multi-step journey (e.g. `type` user actions).
- **Detection**: After navigating to a new step, it compares the current page's visible text against the previously recorded form state. If previously entered data (that may be required for context) is no longer visible, it flags a "Memory Burden" warning to enforce WCAG 3.3.7 (Accessible Authentication / Minimize Cognitive Load).
- **Outcome**: **Requires further testing (`warning`)** if previously entered data is not visible on subsequent steps. **Success** if data context is maintained or no multi-step forms are detected.

### Overwhelming Visuals
- **Logic**: Scans for potentially distracting, uncontrollable content and animations.
- **Detection**: 
    - **Autoplay Media**: Flags `<video>` or `<audio>` elements that have the `autoplay` attribute but lack user `controls`.
    - **Missing Reduced Motion**: Scans all active CSS stylesheets for `@keyframes` or `transition` rules. If animations are found but the site lacks a `@media (prefers-reduced-motion: reduce)` fallback, it flags a warning.
- **Outcome**: **Fail (`error`)** for uncontrollable autoplay media. **Requires further testing (`warning`)** for unconstrained CSS animations. **Success** if media has controls and animations respect reduced motion preferences.
