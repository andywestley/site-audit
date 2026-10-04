# User Journey & Dynamic Testing

Static auditing can only inspect the initial load state of a page. Critical accessibility obstacles (like unannounced modal updates, broken keyboard tabs, or unnavigable checkout flows) only appear when users interact.

The **User Journey Engine** executes scripted multi-step browser interactions, observing DOM state mutations, accessibility trees, and network requests at each step.

---

## Defining a User Journey

Journeys are defined as structured JSON sequences containing sequential interaction steps:

```json
{
  "title": "Customer Login & Dashboard Flow",
  "steps": [
    {
      "type": "navigate",
      "url": "https://example.com/login"
    },
    {
      "type": "type",
      "target": "#username",
      "value": "auditor_test"
    },
    {
      "type": "type",
      "target": "#password",
      "value": "secure_password"
    },
    {
      "type": "click",
      "target": "#btn-submit"
    },
    {
      "type": "waitForSelector",
      "target": ".dashboard-welcome"
    }
  ]
}
```

---

## Key Journey Detection Capabilities

### 1. Silent Dynamic Updates (WCAG 4.1.3)
When a user clicks an action (e.g. "Add to Cart" or "Filter Results") and new content renders without an `aria-live="polite"` announcement, screen reader users are left unaware that anything changed. Site Audit uses a DOM `MutationObserver` to flag these silent changes.

### 2. Ghost State Verification (WCAG 4.1.2)
Flags interactive controls (like accordion headers or dropdown buttons) that toggle `aria-expanded="true"` or `aria-selected="true"`, but fail to render any visual change in the DOM.

### 3. Memory Burden (WCAG 3.3.7)
Tracks multi-step forms to ensure information entered in Step 1 remains accessible and visible in subsequent confirmation steps without forcing users to re-type or recall information.

---

## Visual Time-Travel Debugging

Every journey step captures:
1. Full-page screenshot preview at that exact second.
2. Complete DOM snapshot with highlighted failing elements.
3. Interaction event logs (active element, computed styles, ARIA tree).
