# Site Audit Self-Accessibility Report

**Date:** 2026-09-17T10:49:00.392Z
**Target Host:** http://localhost:8000
**Standard Target:** **WCAG 2.2 Level AA** (Priority Highlighted)

## 📈 Historical Progress & Remediation Trend

| Scan # | Date / Time | 🎯 WCAG 2.2 AA | 🧠 COGA / Neuro | 💡 Advisory / AAA | Total Issues | Net Delta (AA) |
| :---: | :--- | :---: | :---: | :---: | :---: | :---: |
| **#1** | 17/09/2026, 11:47:02 | **121** | 77 | 1237 | **1435** | 🏁 *Baseline* |
| **#2** | 17/09/2026, 11:49:00 | **111** | 77 | 1216 | **1404** | 🟢 **-10** (-8.3%) |

### 🎉 Remediation Log (Scan #2)

#### Violations Fixed in This Scan
- ✅ **`color-contrast-enhanced`** (WCAG 2.0 § 1.4.6 Contrast (Enhanced)) — 📉 Reduced by **21** (1109 → **1088**)
- ✅ **`color-contrast`** (WCAG 2.0 § 1.4.3 Contrast (Minimum)) — 📉 Reduced by **10** (88 → **78**)

#### 🌟 100% WCAG 2.2 AA Compliant Views (0 AA Violations)
- 🏆 **Global Dashboard**
- 🏆 **Journeys Management**

---

## Executive Summary

| Priority Category | Standards Covered | Total Occurrences | Status |
| :--- | :--- | :---: | :--- |
| **🎯 Priority 1: WCAG 2.2 Level A & AA** | WCAG 2.0 / 2.1 / 2.2 (Level A & AA) | **111** | **Action Required for AA Compliance** |
| **🧠 Priority 2: COGA & Neurodivergence** | Cognitive Accessibility, Readability, Predictability | **77** | Usability & Neuro-Inclusion |
| **💡 Priority 3: Best Practice & Level AAA** | Enhanced Contrast (1.4.6), Landmark Structure | **1216** | Advisory / Best Practice |
| **Total Issues Across All Standards** | All Engines | **1404** | |

### Per-Page Summary Matrix

| Page | 🎯 WCAG 2.2 AA (Priority 1) | 🧠 COGA / Neuro (Priority 2) | 💡 Best Practice / AAA (Priority 3) | Total Issues |
| :--- | :---: | :---: | :---: | :---: |
| **Authentication (Login)** (`/login.php`) | **1** | 2 | 3 | **6** |
| **Global Dashboard** (`/index.php`) | **0** | 1 | 97 | **98** |
| **Add Site Form** (`/add_site.php`) | **1** | 4 | 13 | **18** |
| **Admin & System Logs** (`/admin_logs.php`) | **5** | 1 | 32 | **38** |
| **Journeys Management** (`/journeys.php`) | **0** | 1 | 13 | **14** |
| **Site Overview Dashboard** (`/site/1/`) | **6** | 2 | 67 | **75** |
| **Site Settings Form** (`/site/settings.php`) | **3** | 6 | 23 | **32** |
| **Engine: Neurodivergence & COGA** (`/site/1/neurodivergence/`) | **2** | 2 | 48 | **52** |
| **Engine: Static & WCAG AA** (`/site/1/static/`) | **8** | 6 | 156 | **170** |
| **Issue Details Drilldown** (`/site/1/issues/`) | **54** | 6 | 491 | **551** |
| **Occurrence Detail Drilldown** (`/site/static/occurrence.php`) | **31** | 46 | 273 | **350** |
| **Total** | **111** | **77** | **1216** | **1404** |

---

## Detailed Findings by Page

### Authentication (Login)
* **URL:** `http://localhost:8000/login.php`

| Scope | WCAG 2.2 Reference | Rule / Code | Impact | Engine | Occurrences |
| :--- | :--- | :--- | :--- | :--- | :---: |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.1 § 2.4.7 Focus Visible** | `focus-invisible` | **critical** | Heuristics | 1 |
| 💡 COGA / Neurodivergence | **COGA § 4.3 Ensure Clear Navigation & Landmarks** | `COGA_G2_NO_NAV` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.2 § 3.2.6 Consistent Help** | `COGA_G7_NO_SUPPORT` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 2 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.1 § 2.4.7 Focus Visible</b> — <code>focus-invisible</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.1 § 2.4.7 Focus Visible (AA)
* **Impact Severity:** `critical`
* **Engine:** Heuristics
* **Rule Message:** Interactive element has no visible state change upon focus.

**Sample Selectors & Context:**
1. `input#username`
   ```html
   <input#username>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA § 4.3 Ensure Clear Navigation & Landmarks</b> — <code>COGA_G2_NO_NAV</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA § 4.3 Ensure Clear Navigation & Landmarks (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** No <nav> landmark found on the page.

**Sample Selectors & Context:**
1. `body`
   ```html
   <body></body>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA / WCAG 2.2 § 3.2.6 Consistent Help</b> — <code>COGA_G7_NO_SUPPORT</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA / WCAG 2.2 § 3.2.6 Consistent Help (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Page contains forms but lacks visible support/help links.

**Sample Selectors & Context:**
1. `body`
   ```html
   <body></body>
   ```

</details>

<details>
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (2 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.6 Contrast (Enhanced) (AAA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet enhanced color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast-enhanced?application=axeAPI)

**Sample Selectors & Context:**
1. `p`
   ```html
   <p class="text-muted">Please sign in to continue</p>
   ```
2. `button`
   ```html
   <button type="submit" class="btn btn-primary">Sign In</button>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>missing-reduced-motion</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** CSS animations/transitions detected without a (prefers-reduced-motion) media query fallback.

**Sample Selectors & Context:**
1. `body`
   ```html
   Styles
   ```

</details>

### Global Dashboard
* **URL:** `http://localhost:8000/index.php`

| Scope | WCAG 2.2 Reference | Rule / Code | Impact | Engine | Occurrences |
| :--- | :--- | :--- | :--- | :--- | :---: |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.2 § 3.2.6 Consistent Help** | `COGA_G7_NO_SUPPORT` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 78 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `color-dependency` | **moderate** | Heuristics | 16 |
| 💡 Advisory | **heuristic** | `focus-order-visual` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

<details>
<summary><b>[COGA / Neurodivergence] COGA / WCAG 2.2 § 3.2.6 Consistent Help</b> — <code>COGA_G7_NO_SUPPORT</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA / WCAG 2.2 § 3.2.6 Consistent Help (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Page contains forms but lacks visible support/help links.

**Sample Selectors & Context:**
1. `body`
   ```html
   <body class="bg-light"></body>
   ```

</details>

<details>
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (78 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.6 Contrast (Enhanced) (AAA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet enhanced color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast-enhanced?application=axeAPI)

**Sample Selectors & Context:**
1. `.nav-link`
   ```html
   <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Admin</a>
   ```
2. `.breadcrumb-item`
   ```html
   <li class="breadcrumb-item active" aria-current="page">Home</li>
   ```
3. `.btn-primary`
   ```html
   <a href="/add_site.php" class="btn btn-primary btn-sm text-nowrap">Add New Site</a>
   ```
4. `.border-0.card.shadow-sm:nth-child(1) > .p-4.card-body > .g-4.row.align-items-center > .col-md-3.border-md-end.border-bottom > .mb-3 > .gap-3.justify-content-center.justify-content-md-start > div:nth-child(2) > .text-muted.small`
   ```html
   <div class="text-muted small">Site Audit unified model</div>
   ```
5. `.border-0.card.shadow-sm:nth-child(1) > .p-4.card-body > .g-4.row.align-items-center > .col-md-3.border-md-end.border-bottom > .mt-1.text-muted.small`
   ```html
   <div class="text-muted small mt-1">
                                                 <strong>57</strong> Pages Scanned<br>
                                                 Updated: Mar 15, 15:15      
   ```
*...and 73 more instance(s).*

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>page-has-heading-one</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Page should contain a level-one heading (https://dequeuniversity.com/rules/axe/4.11/page-has-heading-one?application=axeAPI)

**Sample Selectors & Context:**
1. `html`
   ```html
   <html lang="en">
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>color-dependency</code> (16 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Element appears to rely on color/shape alone (e.g. colored dot) without text/ARIA alternatives.

**Sample Selectors & Context:**
1. `.bi`
   ```html
   <.bi>
   ```
2. `.bi`
   ```html
   <.bi>
   ```
3. `.bi`
   ```html
   <.bi>
   ```
4. `.bi`
   ```html
   <.bi>
   ```
5. `.bi`
   ```html
   <.bi>
   ```
*...and 11 more instance(s).*

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>focus-order-visual</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Visual Reading Order Discontinuity: Focus jumped significantly upwards.

**Sample Selectors & Context:**
1. `input#username`
   ```html
   <input>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>missing-reduced-motion</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** CSS animations/transitions detected without a (prefers-reduced-motion) media query fallback.

**Sample Selectors & Context:**
1. `body`
   ```html
   Styles
   ```

</details>

### Add Site Form
* **URL:** `http://localhost:8000/add_site.php`

| Scope | WCAG 2.2 Reference | Rule / Code | Impact | Engine | Occurrences |
| :--- | :--- | :--- | :--- | :--- | :---: |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.0 § 1.4.3 Contrast (Minimum)** | `color-contrast` | **critical** | Static/Axe | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.1 § 1.3.5 Identify Input Purpose** | `COGA_G6_MISSING_AUTOCOMPLETE` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.2 § 3.2.6 Consistent Help** | `COGA_G7_NO_SUPPORT` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_COMPLEX_FORM` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 10 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `focus-order-visual` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.0 § 1.4.3 Contrast (Minimum)</b> — <code>color-contrast</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.3 Contrast (Minimum) (AA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet minimum color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast?application=axeAPI)

**Sample Selectors & Context:**
1. `.text-decoration-none[href="/"]`
   ```html
   <a href="/" class="text-decoration-none">
                                                                            <i class="bi bi-house-door-fill me-1"></i>
                                       
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_G2_HEADING_SKIP</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Skipped heading level. H2 followed directly by H6.

**Sample Selectors & Context:**
1. `div#accordion-values > div.accordion-body > div.d-flex.justify-content-between > h6.mb-0.fw-bold`
   ```html
   <h6 class="mb-0 fw-bold"></h6>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA / WCAG 2.1 § 1.3.5 Identify Input Purpose</b> — <code>COGA_G6_MISSING_AUTOCOMPLETE</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA / WCAG 2.1 § 1.3.5 Identify Input Purpose (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Personal data field is missing the autocomplete attribute.

**Sample Selectors & Context:**
1. `#name`
   ```html
   <input type="text" class="form-control" id="name" name="name" value="" required="">
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA / WCAG 2.2 § 3.2.6 Consistent Help</b> — <code>COGA_G7_NO_SUPPORT</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA / WCAG 2.2 § 3.2.6 Consistent Help (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Page contains forms but lacks visible support/help links.

**Sample Selectors & Context:**
1. `body`
   ```html
   <body class="bg-light"></body>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_HEURISTIC_COMPLEX_FORM</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Form has more than 7 inputs (52) without fieldset grouping, increasing cognitive load.

**Sample Selectors & Context:**
1. `#siteForm`
   ```html
   <form method="post" action="/add_site.php" id="siteForm"></form>
   ```

</details>

<details>
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (10 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.6 Contrast (Enhanced) (AAA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet enhanced color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast-enhanced?application=axeAPI)

**Sample Selectors & Context:**
1. `.dropdown-toggle`
   ```html
   <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Admin</a>
   ```
2. `li[aria-current="page"]`
   ```html
   <li class="breadcrumb-item active" aria-current="page">Add New Site</li>
   ```
3. `.col-12:nth-child(3) > .form-text`
   ```html
   <div class="form-text">Enter the homepage URL or full sitemap XML URL.</div>
   ```
4. `#toggleVisualizer`
   ```html
   <a href="#" id="toggleVisualizer" class="small text-decoration-none text-muted border-bottom border-secondary"> Show Schedule Heatmap</a>
   ```
5. `.mb-0.text-uppercase`
   ```html
   <h6 class="mb-0 small fw-bold text-muted text-uppercase"><i class="bi bi-bullseye me-2"></i>Audit Mandate &amp; Compliance Target</h6>
   ```
*...and 5 more instance(s).*

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>page-has-heading-one</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Page should contain a level-one heading (https://dequeuniversity.com/rules/axe/4.11/page-has-heading-one?application=axeAPI)

**Sample Selectors & Context:**
1. `html`
   ```html
   <html lang="en">
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>focus-order-visual</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Visual Reading Order Discontinuity: Focus jumped significantly upwards.

**Sample Selectors & Context:**
1. `input#username`
   ```html
   <input>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>missing-reduced-motion</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** CSS animations/transitions detected without a (prefers-reduced-motion) media query fallback.

**Sample Selectors & Context:**
1. `body`
   ```html
   Styles
   ```

</details>

### Admin & System Logs
* **URL:** `http://localhost:8000/admin_logs.php`

| Scope | WCAG 2.2 Reference | Rule / Code | Impact | Engine | Occurrences |
| :--- | :--- | :--- | :--- | :--- | :---: |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.0 § 1.4.3 Contrast (Minimum)** | `color-contrast` | **critical** | Static/Axe | 5 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 29 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `focus-order-visual` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.0 § 1.4.3 Contrast (Minimum)</b> — <code>color-contrast</code> (5 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.3 Contrast (Minimum) (AA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet minimum color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast?application=axeAPI)

**Sample Selectors & Context:**
1. `.text-decoration-none[href="/"]`
   ```html
   <a href="/" class="text-decoration-none">
                                                                            <i class="bi bi-house-door-fill me-1"></i>
                                       
   ```
2. `.text-decoration-none[href="/admin/index.php"]`
   ```html
   <a href="/admin/index.php" class="text-decoration-none">
                                                                        Admin Settings                                </a>
   ```
3. `a[href="?log=export"]`
   ```html
   <a href="?log=export" class="btn btn-outline-primary">Export Log</a>
   ```
4. `a[href="?log=crawler"]`
   ```html
   <a href="?log=crawler" class="btn btn-outline-primary">Discovery Crawler</a>
   ```
5. `a[href="?log=php"]`
   ```html
   <a href="?log=php" class="btn btn-outline-primary">PHP Errors</a>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_G2_HEADING_SKIP</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Skipped heading level. H2 followed directly by H5.

**Sample Selectors & Context:**
1. `#categoriesModalLabel`
   ```html
   <h5 class="modal-title" id="categoriesModalLabel"></h5>
   ```

</details>

<details>
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (29 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.6 Contrast (Enhanced) (AAA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet enhanced color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast-enhanced?application=axeAPI)

**Sample Selectors & Context:**
1. `.nav-link`
   ```html
   <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Admin</a>
   ```
2. `.active`
   ```html
   <li class="breadcrumb-item active" aria-current="page">Server Logs</li>
   ```
3. `.btn-primary`
   ```html
   <a href="?log=worker" class="btn btn-primary">Scanner Log</a>
   ```
4. `span:nth-child(177)`
   ```html
   <span style="display: block; color: #94a3b8;">[2026-09-17 10:48:39] [DEBUG] [Interaction Log] mutation-visual TR text="No brand values defi" visible=false
</span>
   ```
5. `span:nth-child(178)`
   ```html
   <span style="display: block; color: #94a3b8;">[2026-09-17 10:48:39] [DEBUG] [Interaction Log] mutation-visual DIV text="No custom allowed te" visible=false
</span>
   ```
*...and 24 more instance(s).*

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>page-has-heading-one</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Page should contain a level-one heading (https://dequeuniversity.com/rules/axe/4.11/page-has-heading-one?application=axeAPI)

**Sample Selectors & Context:**
1. `html`
   ```html
   <html lang="en">
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>focus-order-visual</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Visual Reading Order Discontinuity: Focus jumped significantly upwards.

**Sample Selectors & Context:**
1. `input#username`
   ```html
   <input>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>missing-reduced-motion</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** CSS animations/transitions detected without a (prefers-reduced-motion) media query fallback.

**Sample Selectors & Context:**
1. `body`
   ```html
   Styles
   ```

</details>

### Journeys Management
* **URL:** `http://localhost:8000/journeys.php`

| Scope | WCAG 2.2 Reference | Rule / Code | Impact | Engine | Occurrences |
| :--- | :--- | :--- | :--- | :--- | :---: |
| 💡 COGA / Neurodivergence | **COGA § 4.3 Ensure Clear Navigation & Landmarks** | `COGA_G2_NO_NAV` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 5 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `landmark-one-main` | **critical** | Static/Axe | 1 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `region` | **critical** | Static/Axe | 6 |
| 💡 Advisory | **heuristic** | `focus-order-visual` | **moderate** | Heuristics | 1 |

<details>
<summary><b>[COGA / Neurodivergence] COGA § 4.3 Ensure Clear Navigation & Landmarks</b> — <code>COGA_G2_NO_NAV</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA § 4.3 Ensure Clear Navigation & Landmarks (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** No <nav> landmark found on the page.

**Sample Selectors & Context:**
1. `body`
   ```html
   <body></body>
   ```

</details>

<details>
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (5 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.6 Contrast (Enhanced) (AAA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet enhanced color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast-enhanced?application=axeAPI)

**Sample Selectors & Context:**
1. `h5`
   ```html
   <h5 class="my-1"><i class="bi bi-exclamation-triangle-fill me-2"></i> Application Error</h5>
   ```
2. `p`
   ```html
   <p class="text-muted mb-4">
                            Something went wrong while processing your request. 
                            The error has been logged for our administrators.
             
   ```
3. `a`
   ```html
   <a href="/" class="btn btn-primary">Return to Dashboard</a>
   ```
4. `button`
   ```html
   <button onclick="location.reload()" class="btn btn-outline-secondary ms-2">Try Again</button>
   ```
5. `.card-footer`
   ```html
   <div class="card-footer text-muted small">
                        Site Audit
                    </div>
   ```

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>landmark-one-main</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Document should have one main landmark (https://dequeuniversity.com/rules/axe/4.11/landmark-one-main?application=axeAPI)

**Sample Selectors & Context:**
1. `html`
   ```html
   <html lang="en">
   ```

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>region</code> (6 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** All page content should be contained by landmarks (https://dequeuniversity.com/rules/axe/4.11/region?application=axeAPI)

**Sample Selectors & Context:**
1. `.card-header`
   ```html
   <div class="card-header bg-danger text-white">
                        <h5 class="my-1"><i class="bi bi-exclamation-triangle-fill me-2"></i> Application Error</h5>
                    </div>
   ```
2. `h1`
   ```html
   <h1 class="display-4 text-danger mb-3">500</h1>
   ```
3. `h2`
   ```html
   <h2 class="h4 text-secondary mb-4">Internal Server Error</h2>
   ```
4. `p`
   ```html
   <p class="text-muted mb-4">
                            Something went wrong while processing your request. 
                            The error has been logged for our administrators.
             
   ```
5. `a`
   ```html
   <a href="/" class="btn btn-primary">Return to Dashboard</a>
   ```
*...and 1 more instance(s).*

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>focus-order-visual</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Visual Reading Order Discontinuity: Focus jumped significantly upwards.

**Sample Selectors & Context:**
1. `input#username`
   ```html
   <input>
   ```

</details>

### Site Overview Dashboard
* **URL:** `http://localhost:8000/site/1/`

| Scope | WCAG 2.2 Reference | Rule / Code | Impact | Engine | Occurrences |
| :--- | :--- | :--- | :--- | :--- | :---: |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.0 § 1.4.3 Contrast (Minimum)** | `color-contrast` | **critical** | Static/Axe | 4 |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.0 § 1.4.3 Contrast (Minimum)** | `color-contrast-image-overlay` | **moderate** | Static/Axe | 2 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_OVERLOADED_MENU` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 47 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `heading-order` | **critical** | Static/Axe | 1 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `motion-unstoppable` | **critical** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `color-dependency` | **moderate** | Heuristics | 15 |
| 💡 Advisory | **heuristic** | `focus-order-visual` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.0 § 1.4.3 Contrast (Minimum)</b> — <code>color-contrast</code> (4 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.3 Contrast (Minimum) (AA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet minimum color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast?application=axeAPI)

**Sample Selectors & Context:**
1. `.fw-normal`
   ```html
   <span class="badge bg-white bg-opacity-25 fw-normal text-white">
                                Target: WCAG 2.2 AA                            </span>
   ```
2. `.bg-info[data-bs-target="#compositeScoreModal"][data-bs-toggle="modal"]`
   ```html
   <span class="badge bg-info mt-1" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#compositeScoreModal">Audit summary score</span>
   ```
3. `#issues-tab`
   ```html
   <button class="nav-link btn-sm py-1..." id="issues-tab" data-bs-toggle="pill" data-bs-target="#issues-trend-pane" type="button" role="tab" aria-controls="issues-trend-pane" aria-selected="false" style
   ```
4. `.pt-2 > .text-pink`
   ```html
   <span class="text-pink fw-bold"><i class="bi bi-heart-fill me-1"></i> Brand Resonance</span>
   ```

</details>

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.0 § 1.4.3 Contrast (Minimum)</b> — <code>color-contrast-image-overlay</code> (2 instances - moderate)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.3 Contrast (Minimum) (AA)
* **Impact Severity:** `moderate`
* **Engine:** Static/Axe
* **Rule Message:** Text is rendered over a background image or visual media. Automated tools cannot measure photographic pixel contrast; manual verification is required.

**Sample Selectors & Context:**
1. `.text-decoration-none[href="/"]`
   ```html
   <a href="/" class="text-decoration-none">
                                                                            <i class="bi bi-house-door-fill me-1"></i>
                                       
   ```
2. `.text-decoration-none[href="/site/1/"]`
   ```html
   <a href="/site/1/" class="text-decoration-none">
                                                                        Accessibility testbed                                </a>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_G2_HEADING_SKIP</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Skipped heading level. H2 followed directly by H5.

**Sample Selectors & Context:**
1. `main.container > div.card.shadow-sm > div.card-header.bg-white > h5.mb-0`
   ```html
   <h5 class="mb-0"></h5>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_HEURISTIC_OVERLOADED_MENU</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Navigation menu contains more than 9 links (30), which can overload working memory.

**Sample Selectors & Context:**
1. `nav.navbar.navbar-expand-lg`
   ```html
   <nav class="navbar navbar-expand-lg bg-dark mb-4" data-bs-theme="dark"></nav>
   ```

</details>

<details>
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (47 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.6 Contrast (Enhanced) (AAA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet enhanced color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast-enhanced?application=axeAPI)

**Sample Selectors & Context:**
1. `a[href$="issues/"]`
   ```html
   <a class="nav-link " href="/site/1/issues/">Issues</a>
   ```
2. `a[href$="pages/"]`
   ```html
   <a class="nav-link " href="/site/1/pages/">Pages</a>
   ```
3. `.dropdown.nav-item:nth-child(4) > .dropdown-toggle[role="button"][href="#"]`
   ```html
   <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Engines</a>
   ```
4. `a[onclick="ExportManager.markSeen()"]`
   ```html
   <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown" onclick="ExportManager.markSeen()">
   ```
5. `.dropdown.nav-item:nth-child(6) > .dropdown-toggle[role="button"][href="#"]`
   ```html
   <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Site admin</a>
   ```
*...and 42 more instance(s).*

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>heading-order</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Heading levels should only increase by one (https://dequeuniversity.com/rules/axe/4.11/heading-order?application=axeAPI)

**Sample Selectors & Context:**
1. `.card-header.bg-white > h5`
   ```html
   <h5 class="mb-0">Site health overview</h5>
   ```

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>page-has-heading-one</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Page should contain a level-one heading (https://dequeuniversity.com/rules/axe/4.11/page-has-heading-one?application=axeAPI)

**Sample Selectors & Context:**
1. `html`
   ```html
   <html lang="en">
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>motion-unstoppable</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Heuristics
* **Rule Message:** Continuous motion detected (e.g. Carousel/Slider) lasting > 2.5 seconds with no "Pause" or "Stop" button found.

**Sample Selectors & Context:**
1. `div#accordion-static-container:nth-of-type(2)`
   ```html
   <div>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>color-dependency</code> (15 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Element appears to rely on color/shape alone (e.g. colored dot) without text/ARIA alternatives.

**Sample Selectors & Context:**
1. `.spinner-border`
   ```html
   <.spinner-border>
   ```
2. `.rounded-circle`
   ```html
   <.rounded-circle>
   ```
3. `.rounded-circle`
   ```html
   <.rounded-circle>
   ```
4. `.rounded-circle`
   ```html
   <.rounded-circle>
   ```
5. `.rounded-circle`
   ```html
   <.rounded-circle>
   ```
*...and 10 more instance(s).*

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>focus-order-visual</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Visual Reading Order Discontinuity: Focus jumped significantly upwards.

**Sample Selectors & Context:**
1. `input#username`
   ```html
   <input>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>missing-reduced-motion</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** CSS animations/transitions detected without a (prefers-reduced-motion) media query fallback.

**Sample Selectors & Context:**
1. `body`
   ```html
   Styles
   ```

</details>

### Site Settings Form
* **URL:** `http://localhost:8000/site/settings.php?id=1`

| Scope | WCAG 2.2 Reference | Rule / Code | Impact | Engine | Occurrences |
| :--- | :--- | :--- | :--- | :--- | :---: |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.0 § 1.4.3 Contrast (Minimum)** | `color-contrast` | **critical** | Static/Axe | 3 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 2 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.1 § 1.3.5 Identify Input Purpose** | `COGA_G6_MISSING_AUTOCOMPLETE` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.2 § 3.2.6 Consistent Help** | `COGA_G7_NO_SUPPORT` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_COMPLEX_FORM` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_OVERLOADED_MENU` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 17 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `heading-order` | **critical** | Static/Axe | 1 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `motion-unstoppable` | **critical** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `focus-order-visual` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `layout-shift` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.0 § 1.4.3 Contrast (Minimum)</b> — <code>color-contrast</code> (3 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.3 Contrast (Minimum) (AA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet minimum color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast?application=axeAPI)

**Sample Selectors & Context:**
1. `.text-decoration-none[href="/"]`
   ```html
   <a href="/" class="text-decoration-none">
                                                                            <i class="bi bi-house-door-fill me-1"></i>
                                       
   ```
2. `.text-decoration-none[href="/site/1/"]`
   ```html
   <a href="/site/1/" class="text-decoration-none">
                                                                        Accessibility testbed                                </a>
   ```
3. `.bg-opacity-25.text-white.bg-white`
   ```html
   <span class="badge bg-white bg-opacity-25 fw-normal text-white">
                                Target: WCAG 2.2 AA                            </span>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_G2_HEADING_SKIP</code> (2 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Skipped heading level. H2 followed directly by H5.

**Sample Selectors & Context:**
1. `div#general > h5.mb-3.text-secondary`
   ```html
   <h5 class="mb-3 text-secondary"></h5>
   ```
2. `div#accordion-values > div.accordion-body > div.d-flex.justify-content-between > h6.mb-0.fw-bold`
   ```html
   <h6 class="mb-0 fw-bold"></h6>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA / WCAG 2.1 § 1.3.5 Identify Input Purpose</b> — <code>COGA_G6_MISSING_AUTOCOMPLETE</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA / WCAG 2.1 § 1.3.5 Identify Input Purpose (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Personal data field is missing the autocomplete attribute.

**Sample Selectors & Context:**
1. `#name`
   ```html
   <input type="text" class="form-control" id="name" name="name" value="Accessibility testbed" required="">
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA / WCAG 2.2 § 3.2.6 Consistent Help</b> — <code>COGA_G7_NO_SUPPORT</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA / WCAG 2.2 § 3.2.6 Consistent Help (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Page contains forms but lacks visible support/help links.

**Sample Selectors & Context:**
1. `body`
   ```html
   <body class="bg-light"></body>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_HEURISTIC_COMPLEX_FORM</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Form has more than 7 inputs (51) without fieldset grouping, increasing cognitive load.

**Sample Selectors & Context:**
1. `#siteForm`
   ```html
   <form method="post" action="/site/1/settings.php" id="siteForm"></form>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_HEURISTIC_OVERLOADED_MENU</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Navigation menu contains more than 9 links (30), which can overload working memory.

**Sample Selectors & Context:**
1. `nav.navbar.navbar-expand-lg`
   ```html
   <nav class="navbar navbar-expand-lg bg-dark mb-4" data-bs-theme="dark"></nav>
   ```

</details>

<details>
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (17 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.6 Contrast (Enhanced) (AAA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet enhanced color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast-enhanced?application=axeAPI)

**Sample Selectors & Context:**
1. `.nav-link[href="/site/1/"]`
   ```html
   <a class="nav-link " href="/site/1/">Overview</a>
   ```
2. `a[href$="issues/"]`
   ```html
   <a class="nav-link " href="/site/1/issues/">Issues</a>
   ```
3. `a[href$="pages/"]`
   ```html
   <a class="nav-link " href="/site/1/pages/">Pages</a>
   ```
4. `.dropdown.nav-item:nth-child(4) > .dropdown-toggle[role="button"][data-bs-toggle="dropdown"]`
   ```html
   <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Engines</a>
   ```
5. `a[onclick="ExportManager.markSeen()"]`
   ```html
   <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown" onclick="ExportManager.markSeen()">
   ```
*...and 12 more instance(s).*

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>heading-order</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Heading levels should only increase by one (https://dequeuniversity.com/rules/axe/4.11/heading-order?application=axeAPI)

**Sample Selectors & Context:**
1. `#general > .text-secondary`
   ```html
   <h5 class="mb-3 text-secondary">Edit Site Settings</h5>
   ```

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>page-has-heading-one</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Page should contain a level-one heading (https://dequeuniversity.com/rules/axe/4.11/page-has-heading-one?application=axeAPI)

**Sample Selectors & Context:**
1. `html`
   ```html
   <html lang="en">
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>motion-unstoppable</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Heuristics
* **Rule Message:** Continuous motion detected (e.g. Carousel/Slider) lasting > 2.5 seconds with no "Pause" or "Stop" button found.

**Sample Selectors & Context:**
1. `div#accordion-static-container:nth-of-type(2)`
   ```html
   <div>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>focus-order-visual</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Visual Reading Order Discontinuity: Focus jumped significantly upwards.

**Sample Selectors & Context:**
1. `input#username`
   ```html
   <input>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>layout-shift</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Unexpected Layout Shift detected

**Sample Selectors & Context:**
1. `div#timeSelectGroup:nth-of-type(7)`
   ```html
   <div>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>missing-reduced-motion</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** CSS animations/transitions detected without a (prefers-reduced-motion) media query fallback.

**Sample Selectors & Context:**
1. `body`
   ```html
   Styles
   ```

</details>

### Engine: Neurodivergence & COGA
* **URL:** `http://localhost:8000/site/1/neurodivergence/`

| Scope | WCAG 2.2 Reference | Rule / Code | Impact | Engine | Occurrences |
| :--- | :--- | :--- | :--- | :--- | :---: |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.0 § 1.4.3 Contrast (Minimum)** | `color-contrast-image-overlay` | **moderate** | Static/Axe | 2 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_OVERLOADED_MENU` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 42 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `heading-order` | **critical** | Static/Axe | 1 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `motion-unstoppable` | **critical** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `focus-order-visual` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `layout-shift` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.0 § 1.4.3 Contrast (Minimum)</b> — <code>color-contrast-image-overlay</code> (2 instances - moderate)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.3 Contrast (Minimum) (AA)
* **Impact Severity:** `moderate`
* **Engine:** Static/Axe
* **Rule Message:** Text is rendered over a background image or visual media. Automated tools cannot measure photographic pixel contrast; manual verification is required.

**Sample Selectors & Context:**
1. `.text-decoration-none[href="/"]`
   ```html
   <a href="/" class="text-decoration-none">
                                                                            <i class="bi bi-house-door-fill me-1"></i>
                                       
   ```
2. `.text-decoration-none[href="/site/1/"]`
   ```html
   <a href="/site/1/" class="text-decoration-none">
                                                                        Accessibility testbed                                </a>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_G2_HEADING_SKIP</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Skipped heading level. H2 followed directly by H6.

**Sample Selectors & Context:**
1. `main.container > div.row.g-3 > div.col-md-3 > div.card.h-100 > div.card-body.text-center > h6.card-title.text-muted`
   ```html
   <h6 class="card-title text-muted text-uppercase small"></h6>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_HEURISTIC_OVERLOADED_MENU</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Navigation menu contains more than 9 links (30), which can overload working memory.

**Sample Selectors & Context:**
1. `nav.navbar.navbar-expand-lg`
   ```html
   <nav class="navbar navbar-expand-lg bg-dark mb-4" data-bs-theme="dark"></nav>
   ```

</details>

<details>
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (42 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.6 Contrast (Enhanced) (AAA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet enhanced color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast-enhanced?application=axeAPI)

**Sample Selectors & Context:**
1. `.nav-link[href="/site/1/"]`
   ```html
   <a class="nav-link " href="/site/1/">Overview</a>
   ```
2. `a[href$="issues/"]`
   ```html
   <a class="nav-link " href="/site/1/issues/">Issues</a>
   ```
3. `a[href$="pages/"]`
   ```html
   <a class="nav-link " href="/site/1/pages/">Pages</a>
   ```
4. `.dropdown.nav-item:nth-child(4) > .dropdown-toggle[role="button"][href="#"]`
   ```html
   <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Engines</a>
   ```
5. `a[onclick="ExportManager.markSeen()"]`
   ```html
   <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown" onclick="ExportManager.markSeen()">
   ```
*...and 37 more instance(s).*

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>heading-order</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Heading levels should only increase by one (https://dequeuniversity.com/rules/axe/4.11/heading-order?application=axeAPI)

**Sample Selectors & Context:**
1. `.border-info.border-4.border-start > .justify-content-center.flex-column.card-body > .card-title`
   ```html
   <h6 class="card-title text-muted text-uppercase small">Pages Affected</h6>
   ```

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>page-has-heading-one</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Page should contain a level-one heading (https://dequeuniversity.com/rules/axe/4.11/page-has-heading-one?application=axeAPI)

**Sample Selectors & Context:**
1. `html`
   ```html
   <html lang="en">
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>motion-unstoppable</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Heuristics
* **Rule Message:** Continuous motion detected (e.g. Carousel/Slider) lasting > 2.5 seconds with no "Pause" or "Stop" button found.

**Sample Selectors & Context:**
1. `div#accordion-static-container:nth-of-type(2)`
   ```html
   <div>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>focus-order-visual</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Visual Reading Order Discontinuity: Focus jumped significantly upwards.

**Sample Selectors & Context:**
1. `input#username`
   ```html
   <input>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>layout-shift</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Unexpected Layout Shift detected

**Sample Selectors & Context:**
1. `div#timeSelectGroup:nth-of-type(7)`
   ```html
   <div>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>missing-reduced-motion</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** CSS animations/transitions detected without a (prefers-reduced-motion) media query fallback.

**Sample Selectors & Context:**
1. `body`
   ```html
   Styles
   ```

</details>

### Engine: Static & WCAG AA
* **URL:** `http://localhost:8000/site/1/static/`

| Scope | WCAG 2.2 Reference | Rule / Code | Impact | Engine | Occurrences |
| :--- | :--- | :--- | :--- | :--- | :---: |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.0 § 4.1.2 Name, Role, Value** | `aria-prohibited-attr` | **critical** | Static/Axe | 1 |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.0 § 1.4.3 Contrast (Minimum)** | `color-contrast` | **critical** | Static/Axe | 5 |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.0 § 1.4.3 Contrast (Minimum)** | `color-contrast-image-overlay` | **moderate** | Static/Axe | 2 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.2 § 3.2.6 Consistent Help** | `COGA_G7_NO_SUPPORT` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_AMBIGUOUS_LINK` | **critical** | COGA/Neurodivergence | 2 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_COMPLEX_FORM` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_OVERLOADED_MENU` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 150 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `motion-unstoppable` | **critical** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `color-dependency` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `focus-order-visual` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `layout-shift` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.0 § 4.1.2 Name, Role, Value</b> — <code>aria-prohibited-attr</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 4.1.2 Name, Role, Value (A)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must only use permitted ARIA attributes (https://dequeuniversity.com/rules/axe/4.11/aria-prohibited-attr?application=axeAPI)

**Sample Selectors & Context:**
1. `.bi-info-circle[data-bs-toggle="tooltip"][data-bs-placement="top"]`
   ```html
   <i class="bi bi-info-circle te..." data-bs-toggle="tooltip" data-bs-placement="top" aria-label="Estimated increase i..." data-bs-original-tit...="Estimated increase i...">
   ```

</details>

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.0 § 1.4.3 Contrast (Minimum)</b> — <code>color-contrast</code> (5 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.3 Contrast (Minimum) (AA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet minimum color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast?application=axeAPI)

**Sample Selectors & Context:**
1. `.bg-opacity-25.fw-normal.text-white`
   ```html
   <span class="badge bg-white bg-opacity-25 fw-normal text-white">
                                Target: WCAG 2.2 AA                            </span>
   ```
2. `tr:nth-child(1) > .text-center:nth-child(4) > .px-2\.5[data-bs-toggle="tooltip"][data-bs-placement="top"]`
   ```html
   <span class="badge bg-primary bg-..." data-bs-toggle="tooltip" data-bs-placement="top" data-bs-original-tit...="112 instances across...">
   ```
3. `tr:nth-child(2) > .text-center:nth-child(4) > .px-2\.5[data-bs-toggle="tooltip"][data-bs-placement="top"]`
   ```html
   <span class="badge bg-primary bg-..." data-bs-toggle="tooltip" data-bs-placement="top" data-bs-original-tit...="112 instances across...">
   ```
4. `tr:nth-child(3) > .text-center:nth-child(4) > .px-2\.5[data-bs-toggle="tooltip"][data-bs-placement="top"]`
   ```html
   <span class="badge bg-primary bg-..." data-bs-toggle="tooltip" data-bs-placement="top" data-bs-original-tit...="256 instances across...">
   ```
5. `tr:nth-child(4) > .text-center:nth-child(4) > .px-2\.5[data-bs-toggle="tooltip"][data-bs-placement="top"]`
   ```html
   <span class="badge bg-primary bg-..." data-bs-toggle="tooltip" data-bs-placement="top" data-bs-original-tit...="55 instances across ...">
   ```

</details>

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.0 § 1.4.3 Contrast (Minimum)</b> — <code>color-contrast-image-overlay</code> (2 instances - moderate)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.3 Contrast (Minimum) (AA)
* **Impact Severity:** `moderate`
* **Engine:** Static/Axe
* **Rule Message:** Text is rendered over a background image or visual media. Automated tools cannot measure photographic pixel contrast; manual verification is required.

**Sample Selectors & Context:**
1. `.text-decoration-none[href="/"]`
   ```html
   <a href="/" class="text-decoration-none">
                                                                            <i class="bi bi-house-door-fill me-1"></i>
                                       
   ```
2. `.text-decoration-none[href="/site/1/"]`
   ```html
   <a href="/site/1/" class="text-decoration-none">
                                                                        Accessibility testbed                                </a>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_G2_HEADING_SKIP</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Skipped heading level. H2 followed directly by H6.

**Sample Selectors & Context:**
1. `form#[object HTMLInputElement] > div.col-auto > div.dropdown > div.dropdown-menu.p-3 > h6.dropdown-header`
   ```html
   <h6 class="dropdown-header"></h6>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA / WCAG 2.2 § 3.2.6 Consistent Help</b> — <code>COGA_G7_NO_SUPPORT</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA / WCAG 2.2 § 3.2.6 Consistent Help (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Page contains forms but lacks visible support/help links.

**Sample Selectors & Context:**
1. `body`
   ```html
   <body class="bg-light"></body>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_HEURISTIC_AMBIGUOUS_LINK</code> (2 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Ambiguous link text "pages" used multiple times pointing to different destinations. Add aria-label or aria-describedby context.

**Sample Selectors & Context:**
1. `div#navbarNav > ul.navbar-nav.me-auto > li.nav-item > a.nav-link`
   ```html
   <a class="nav-link " href="/site/1/pages/"></a>
   ```
2. `main.container > div.card.shadow-sm > div.card-body.p-0 > table.table.table-hover > thead.table-light > tr > th.text-center > a.text-decoration-none.text-dark`
   ```html
   <a href="/site/1/static/index.php?sort=page_count&amp;dir=ASC" class="text-decoration-none text-dark"></a>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_HEURISTIC_COMPLEX_FORM</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Form has more than 7 inputs (8) without fieldset grouping, increasing cognitive load.

**Sample Selectors & Context:**
1. `#[object HTMLInputElement]`
   ```html
   <form method="get" class="row g-2 align-items-center"></form>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_HEURISTIC_OVERLOADED_MENU</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Navigation menu contains more than 9 links (30), which can overload working memory.

**Sample Selectors & Context:**
1. `nav.navbar.navbar-expand-lg`
   ```html
   <nav class="navbar navbar-expand-lg bg-dark mb-4" data-bs-theme="dark"></nav>
   ```

</details>

<details>
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (150 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.6 Contrast (Enhanced) (AAA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet enhanced color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast-enhanced?application=axeAPI)

**Sample Selectors & Context:**
1. `.nav-link[href="/site/1/"]`
   ```html
   <a class="nav-link " href="/site/1/">Overview</a>
   ```
2. `a[href$="issues/"]`
   ```html
   <a class="nav-link " href="/site/1/issues/">Issues</a>
   ```
3. `a[href$="pages/"]`
   ```html
   <a class="nav-link " href="/site/1/pages/">Pages</a>
   ```
4. `.dropdown.nav-item:nth-child(4) > .dropdown-toggle[role="button"][href="#"]`
   ```html
   <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Engines</a>
   ```
5. `a[onclick="ExportManager.markSeen()"]`
   ```html
   <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown" onclick="ExportManager.markSeen()">
   ```
*...and 145 more instance(s).*

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>page-has-heading-one</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Page should contain a level-one heading (https://dequeuniversity.com/rules/axe/4.11/page-has-heading-one?application=axeAPI)

**Sample Selectors & Context:**
1. `html`
   ```html
   <html lang="en">
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>motion-unstoppable</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Heuristics
* **Rule Message:** Continuous motion detected (e.g. Carousel/Slider) lasting > 2.5 seconds with no "Pause" or "Stop" button found.

**Sample Selectors & Context:**
1. `div#accordion-static-container:nth-of-type(2)`
   ```html
   <div>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>color-dependency</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Element appears to rely on color/shape alone (e.g. colored dot) without text/ARIA alternatives.

**Sample Selectors & Context:**
1. `.bi`
   ```html
   <.bi>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>focus-order-visual</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Visual Reading Order Discontinuity: Focus jumped significantly upwards.

**Sample Selectors & Context:**
1. `input#username`
   ```html
   <input>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>layout-shift</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Unexpected Layout Shift detected

**Sample Selectors & Context:**
1. `div#timeSelectGroup:nth-of-type(7)`
   ```html
   <div>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>missing-reduced-motion</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** CSS animations/transitions detected without a (prefers-reduced-motion) media query fallback.

**Sample Selectors & Context:**
1. `body`
   ```html
   Styles
   ```

</details>

### Issue Details Drilldown
* **URL:** `http://localhost:8000/site/1/issues/`

| Scope | WCAG 2.2 Reference | Rule / Code | Impact | Engine | Occurrences |
| :--- | :--- | :--- | :--- | :--- | :---: |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.0 § 4.1.2 Name, Role, Value** | `aria-prohibited-attr` | **critical** | Static/Axe | 1 |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.0 § 1.4.3 Contrast (Minimum)** | `color-contrast` | **critical** | Static/Axe | 53 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.2 § 3.2.6 Consistent Help** | `COGA_G7_NO_SUPPORT` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_AMBIGUOUS_LINK` | **critical** | COGA/Neurodivergence | 2 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_COMPLEX_FORM` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_OVERLOADED_MENU` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 485 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `motion-unstoppable` | **critical** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `focus-order-visual` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `layout-shift` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `visual-only-captcha` | **moderate** | Heuristics | 1 |

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.0 § 4.1.2 Name, Role, Value</b> — <code>aria-prohibited-attr</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 4.1.2 Name, Role, Value (A)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must only use permitted ARIA attributes (https://dequeuniversity.com/rules/axe/4.11/aria-prohibited-attr?application=axeAPI)

**Sample Selectors & Context:**
1. `.bi-info-circle`
   ```html
   <i class="bi bi-info-circle te..." data-bs-toggle="tooltip" data-bs-placement="top" aria-label="Estimated increase i..." data-bs-original-tit...="Estimated increase i...">
   ```

</details>

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.0 § 1.4.3 Contrast (Minimum)</b> — <code>color-contrast</code> (53 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.3 Contrast (Minimum) (AA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet minimum color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast?application=axeAPI)

**Sample Selectors & Context:**
1. `.text-decoration-none[href="/"]`
   ```html
   <a href="/" class="text-decoration-none">
                                                                            <i class="bi bi-house-door-fill me-1"></i>
                                       
   ```
2. `.text-decoration-none[href="/site/1/"]`
   ```html
   <a href="/site/1/" class="text-decoration-none">
                                                                        Accessibility testbed                                </a>
   ```
3. `.align-items-center.d-flex > div:nth-child(2) > .h3.mb-0`
   ```html
   <div class="h3 mb-0">Accessibility testbed</div>
   ```
4. `.mb-1.opacity-75.small`
   ```html
   <div class="small opacity-75 mb-1">inaccessible.andrewwestley.co.uk</div>
   ```
5. `.fw-normal`
   ```html
   <span class="badge bg-white bg-opacity-25 fw-normal text-white">
                                Target: WCAG 2.2 AA                            </span>
   ```
*...and 48 more instance(s).*

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_G2_HEADING_SKIP</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Skipped heading level. H2 followed directly by H6.

**Sample Selectors & Context:**
1. `form#[object HTMLInputElement] > div.col-auto > div.dropdown > div.dropdown-menu.p-3 > h6.dropdown-header`
   ```html
   <h6 class="dropdown-header"></h6>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA / WCAG 2.2 § 3.2.6 Consistent Help</b> — <code>COGA_G7_NO_SUPPORT</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA / WCAG 2.2 § 3.2.6 Consistent Help (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Page contains forms but lacks visible support/help links.

**Sample Selectors & Context:**
1. `body`
   ```html
   <body class="bg-light"></body>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_HEURISTIC_AMBIGUOUS_LINK</code> (2 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Ambiguous link text "pages" used multiple times pointing to different destinations. Add aria-label or aria-describedby context.

**Sample Selectors & Context:**
1. `div#navbarNav > ul.navbar-nav.me-auto > li.nav-item > a.nav-link`
   ```html
   <a class="nav-link " href="/site/1/pages/"></a>
   ```
2. `main.container > div.card.shadow-sm > div.card-body.p-0 > table.table.table-hover > thead.table-light > tr > th.text-center > a.text-decoration-none.text-dark`
   ```html
   <a href="/site/1/issues/index.php?sort=page_count&amp;dir=ASC" class="text-decoration-none text-dark"></a>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_HEURISTIC_COMPLEX_FORM</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Form has more than 7 inputs (8) without fieldset grouping, increasing cognitive load.

**Sample Selectors & Context:**
1. `#[object HTMLInputElement]`
   ```html
   <form method="get" class="row g-2 align-items-center"></form>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_HEURISTIC_OVERLOADED_MENU</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Navigation menu contains more than 9 links (30), which can overload working memory.

**Sample Selectors & Context:**
1. `nav.navbar.navbar-expand-lg`
   ```html
   <nav class="navbar navbar-expand-lg bg-dark mb-4" data-bs-theme="dark"></nav>
   ```

</details>

<details>
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (485 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.6 Contrast (Enhanced) (AAA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet enhanced color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast-enhanced?application=axeAPI)

**Sample Selectors & Context:**
1. `.nav-link[href="/site/1/"]`
   ```html
   <a class="nav-link " href="/site/1/">Overview</a>
   ```
2. `a[href$="pages/"]`
   ```html
   <a class="nav-link " href="/site/1/pages/">Pages</a>
   ```
3. `.dropdown.nav-item:nth-child(4) > .dropdown-toggle[role="button"][href="#"]`
   ```html
   <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Engines</a>
   ```
4. `a[onclick="ExportManager.markSeen()"]`
   ```html
   <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown" onclick="ExportManager.markSeen()">
   ```
5. `.dropdown.nav-item:nth-child(6) > .dropdown-toggle[role="button"][href="#"]`
   ```html
   <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Site admin</a>
   ```
*...and 480 more instance(s).*

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>page-has-heading-one</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Page should contain a level-one heading (https://dequeuniversity.com/rules/axe/4.11/page-has-heading-one?application=axeAPI)

**Sample Selectors & Context:**
1. `html`
   ```html
   <html lang="en">
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>motion-unstoppable</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Heuristics
* **Rule Message:** Continuous motion detected (e.g. Carousel/Slider) lasting > 2.5 seconds with no "Pause" or "Stop" button found.

**Sample Selectors & Context:**
1. `div#accordion-static-container:nth-of-type(2)`
   ```html
   <div>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>focus-order-visual</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Visual Reading Order Discontinuity: Focus jumped significantly upwards.

**Sample Selectors & Context:**
1. `input#username`
   ```html
   <input>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>layout-shift</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Unexpected Layout Shift detected

**Sample Selectors & Context:**
1. `div#timeSelectGroup:nth-of-type(7)`
   ```html
   <div>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>missing-reduced-motion</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** CSS animations/transitions detected without a (prefers-reduced-motion) media query fallback.

**Sample Selectors & Context:**
1. `body`
   ```html
   Styles
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>visual-only-captcha</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Potential Visual-Only CAPTCHA detected (based on "captcha" keyword or "Security Check" text).

**Sample Selectors & Context:**
1. `.card shadow-sm mb-4`
   ```html
   <div>
   ```

</details>

### Occurrence Detail Drilldown
* **URL:** `http://localhost:8000/site/static/occurrence.php?id=1&code=color-contrast`

| Scope | WCAG 2.2 Reference | Rule / Code | Impact | Engine | Occurrences |
| :--- | :--- | :--- | :--- | :--- | :---: |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.0 § 4.1.2 Name, Role, Value** | `button-name` | **critical** | Static/Axe | 20 |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.0 § 1.4.3 Contrast (Minimum)** | `color-contrast` | **critical** | Static/Axe | 7 |
| 🎯 **WCAG 2.2 AA** | **WCAG 2.0 § 1.4.3 Contrast (Minimum)** | `color-contrast-image-overlay` | **moderate** | Static/Axe | 4 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 23 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.2 § 3.2.6 Consistent Help** | `COGA_G7_NO_SUPPORT` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_AMBIGUOUS_LINK` | **critical** | COGA/Neurodivergence | 20 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_COMPLEX_FORM` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_OVERLOADED_MENU` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 223 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `heading-order` | **critical** | Static/Axe | 22 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `motion-unstoppable` | **critical** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `color-dependency` | **moderate** | Heuristics | 23 |
| 💡 Advisory | **heuristic** | `focus-order-visual` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `layout-shift` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.0 § 4.1.2 Name, Role, Value</b> — <code>button-name</code> (20 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 4.1.2 Name, Role, Value (A)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Buttons must have discernible text (https://dequeuniversity.com/rules/axe/4.11/button-name?application=axeAPI)

**Sample Selectors & Context:**
1. `button[data-bs-target="#modal-visual-0"]`
   ```html
   <button type="button" class="btn btn-sm btn-light position-absolute top-0 end-0 m-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modal-visual-0">
                <i class="bi bi-fullscreen"></i>
   ```
2. `button[data-bs-target="#modal-visual-1"]`
   ```html
   <button type="button" class="btn btn-sm btn-light position-absolute top-0 end-0 m-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modal-visual-1">
                <i class="bi bi-fullscreen"></i>
   ```
3. `button[data-bs-target="#modal-visual-2"]`
   ```html
   <button type="button" class="btn btn-sm btn-light position-absolute top-0 end-0 m-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modal-visual-2">
                <i class="bi bi-fullscreen"></i>
   ```
4. `button[data-bs-target="#modal-visual-3"]`
   ```html
   <button type="button" class="btn btn-sm btn-light position-absolute top-0 end-0 m-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modal-visual-3">
                <i class="bi bi-fullscreen"></i>
   ```
5. `button[data-bs-target="#modal-visual-4"]`
   ```html
   <button type="button" class="btn btn-sm btn-light position-absolute top-0 end-0 m-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modal-visual-4">
                <i class="bi bi-fullscreen"></i>
   ```
*...and 15 more instance(s).*

</details>

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.0 § 1.4.3 Contrast (Minimum)</b> — <code>color-contrast</code> (7 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.3 Contrast (Minimum) (AA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet minimum color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast?application=axeAPI)

**Sample Selectors & Context:**
1. `div:nth-child(2) > .bg-opacity-25.fw-normal.text-white`
   ```html
   <span class="badge bg-white bg-opacity-25 fw-normal text-white">
                                Target: WCAG 2.2 AA                            </span>
   ```
2. `#page-scan-badge-container > .bg-opacity-25.fw-normal.text-white`
   ```html
   <span class="badge bg-white bg-opacity-25 text-white fw-normal"><i class="bi bi-clock-history me-1"></i>Last Scanned: Mar 15, 2026 15:08</span>
   ```
3. `.text-decoration-none[target="_blank"]`
   ```html
   <a href="https://inaccessible.andrewwestley.co.uk/typography.php" target="_blank" class="text-decoration-none">https://inaccessible.andrewwestley.co.uk/typography.php <i class="bi bi-box-arrow-up-righ
   ```
4. `.text-orange.fw-bold`
   ```html
   <span class="text-orange fw-bold">Static accessibility (color-contrast)</span>
   ```
5. `.w-100.text-start.btn-outline-primary > .text-truncate.small`
   ```html
   <span class="text-truncate small">WCAG 2.1 - Contrast (Minimum)</span>
   ```
*...and 2 more instance(s).*

</details>

<details>
<summary><b>🎯 [WCAG 2.2 AA] WCAG 2.0 § 1.4.3 Contrast (Minimum)</b> — <code>color-contrast-image-overlay</code> (4 instances - moderate)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.3 Contrast (Minimum) (AA)
* **Impact Severity:** `moderate`
* **Engine:** Static/Axe
* **Rule Message:** Text is rendered over a background image or visual media. Automated tools cannot measure photographic pixel contrast; manual verification is required.

**Sample Selectors & Context:**
1. `.text-decoration-none[href="/"]`
   ```html
   <a href="/" class="text-decoration-none">
                                                                            <i class="bi bi-house-door-fill me-1"></i>
                                       
   ```
2. `.text-decoration-none[href="/site/1/"]`
   ```html
   <a href="/site/1/" class="text-decoration-none">
                                                                        Accessibility testbed                                </a>
   ```
3. `.text-decoration-none[href$="static/"]`
   ```html
   <a href="/site/1/static/" class="text-decoration-none">
                                                                        Static accessibility                                </a>
   ```
4. `.text-decoration-none[href$="color-contrast/"]`
   ```html
   <a href="/site/1/static/color-contrast/" class="text-decoration-none">
                                                                        Issue Detail                                </a>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_G2_HEADING_SKIP</code> (23 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Skipped heading level. H2 followed directly by H5.

**Sample Selectors & Context:**
1. `main.container > div.card.shadow-sm > div.card-header.bg-white > div.d-flex.align-items-center > h5.mb-0.fw-bold`
   ```html
   <h5 class="mb-0 fw-bold"></h5>
   ```
2. `main.container > div.card.shadow-sm > div.card-body > div.mt-4 > h6.text-uppercase.text-muted`
   ```html
   <h6 class="text-uppercase text-muted small fw-bold mb-3"></h6>
   ```
3. `div#instance-0 > div.card-body > div.mb-3 > h6.text-muted.small`
   ```html
   <h6 class="text-muted small fw-bold text-uppercase mb-2"></h6>
   ```
4. `div#instance-1 > div.card-body > div.mb-3 > h6.text-muted.small`
   ```html
   <h6 class="text-muted small fw-bold text-uppercase mb-2"></h6>
   ```
5. `div#instance-2 > div.card-body > div.mb-3 > h6.text-muted.small`
   ```html
   <h6 class="text-muted small fw-bold text-uppercase mb-2"></h6>
   ```
*...and 18 more instance(s).*

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA / WCAG 2.2 § 3.2.6 Consistent Help</b> — <code>COGA_G7_NO_SUPPORT</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA / WCAG 2.2 § 3.2.6 Consistent Help (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Page contains forms but lacks visible support/help links.

**Sample Selectors & Context:**
1. `body`
   ```html
   <body class="bg-light"></body>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_HEURISTIC_AMBIGUOUS_LINK</code> (20 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Ambiguous link text "inspect in context" used multiple times pointing to different destinations. Add aria-label or aria-describedby context.

**Sample Selectors & Context:**
1. `div#instance-0 > div.card-header.bg-white > div.d-flex.align-items-center > div.dropdown.d-inline-block > ul.dropdown-menu.shadow > li > a.dropdown-item`
   ```html
   <a class="dropdown-item" href="/inspect_in_context.php?url=https%3A%2F%2Finaccessible.andrewwestley.co.uk%2Ftypography.php&amp;selector=a%5Bhref%24%3D%22best_practices.php%22%5D&amp;code=color-contras
   ```
2. `div#instance-1 > div.card-header.bg-white > div.d-flex.align-items-center > div.dropdown.d-inline-block > ul.dropdown-menu.shadow > li > a.dropdown-item`
   ```html
   <a class="dropdown-item" href="/inspect_in_context.php?url=https%3A%2F%2Finaccessible.andrewwestley.co.uk%2Ftypography.php&amp;selector=a%5Bhref%24%3D%22images.php%22%5D&amp;code=color-contrast&amp;me
   ```
3. `div#instance-2 > div.card-header.bg-white > div.d-flex.align-items-center > div.dropdown.d-inline-block > ul.dropdown-menu.shadow > li > a.dropdown-item`
   ```html
   <a class="dropdown-item" href="/inspect_in_context.php?url=https%3A%2F%2Finaccessible.andrewwestley.co.uk%2Ftypography.php&amp;selector=a%5Bhref%24%3D%22structure.php%22%5D&amp;code=color-contrast&amp
   ```
4. `div#instance-3 > div.card-header.bg-white > div.d-flex.align-items-center > div.dropdown.d-inline-block > ul.dropdown-menu.shadow > li > a.dropdown-item`
   ```html
   <a class="dropdown-item" href="/inspect_in_context.php?url=https%3A%2F%2Finaccessible.andrewwestley.co.uk%2Ftypography.php&amp;selector=a%5Bhref%24%3D%22tables.php%22%5D&amp;code=color-contrast&amp;me
   ```
5. `div#instance-4 > div.card-header.bg-white > div.d-flex.align-items-center > div.dropdown.d-inline-block > ul.dropdown-menu.shadow > li > a.dropdown-item`
   ```html
   <a class="dropdown-item" href="/inspect_in_context.php?url=https%3A%2F%2Finaccessible.andrewwestley.co.uk%2Ftypography.php&amp;selector=a%5Bhref%24%3D%22links.php%22%5D&amp;code=color-contrast&amp;mes
   ```
*...and 15 more instance(s).*

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_HEURISTIC_COMPLEX_FORM</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Form has more than 7 inputs (15) without fieldset grouping, increasing cognitive load.

**Sample Selectors & Context:**
1. `#remediationForm`
   ```html
   <form id="remediationForm"></form>
   ```

</details>

<details>
<summary><b>[COGA / Neurodivergence] COGA Cognitive Accessibility Guideline</b> — <code>COGA_HEURISTIC_OVERLOADED_MENU</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** COGA Cognitive Accessibility Guideline (Advisory (COGA))
* **Impact Severity:** `critical`
* **Engine:** COGA/Neurodivergence
* **Rule Message:** Navigation menu contains more than 9 links (30), which can overload working memory.

**Sample Selectors & Context:**
1. `nav.navbar.navbar-expand-lg`
   ```html
   <nav class="navbar navbar-expand-lg bg-dark mb-4" data-bs-theme="dark"></nav>
   ```

</details>

<details>
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (223 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.6 Contrast (Enhanced) (AAA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet enhanced color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast-enhanced?application=axeAPI)

**Sample Selectors & Context:**
1. `.nav-link[href="/site/1/"]`
   ```html
   <a class="nav-link " href="/site/1/">Overview</a>
   ```
2. `a[href$="issues/"]`
   ```html
   <a class="nav-link " href="/site/1/issues/">Issues</a>
   ```
3. `a[href$="pages/"]`
   ```html
   <a class="nav-link " href="/site/1/pages/">Pages</a>
   ```
4. `.nav-item.dropdown:nth-child(4) > .nav-link[role="button"][href="#"]`
   ```html
   <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Engines</a>
   ```
5. `a[onclick="ExportManager.markSeen()"]`
   ```html
   <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown" onclick="ExportManager.markSeen()">
   ```
*...and 218 more instance(s).*

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>heading-order</code> (22 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Heading levels should only increase by one (https://dequeuniversity.com/rules/axe/4.11/heading-order?application=axeAPI)

**Sample Selectors & Context:**
1. `.justify-content-between.align-items-center.d-flex > h5`
   ```html
   <h5 class="mb-0 fw-bold">Issue occurrence context</h5>
   ```
2. `.mt-4 > h6`
   ```html
   <h6 class="text-uppercase text-muted small fw-bold mb-3">Helpful Resources</h6>
   ```
3. `#instance-0 > .card-body > .mb-3:nth-child(2) > h6`
   ```html
   <h6 class="text-muted small fw-bold text-uppercase mb-2">Issue</h6>
   ```
4. `#instance-1 > .card-body > .mb-3:nth-child(2) > h6`
   ```html
   <h6 class="text-muted small fw-bold text-uppercase mb-2">Issue</h6>
   ```
5. `#instance-2 > .card-body > .mb-3:nth-child(2) > h6`
   ```html
   <h6 class="text-muted small fw-bold text-uppercase mb-2">Issue</h6>
   ```
*...and 17 more instance(s).*

</details>

<details>
<summary><b>[Best Practice] W3C Best Practice (Usability & Semantics)</b> — <code>page-has-heading-one</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** W3C Best Practice (Usability & Semantics) (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Page should contain a level-one heading (https://dequeuniversity.com/rules/axe/4.11/page-has-heading-one?application=axeAPI)

**Sample Selectors & Context:**
1. `html`
   ```html
   <html lang="en">
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>motion-unstoppable</code> (1 instances - critical)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `critical`
* **Engine:** Heuristics
* **Rule Message:** Continuous motion detected (e.g. Carousel/Slider) lasting > 2.5 seconds with no "Pause" or "Stop" button found.

**Sample Selectors & Context:**
1. `div#accordion-static-container:nth-of-type(2)`
   ```html
   <div>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>color-dependency</code> (23 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Element appears to rely on color/shape alone (e.g. colored dot) without text/ARIA alternatives.

**Sample Selectors & Context:**
1. `.bi`
   ```html
   <.bi>
   ```
2. `.bi`
   ```html
   <.bi>
   ```
3. `.bi`
   ```html
   <.bi>
   ```
4. `.bi`
   ```html
   <.bi>
   ```
5. `.bi`
   ```html
   <.bi>
   ```
*...and 18 more instance(s).*

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>focus-order-visual</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Visual Reading Order Discontinuity: Focus jumped significantly upwards.

**Sample Selectors & Context:**
1. `input#username`
   ```html
   <input>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>layout-shift</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** Unexpected Layout Shift detected

**Sample Selectors & Context:**
1. `div#timeSelectGroup:nth-of-type(7)`
   ```html
   <div>
   ```

</details>

<details>
<summary><b>[Advisory] heuristic</b> — <code>missing-reduced-motion</code> (1 instances - moderate)</summary>

* **WCAG Criterion / Reference:** heuristic (Advisory)
* **Impact Severity:** `moderate`
* **Engine:** Heuristics
* **Rule Message:** CSS animations/transitions detected without a (prefers-reduced-motion) media query fallback.

**Sample Selectors & Context:**
1. `body`
   ```html
   Styles
   ```

</details>

