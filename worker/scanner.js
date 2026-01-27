const puppeteer = require('puppeteer');
const { JSDOM } = require('jsdom');
const axios = require('axios');
const https = require('https');
const axeCore = require('axe-core');
const fs = require('fs');
const path = require('path');
const Logger = require('../Logger');
const logger = new Logger();

const axeSource = axeCore.source;

const AXE_CONFIG = {
    runOnly: {
        type: 'tag',
        values: [
            'wcag2a', 'wcag2aa', 'wcag2aaa',
            'wcag21a', 'wcag21aa', 'wcag21aaa',
            'wcag22a', 'wcag22aa', 'wcag22aaa',
            'best-practice', 'section508', 'cat.aria'
        ]
    },
    rules: {
        'color-contrast': { enabled: true }
    }
};

class Scanner {

    async scan(url, options = {}) {
        try {
            logger.info(`Starting scan (Puppeteer) for: ${url}`);
            return await this.scanWithPuppeteer(url, options);
        } catch (error) {
            // Check for known Puppeteer environment errors
            const isEnvError = error.message.includes('while loading shared libraries') ||
                error.message.includes('Failed to launch the browser');

            if (isEnvError) {
                logger.error(`Puppeteer failed due to missing server libraries. Falling back to JSDOM (Results may be less accurate). Error: ${error.message}`);
                return await this.scanWithJsdom(url);
            }

            // If it's a timeout or HTTP error, JSDOM won't help, so re-throw
            if (error.custom) throw error;

            // For other unknown errors, try fallback anyway? 
            // Better to try fallback to maximize robustness.
            logger.error(`Puppeteer failed [${error.message}]. Retrying with JSDOM...`);
            return await this.scanWithJsdom(url);
        }
    }

    async scanJourney(journey, options = {}) {
        logger.info(`Starting Journey Scan: ${journey.name}`);

        // Ensure screenshot directory exists
        const screenshotDir = path.join(__dirname, '../public/data/screenshots', String(journey.id));
        if (!fs.existsSync(screenshotDir)) {
            fs.mkdirSync(screenshotDir, { recursive: true });
        }

        let browser = null;
        const allIssues = [];

        try {
            browser = await puppeteer.launch({
                headless: true,
                args: ['--no-sandbox', '--disable-setuid-sandbox']
            });

            const page = await browser.newPage();

            await page.setViewport({ width: 1280, height: 1024 });
            await page.setUserAgent('AccessibilityAnalyser/3.0 (Puppeteer-Journey)');

            // Step 0: Determine Start URL
            const startStep = journey.steps.find(s => s.type === 'navigate');
            const startUrl = startStep ? (startStep.url || startStep.value) : null;

            if (!startUrl) {
                throw new Error("Journey has no 'navigate' step to determine start URL.");
            }

            logger.info(`Journey [${journey.name}]: Going to ${startUrl}`);
            await page.goto(startUrl, { waitUntil: 'networkidle0', timeout: 60000 });

            // HANDLE COOKIE CONSENT / EXTRA CSS
            if (options.extraCss) {
                logger.info("Injecting Extra CSS...");
                await page.addStyleTag({ content: options.extraCss });
            }

            if (options.cookieSelector) {
                try {
                    logger.info(`Attempting to click cookie consent: ${options.cookieSelector}`);
                    const cookieBtn = await page.waitForSelector(options.cookieSelector, { visible: true, timeout: 5000 });
                    if (cookieBtn) {
                        await cookieBtn.click();
                        await new Promise(r => setTimeout(r, 2000)); // Wait for fade out
                    }
                } catch (e) {
                    logger.warn(`Cookie consent click failed (or not found): ${e.message}`);
                }
            }

            // INJECT INTERACTION OBSERVER
            const observerScript = fs.readFileSync(path.join(__dirname, 'client-side/interaction-observer.js'), 'utf8');
            await page.evaluateOnNewDocument(observerScript); // For future navigations
            await page.evaluate(observerScript); // For current page

            // Initial Scan
            const initialResults = await this.runAxeSafe(page);
            allIssues.push(...this.mapAxeResults(initialResults, null, `Step 0: Load ${journey.start_url}`));

            // Capture Initial Screenshot
            await page.screenshot({ path: path.join(screenshotDir, 'step_0.jpg') });

            // Replay Steps
            if (journey.steps && Array.isArray(journey.steps)) {
                for (let i = 0; i < journey.steps.length; i++) {
                    const step = journey.steps[i];
                    const stepNum = i + 1;
                    const stepDesc = step.description || step.type;
                    logger.info(`Journey [${journey.name}]: Step ${stepNum} - ${step.type}`);

                    try {
                        // Clear logs before action
                        await page.evaluate(() => window.__interactionLogs = []);

                        await this.playStep(page, step);

                        // Capture Interaction Logs
                        const interactionLogs = await page.evaluate(() => window.__interactionLogs);

                        // Scan after step
                        const stepResults = await this.runAxeSafe(page);
                        const mapped = this.mapAxeResults(stepResults, null, `Step ${stepNum}: ${stepDesc}`);

                        // Attach interaction logs to the issues (as a special meta-issue or just logging?)
                        // Current system structure is rigid (flat list of issues).
                        // Let's create a special "info" issue that contains the logs in the 'context' or 'message' field.
                        // Process Interaction Logs
                        if (interactionLogs && interactionLogs.length > 0) {
                            // 1. Extract Integrity Failures
                            const integrityFailures = interactionLogs.filter(l => l.type === 'integrity-check' && l.status !== 'pass');

                            integrityFailures.forEach(fail => {
                                mapped.push({
                                    code: 'aria-integrity',
                                    message: fail.message,
                                    type: fail.status === 'fail' ? 'error' : 'warning',
                                    context: `[Step ${stepNum}: Integrity] ${fail.details?.trigger || 'Trigger'} state mismatch|||` + JSON.stringify(fail.details),
                                    selector: fail.target.selector,
                                    wcag: 'wcag412,wcag21a', // 4.1.2 Name, Role, Value
                                    lineNumber: 0
                                });
                            });

                            // 2. Check for Focus Reset
                            const focusEvents = interactionLogs.filter(l => l.type === 'focus');
                            if (focusEvents.length > 0) {
                                const lastFocus = focusEvents[focusEvents.length - 1];
                                if (lastFocus.target && lastFocus.target.tagName && lastFocus.target.tagName.toLowerCase() === 'body') {
                                    mapped.push({
                                        code: 'focus-reset',
                                        message: 'Focus was reset to the document body (Keyboard trap risk / Loss of context).',
                                        type: 'warning',
                                        context: `[Step ${stepNum}: Focus] Focus dropped to <body> during this interaction.`,
                                        selector: 'body',
                                        wcag: 'wcag2a,wcag243,wcag21a',
                                        lineNumber: 0
                                    });
                                }
                            }

                            // 2.5 Form Validation Check (Blocking & Focus Management)
                            const blockedSubmits = interactionLogs.filter(l => l.type === 'form-submission-blocked');
                            if (blockedSubmits.length > 0) {
                                blockedSubmits.forEach(sub => {
                                    // Find focus event occurring AFTER this block
                                    const postBlockFocus = interactionLogs.find(l => l.type === 'focus-after-block' && l.timestamp > sub.timestamp);

                                    if (!postBlockFocus) {
                                        // Case A: Focus didn't move at all (or moved too fast to track, but unlikely).
                                        // Often means focus stayed on the submit button.
                                        mapped.push({
                                            code: 'validation-focus-fail',
                                            message: 'Form submission was blocked, but focus did not move to an error or invalid field.',
                                            type: 'error',
                                            context: `[Step ${stepNum}: Validation] Submission blocked, but focus remained on sender (or body). User may not know why.`,
                                            selector: sub.target.selector,
                                            wcag: 'wcag2a,wcag21aa,wcag331,wcag333,wcag413', // Include Level A/AA tags for scoring
                                            lineNumber: 0
                                        });
                                    } else {
                                        // Case B: Focus MOVED. Check where.
                                        const t = postBlockFocus.target;
                                        const hasErrorState = t.ariaInvalid === 'true' || t.ariaErrorMessage || t.ariaDescribedBy;

                                        if (!hasErrorState) {
                                            mapped.push({
                                                code: 'validation-association-fail',
                                                message: 'Focus moved to a field after blocked submission, but the field lacks programmatic error association (aria-invalid/describedby).',
                                                type: 'error',
                                                context: `[Step ${stepNum}: Validation] Focus moved to ${t.selector}, but it has no aria-invalid="true" or description. Color-only validation risk.`,
                                                selector: t.selector,
                                                wcag: 'wcag2a,wcag21aa,wcag331,wcag333,wcag413',
                                                lineNumber: 0
                                            });
                                        } else {
                                            // Verified Good Behavior
                                            mapped.push({
                                                code: 'validation-good',
                                                message: 'Good Practice: Focus moved to invalid field with error association.',
                                                type: 'info',
                                                context: `[Step ${stepNum}: Validation] Focus moved to ${t.selector} (Invalid: ${t.ariaInvalid})`,
                                                selector: t.selector,
                                                wcag: 'best-practice',
                                                lineNumber: 0
                                            });
                                        }
                                    }
                                });
                            }

                            // 3. Store full logs (including passes) for the Timeline View
                            mapped.push({
                                code: 'interaction-log',
                                message: 'Interaction Focus Path',
                                type: 'info',
                                context: `[Step ${stepNum}: Context] Focus Path Logs|||` + JSON.stringify(interactionLogs),
                                selector: 'body',
                                wcag: 'interaction-dynamics',
                                lineNumber: 0
                            });
                        }

                        allIssues.push(...mapped);

                        // Capture Step Screenshot
                        await page.screenshot({ path: path.join(screenshotDir, `step_${stepNum}.jpg`) });
                    } catch (stepError) {
                        logger.error(`Journey Step ${stepNum} Failed: ${stepError.message}`);
                        allIssues.push({
                            code: 'JOURNEY_FAIL',
                            message: `Journey stopped at step ${stepNum}: ${stepError.message}`,
                            type: 'error',
                            context: `Step ${stepNum}: ${stepDesc}`,
                            selector: 'body',
                            wcag: 'journey-error',
                            lineNumber: 0
                        });
                        break; // Stop journey on failure
                    }
                }
            }

            return allIssues;

        } catch (error) {
            logger.error(`Journey Scan Critical Error: ${error.message}`);
            throw error;
        } finally {
            if (browser) await browser.close();
        }
    }

    async playStep(page, step) {
        switch (step.type) {
            case 'click':
                await page.waitForSelector(step.selector, { visible: true, timeout: 5000 });
                await page.click(step.selector);
                // Wait for potential JS updates/animations and our observer timeout (500ms)
                await new Promise(r => setTimeout(r, 1000));
                break;
            case 'type':
                await page.waitForSelector(step.selector, { visible: true, timeout: 5000 });
                await page.type(step.selector, step.value);
                await new Promise(r => setTimeout(r, 500));
                break;
            case 'wait':
                await new Promise(r => setTimeout(r, step.duration || 1000));
                break;
            case 'scroll':
                await page.evaluate(() => window.scrollBy(0, window.innerHeight));
                await new Promise(r => setTimeout(r, 500));
                break;
            case 'navigate':
                // Already handled at start, but if it occurs mid-journey, execute it
                if (step.url && step.url !== page.url()) {
                    await page.goto(step.url, { waitUntil: 'networkidle0' });
                }
                break;
            default:
                logger.warn(`Unknown step type: ${step.type}`);
        }
    }

    async runAxeSafe(page) {
        await page.evaluate(axeSource);
        return await page.evaluate(async (config) => {
            if (typeof axe === 'undefined') throw new Error('Axe not loaded');
            return await axe.run(document, config);
        }, AXE_CONFIG);
    }


    async scanWithPuppeteer(url, options = {}) {
        let browser = null;
        try {
            browser = await puppeteer.launch({
                headless: true,
                args: ['--no-sandbox', '--disable-setuid-sandbox']
            });

            const page = await browser.newPage();
            await page.setViewport({ width: 1280, height: 1024 });
            await page.setUserAgent('AccessibilityAnalyser/3.0 (Puppeteer)');

            const response = await page.goto(url, { waitUntil: 'networkidle0', timeout: 60000 });

            // HANDLE COOKIE CONSENT / EXTRA CSS
            if (options.extraCss) {
                logger.info("Injecting Extra CSS...");
                await page.addStyleTag({ content: options.extraCss });
            }

            if (options.cookieSelector) {
                try {
                    logger.info(`Attempting to click cookie consent: ${options.cookieSelector}`);
                    const cookieBtn = await page.waitForSelector(options.cookieSelector, { visible: true, timeout: 5000 });
                    if (cookieBtn) {
                        await cookieBtn.click();
                        await new Promise(r => setTimeout(r, 2000)); // Wait for fade out
                    }
                } catch (e) {
                    logger.warn(`Cookie consent click failed (or not found): ${e.message}`);
                }
            }

            const status = response ? response.status() : 0;
            if (status >= 400) {
                const isUnscannable = [401, 403, 404, 405, 410].includes(status);
                if (isUnscannable) throw { custom: true, status: 'unscannable', code: status };
                throw new Error(`HTTP ${status}`);
            }

            await page.evaluate(axeSource);

            const results = await page.evaluate(async (config) => {
                if (typeof axe === 'undefined') throw new Error('Axe not loaded');
                return await axe.run(document, config);
            }, AXE_CONFIG);

            return this.mapAxeResults(results, null); // No raw html needed for Puppeteer mapping yet

        } finally {
            if (browser) await browser.close();
        }
    }

    async scanWithJsdom(url) {
        // Fallback Logic
        try {
            const response = await axios.get(url, {
                timeout: 30000,
                headers: { 'User-Agent': 'AccessibilityAnalyser/2.0 (JSDOM-Fallback)' },
                httpsAgent: new https.Agent({ rejectUnauthorized: false }),
                validateStatus: (status) => status < 500
            });

            if (response.status >= 400) {
                throw { custom: true, status: 'unscannable', code: response.status };
            }

            // Basic Binary Check 
            if (typeof response.data !== 'string') throw { custom: true, status: 'excluded', reason: 'binary' };

            const html = response.data;
            const dom = new JSDOM(html, { url: url, runScripts: "outside-only" });
            const { window } = dom;

            // Polyfills
            global.window = window;
            global.document = window.document;
            global.Node = window.Node;
            global.Element = window.Element;
            global.NodeList = window.NodeList;
            global.getComputedStyle = window.getComputedStyle;

            const results = await axeCore.run(window.document.documentElement, AXE_CONFIG);

            // Cleanup globals to prevent memory leaks in worker
            delete global.window;
            delete global.document;
            // etc...

            return this.mapAxeResults(results, html);

        } catch (error) {
            if (error.custom) throw error;
            logger.error(`JSDOM Scan Error [${url}]`, { error: error.message });
            throw error;
        }
    }

    mapAxeResults(results, rawHtml, stepContext = '') {
        const mappedIssues = [];

        const processViolation = (v, type) => {
            v.nodes.forEach(node => {
                let lineNumber = null;
                // Only calculate line numbers if we have raw HTML (JSDOM mode)
                // or if we implement complex mapping for Puppeteer later
                if (rawHtml && node.html) {
                    const index = rawHtml.indexOf(node.html);
                    if (index !== -1) {
                        lineNumber = rawHtml.substring(0, index).split('\n').length;
                    }
                }

                const tags = v.tags.filter(t =>
                    t.startsWith('wcag') ||
                    t === 'best-practice' ||
                    t === 'section508' ||
                    t.startsWith('cat.')
                );

                if (type === 'warning' && !tags.includes('review-item')) {
                    tags.push('review-item');
                }

                let context = node.html;
                if (node.failureSummary) {
                    const cleanSummary = node.failureSummary.replace(/^Fix (any|all) of the following:\s*/i, '').trim();
                    context += '|||' + cleanSummary;
                }

                if (stepContext) {
                    context = `[${stepContext}] ` + context;
                }

                mappedIssues.push({
                    code: v.id,
                    message: v.help,
                    type: type,
                    context: context,
                    selector: node.target.join(', '),
                    wcag: tags.join(', '),
                    lineNumber: lineNumber
                });
            });
        };

        results.violations.forEach(v => processViolation(v, 'error'));
        results.incomplete.forEach(v => processViolation(v, 'warning'));

        logger.info(`Scan complete. Found ${mappedIssues.length} issues.`);
        return mappedIssues;
    }
}

module.exports = new Scanner();
