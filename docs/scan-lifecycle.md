# Scan Lifecycle: How a Job is Processed

This document describes the end-to-end journey of an accessibility scan, from the moment it is queued until the report is updated in the database.

## 1. The Queue (PHP)
When a user requests a scan (via the dashboard, site view, or settings), the PHP frontend adds an entry to the `pages` table with a status of `queued`. 

> [!NOTE]
> If a "User Journey" is queued, the URL is prefixed with `JOURNEY:` followed by the journey ID.

## 2. The Worker Pickup (Node.js)
The background worker (`worker/index.js`) runs continuously and periodically checks for new work:
1. **Acquisition**: Every few seconds, the worker queries the database for the oldest `queued` job.
2. **Setup**: Once a job is found, the worker updates its status to `processing` and resets the "heartbeat" timestamp (to prevent other workers from stealing it).
3. **Identification (Slots)**: Workers use stable slot-based IDs (e.g., `hostname-slot-1`) rather than PIDs. This ensures that log files are reused across restarts and are easier to track via the `debug_logs.php` API.
4. **Browser Orchestration**: The worker typically uses a **Shared Browser Instance** (Puppeteer) to save resources, but can fall back to dedicated instances if needed.

## 3. The Scanning Phase (Orchestration)
The core logic involves the main scanner (`worker/scanner.js`) delegating tasks to modular engines. A standard scan follows these steps:

### A. Initialization & Navigation (`BrowserManager.js`)
- **Browser Lifecycle**: The `BrowserManager` acquires a page from the shared browser pool.
- **Passive Observers**: Before navigating, the `HeuristicsScanner` injects "Mutation Observers" into the page context. These act like invisible spies, watching for any changes to the DOM or layout shifts.
- **Navigation**: The `BrowserManager` navigates to the target URL and waits until the network is idle.
- **Setup**: Cookie consent selectors are cleared (if configured) and custom CSS is injected.
- **Post-Setup Flush**: The interaction logs are cleared immediately after setup. This ensures that the scanner's own actions (like hiding or clicking a cookie banner) aren't incorrectly flagged as "vanishing content" by the heuristics later on.

### B. Visual Capture (`StaticScanner.js`)
- **Mobile Screenshot**: The viewport is narrowed to 320px to capture how the site looks on small screens.
- **Desktop Screenshot**: A standard 1280px screenshot is taken for the main report.
- **Text Spacing Injection**: A special stylesheet is applied to check WCAG 1.4.12 (Text Spacing). The browser captures a "before and after" to help auditors see if content overlaps or breaks.

### C. Automated Audit (`StaticScanner.js`)
- **Axe Scan**: The `StaticScanner` executes the `axe-core` library within the page context to identify technical WCAG violations (missing Alt text, color contrast, ARIA errors, etc.).
- **Bounding Boxes**: For every issue found, it calculates the exact pixel coordinates (x, y, width, height) of the element so they can be highlighted in the UI.

### D. Exploratory Analysis (`HeuristicsScanner.js`)
- **Automatic Interactions**: The scanner identifies potentially interactive elements (buttons, links) and "prods" them.
- **Heuristic Detection**: While prodding, the `InteractionHeuristics` modules look for:
    - **Vanishing Content**: Elements that appear and then vanish too quickly.
    - **Keyboard Traps**: Situations where focus gets stuck in a loop.
    - **Silent Updates**: Content that changes but isn't announced to screen readers.
- **Interactivity Assessment**: A score (0-100) is calculated based on the density of interactive elements and scripts.

### E. Content Complexity Analysis (`ContentScanner.js`)
- **Text Extraction**: Visible text is extracted from the main content areas of the page, stripping out navigation, headers/footers, code blocks, user-generated content (when `content_ignore_ugc` is enabled), and any site-configured custom content exclusion selectors.
- **NLP Processing**: The `retext` ecosystem analyzes the text for cognitive accessibility:
    - Calculates overall **Flesch-Kincaid Grade Level** and reading time.
    - Detects unexpanded jargon and unusually complex words.
    - Checks for passive voice, insensitive language, and profane words.
    - Extracts sentiment polarity and thematic keywords.
- **Language Detection**: `franc` verifies the primary language of the text against the `html[lang]` attribute to ensure screen reader compatibility.

## 4. Finalization
1. **Deduplication**: Heuristic issues are filtered to remove duplicates.
2. **Metadata**: Performance timing and scan metadata are bundled with the results.
3. **Storage**: The worker writes the findings, screenshots, and interactivity score back to the database. During issue insertion, the worker cross-references discovered violations against active `remediation_rules` (by match hash, issue code, or CSS selector) to automatically preserve any existing remediation statuses (`wont_fix`, `false_positive`, `third_party`, `remediated`) and ensure they are not reset to active.
4. **Status Update**: The page status is set to `scanned`, and the report becomes available in the web dashboard.
