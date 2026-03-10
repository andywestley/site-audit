const fs = require('fs');
const path = require('path');
const Logger = require('../../Logger');
const logger = new Logger();
const StaticScanner = require('./StaticScanner');
const HeuristicsScanner = require('./HeuristicsScanner');
const ConsentManager = require('../managers/ConsentManager');
const axeCore = require('axe-core');

class JourneyScanner {
    /**
     * Executes a step-by-step user journey and aggregates accessibility issues 
     * found during explicit snapshot steps or at the final state.
     */
    static async run(page, journey, options = {}) {
        const aggregatedIssues = [];

        if (options.scanLog) options.scanLog.push(`Journey [${journey.name}]: Starting run...`);
        const steps = journey.steps || [];
        if (steps.length === 0) {
            if (options.scanLog) options.scanLog.push(`ERROR: Empty Journey`);
            throw { custom: true, status: 'error', reason: 'Empty Journey' };
        }

        // Find Start
        const startStep = steps.find(s => (s.action === 'navigate' || s.type === 'navigate'));
        if (!startStep) {
            if (options.scanLog) options.scanLog.push(`ERROR: No Navigation Start Step`);
            throw { custom: true, status: 'error', reason: 'No Navigation Start Step' };
        }

        const startUrl = startStep.url || startStep.value;
        logger.info(`Journey [${journey.name}]: Starting at ${startUrl}`);
        if (options.scanLog) options.scanLog.push(`Starting at ${startUrl}`);
        await page.goto(startUrl, { waitUntil: 'networkidle2' });

        // Cookie Handling (Site Level)
        await ConsentManager.setupPage(page, options);

        if (journey.id) {
            try {
                const dir = path.join(__dirname, '..', '..', 'public', 'data', 'screenshots', journey.id.toString());
                if (!fs.existsSync(dir)) fs.mkdirSync(dir, { recursive: true });
                // Slight wait to allow initial cookies/overlays to settle
                await new Promise(r => setTimeout(r, 500));
                await page.screenshot({ path: path.join(dir, 'step_0.webp'), type: 'webp', quality: 60 });
                logger.info(`Screenshot captured: step_0.webp`);
                if (options.scanLog) options.scanLog.push(`Screenshot captured: step_0.webp`);
            } catch (snapErr) {
                logger.warn(`Could not capture screenshot for Initial Load: ${snapErr.message}`);
                if (options.scanLog) options.scanLog.push(`Warning: Screenshot failed for Initial Load: ${snapErr.message}`);
            }
        }

        const interactionLogs = [];
        await HeuristicsScanner.setupInteractionObserver(page, interactionLogs);

        const memoryState = []; // Track form values across steps

        // 2. Execute Steps
        for (let i = 0; i < steps.length; i++) {
            const step = steps[i];
            const action = step.action || step.type;
            const selector = step.selector || (step.selectors && step.selectors[0] ? step.selectors[0][0] : null);
            const msg = `Journey Step ${i + 1}: ${action} -> ${selector || step.value || step.key || 'N/A'}`;
            logger.info(msg);
            if (options.scanLog) options.scanLog.push(msg);

            // Capture form state before any action that might navigate or modify state
            try {
                const formState = await page.evaluate(() => {
                    const data = [];
                    document.querySelectorAll('input:not([type="hidden"]):not([type="password"]), textarea, select').forEach(el => {
                        if (el.value && el.value.trim().length > 2) {
                            data.push(el.value.trim().toLowerCase());
                        }
                    });
                    return data;
                });
                formState.forEach(val => {
                    if (!memoryState.includes(val)) memoryState.push(val);
                });
                logger.info(`[DEBUG] Step ${i + 1}: Extracted Form State: ${JSON.stringify(formState)} | Memory State: ${JSON.stringify(memoryState)}`);
            } catch (e) { logger.warn(`[DEBUG] Error capturing form state: ${e.message}`); }

            try {
                if (action === 'navigate') {
                    if (i > 0) await page.goto(step.url || step.value, { waitUntil: 'networkidle2' });
                }
                else if (action === 'click') {
                    if (!selector) {
                        logger.warn(`Journey Step ${i + 1}: Click missing selector`);
                        continue;
                    }
                    try {
                        await page.waitForSelector(selector, { visible: true, timeout: 15000 });
                        await page.click(selector);
                        await new Promise(r => setTimeout(r, 1000));
                    } catch (e) {
                        logger.warn(`Journey Step ${i + 1}: Could not click ${selector} - ${e.message}`);
                        if (options.scanLog) options.scanLog.push(`Warning: Could not click ${selector}`);
                        // Don't throw, let the journey continue as it might be an optional popup or body click
                    }
                }
                else if (action === 'type') {
                    await page.waitForSelector(selector, { visible: true, timeout: 15000 });
                    await page.type(selector, step.value);
                }
                else if (action === 'wait') {
                    await new Promise(r => setTimeout(r, parseInt(step.duration || step.value) || 1000));
                }
                else if (action === 'keyDown') {
                    await page.keyboard.down(step.key);
                    await new Promise(r => setTimeout(r, 200));
                }
                else if (action === 'keyUp') {
                    await page.keyboard.up(step.key);
                    await new Promise(r => setTimeout(r, 200));
                }
                else if (action === 'scan') {
                    // Explicit scan requested at this state
                    logger.info(`Journey Step ${i + 1}: Running Snapshot Scan...`);
                    if (options.scanLog) options.scanLog.push(`Journey Step ${i + 1}: Running Snapshot Scan (Static & Heuristic)...`);

                    // 1. Axe Scan
                    await page.evaluate(axeCore.source);
                    let cfg = StaticScanner.AXE_CONFIG;
                    const axeResults = await page.evaluate(async (cfg) => await axe.run(document, cfg), cfg);
                    const axeIssues = StaticScanner.processResults(axeResults);

                    // 2. Heuristic Scan
                    const heuristicIssues = await HeuristicsScanner.run(page, interactionLogs, options);

                    // Merge and tag issues with Step ID
                    const issues = [...axeIssues, ...heuristicIssues];
                    issues.forEach(issue => issue.context = `[Step ${i + 1}] ${issue.context}`);
                    aggregatedIssues.push(...issues);
                }

                if (journey.id) {
                    try {
                        const dir = path.join(__dirname, '..', '..', 'public', 'data', 'screenshots', journey.id.toString());
                        if (!fs.existsSync(dir)) fs.mkdirSync(dir, { recursive: true });
                        await page.screenshot({ path: path.join(dir, `step_${i + 1}.webp`), type: 'webp', quality: 60 });
                        logger.info(`Screenshot captured: step_${i + 1}.webp`);
                        if (options.scanLog) options.scanLog.push(`Screenshot captured: step_${i + 1}.webp`);
                    } catch (snapErr) {
                        logger.warn(`Could not capture screenshot for Step ${i + 1}: ${snapErr.message}`);
                        if (options.scanLog) options.scanLog.push(`Warning: Screenshot failed for Step ${i + 1}: ${snapErr.message}`);
                    }
                }

                // Memory Burden Check (After action settles)
                if (memoryState.length > 0 && action !== 'scan') {
                    try {
                        const pageText = await page.evaluate(() => document.body.innerText.toLowerCase());
                        const domValues = await page.evaluate(() => {
                            const vals = [];
                            document.querySelectorAll('input:not([type="password"]), textarea, select').forEach(el => {
                                if (el.value && (el.offsetWidth > 0 || el.offsetHeight > 0)) vals.push(el.value.toLowerCase());
                            });
                            return vals.join(' ');
                        });

                        const missing = memoryState.filter(val => !pageText.includes(val) && !domValues.includes(val));

                        if (missing.length > 0) {
                            aggregatedIssues.push({
                                code: 'memory-burden',
                                message: 'Previously entered form data is not visible on the current step. Verify if users are required to recall this information.',
                                type: 'warning',
                                context: `[Step ${i + 1}: Memory Burden] Missing values: ${missing.join(', ')}`,
                                selector: 'body',
                                wcag: 'wcag337,wcag22a',
                                lineNumber: 0,
                                source_type: 'heuristic'
                            });
                        }
                    } catch (e) { /* ignore context errors */ }
                }

            } catch (stepErr) {
                logger.error(`Journey Step Failed: ${stepErr.message}`);
                if (options.scanLog) options.scanLog.push(`ERROR: Step ${i + 1} Failed: ${stepErr.message}`);
                throw { custom: true, status: 'error', reason: `Step ${i + 1} Failed: ${stepErr.message}` };
            }
        }

        // Implicit Final Scan if no explicit scans occurred?
        if (aggregatedIssues.length === 0) {
            logger.info("Journey: No explicit scan steps. Running final state scan.");
            if (options.scanLog) options.scanLog.push(`No explicit scan steps. Running final state scan (Static & Heuristic).`);

            // 1. Axe Scan
            await page.evaluate(axeCore.source);
            let cfg = StaticScanner.AXE_CONFIG;
            const axeResults = await page.evaluate(async (cfg) => await axe.run(document, cfg), cfg);
            const axeIssues = StaticScanner.processResults(axeResults);

            // 2. Heuristic Scan
            const heuristicIssues = await HeuristicsScanner.run(page, interactionLogs, options);

            aggregatedIssues.push(...axeIssues, ...heuristicIssues);
        }

        // Dedup Aggregated Issues
        const uniqueIssues = [];
        const seen = new Set();
        aggregatedIssues.forEach(issue => {
            const k = `${issue.code}|${issue.selector}`;
            if (!seen.has(k)) {
                seen.add(k);
                uniqueIssues.push(issue);
            }
        });

        if (options.scanLog) options.scanLog.push(`Journey run complete. Deduped ${uniqueIssues.length} unique issues.`);
        return uniqueIssues;
    }
}

module.exports = JourneyScanner;
