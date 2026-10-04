# In-Tool Remediation & Fingerprinting

Real-world accessibility auditing requires practical decision-making. Certain issues may be false positives, accepted risks, or third-party widgets scheduled for replacement.

Site Audit allows practitioners to flag, justify, and remediate issues directly within the web UI without losing historical data or corrupting compliance scoring.

---

## Stable SHA-256 Fingerprinting

When a website is updated or rescanned, line numbers and DOM positions often shift. To prevent manual remediation decisions from detaching, Site Audit generates a deterministic **SHA-256 fingerprint** for every issue:

```
Fingerprint = SHA256( ViolationCode + NormalizedSelector + HTMLContext )
```

- **Persistence**: Even if the page layout changes or new paragraphs are inserted, the decision remains pinned to the element.
- **Deduplication**: Suppresses redundant notifications across repeat scans.

---

## Hierarchical Decision Scoping

Practitioners can scope remediation decisions at three levels:

1. **Instance Scope**: Flags one specific element on one specific URL.
2. **Page Scope**: Flags all occurrences of an issue type across that single page.
3. **Site-Wide Scope**: Flags systemic issues (e.g. third-party chat widgets or shared header elements) across the entire domain.

---

## Remediation Status Options

| Status | Use Case | Scoring Impact |
| :--- | :--- | :--- |
| **False Positive** | Automated tool flagged an element that assistive tech handles correctly. | Excluded from penalty score |
| **Won't Fix** | Documented accepted business risk (e.g. legacy system decommission in Q4). | Excluded with audit rationale |
| **Third-Party** | External vendor widget out of internal code control. | Filtered in developer backlog |
| **Needs Review** | Requires human manual testing (e.g. complex canvas or contrast over video). | Highlighted for QA |

---

## Remediation Dictionary

The centralized dictionary (`config/remediation_dictionary.json`) maps over 180+ violations across all engines to:
- Plain English explanation of the failure.
- Impact on assistive technology users.
- Step-by-step code solution examples.
- Direct links to Deque University and official WCAG Understanding documents.
