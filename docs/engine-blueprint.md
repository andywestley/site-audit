# Site Audit Engine Blueprint

This document outlines the architecture and conventions for creating new scanning engines in the Site Audit platform. It covers scanners, logging, configuration, scoring, and UI integration.

## 1. Engine Scanners (Node.js Worker)

Engines are located in `worker/engines/` and are typically implemented as static classes with a `run(page, options)` method.

### Structure of a Scanner

A scanner takes a Puppeteer `page` object (or JSDOM representation) and an `options` object. It returns an array of issue objects.

```javascript
const Logger = require('../../Logger');
const logger = new Logger();

class CustomScanner {
    static async run(page, options = {}) {
        // 1. Log Start
        if (options.scanLog) options.scanLog.push("Starting Custom scan...");
        logger.info("Running Custom Scanner...");

        const issues = [];
        
        try {
            // 2. Perform Analysis (e.g., evaluating DOM)
            const elements = await page.evaluate(() => {
                // Return elements to flag
                return []; 
            });

            // 3. Format Issues
            elements.forEach(el => {
                issues.push({
                    code: 'CUSTOM_ISSUE_CODE',
                    type: 'warning', // 'error', 'warning', 'info' (CRITICAL for DB storage)
                    message: 'Issue description',
                    context: el.snippet + "||| Explanation ||| {}",
                    selector: el.selector,
                    wcag: 'best-practice', // or wcag22aa, etc.
                    source_type: 'custom_engine' // CRITICAL: must match the engine identifier used in DB
                });
            });

            // 4. Optionally return a Metric Issue
            issues.push({
                code: 'METRIC_CUSTOM',
                message: JSON.stringify({ score: 95 }),
                source_type: 'custom_engine',
                type: 'info',
                wcag: 'best-practice'
            });

        } catch (error) {
            logger.error(`Custom Scanner failed: ${error.message}`);
            if (options.scanLog) options.scanLog.push(`Custom scan failed: ${error.message}`);
        }

        // 5. Log End and Return
        if (options.scanLog) options.scanLog.push("Custom scan complete.");
        return issues;
    }
}

module.exports = CustomScanner;
```

### Orchestration (`worker/scanner.js`)
To integrate a new engine, it must be imported and called within `scanner.js` (specifically in the `scanWithPuppeteer` workflow).
- Update `options._currentEngine = 'CustomScanner'` before calling the engine to ensure proper log prefixing.
- Concatenate the returned issues to the global results array.

## 2. Logging and Tracking

The system uses a two-tiered logging approach during scans:
- **System Logger (`Logger.js`)**: Writes to standard logs/files (`logger.info`, `logger.error`).
- **User-Facing Scan Log (`options.scanLog`)**: An array of strings that tracks the step-by-step progress of the scan. In `scanner.js`, this array is monkey-patched to automatically prepend the elapsed time and the current engine name (e.g., `[1.25s] [CustomScanner] Starting...`). Always push to `options.scanLog` to provide feedback to the user on scan progress.

## 3. Scoring Mechanism (PHP Backend)

The scoring logic lives in `src/ScoringService.php`. When a new engine is created, you must register its output for the unified score calculation.

### `calculateUnifiedScore`
The unified score is a weighted average of individual engine scores. If your engine produces a score, update the weights (which currently include Static 20%, Heuristic 10%, Journey 15%, Metadata 10%, Content 15%, Insights 10%, Neuro 10%, Brand Values 10%).

### `calculateScore`
Individual engine snapshots are scored based on the issues they find. 
- The score heavily penalizes "unique" violation types over sheer volume (Density-based penalties).
- Issues must be tagged with appropriate WCAG classifications (e.g., `wcag22aa`, `best-practice`, `section508`) in the `wcag` field of the issue object, which PHP parses using `classifyTag()` and applies weights.

## 4. Snapshots and Database

Scan results are saved as snapshots in the database.
- Issues are grouped by `code` and `tag`. 
- The system generates an `issue_breakdown` (total count of each tag) and `unique_breakdown` (count of unique issues per tag).
- Any high-level metrics (e.g., `METRIC_CUSTOM`) should be parsed and stored appropriately in the relevant database repository (e.g., `ReportRepository.php` or `StatsRepository.php`).
- **Snapshot Generators**: You MUST update `worker/DatabaseSqlite.js` and `worker/DatabaseMysql.js`. Add your engine's `source_type` to the `engines` array in `captureSnapshot()`, and add a switch case in `captureTypedSnapshot()` (e.g. `case 'custom': engineSql = "i.source_type = 'custom'"; break;`) so the system knows how to query and group your engine's findings.
- **Migrations**: When adding a new engine toggle, you MUST update `db/schema.sql` and `db/schema.mysql.sql` with the new column (e.g. `engines_custom`), and create a migration script in `db/updates/update_db_vXX_custom_toggle.php` to run on existing servers.

## 5. UI: Charts, Pages, and Admin

Once the data is scored and stored, it is exposed to the UI templates (`src/TemplateRenderer.php`, `public/`, and `templates/`).

### Adding to the Dashboard
1. **Repository/Service**: Ensure `ReportRepository.php` (or similar) fetches the issues and metrics for your new engine from the database.
2. **ScoringService**: Update `ScoringService.php` and `ReportRepository.php` `calculateUnifiedScore()` signatures to accept your new engine's stats arrays.
3. **Global Dashboard (`public/index.php`)**: Update the snapshot fetching logic. **CRITICAL**: Always wrap your fetch in a conditional check (e.g. `$site['engines_custom'] == 1`) so skipped engines don't return an empty array that `calculateScore()` wrongly scores as `100`. Add the engine to the `$engines` grid array if enabled.
4. **Site Dashboard (`public/site/index.php`)**: Similar to the global dashboard, add your engine to the `$historiesList`, the chart rendering loops, and the stats grids, strictly ensuring you conditionally render and calculate scores only if enabled.
5. **Charts**: Use Chart.js or the existing charting library in the frontend templates to visualize your engine's `METRIC_*` issues.
6. **Routing & Directories**: You MUST create a directory for your engine in `public/site/your_engine_name/` (usually easiest to copy an existing one like `content`) and update `public/.htaccess` to add your engine name to the `RewriteRule` regular expressions so that the detail pages resolve correctly without 404ing!
7. **Sections/Pages**: Add a new tab or section in the report view (e.g., `templates/report_custom.php`) to display the detailed list of issues, utilizing the `context` string (which is split by `|||` into Snippet, Explanation, and MetaJSON).

## Summary Checklist for New Engines
- [ ] Create `worker/engines/NewEngine.js` following the standard class structure.
- [ ] Add the engine call in `worker/scanner.js` and manage `options._currentEngine`.
- [ ] Push progress messages to `options.scanLog`.
- [ ] Ensure issues output standardized properties (`code`, `message`, `context`, `selector`, `wcag`, `type`, `source_type`). **CRITICAL**: Do not miss `type` and `source_type`.
- [ ] Add the engine's `source_type` to `captureSnapshot` and `captureTypedSnapshot` in `worker/DatabaseSqlite.js` and `worker/DatabaseMysql.js`.
- [ ] Add the engine's `source_type` to the SQL query switch statements in `src/StatsRepository.php` (`getLiveSnapshot`) and `src/ViolationRepository.php` (`getEngineViolations`) to prevent the default `1=1` fallback.
- [ ] Update `calculateUnifiedScore` signature in `src/ScoringService.php` and `src/ReportRepository.php` and apply weights.
- [ ] Update `db/schema.sql`, `db/schema.mysql.sql` with new `engines_*` toggle columns.
- [ ] Create a DB migration script in `db/updates/` to apply the schema change to existing instances.
- [ ] Update `public/site/settings.php` to handle the engine's POST data (e.g. `$engines_new = isset($_POST['engines_new']) ? 1 : 0`).
- [ ] Add a toggle checkbox and accordion for any configuration in `public/views/site_form.php`.
- [ ] Update `public/index.php`, `public/site/index.php`, and `public/site/boot.php` to conditionally fetch the snapshot/history and add to grids and charts.
- [ ] Create `public/site/new_engine/index.php` and `occurrence.php` to display issue details.
- [ ] Update `public/.htaccess` to route traffic to your new engine's directory.
- [ ] Update `public/includes/header.php` to add your new engine to the "Engines" navigation dropdown menu.
- [ ] Update `public/site/shared_scripts.php` to add your engine to the composite score modal and update the OmniScore formula display text.
