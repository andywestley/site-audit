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
            try {
                await page.evaluateOnNewDocument(observerScript);
                await page.evaluate(observerScript);

                const isInjected = await page.evaluate(() => window.__interactionObserverInstalled);
                fs.appendFileSync('debug_internals.txt', `[Setup] Observer Installed Check: ${isInjected}\n`);
            } catch (e) {
                fs.appendFileSync('debug_internals.txt', `[Setup] Observer Injection FAILED: ${e.message}\n`);
            }

            page.on('console', msg => {
                // const fs = require('fs');
                // Log all console messages for debugging
                // if (msg.text().includes('Observer') || msg.text().includes('mutation')) {
                fs.appendFileSync('debug_internals.txt', `[Browser Console] ${msg.type().toUpperCase()}: ${msg.text()}\n`);
                // }
            });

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

                        // Wait for observer events to fire/settle
                        await new Promise(r => setTimeout(r, 1000));

                        // Capture Interaction Logs
                        // Debug: check existence of logs again
                        const debugLogs = await page.evaluate(() => ({
                            exists: !!window.__interactionLogs,
                            length: window.__interactionLogs ? window.__interactionLogs.length : 0,
                            installed: window.__interactionObserverInstalled
                        }));

                        fs.appendFileSync('debug_internals.txt', `[Step ${stepNum}] Debug State: ${JSON.stringify(debugLogs)}\n`);

                        const interactionLogs = await page.evaluate(() => window.__interactionLogs);
                        // const fs = require('fs'); // Removed redundant require causing TDZ
                        fs.appendFileSync('debug_internals.txt', `[Step ${stepNum}] interactionLogs: ${interactionLogs ? interactionLogs.length : 'null'}\n`);
                        if (interactionLogs && interactionLogs.length > 0) {
                            fs.appendFileSync('debug_internals.txt', `[Step ${stepNum}] Sample: ${JSON.stringify(interactionLogs[0])}\n`);
                        } else {
                            fs.appendFileSync('debug_internals.txt', `[Step ${stepNum}] Logs EMPTY. window.__interactionLogs in page: ${await page.evaluate(() => typeof window.__interactionLogs)}\n`);
                        }

                        // Scan after step
                        const stepResults = await this.runAxeSafe(page);
                        const mapped = this.mapAxeResults(stepResults, null, `Step ${stepNum}: ${stepDesc}`);

                        // Explicit Focus State Check
                        const activeState = await page.evaluate(() => ({
                            tagName: document.activeElement ? document.activeElement.tagName.toLowerCase() : '',
                            selector: document.activeElement ? (document.activeElement.id ? '#' + document.activeElement.id : document.activeElement.tagName) : ''
                        }));

                        // Process Interaction Logs
                        if (interactionLogs && interactionLogs.length > 0) {
                            // 1. Extract Integrity Failures
                            const integrityFailures = interactionLogs.filter(l => l.type === 'integrity-check' && l.status !== 'pass');

                            integrityFailures.forEach(fail => {
                                mapped.push({
                                    code: 'aria-integrity',
                                    message: fail.message,
                                    type: fail.status === 'fail' ? 'error' : 'warning',
                                    context: `[Step ${stepNum}: Integrity] ${fail.details?.trigger || 'Trigger'} state mismatch |||` + JSON.stringify(fail.details),
                                    selector: fail.target.selector,
                                    wcag: 'wcag412,wcag21a',
                                    lineNumber: 0
                                });
                            });

                            // 2. Check for Focus Reset (Logs + Explicit Check)
                            const focusEvents = interactionLogs.filter(l => l.type === 'focus');
                            const lastFocus = focusEvents.length > 0 ? focusEvents[focusEvents.length - 1] : null;
                            const explicitlyOnBody = activeState.tagName === 'body';

                            // Determine if we INTENDED to click body (which makes this result valid)
                            // We check the step target.
                            const targetSelector = step.selector || (step.selectors && step.selectors[0] ? (Array.isArray(step.selectors[0]) ? step.selectors[0][0] : step.selectors[0]) : '');
                            const targetIsBody = targetSelector.includes('body');

                            if (!targetIsBody && (
                                (lastFocus && lastFocus.target.tagName.toLowerCase() === 'body') ||
                                (explicitlyOnBody && ['click', 'type', 'submit', 'keyDown'].includes(step.type))
                            )) {
                                mapped.push({
                                    code: 'focus-reset',
                                    message: 'Focus was reset to the document body (Keyboard trap risk / Loss of context).',
                                    type: 'error', // Upgraded to error as this is usually critical
                                    context: `[Step ${stepNum}: Focus] Focus dropped to <body> during this interaction (Active: ${activeState.tagName}).`,
                                    selector: 'body',
                                    wcag: 'wcag243,wcag21a,wcag2a',
                                    lineNumber: 0
                                });
                            }

                            // 2.5 Form Validation Check (Blocking & Focus Management)
                            const blockedSubmits = interactionLogs.filter(l => l.type === 'form-submission-blocked');
                            if (blockedSubmits.length > 0) {
                                blockedSubmits.forEach(sub => {
                                    const postBlockFocus = interactionLogs.find(l => l.type === 'focus-after-block' && l.timestamp > sub.timestamp);

                                    if (!postBlockFocus) {
                                        mapped.push({
                                            code: 'validation-focus-fail',
                                            message: 'Form submission was blocked, but focus did not move to an error or invalid field.',
                                            type: 'error',
                                            context: `[Step ${stepNum}: Validation] Submission blocked, but focus remained on sender.`,
                                            selector: sub.target.selector,
                                            wcag: 'wcag331,wcag333,wcag2a',
                                            lineNumber: 0
                                        });
                                    } else {
                                        const t = postBlockFocus.target;
                                        const hasErrorState = t.ariaInvalid === 'true' || t.ariaErrorMessage || t.ariaDescribedBy;

                                        if (!hasErrorState) {
                                            mapped.push({
                                                code: 'validation-association-fail',
                                                message: 'Focus moved after blocked submission, but target lacks error association.',
                                                type: 'error',
                                                context: `[Step ${stepNum}: Validation] Focus moved to ${t.selector} without aria-invalid/describedby.`,
                                                selector: t.selector,
                                                wcag: 'wcag331,wcag333,wcag2a',
                                                lineNumber: 0
                                            });
                                        } else {
                                            mapped.push({
                                                code: 'validation-good',
                                                message: 'Good Practice: Focus moved to invalid field.',
                                                type: 'info',
                                                context: `[Step ${stepNum}: Validation] Correctly focused invalid field.`,
                                                selector: t.selector,
                                                wcag: 'best-practice',
                                                lineNumber: 0
                                            });
                                        }
                                    }
                                });
                            }

                            // 3. Silent Update Detection
                            // Check if action triggered mutation WITHOUT live region
                            // Actions: click, type, submit.
                            const actionTypes = ['click', 'type', 'submit', 'action-trigger'];
                            const userActions = interactionLogs.filter(l => actionTypes.includes(l.type));

                            userActions.forEach(action => {
                                // Look for mutations AFTER this action
                                const subsequentMutations = interactionLogs.filter(l =>
                                    l.type === 'mutation-content' &&
                                    l.timestamp > action.timestamp &&
                                    l.timestamp < (action.timestamp + 2000) // Within 2s
                                );

                                if (subsequentMutations.length > 0) {
                                    // Check if any live region event occurred in this window
                                    const liveRegionEvents = interactionLogs.filter(l =>
                                        l.type === 'live-region' &&
                                        l.timestamp > action.timestamp &&
                                        l.timestamp < (action.timestamp + 2500) // Slightly longer window for announcement
                                    );

                                    if (liveRegionEvents.length === 0) {
                                        // Pick the most significant mutation (first visible)
                                        const significant = subsequentMutations[0];

                                        // Filter out mutations that are just focus rings or minor style changes?
                                        // The observer tries to only log useful ones.

                                        mapped.push({
                                            code: 'silent-update',
                                            message: 'Content updated dynamically without an ARIA live region announcement.',
                                            type: 'error',
                                            context: `[Step ${stepNum}: Silent Update] Action on ${action.target.tagName} triggered visible mutation on ${significant.target.tagName} without alert.`,
                                            selector: significant.target.selector,
                                            wcag: 'wcag413,wcag21a',
                                            lineNumber: 0
                                        });
                                    }
                                }
                            });

                            // 4. Store logs
                            mapped.push({
                                code: 'interaction-log',
                                message: 'Interaction Focus Path',
                                type: 'info',
                                context: `[Step ${stepNum}: Logs] Focus Path|||` + JSON.stringify(interactionLogs),
                                selector: 'body',
                                wcag: 'interaction-dynamics',
                                lineNumber: 0
                            });
                        }

                        allIssues.push(...mapped);
                        await page.screenshot({ path: path.join(screenshotDir, `step_${stepNum}.jpg`) });

                    } catch (stepError) {
                        logger.error(`Journey Step ${stepNum} Failed: ${stepError.message}`);
                        // ... existing error catch ...
                        allIssues.push({
                            code: 'JOURNEY_FAIL',
                            message: `Journey stopped at step ${stepNum}: ${stepError.message}`,
                            type: 'error',
                            context: `Step ${stepNum}`,
                            selector: 'body',
                            wcag: 'journey-error',
                            lineNumber: 0
                        });
                        break;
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
        // Collect all potential selectors
        let candidates = [];

        // 1. Primary selector (Manual override or chosen default)
        if (step.selector) candidates.push(step.selector);

        // 2. Backup selectors from Chrome recording (if any)
        if (step.selectors && Array.isArray(step.selectors)) {
            // Flatten: Chrome selectors are often [['#id'], ['xpath...']]
            const flat = step.selectors.flat();
            flat.forEach(s => {
                if (s && s !== step.selector) candidates.push(s);
            });
        }

        // If no selectors at all, we can't do much (unless it's wait/scroll)
        if (candidates.length === 0 && ['click', 'type'].includes(step.type)) {
            logger.warn(`Step ${step.type} has no selectors.`);
        }

        const tryAction = async (selector) => {
            // Handle Puppeteer-specific selector cleaning
            // e.g. 'aria/Name' is supported in newer Puppeteer, but 'pierce/' might not be.
            // For now, we assume standard CSS/XPath or Puppeteeer's extended syntax if supported.
            if (selector.startsWith('xpath/')) {
                // Convert to pure xpath for Puppeteer 
                // (Chrome Rec: xpath///*[@id="foo"]) -> //*[@id="foo"]
                selector = selector.substring(6);
                if (selector.startsWith('/')) {
                    // Ensure it's treated as xpath
                    // Puppeteer: page.waitForXPath(selector)
                    // But simpler to just let the loop fail if we don't implement specific xpath logic here.
                    // IMPORTANT: page.click(xpath) works if it starts with // in some versions, or needs specific handler.
                    // We'll skip complex xpath conversion for now and rely on CSS selectors which are usually present.
                    return false;
                }
            }

            try {
                if (step.type === 'click') {
                    await page.waitForSelector(selector, { visible: true, timeout: 2000 }); // Short timeout for candidates
                    await page.click(selector);
                    return true;
                } else if (step.type === 'type') {
                    await page.waitForSelector(selector, { visible: true, timeout: 2000 });
                    await page.type(selector, step.value);
                    return true;
                }
            } catch (e) {
                return false;
            }
        };

        switch (step.type) {
            case 'click':
            case 'type':
                let success = false;
                for (const sel of candidates) {
                    if (await tryAction(sel)) {
                        logger.info(`Step Success using selector: ${sel}`);
                        success = true;
                        break;
                    }
                }
                if (!success) {
                    throw new Error(`Failed to find element using candidates: ${candidates.join(', ')}`);
                }
                // Post-action wait
                await new Promise(r => setTimeout(r, step.type === 'click' ? 1000 : 500));
                break;

            case 'wait':
                await new Promise(r => setTimeout(r, step.duration || 1000));
                break;
            case 'scroll':
                await page.evaluate(() => window.scrollBy(0, window.innerHeight));
                await new Promise(r => setTimeout(r, 500));
                break;
            case 'navigate':
                if (step.url && step.url !== page.url()) {
                    await page.goto(step.url, { waitUntil: 'networkidle0' });
                }
                break;
            case 'setViewport':
            case 'keyDown':
            case 'keyUp':
            case 'change':
                if (step.type === 'keyDown' && step.key) {
                    await page.keyboard.press(step.key);
                }
                await new Promise(r => setTimeout(r, 200));
                break;
            default:
                logger.warn(`Unknown or skipped step type: ${step.type}`);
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
