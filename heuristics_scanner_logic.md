# Heuristics Scanner Logic Review

This document explains the logic used by the FourCore Heuristics Scanner to identify accessibility issues demonstrated in the [Accessibility Testbed](https://inaccessible.andrewwestley.co.uk/heuristics/index.php).

## Overview
The scanner employs a combination of **Static Analysis** (inspecting the DOM and computed styles) and **Dynamic Analysis** (monitoring mutations and browser events during simulated user interactions).

---

## 1. Critical Failures & Traps

### Invisible Focus Indicator
- **Logic**: The scanner iterates through all interactive elements (buttons, links, inputs) and inspects their computed CSS styles.
- **Detection**: It flags an error if both `outline-style` is `none` (or `width: 0px`) **and** `box-shadow` is `none`. This identifies elements where focus rings have been suppressed without providing a custom visual alternative.

### Keyboard Trap
- **Logic**: During a dynamic scan, the engine maintains a "Focus History" (a sequence of selectors for every element that receives focus).
- **Detection**: It uses **Cycle Detection** algorithms to look for repeating patterns. If the focus moves in a loop (e.g., `A -> B -> C -> A -> B -> C`) without escaping to the rest of the document, it is flagged as a Trap. This is particularly effective for catching date pickers or custom widgets that capture the Tab key.

### Motion Actuation Failure
- **Logic**: The scanner inspects the global `window` object and its event listeners.
- **Detection**: It flags a warning if listeners for `devicemotion` or `deviceorientation` are registered. It then cross-references the page text to see if an alternative (like a "Reset" or "Submit" button) is mentioned to satisfy WCAG 2.5.4 requirements.

### Complex Pointer Gestures
- **Logic**: The scanner looks for touch-specific event listeners (`touchstart`, `touchmove`) on elements that lack a corresponding `click` handler or keyboard-accessible interface.
- **Detection**: Elements requiring a specific "path" (like a pattern unlock) are identified by high-frequency `touchmove` events followed by a state change without a discrete click event.

---

## 2. Interactive & State Failures

### Focus Management Failure
- **Logic**: The engine monitors the target of the `document.activeElement` after any interaction (click, keypress, form submission).
- **Detection**: If focus drops to the `<body>` element immediately after an interaction that wasn't intended to trigger a page reload or "Top" navigation, it is flagged as a context loss or focus reset.

### Silent Status Updates
- **Logic**: The scanner pairs user actions with subsequent visual mutations.
- **Detection**: If a significant change occurs in the DOM (e.g., text update, new element appearance) within 3 seconds of a user action, but NO `aria-live` announcement or `focus` event is recorded, it flags a "Silent Update."

### State Mismatch (Ghost & Broken)
- **Logic**: Compares ARIA attributes (`aria-expanded`, `aria-selected`, `aria-pressed`) with actual visual changes.
- **Detection**:
    - **Ghost State**: The ARIA attribute toggles (e.g., `aria-expanded="true"`), but no visual mutation is detected in the UI.
    - **Broken Interaction**: A click is registered on an ARIA-enabled control, but neither the ARIA attribute nor the visual layout changes.

### Meaning by Color Alone
- **Logic**: Scans for small elements (indicators/dots) that use color-based classes (e.g., `.bg-danger`, `.status-red`) or inline background styles.
- **Detection**: If such an element has no child text content, no `aria-label`, and no `title` attribute, it is flagged as relying solely on color to convey information.

---

## 3. Layout & Content Dynamics

### The Sticky Tooltip (Focus Occlusion)
- **Logic**: For every focused element, the scanner calculates its center point and uses `document.elementFromPoint(x, y)` to see what is "on top."
- **Detection**: If the element returned is NOT the focused element but is a child of a `fixed` or `sticky` container, it signals that the focus is occluded (hidden) by an overlay, violating WCAG 2.4.11.

### Layout Shift (CLS)
- **Logic**: The scanner leverages the Performance Observer API to capture `layout-shift` performance entries.
- **Detection**: It filters for "Unexpected" shifts—those with `hadRecentInput: false`. Any shift with a score > 0.005 is flagged, while scores > 0.1 (standard CLS threshold) are marked as critical errors.

### Accordion "Yo-Yo"
- **Logic**: This is a specific subset of Layout Shift detection.
- **Detection**: When an interaction (opening one accordion) triggers a layout shift on another part of the page (closing another accordion), the temporal link between the user's click and the resulting shift in non-target content is flagged.

---

## 4. User Hostile Patterns

### The "Ghost" Modal
- **Logic**: The scanner identifies visually prominent, centered, high-z-index overlays that cover a significant portion of the viewport.
- **Detection**: If such an element does not have `role="dialog"` (or `alertdialog`) and `aria-modal="true"`, it is flagged. This identifies "faked" modals that often fail to trap focus correctly.

### Unstoppable Carousel
- **Logic**: The engine monitors "background noise"—visual mutations that occur without user interaction.
- **Detection**: If mutations persist for more than 2.5 seconds, the scanner searches all interactive elements on the page for keywords like "Pause," "Stop," "Stop Animation," or "Freeze." If no such control exists, it flags the motion as unstoppable.

### The Vanishing Toast
- **Logic**: Tracks the lifespan of elements with `role="alert"`, `role="status"`, or "toast" classes.
- **Detection**: If an element appears and disappears automatically within a short window (typically < 10 seconds), and no user interaction (like clicking a 'Close' button) was recorded between appearance and disappearance, it is flagged as a time-limit failure.

### Mouse-Only Sortable
- **Logic**: Checks for interactivity parity between mouse and keyboard.
- **Detection**: If an element responds to `mousedown/drag` events but has no `tabindex` or keyboard listeners to permit the same reordering logic, it is flagged as inaccessible to keyboard users.

### Timed Session Expiry
- **Logic**: Scans both the `<head>` for `meta-refresh` tags and the `<body>` for specific text patterns.
- **Detection**: Flags the use of `http-equiv="refresh"` or the presence of phrases like "session will expire" or "log out automatically" as potential session timeout risks that require extension mechanisms.

### Visual-Only CAPTCHA
- **Logic**: Keyword and pattern matching in selectors and source attributes.
- **Detection**: Flags elements with names, classes, or `src` attributes containing "captcha," "recaptcha," or "hcaptcha." It specifically looks for images in these containers that lack text alternatives or audio bypasses.
