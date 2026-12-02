const fs = require('fs');
const path = require('path');
const Logger = require('../../Logger');
const logger = new Logger();

// Heuristic Modules
const InteractionHeuristics = require('../heuristics/InteractionHeuristics');
const PageHeuristics = require('../heuristics/PageHeuristics');

class HeuristicsScanner {
    /**
     * Executes the Exploratory Testing phase (The Trinity).
     * Analyzes page structure (PageHeuristics) and active/passive interactions (InteractionHeuristics).
     */
    static async run(page, interactionLogs, options = {}) {
        if (options.scanLog) options.scanLog.push(`Running Heuristic Analysis (Page & Interactions)...`);
        logger.info("Running Heuristic Analysis...");

        // SYNC: Fetch any buffered logs from the client-side just in case some were missed by the async bridge
        try {
            const bufferedLogs = await page.evaluate(() => {
                const logs = (window.__interactionLogs || []).concat(window.interactionBuffer || []);
                // DO NOT CLEAR here - let the harness manage the session
                return logs.filter(l => l && l.target);
            });

            if (bufferedLogs.length > 0) {
                logger.info(`Fetched ${bufferedLogs.length} buffered logs from client-side.`);
                bufferedLogs.forEach(blog => {
                    // Dedup based on timestamp and type
                    if (!interactionLogs.some(l => l.timestamp === blog.timestamp && l.type === blog.type)) {
                        interactionLogs.push(blog);
                    }
                });
            }
        } catch (e) {
            logger.warn(`Failed to fetch buffered interaction logs: ${e.message}`);
        }

        logger.info(`Final interaction log count for analysis: ${interactionLogs.length}`);
        if (interactionLogs.length > 0) {
            logger.info(`Sample logs: ${JSON.stringify(interactionLogs.slice(0, 5).map(l => ({ type: l.type, target: l.target?.tagName, ts: l.timestamp })))}`);
        }

        // Extract Focus History from logs for multi-step analysis (e.g. Keyboard Trap)
        const history = interactionLogs.filter(l => l.type === 'focus');
        const pageSource = await page.content();

        // 1. Page-Level Heuristics (Visual, Structure)
        const pageHeuristics = await PageHeuristics.analyze(page, history, 0, pageSource);

        // 2. Static Interaction Heuristics (e.g. counting unlabeled interactive elements)
        const interactionIssues = await InteractionHeuristics.analyzeStatic(page);

        // WIRE UP: Call the new async analyzeLogs method
        const dynamicIssues = await InteractionHeuristics.analyzeLogsAsync(page, interactionLogs, history, 0, pageSource, logger);

        // Format and Merge
        const heuristics = [...pageHeuristics, ...interactionIssues, ...dynamicIssues];
        const issues = [];

        logger.info(`Heuristic engine results: Page=${pageHeuristics.length}, Static=${interactionIssues.length}, Dynamic=${dynamicIssues.length}`);
        if (options.scanLog) {
            options.scanLog.push(`Heuristic counts: Page=${pageHeuristics.length}, Static=${interactionIssues.length}, Dynamic=${dynamicIssues.length}`);
            options.scanLog.push(`Interaction logs analyzed: ${interactionLogs.length} (${history.length} focus events)`);
            options.scanLog.push(`Heuristic Analysis complete. Total issues: ${heuristics.length}`);
        }

        heuristics.forEach(h => {
            issues.push({
                code: h.code,
                type: h.type || 'warning',
                message: h.message,
                context: h.context,
                selector: h.selector,
                wcag: 'heuristic', // custom tag
                source_type: 'heuristic'
            });
        });

        return issues;
    }

    /**
     * Injects the client-side interaction observer into the Puppeteer page.
     * This collects the 'interactionLogs' array necessary for WCAG timeline checks (e.g., Focus trap, CLS).
     */
    static async setupInteractionObserver(page, interactionLogs) {
        try {
            await page.exposeFunction('logInteraction', (data) => {
                if (data.type?.startsWith('mutation') || data.type === 'click') {
                    logger.debug(`[Interaction Log] ${data.type} ${data.target?.tagName} text="${data.target?.text?.substring(0, 20)}" visible=${data.target?.visible}`);
                }
                interactionLogs.push(data);
            });
        } catch (e) {
            // Might already be exposed if reused page
        }

        const observerPath = path.resolve(__dirname, '../client-side/interaction-observer.js');
        if (fs.existsSync(observerPath)) {
            const scriptContent = fs.readFileSync(observerPath, 'utf8');
            // Use evaluateOnNewDocument so it persists across navigations and reloads
            await page.evaluateOnNewDocument(scriptContent);
            // Also inject into current page if already navigated
            await page.evaluate(scriptContent).catch(() => { });
        } else {
            logger.warn(`Could not find external observer script at ${observerPath}.`);
        }
    }
}

module.exports = HeuristicsScanner;
