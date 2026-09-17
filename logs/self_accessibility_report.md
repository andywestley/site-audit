# Site Audit Self-Accessibility Report

**Date:** 2026-09-17T11:07:42.973Z
**Target Host:** http://localhost:8000
**Standard Target:** **WCAG 2.2 Level AA** (Priority Highlighted)

## 📈 Historical Progress & Remediation Trend

| Scan # | Date / Time | 🎯 WCAG 2.2 AA | 🧠 COGA / Neuro | 💡 Advisory / AAA | Total Issues | Net Delta (AA) |
| :---: | :--- | :---: | :---: | :---: | :---: | :---: |
| **#1** | 17/09/2026, 11:47:02 | **121** | 77 | 1237 | **1435** | 🏁 *Baseline* |
| **#2** | 17/09/2026, 11:49:00 | **111** | 77 | 1216 | **1404** | 🟢 **-10** (-8.3%) |
| **#3** | 17/09/2026, 11:59:46 | **57** | 77 | 1185 | **1319** | 🟢 **-54** (-48.6%) |
| **#4** | 17/09/2026, 12:02:35 | **57** | 77 | 1162 | **1296** | ⚪ **0** (Unchanged) |
| **#5** | 17/09/2026, 12:03:36 | **55** | 77 | 1162 | **1294** | 🟢 **-2** (-3.5%) |
| **#6** | 17/09/2026, 12:05:41 | **25** | 77 | 1177 | **1279** | 🟢 **-30** (-54.5%) |
| **#7** | 17/09/2026, 12:06:59 | **1** | 77 | 1178 | **1256** | 🟢 **-24** (-96.0%) |
| **#8** | 17/09/2026, 12:07:42 | **0** | 77 | 1179 | **1256** | 🟢 **-1** (-100.0%) |

### 🎉 Remediation Log (Scan #8)

#### Violations Fixed in This Scan
- ✅ **`color-contrast`** (WCAG 2.0 § 1.4.3 Contrast (Minimum)) — 🎉 **Fully Resolved to 0** (was 1)

#### 🌟 100% WCAG 2.2 AA Compliant Views (0 AA Violations)
- 🏆 **Authentication (Login)**
- 🏆 **Global Dashboard**
- 🏆 **Add Site Form**
- 🏆 **Admin & System Logs**
- 🏆 **Journeys Management**
- 🏆 **Site Overview Dashboard**
- 🏆 **Site Settings Form**
- 🏆 **Engine: Neurodivergence & COGA**
- 🏆 **Engine: Static & WCAG AA**
- 🏆 **Issue Details Drilldown**
- 🏆 **Occurrence Detail Drilldown**

#### 🏆 All-Time Eliminated Rules (Since Baseline)
- 🌟 **`focus-invisible`** (WCAG 2.1 § 2.4.7 Focus Visible) — **0** remaining (baseline had 1)
- 🌟 **`focus-order-visual`** (heuristic) — **0** remaining (baseline had 10)
- 🌟 **`color-contrast`** (WCAG 2.0 § 1.4.3 Contrast (Minimum)) — **0** remaining (baseline had 88)
- 🌟 **`color-contrast-image-overlay`** (WCAG 2.0 § 1.4.3 Contrast (Minimum)) — **0** remaining (baseline had 10)
- 🌟 **`aria-prohibited-attr`** (WCAG 2.0 § 4.1.2 Name, Role, Value) — **0** remaining (baseline had 2)
- 🌟 **`button-name`** (WCAG 2.0 § 4.1.2 Name, Role, Value) — **0** remaining (baseline had 20)

---

## Executive Summary

| Priority Category | Standards Covered | Total Occurrences | Status |
| :--- | :--- | :---: | :--- |
| **🎯 Priority 1: WCAG 2.2 Level A & AA** | WCAG 2.0 / 2.1 / 2.2 (Level A & AA) | **0** | **Action Required for AA Compliance** |
| **🧠 Priority 2: COGA & Neurodivergence** | Cognitive Accessibility, Readability, Predictability | **77** | Usability & Neuro-Inclusion |
| **💡 Priority 3: Best Practice & Level AAA** | Enhanced Contrast (1.4.6), Landmark Structure | **1179** | Advisory / Best Practice |
| **Total Issues Across All Standards** | All Engines | **1256** | |

### Per-Page Summary Matrix

| Page | 🎯 WCAG 2.2 AA (Priority 1) | 🧠 COGA / Neuro (Priority 2) | 💡 Best Practice / AAA (Priority 3) | Total Issues |
| :--- | :---: | :---: | :---: | :---: |
| **Authentication (Login)** (`/login.php`) | **0** | 2 | 3 | **5** |
| **Global Dashboard** (`/index.php`) | **0** | 1 | 96 | **97** |
| **Add Site Form** (`/add_site.php`) | **0** | 4 | 13 | **17** |
| **Admin & System Logs** (`/admin_logs.php`) | **0** | 1 | 12 | **13** |
| **Journeys Management** (`/journeys.php`) | **0** | 1 | 12 | **13** |
| **Site Overview Dashboard** (`/site/1/`) | **0** | 2 | 70 | **72** |
| **Site Settings Form** (`/site/settings.php`) | **0** | 6 | 24 | **30** |
| **Engine: Neurodivergence & COGA** (`/site/1/neurodivergence/`) | **0** | 2 | 50 | **52** |
| **Engine: Static & WCAG AA** (`/site/1/static/`) | **0** | 6 | 149 | **155** |
| **Issue Details Drilldown** (`/site/1/issues/`) | **0** | 6 | 486 | **492** |
| **Occurrence Detail Drilldown** (`/site/static/occurrence.php`) | **0** | 46 | 264 | **310** |
| **Total** | **0** | **77** | **1179** | **1256** |

---

## Detailed Findings by Page

### Authentication (Login)
* **URL:** `http://localhost:8000/login.php`

| Scope | WCAG 2.2 Reference | Rule / Code | Impact | Engine | Occurrences |
| :--- | :--- | :--- | :--- | :--- | :---: |
| 💡 COGA / Neurodivergence | **COGA § 4.3 Ensure Clear Navigation & Landmarks** | `COGA_G2_NO_NAV` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.2 § 3.2.6 Consistent Help** | `COGA_G7_NO_SUPPORT` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 2 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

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
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.1 § 1.3.5 Identify Input Purpose** | `COGA_G6_MISSING_AUTOCOMPLETE` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.2 § 3.2.6 Consistent Help** | `COGA_G7_NO_SUPPORT` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_COMPLEX_FORM` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 11 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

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
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (11 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.6 Contrast (Enhanced) (AAA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet enhanced color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast-enhanced?application=axeAPI)

**Sample Selectors & Context:**
1. `.dropdown-toggle`
   ```html
   <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Admin</a>
   ```
2. `.text-decoration-none[href="/"]`
   ```html
   <a href="/" class="text-decoration-none">
                                                                            <i class="bi bi-house-door-fill me-1"></i>
                                       
   ```
3. `li[aria-current="page"]`
   ```html
   <li class="breadcrumb-item active" aria-current="page">Add New Site</li>
   ```
4. `.col-12:nth-child(3) > .form-text`
   ```html
   <div class="form-text">Enter the homepage URL or full sitemap XML URL.</div>
   ```
5. `#toggleVisualizer`
   ```html
   <a href="#" id="toggleVisualizer" class="small text-decoration-none text-muted border-bottom border-secondary"> Show Schedule Heatmap</a>
   ```
*...and 6 more instance(s).*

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
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 10 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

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
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (10 instances - critical)</summary>

* **WCAG Criterion / Reference:** WCAG 2.0 § 1.4.6 Contrast (Enhanced) (AAA)
* **Impact Severity:** `critical`
* **Engine:** Static/Axe
* **Rule Message:** Elements must meet enhanced color contrast ratio thresholds (https://dequeuniversity.com/rules/axe/4.11/color-contrast-enhanced?application=axeAPI)

**Sample Selectors & Context:**
1. `.nav-link`
   ```html
   <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">Admin</a>
   ```
2. `.text-decoration-none[href="/"]`
   ```html
   <a href="/" class="text-decoration-none">
                                                                            <i class="bi bi-house-door-fill me-1"></i>
                                       
   ```
3. `.text-decoration-none[href="/admin/index.php"]`
   ```html
   <a href="/admin/index.php" class="text-decoration-none">
                                                                        Admin Settings                                </a>
   ```
4. `.active`
   ```html
   <li class="breadcrumb-item active" aria-current="page">Server Logs</li>
   ```
5. `.btn-primary`
   ```html
   <a href="?log=worker" class="btn btn-primary">Scanner Log</a>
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

### Site Overview Dashboard
* **URL:** `http://localhost:8000/site/1/`

| Scope | WCAG 2.2 Reference | Rule / Code | Impact | Engine | Occurrences |
| :--- | :--- | :--- | :--- | :--- | :---: |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_OVERLOADED_MENU` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 51 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `heading-order` | **critical** | Static/Axe | 1 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `motion-unstoppable` | **critical** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `color-dependency` | **moderate** | Heuristics | 15 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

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
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (51 instances - critical)</summary>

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
*...and 46 more instance(s).*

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
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 2 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.1 § 1.3.5 Identify Input Purpose** | `COGA_G6_MISSING_AUTOCOMPLETE` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.2 § 3.2.6 Consistent Help** | `COGA_G7_NO_SUPPORT` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_COMPLEX_FORM` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_OVERLOADED_MENU` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 19 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `heading-order` | **critical** | Static/Axe | 1 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `motion-unstoppable` | **critical** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `layout-shift` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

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
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (19 instances - critical)</summary>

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
*...and 14 more instance(s).*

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
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_OVERLOADED_MENU` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 45 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `heading-order` | **critical** | Static/Axe | 1 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `motion-unstoppable` | **critical** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `layout-shift` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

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
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (45 instances - critical)</summary>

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
*...and 40 more instance(s).*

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
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.2 § 3.2.6 Consistent Help** | `COGA_G7_NO_SUPPORT` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_AMBIGUOUS_LINK` | **critical** | COGA/Neurodivergence | 2 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_COMPLEX_FORM` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_OVERLOADED_MENU` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 144 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `motion-unstoppable` | **critical** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `color-dependency` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `layout-shift` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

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
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (144 instances - critical)</summary>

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
*...and 139 more instance(s).*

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
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.2 § 3.2.6 Consistent Help** | `COGA_G7_NO_SUPPORT` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_AMBIGUOUS_LINK` | **critical** | COGA/Neurodivergence | 2 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_COMPLEX_FORM` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_OVERLOADED_MENU` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 481 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `motion-unstoppable` | **critical** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `layout-shift` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `visual-only-captcha` | **moderate** | Heuristics | 1 |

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
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (481 instances - critical)</summary>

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
*...and 476 more instance(s).*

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
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_G2_HEADING_SKIP` | **critical** | COGA/Neurodivergence | 23 |
| 💡 COGA / Neurodivergence | **COGA / WCAG 2.2 § 3.2.6 Consistent Help** | `COGA_G7_NO_SUPPORT` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_AMBIGUOUS_LINK` | **critical** | COGA/Neurodivergence | 20 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_COMPLEX_FORM` | **critical** | COGA/Neurodivergence | 1 |
| 💡 COGA / Neurodivergence | **COGA Cognitive Accessibility Guideline** | `COGA_HEURISTIC_OVERLOADED_MENU` | **critical** | COGA/Neurodivergence | 1 |
| 💡 WCAG Level AAA | **WCAG 2.0 § 1.4.6 Contrast (Enhanced)** | `color-contrast-enhanced` | **critical** | Static/Axe | 215 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `heading-order` | **critical** | Static/Axe | 22 |
| 💡 Best Practice | **W3C Best Practice (Usability & Semantics)** | `page-has-heading-one` | **critical** | Static/Axe | 1 |
| 💡 Advisory | **heuristic** | `motion-unstoppable` | **critical** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `color-dependency` | **moderate** | Heuristics | 23 |
| 💡 Advisory | **heuristic** | `layout-shift` | **moderate** | Heuristics | 1 |
| 💡 Advisory | **heuristic** | `missing-reduced-motion` | **moderate** | Heuristics | 1 |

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
<summary><b>[WCAG Level AAA] WCAG 2.0 § 1.4.6 Contrast (Enhanced)</b> — <code>color-contrast-enhanced</code> (215 instances - critical)</summary>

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
*...and 210 more instance(s).*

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

