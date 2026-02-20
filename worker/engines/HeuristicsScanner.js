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

        // 1. Page-Level Heuristics (Visual, Structure)
        const pageHeuristics = await PageHeuristics.analyze(page);

        // 2. Static Interaction Heuristics (e.g. counting unlabeled interactive elements)
        const interactionIssues = await InteractionHeuristics.analyzeStatic(page);

        // 3. Process Dynamic Interaction Logs (collected via injectPassiveObservers trigger)
        await new Promise(r => setTimeout(r, 1000)); // small buffer for delayed hydration/mutations
        const dynamicIssues = InteractionHeuristics.analyzeLogs ? InteractionHeuristics.analyzeLogs(interactionLogs) : [];

        // Format and Merge
        const heuristics = [...pageHeuristics, ...interactionIssues, ...dynamicIssues];
        const issues = [];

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
            await page.evaluate(scriptContent);
        } else {
            logger.warn(`Could not find external observer script at ${observerPath}.`);
        }
    }
}

module.exports = HeuristicsScanner;
