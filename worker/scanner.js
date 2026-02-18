const puppeteer = require('puppeteer');
const { JSDOM } = require('jsdom');
const axios = require('axios');
const https = require('https');
const axeCore = require('axe-core');
const fs = require('fs');
const path = require('path');
const Logger = require('../Logger');
const logger = new Logger();
const robotsParser = require('robots-parser');
const v8 = require('v8');

// Heuristic Modules
const InteractionHeuristics = require('./heuristics/InteractionHeuristics');
const PageHeuristics = require('./heuristics/PageHeuristics');
const HeuristicUtils = require('./heuristics/HeuristicUtils');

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
    constructor() {
    }

    async scan(url, options = {}) {
        try {
            const browserMode = options.browser ? 'Shared Browser' : 'Dedicated Browser';
            logger.info(`Starting scan for: ${url} [Mode: ${browserMode}]`);
            return await this.scanWithPuppeteer(url, options);
        } catch (error) {
            // 1. Pass through custom errors immediately (e.g. 404, Blocked, Binary)
            if (error.custom) throw error;

            // 2. Check for known Puppeteer environment errors safe check
            const msg = error.message || '';
            const isEnvError = msg.includes('while loading shared libraries') ||
                msg.includes('Failed to launch the browser');

            if (isEnvError) {
                logger.error(`Puppeteer failed due to missing server libraries. Falling back to JSDOM (Results may be less accurate). Error: ${msg}`);
                return await this.scanWithJsdom(url);
            }

            // If it's a timeout or HTTP error, JSDOM won't help, so re-throw
            // (Already handled by custom check above, but keeping structure if needed for future logic)

            // For other unknown errors, try fallback anyway? 
            // Better to try fallback to maximize robustness.
            logger.error(`Puppeteer failed [${msg}]. Retrying with JSDOM...`);
            return await this.scanWithJsdom(url);
        }
    }

    async crawl(startUrl, options = {}) {
        const discoveredUrls = new Set();
        const queue = [startUrl];
        const maxPages = options.maxPages || 100;
        const throttle = options.throttle || 2000;

        // Parse Host for domain locking
        const startUrlObj = new URL(startUrl);
        const allowedHost = startUrlObj.hostname;
        const origin = startUrlObj.origin;

        // Fetch Robots.txt
        let robots = null;
        try {
            const robotsUrl = `${origin}/robots.txt`;
            logger.info(`Fetching robots.txt from ${robotsUrl}`);
            const resp = await axios.get(robotsUrl, { timeout: 5000, validateStatus: () => true });
            if (resp.status === 200) {
                robots = robotsParser(robotsUrl, resp.data);
            }
        } catch (e) {
            logger.warn(`Could not fetch robots.txt: ${e.message}. Assuming allow all.`);
        }

        let browser = null;
        try {
            browser = await puppeteer.launch({
                headless: true,
                args: ['--no-sandbox', '--disable-setuid-sandbox']
            });
            const page = await browser.newPage();
            await page.setUserAgent('AccessibilityAnalyser/3.0 (Crawler)');

            while (queue.length > 0 && discoveredUrls.size < maxPages) {
                const url = queue.shift();

                if (discoveredUrls.has(url)) continue;

                // Robots Check
                if (robots && robots.isDisallowed(url, 'AccessibilityAnalyser')) {
                    logger.info(`Skipping disallowed URL: ${url}`);
                    continue;
                }

                logger.info(`Crawling: ${url} (Found: ${discoveredUrls.size})`);

                try {
                    // Throttling
                    if (throttle > 0) await new Promise(r => setTimeout(r, throttle));

                    // Keep worker lock alive
                    if (options.heartbeatCallback) await options.heartbeatCallback();

                    // Use networkidle2 (less strict than 0) for SPAs with background chatter to ensure hydration
                    const response = await page.goto(url, { waitUntil: 'networkidle2', timeout: 60000 });

                    if (!response || response.status() >= 400) {
                        logger.warn(`Skipping ${url} (Status ${response ? response.status() : 'Error'})`);
                        continue;
                    }

                    // Mark as discovered (valid)
                    discoveredUrls.add(url);

                    // Extract Links
                    const links = await page.evaluate(() => {
                        return Array.from(document.querySelectorAll('a[href]'))
                            .map(a => a.href)
                            .filter(href => href.startsWith('http'));
                    });

                    // Filter and Add to Queue
                    for (const link of links) {
                        try {
                            const linkObj = new URL(link);
                            // Same Domain Check
                            if (linkObj.hostname === allowedHost) {
                                // Ignore fragments
                                linkObj.hash = '';
                                const cleanLink = linkObj.href;

                                if (!discoveredUrls.has(cleanLink) && !queue.includes(cleanLink)) {
                                    queue.push(cleanLink);
                                }
                            }
                        } catch (e) { }
                    }

                } catch (e) {
                    logger.error(`Failed to crawl ${url}: ${e.message}`);
                }
            }

            logger.info(`Crawl finished. Found ${discoveredUrls.size} pages.`);
            return Array.from(discoveredUrls);

        } catch (e) {
            logger.error(`Crawl Critical Error: ${e.message}`);
            throw e;
        } finally {
            if (browser) await browser.close();
        }
    }

    async scanJourney(journey, options = {}) {
        logger.info(`Starting Journey Scan: ${journey.name}`);

        // Ensure screenshot directory exists
        const screenshotDir = path.join(__dirname, '../public/data/screenshots', String(journey.id));
        if (!fs.existsSync(screenshotDir)) {
            fs.mkdirSync(screenshotDir, { recursive: true });
        }

        let browser = options.browser || null;
        let ownBrowser = false;
        const allIssues = [];
        const tabFocusHistory = [];
        const visualMutationHistory = []; // Track visual appearances across steps

        // State for Deduplication
        const seenIssues = new Set();
        let lastPageSignature = { url: '', title: '', h1: '' };

        const getPageSignature = async (p) => {
            return await p.evaluate(() => ({
                url: window.location.href,
                title: document.title,
                h1: document.querySelector('h1')?.innerText?.trim() || ''
            }));
        };

        const filterAxeResults = (results) => {
            const filtered = { ...results, violations: [], incomplete: [] };

            ['violations', 'incomplete'].forEach(type => {
                if (!results[type]) return;

                results[type].forEach(rule => {
                    // Filter nodes for this rule
                    const newNodes = rule.nodes.filter(node => {
                        // Key: RuleID + Selector + FailureSummary
                        const key = `${rule.id}::${node.target.join(',')}::${node.failureSummary || ''}`;
                        if (seenIssues.has(key)) return false;
                        seenIssues.add(key);
                        return true;
                    });

                    if (newNodes.length > 0) {
                        // Clone rule with new nodes
                        filtered[type].push({ ...rule, nodes: newNodes });
                    }
                });
            });
            return filtered;
        };


        const updateSignatureAndReset = async (p) => {
            const currentSig = await getPageSignature(p);
            const changed =
                currentSig.url !== lastPageSignature.url ||
                currentSig.title !== lastPageSignature.title ||
                currentSig.h1 !== lastPageSignature.h1;

            if (changed) {
                logger.info(`[Journey] Page Signature Changed. Resetting duplicate issue cache.\n   Old: ${JSON.stringify(lastPageSignature)}\n   New: ${JSON.stringify(currentSig)}`);
                seenIssues.clear();
                lastPageSignature = currentSig;
            }
        };

        try {
            if (!browser) {
                browser = await puppeteer.launch({
                    headless: true,
                    args: ['--no-sandbox', '--disable-setuid-sandbox']
                });
                ownBrowser = true;
            }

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
            await page.goto(startUrl, { waitUntil: 'networkidle2', timeout: 60000 });

            // HANDLE COOKIE CONSENT / EXTRA CSS
            await this.setupPage(page, options);

            // INJECT INTERACTION OBSERVER
            const observerScript = fs.readFileSync(path.join(__dirname, 'client-side/interaction-observer.js'), 'utf8');
            try {
                await page.evaluateOnNewDocument(observerScript);
                await page.evaluate(observerScript);
                const isInjected = await page.evaluate(() => window.__interactionObserverInstalled);
            } catch (e) { }

            page.on('console', msg => { });

            // Initial Scan
            await updateSignatureAndReset(page); // Check signature for Step 0
            const initialResults = await this.runAxeSafe(page);
            const filteredInitial = filterAxeResults(initialResults);
            allIssues.push(...this.mapAxeResults(filteredInitial, null, `Step 0: Load ${journey.start_url}`, 'static'));

            // NEW: Interactivity Score for Journeys
            const InteractivityScore = require('./heuristics/InteractivityScore');
            const interactivity = await InteractivityScore.calculate(page);
            allIssues.push({
                code: 'METRIC_INTERACTIVITY',
                message: JSON.stringify(interactivity),
                type: 'metric',
                context: `Score: ${interactivity.score}`,
                selector: 'body',
                wcag: 'n/a',
                lineNumber: 0,
                source_type: 'metric'
            });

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
                        const interactionLogs = await page.evaluate(() => window.__interactionLogs);

                        // Accumulate Visual Mutations for Cross-Step Analysis
                        if (interactionLogs) {
                            const stepVisuals = interactionLogs.filter(l => l.type === 'mutation-visual');
                            visualMutationHistory.push(...stepVisuals);
                        }


                        // Scan after step
                        // 1. Check if page changed effectively
                        await updateSignatureAndReset(page);

                        // 2. Run Axe
                        const stepResults = await this.runAxeSafe(page);

                        // 3. Filter Duplicates
                        const filteredStepResults = filterAxeResults(stepResults);

                        // ENRICH WITH BOUNDING BOXES (Phase 2b) - Only for filtered results
                        for (const type of ['violations', 'incomplete']) {
                            if (!filteredStepResults[type]) continue;
                            for (const v of filteredStepResults[type]) {
                                for (const node of v.nodes) {
                                    if (node.target && node.target.length > 0) {
                                        try {
                                            const box = await page.evaluate((sel) => {
                                                const el = document.querySelector(sel);
                                                if (!el) return null;
                                                const r = el.getBoundingClientRect();
                                                return { x: r.x, y: r.y, width: r.width, height: r.height };
                                            }, node.target[0]);
                                            if (box) node.boundingBox = box;
                                        } catch (e) { }
                                    }
                                }
                            }
                        }

                        const mapped = this.mapAxeResults(filteredStepResults, null, `Step ${stepNum}: ${stepDesc}`, 'journey');

                        // Explicit Focus State Check
                        const activeState = await page.evaluate(() => {
                            const el = document.activeElement;
                            if (!el || el === document.body) return { tagName: 'body', selector: 'body', rect: null, tabindex: null, isOccluded: false };

                            const r = el.getBoundingClientRect();
                            const cx = r.left + r.width / 2;
                            const cy = r.top + r.height / 2;

                            // Check Occlusion
                            const topEl = document.elementFromPoint(cx, cy);
                            let isOccluded = false;
                            let occludingSelector = '';
                            let occludingRect = null;

                            if (topEl && topEl !== el && !el.contains(topEl)) {
                                // It's covered by something else. Is that something sticky/fixed?
                                // Walk up the tree of the covering element to see if it's part of a sticky container
                                let parent = topEl;
                                while (parent && parent !== document.body) {
                                    const style = window.getComputedStyle(parent);
                                    if (style.position === 'fixed' || style.position === 'sticky') {
                                        isOccluded = true;
                                        occludingSelector = parent.id ? '#' + parent.id : parent.tagName;
                                        const or = parent.getBoundingClientRect();
                                        occludingRect = { x: or.x, y: or.y, width: or.width, height: or.height };
                                        break;
                                    }
                                    parent = parent.parentElement;
                                }
                            }

                            return {
                                tagName: el.tagName.toLowerCase(),
                                selector: el.id ? '#' + el.id : (el.classList.length > 0 ? '.' + el.classList[0] : el.tagName.toLowerCase()),
                                rect: { x: r.x, y: r.y, width: r.width, height: r.height },
                                tabindex: el.getAttribute('tabindex'),
                                text: (el.innerText || '').substring(0, 30).replace(/\n/g, ' '),
                                isOccluded: isOccluded,
                                occludingSelector: occludingSelector,
                                occludingRect: occludingRect,
                                outerHTML: el.outerHTML // Capture source for line number lookup
                            };
                        });

                        // Capture Full Page Source for Line Number Lookup
                        const pageSource = await page.content();

                        // Run Visual Heuristics (Ghost Modal Check)
                        const visualIssues = await PageHeuristics.checkVisualHeuristics(page, stepNum, pageSource);
                        allIssues.push(...this._filterHeuristicIssues(visualIssues));

                        // Run Occlusion Check
                        allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkFocusOcclusion(page, activeState, stepNum, pageSource)));

                        // TRACK FOCUS HISTORY FOR TRAPS
                        if (step.type === 'keyDown' && step.key && step.key.toLowerCase() === 'tab') {
                            logger.info(`[Focus Track] Tab pressed at Step ${stepNum}. Active: ${activeState.selector}`);
                            tabFocusHistory.push(activeState);
                            // Run Focus Order Check immediately
                            allIssues.push(...this._filterHeuristicIssues(PageHeuristics.checkFocusOrder(tabFocusHistory, stepNum, pageSource)));
                        }

                        // Run Modular Interactivity Checks
                        if (interactionLogs && interactionLogs.length > 0) {
                            try {
                                allIssues.push(...this._filterHeuristicIssues(InteractionHeuristics.checkIntegrityFailures(interactionLogs, stepNum, pageSource)));
                                allIssues.push(...this._filterHeuristicIssues(InteractionHeuristics.checkFocusManagement(step, interactionLogs, activeState, stepNum, pageSource)));
                                allIssues.push(...this._filterHeuristicIssues(InteractionHeuristics.checkFormValidation(interactionLogs, stepNum, pageSource)));
                                allIssues.push(...this._filterHeuristicIssues(InteractionHeuristics.checkSilentUpdates(step, interactionLogs, stepNum, pageSource)));
                                allIssues.push(...this._filterHeuristicIssues(InteractionHeuristics.checkStateIntegrity(step, interactionLogs, stepNum, pageSource)));
                                allIssues.push(...this._filterHeuristicIssues(InteractionHeuristics.checkKeyboardTrap(tabFocusHistory, stepNum, pageSource, logger)));
                                allIssues.push(...this._filterHeuristicIssues(InteractionHeuristics.checkLayoutShift(interactionLogs, stepNum, pageSource)));
                                allIssues.push(...this._filterHeuristicIssues(InteractionHeuristics.checkVanishingContent(interactionLogs, visualMutationHistory, stepNum, pageSource)));

                                // Check Unstoppable Motion
                                const motionIssues = await InteractionHeuristics.checkUnstoppableMotion(page, interactionLogs, stepNum, logger);
                                allIssues.push(...this._filterHeuristicIssues(motionIssues));
                            } catch (hError) {
                                logger.error(`[Heuristic Error Step ${stepNum}] ${hError.message}`, hError);
                            }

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

                        // --- NEW HEURISTICS (Unconditional) ---
                        // Focus Visibility depends on activeState which is always captured
                        allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkFocusVisibility(page, activeState, stepNum, pageSource)));

                        // Page-level heuristics (Static analysis of current state)
                        allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkColorDependency(page, stepNum)));
                        allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkPointerGestures(page, stepNum)));
                        allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkMotionActuation(page, stepNum)));
                        allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkTimedSession(page, stepNum)));
                        allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkVisualCaptcha(page, stepNum)));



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
            if (page && !page.isClosed()) await page.close();
            if (browser && ownBrowser) await browser.close();
        }
    }

    async scanMultipleJourneys(journeys, options = {}) {
        logger.info(`Starting Batch Journey Scan [${journeys.length} journeys]`);

        let browser = null;
        try {
            browser = await puppeteer.launch({
                headless: true,
                args: ['--no-sandbox', '--disable-setuid-sandbox']
            });

            const results = [];
            for (const journey of journeys) {
                try {
                    const issues = await this.scanJourney(journey, { ...options, browser });
                    results.push({ journeyId: journey.id, issues, success: true });
                } catch (e) {
                    logger.error(`Batch Scan: Journey [${journey.id}] failed: ${e.message}`);
                    results.push({ journeyId: journey.id, issues: [], success: false, error: e.message });
                }
            }
            return results;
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
                    await page.goto(step.url, { waitUntil: 'networkidle2' });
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
        let browser = options.browser || null;
        let ownBrowser = false;
        const seenIssues = new Set();

        try {
            if (!browser) {
                logger.info("Launching dedicated browser instance...");
                browser = await puppeteer.launch({
                    headless: true,
                    args: ['--no-sandbox', '--disable-setuid-sandbox']
                });
                ownBrowser = true;
            } else {
                logger.debug("Reusing shared browser instance.");
            }

            const page = await browser.newPage();
            await page.setViewport({ width: 1280, height: 1024 });
            await page.setUserAgent('AccessibilityAnalyser/3.0 (Puppeteer)');

            const interactionLogs = [];
            await this._injectPassiveObservers(page, interactionLogs);

            const initialUrl = url;
            const response = await page.goto(url, { waitUntil: 'networkidle2', timeout: 60000 });

            // HANDLE COOKIE CONSENT / EXTRA CSS
            await this.setupPage(page, options);

            // POST-SETUP: We keep logs from startup to catch initial toasts.
            // Heuristics handle filtering of system/cookie noise.

            // CAPTURE VISUALIZATIONS (Reflow 1.4.10)
            if (options.pageId) {
                try {
                    const screenDir = path.join(__dirname, '../public/data/screenshots/pages', String(options.pageId));
                    if (!fs.existsSync(screenDir)) fs.mkdirSync(screenDir, { recursive: true });

                    // 1. Mobile Screenshot (320px)
                    // Reset viewport temporarily
                    await page.setViewport({ width: 320, height: 1024, isMobile: true });
                    // Wait for resize
                    await new Promise(r => setTimeout(r, 500));
                    await page.screenshot({ path: path.join(screenDir, 'mobile.jpg') });

                    // Reset back to Desktop for Axe scan
                    await page.setViewport({ width: 1280, height: 1024, isMobile: false });
                    await new Promise(r => setTimeout(r, 200));

                } catch (e) {
                    logger.warn(`Failed to capture visualization screenshots: ${e.message}`);
                }
            }

            const status = response ? response.status() : 0;
            if (status >= 400) {
                const isUnscannable = [401, 403, 404, 405, 410].includes(status);
                if (isUnscannable) throw { custom: true, status: 'unscannable', code: status };
                throw new Error(`HTTP ${status}`);
            }

            const pageSource = await page.content();
            const results = await this.runAxeSafe(page);

            // CAPTURE TEXT SPACING (1.4.12) - Visualization Only
            if (options.pageId) {
                try {
                    const screenDir = path.join(__dirname, '../public/data/screenshots/pages', String(options.pageId));
                    if (!fs.existsSync(screenDir)) fs.mkdirSync(screenDir, { recursive: true });

                    // Capture Baseline (Desktop)
                    await page.screenshot({ path: path.join(screenDir, 'desktop.jpg') });

                    logger.info("Injecting WCAG Text Spacing styles...");
                    await page.addStyleTag({
                        content: `
                            * {
                                line-height: 1.5 !important;
                                letter-spacing: 0.12em !important;
                                word-spacing: 0.16em !important;
                            }
                            p {
                                margin-bottom: 2em !important;
                            }
                        `
                    });

                    // Allow layout to settle
                    await new Promise(r => setTimeout(r, 500));
                    await page.screenshot({ path: path.join(screenDir, 'spacing.jpg') });

                } catch (e) {
                    logger.warn(`Failed to capture Spacing screenshot: ${e.message}`);
                }
            }

            // ENRICH WITH BOUNDING BOXES (Phase 2)
            for (const type of ['violations', 'incomplete']) {
                if (!results[type]) continue;
                for (const v of results[type]) {
                    for (const node of v.nodes) {
                        if (node.target && node.target.length > 0) {
                            try {
                                const box = await page.evaluate((sel) => {
                                    const el = document.querySelector(sel);
                                    if (!el) return null;
                                    const r = el.getBoundingClientRect();
                                    return { x: r.x, y: r.y, width: r.width, height: r.height };
                                }, node.target[0]);
                                if (box) node.boundingBox = box;
                            } catch (e) { }
                        }
                    }
                }
            }

            const mappedAxe = this.mapAxeResults(results, null, '', 'static');
            const allIssues = [...mappedAxe];

            const seenHeuristicIssues = new Set();
            // PASSIVE EXPLORER (Breadth + Discovery)
            try {
                const passiveIssues = await this._runPassiveExplorer(page, options, interactionLogs, pageSource, seenHeuristicIssues);
                allIssues.push(...passiveIssues);
            } catch (hError) {
                logger.warn(`Passive Manager failed: ${hError.message}`);
            }

            // Interactivity Analysis (Metric only)
            const InteractivityScore = require('./heuristics/InteractivityScore');
            const interactivity = await InteractivityScore.calculate(page);
            logger.info(`Interactivity Score: ${interactivity.score}`);

            allIssues.push({
                code: 'METRIC_INTERACTIVITY',
                message: JSON.stringify(interactivity),
                type: 'metric',
                context: `Score: ${interactivity.score}`,
                selector: 'body',
                wcag: 'n/a',
                lineNumber: 0,
                source_type: 'metric'
            });

            return allIssues;

        } finally {
            // If we borrowed a browser (shared), we MUST close the page we opened to avoid leaks.
            // If we own the browser, closing the browser handles it.
            if (!ownBrowser && typeof page !== 'undefined') {
                try {
                    if (!page.isClosed()) await page.close();
                } catch (e) { }
            }

            if (browser && ownBrowser) await browser.close();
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
            delete global.Node;
            delete global.Element;
            delete global.NodeList;
            delete global.getComputedStyle;

            const mapped = this.mapAxeResults(results, html, '', 'static');

            // NEW: Interactivity Score for JSDOM
            const InteractivityScore = require('./heuristics/InteractivityScore');
            const interactivity = InteractivityScore.calculateFromDocument(window.document);
            mapped.push({
                code: 'METRIC_INTERACTIVITY',
                message: JSON.stringify(interactivity),
                type: 'metric',
                context: `Score: ${interactivity.score}`,
                selector: 'body',
                wcag: 'n/a',
                lineNumber: 0,
                source_type: 'metric'
            });

            // CRITICAL: Close window to free memory
            window.close();

            return mapped;

        } catch (error) {
            if (error.custom) throw error;
            logger.error(`JSDOM Scan Error [${url}]`, { error: error.message });
            throw error;
        }
    }

    mapAxeResults(results, rawHtml, stepContext = '', sourceType = 'static') {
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

                if (node.boundingBox) {
                    context += '|||' + JSON.stringify(node.boundingBox);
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
                    lineNumber: lineNumber,
                    source_type: sourceType
                });
            });
        };

        results.violations.forEach(v => processViolation(v, 'error'));
        results.incomplete.forEach(v => processViolation(v, 'warning'));

        logger.info(`Scan complete. Found ${mappedIssues.length} issues.`);
        return mappedIssues;
    }

    async scanHeuristic(url, options = {}) {
        logger.info(`Starting Heuristic Passive Test: ${url}`);

        let browser = options.browser || null;
        let ownBrowser = false;

        if (!browser) {
            browser = await puppeteer.launch({
                headless: true,
                args: ['--no-sandbox', '--disable-setuid-sandbox']
            });
            ownBrowser = true;
        }

        try {
            const page = await browser.newPage();
            await page.setViewport({ width: 1280, height: 800 });

            const interactionLogs = [];
            await this._injectPassiveObservers(page, interactionLogs);

            await page.goto(url, { waitUntil: 'networkidle2', timeout: 30000 });
            await this.setupPage(page, options);

            const pageSource = await page.content();
            const issues = await this._runPassiveExplorer(page, options, interactionLogs, pageSource);

            return issues;

        } catch (e) {
            logger.error(`Passive Test Failed: ${e.message}`, e);
            return [];
        } finally {
            if (ownBrowser && browser) await browser.close();
        }
    }



    async setupPage(page, options) {
        // Strategy Override Logic
        const strategy = options.cookieStrategy || 'default';
        const hidePatterns = '#silktide-wrapper, #silktide-modal, #silktide-cookie-icon, #CybotCookiebotDialog, #CybotCookiebotDialogBodyUnderlay, .cookie-banner, [aria-label*="cookie"], #cookie-consent, .cc-window, #onetrust-banner-sdk, .qc-cmp2-container { display: none !important; visibility: hidden !important; opacity: 0 !important; pointer-events: none !important; }';

        if (strategy === 'hide') {
            logger.info("Cookie Strategy: Force Hide (Injecting CSS)");
            await page.addStyleTag({ content: hidePatterns });
            if (options.extraCss) await page.addStyleTag({ content: options.extraCss });
            return;
        }

        if (strategy === 'none') {
            logger.info("Cookie Strategy: None (Leaving banner visible)");
            if (options.extraCss) await page.addStyleTag({ content: options.extraCss });
            return;
        }

        // Default Behavior: Click + Inject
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
                    await new Promise(r => setTimeout(r, 2000));
                }
            } catch (e) {
                logger.warn(`Cookie consent click failed: ${e.message}`);
            }

            // Safety net: Even if we click, we hide common patterns to be sure
            await page.addStyleTag({ content: hidePatterns });
        } else {
            // AUTO-DETECTION LOGIC
            // If no selector is configured, try to detect known platforms
            if (options.onCookieDetected) {
                try {
                    // Check for Cookiebot
                    const cookiebot = await page.$('#CybotCookiebotDialog');
                    if (cookiebot) {
                        logger.info("Auto-Detected: Cookiebot");
                        await options.onCookieDetected('Cookiebot', '#CybotCookiebotDialog');
                        // Apply hiding immediately
                        await page.addStyleTag({ content: hidePatterns });
                        return;
                    }

                    // Check for Silktide
                    const silktide = await page.$('#silktide-wrapper, #silktide-modal, .silktide-banner');
                    if (silktide) {
                        logger.info("Auto-Detected: Silktide");
                        await options.onCookieDetected('Silktide', '#silktide-wrapper'); // Default selector
                        await page.addStyleTag({ content: hidePatterns });
                        return;
                    }

                    // Check for OneTrust
                    const onetrust = await page.$('#onetrust-banner-sdk');
                    if (onetrust) {
                        logger.info("Auto-Detected: OneTrust");
                        await options.onCookieDetected('OneTrust', '#onetrust-banner-sdk');
                        await page.addStyleTag({ content: hidePatterns });
                        return;
                    }

                    // Check for Generic Cookie Consent (Osano / Insites)
                    const osano = await page.$('.cc-window, .cc-banner');
                    if (osano) {
                        logger.info("Auto-Detected: Cookie Consent (Osano)");
                        await options.onCookieDetected('Cookie Consent', '.cc-window');
                        await page.addStyleTag({ content: hidePatterns });
                        return;
                    }

                } catch (detectErr) {
                    logger.warn(`Cookie auto-detection error: ${detectErr.message}`);
                }
            }

            // Safety net: Apply suppression patterns in Default mode too (to catch Silktide etc. even if no selector configured)
            await page.addStyleTag({ content: hidePatterns });
        }
    }

    // --- Shared Helper Methods ---

    _filterHeuristicIssues(issues, seenSet) {
        if (!seenSet) return issues;
        return issues.filter(issue => {
            // Key: Code + Selector + Message (Ignoring Step context for dedup)
            const key = `HEURISTIC::${issue.code}::${issue.selector}::${issue.message.split(' (')[0]}`;
            if (seenSet.has(key)) return false;
            seenSet.add(key);
            return true;
        });
    }

    async _injectPassiveObservers(page, interactionLogs) {
        try {
            await page.exposeFunction('logInteraction', (data) => {
                if (data.type?.startsWith('mutation') || data.type === 'click') {
                    logger.debug(`[Interaction Log] ${data.type} ${data.target?.tagName} text="${data.target?.text?.substring(0, 20)}" visible=${data.target?.visible}`);
                }
                interactionLogs.push(data);
            });
        } catch (e) {
            // Might already be exposed
        }

        const observerScript = () => {
            if (window._observersInjected) return;
            window._observersInjected = true;
            window.interactionLogs = [];
            const log = (type, details = {}, target = null) => {
                if (!target || target.nodeType !== 1) return;
                const tag = target.tagName || '';

                if (['SCRIPT', 'STYLE', 'META', 'LINK', 'HEAD', 'NOSCRIPT', 'TITLE'].includes(tag)) return;

                // Recursive Filter: Ignore mutations within known cookie banner subtrees
                const isSystemUI = target.closest?.('#silktide-wrapper, .silktide-banner, .cookie-banner, [aria-label*="cookie"], #cookie-consent, [id*="silktide"], [class*="silktide"]');
                if (isSystemUI) return;

                const entry = {
                    timestamp: Date.now(),
                    type,
                    details,
                    target: target ? {
                        tagName: target.tagName,
                        id: target.id,
                        className: target.className,
                        // Use a more stable selector by filtering out common transition classes
                        selector: target.tagName + (target.id ? '#' + target.id : '') + (target.className ? '.' + target.className.split(' ').filter(c => !['fade', 'show', 'active', 'transitioning', 'in', 'out'].includes(c)).join('.') : ''),
                        outerHTML: target.outerHTML.substring(0, 500), // Limit size for performance
                        text: (target.innerText || target.textContent || '').trim().substring(0, 100),
                        ariaLive: target.getAttribute('aria-live') || target.closest('[aria-live]')?.getAttribute('aria-live'),
                        role: target.getAttribute('role') || target.closest('[role]')?.getAttribute('role'),
                        visible: (target.offsetWidth > 0 || target.offsetHeight > 0 || target.getClientRects().length > 0) &&
                            window.getComputedStyle(target).display !== 'none' &&
                            window.getComputedStyle(target).visibility !== 'hidden' &&
                            window.getComputedStyle(target).opacity !== '0'
                    } : null
                };
                window.logInteraction(entry); // Send to Node
            };

            // Track User Interactions
            window.addEventListener('click', (e) => log('click', {}, e.target), true);
            window.addEventListener('keydown', (e) => log('keydown', { key: e.key }, e.target), true);
            window.addEventListener('keypress', (e) => log('keypress', { key: e.key }, e.target), true);

            // Track Visual Mutations
            const observer = new MutationObserver(mutations => {
                mutations.forEach(m => {
                    if (m.type === 'childList') {
                        m.addedNodes.forEach(n => {
                            if (n.nodeType === 1) log('mutation-visual', { action: 'added' }, n);
                        });
                        m.removedNodes.forEach(n => {
                            if (n.nodeType === 1) log('mutation-removal', { action: 'removed' }, n);
                        });
                    } else if (m.type === 'attributes') {
                        if (m.attributeName === 'class' || m.attributeName === 'style' || m.attributeName === 'hidden') {
                            log('mutation-visual', { action: 'style-change', attr: m.attributeName }, m.target);
                        } else if (m.attributeName.startsWith('aria-')) {
                            log('mutation-state', { attr: m.attributeName }, m.target);
                        }
                    }
                });
            });
            observer.observe(document, { attributes: true, childList: true, subtree: true });

            // Track Layout Shifts
            const ro = new PerformanceObserver((list) => {
                for (const entry of list.getEntries()) {
                    if (!entry.hadRecentInput) {
                        log('layout-shift', { score: entry.value, hadRecentInput: entry.hadRecentInput });
                    }
                }
            });
            ro.observe({ type: 'layout-shift', buffered: true });
        };

        await page.evaluateOnNewDocument(observerScript);
        await page.evaluate(observerScript).catch(() => { }); // Try immediate injection
    }

    async _runPassiveExplorer(page, options, interactionLogs, initialPageSource, seenSet) {
        const allIssues = [];
        const initialUrl = page.url();
        const history = []; // Interaction history (focus/click)
        const mutationHistory = []; // Cumulative mutation history
        let pageSource = initialPageSource;

        // 1. Truly Passive Heuristics (Breadth)
        // These don't require interaction discovery loop
        try {
            logger.info("Passive Explorer: Running initial truly passive heuristics...");

            // Wait for initial transitions/toasts (WCAG 2.2.1/2.2.4)
            await new Promise(r => setTimeout(r, 5000));

            const sNum = 0;
            // Visual Heuristics (Ghost Modals)
            const vhIssues = await PageHeuristics.checkVisualHeuristics(page, sNum, pageSource);
            allIssues.push(...this._filterHeuristicIssues(vhIssues, seenSet));

            // Passive Interaction checks (Layout Shift, Motion, Vanishing)
            const lsIssues = InteractionHeuristics.checkLayoutShift(interactionLogs, sNum, pageSource);
            allIssues.push(...this._filterHeuristicIssues(lsIssues, seenSet));

            const motionIssues = await InteractionHeuristics.checkUnstoppableMotion(page, interactionLogs, sNum, logger);
            allIssues.push(...this._filterHeuristicIssues(motionIssues, seenSet));

            const vanishingIssues = InteractionHeuristics.checkVanishingContent(interactionLogs, interactionLogs, sNum, pageSource);
            allIssues.push(...this._filterHeuristicIssues(vanishingIssues, seenSet));

            // POST-STEP 0 FLUSH: Persist to history and clear current logs
            // This prevents Step 0 events from being dual-processed in Step 1.
            mutationHistory.push(...interactionLogs);
            interactionLogs.length = 0;

            // Stubs
            const cdIssues = await PageHeuristics.checkColorDependency(page, sNum);
            allIssues.push(...this._filterHeuristicIssues(cdIssues, seenSet));

            const maIssues = await PageHeuristics.checkMotionActuation(page, sNum);
            allIssues.push(...this._filterHeuristicIssues(maIssues, seenSet));

            const tsIssues = await PageHeuristics.checkTimedSession(page, sNum);
            allIssues.push(...this._filterHeuristicIssues(tsIssues, seenSet));

            const vcIssues = await PageHeuristics.checkVisualCaptcha(page, sNum);
            allIssues.push(...this._filterHeuristicIssues(vcIssues, seenSet));

        } catch (e) {
            logger.warn(`Truly Passive Heuristics failed: ${e.message}`);
        }

        // 2. Active Exploration Heuristics (Discovery)
        try {
            const MAX_STEPS = (typeof options.passive === 'number') ? options.passive : 20;
            logger.info(`Passive Explorer: Starting active exploration (${MAX_STEPS} steps)...`);

            for (let i = 1; i <= MAX_STEPS; i++) {
                // MEMORY GUARD
                const heapUsed = v8.getHeapStatistics().used_heap_size;
                if (heapUsed > 1000 * 1024 * 1024) { // 1GB Limit
                    logger.warn(`[Passive] Stopping early: Memory usage critical (${Math.round(heapUsed / 1024 / 1024)}MB)`);
                    break;
                }

                // Identify Candidates (Buttons, Links, ARIA interactive, forms)
                const candidates = await page.$$('button:not([disabled]), a[href^="#"], [role="button"], summary, [aria-expanded], [onclick], .btn, .button, input[type="submit"], input[type="button"]');

                if (candidates.length === 0) {
                    const inputs = await page.$$('input:not([type="hidden"]), select, textarea');
                    if (inputs.length > 0) candidates.push(...inputs);
                }

                if (candidates.length === 0) {
                    logger.info("Passive Explorer: No interactive elements found. Stopping Discovery.");
                    break;
                }

                // Pick Target
                let targetHandle = null;
                if (options.priorityTarget && i === 1) {
                    const handles = await page.$$(options.priorityTarget);
                    for (const h of handles) {
                        const text = await page.evaluate(el => el.innerText, h);
                        if (text.includes(options.priorityText || '')) {
                            targetHandle = h;
                            logger.info(`[Passive Step ${i}] Found Priority Target: ${options.priorityTarget}`);
                            break;
                        }
                    }
                }

                if (!targetHandle) {
                    targetHandle = candidates[Math.floor(Math.random() * candidates.length)];
                }

                // Get selector for logging
                const selector = await page.evaluate(el => el.tagName + (el.id ? '#' + el.id : ''), targetHandle);
                logger.info(`[Passive Step ${i}] Interacting with ${selector}`);

                // Focus & Action
                let activeState = null;
                try {
                    await targetHandle.focus();

                    // Capture Active State after Focus
                    activeState = await page.evaluate(() => {
                        const el = document.activeElement;
                        if (!el || el === document.body) return null;
                        const r = el.getBoundingClientRect();

                        // Check occlusion
                        let isOccluded = false;
                        let occludingSelector = '';
                        let occludingRect = null;
                        const center = { x: r.left + r.width / 2, y: r.top + r.height / 2 };
                        const topEl = document.elementFromPoint(center.x, center.y);
                        if (topEl && !el.contains(topEl) && !topEl.contains(el)) {
                            isOccluded = true;
                            occludingSelector = topEl.tagName + (topEl.className ? '.' + topEl.className : '');
                            occludingRect = topEl.getBoundingClientRect();
                        }

                        return {
                            tagName: el.tagName.toLowerCase(),
                            selector: el.id ? '#' + el.id : (el.className ? '.' + el.className.split(' ')[0] : el.tagName.toLowerCase()),
                            outerHTML: el.outerHTML,
                            rect: { x: r.x, y: r.y, width: r.width, height: r.height },
                            tabindex: el.getAttribute('tabindex'),
                            isOccluded: isOccluded,
                            occludingSelector: occludingSelector,
                            occludingRect: occludingRect,
                            text: (el.innerText || el.textContent || '').trim().substring(0, 50),
                            visible: true
                        };
                    });

                    // Perform Action (Click or Keyboard Enter)
                    const tagName = await targetHandle.evaluate(el => el.tagName.toLowerCase());
                    if (Math.random() > 0.5 || tagName === 'a' || tagName === 'button') {
                        await targetHandle.click();
                    } else {
                        await page.keyboard.press('Enter');
                    }

                    // Wait for any effects (Increased to 3s to catch slower toasts/animations)
                    await new Promise(r => setTimeout(r, 3000));

                    // Refresh source for line numbers if changed
                    pageSource = await page.content();

                } catch (e) {
                    logger.warn(`Passive Step ${i} Failed: ${e.message}`);
                    continue;
                }

                // Navigation Check (Stop if left page)
                if (page.url() !== initialUrl) {
                    logger.info("[Passive Discovery] Navigation detected. Stopping exploration.");
                    break;
                }

                // Analysis of New State
                if (activeState) {
                    history.push({ target: activeState, timestamp: Date.now() });

                    const fmIssues = InteractionHeuristics.checkFocusManagement({ type: 'interaction', selector: selector }, interactionLogs, activeState, i, pageSource);
                    allIssues.push(...this._filterHeuristicIssues(fmIssues, seenSet));

                    const foIssues = await PageHeuristics.checkFocusOcclusion(page, activeState, i, pageSource);
                    allIssues.push(...this._filterHeuristicIssues(foIssues, seenSet));

                    const fvIssues = await PageHeuristics.checkFocusVisibility(page, activeState, i, pageSource);
                    allIssues.push(...this._filterHeuristicIssues(fvIssues, seenSet));
                }

                // General page checks on new state
                const pvhIssues = await PageHeuristics.checkVisualHeuristics(page, i, pageSource);
                allIssues.push(...this._filterHeuristicIssues(pvhIssues, seenSet));

                const plsIssues = InteractionHeuristics.checkLayoutShift(interactionLogs, i, pageSource);
                allIssues.push(...this._filterHeuristicIssues(plsIssues, seenSet));

                // Vanishing Content Check (Uses cumulative mutation history)
                const searchSpace = [...mutationHistory, ...interactionLogs];
                const vIssues = InteractionHeuristics.checkVanishingContent(interactionLogs, searchSpace, i, pageSource);
                if (vIssues.length > 0) {
                    const uniqueVIssues = this._filterHeuristicIssues(vIssues, seenSet);
                    if (uniqueVIssues.length > 0) {
                        logger.info(`[Passive Step ${i}] DETECTED ${uniqueVIssues.length} unique vanishing content issues!`);
                        allIssues.push(...uniqueVIssues);
                    }
                }

                const umIssues = await InteractionHeuristics.checkUnstoppableMotion(page, interactionLogs, i, logger);
                allIssues.push(...this._filterHeuristicIssues(umIssues, seenSet));

                // Clear current logs for next step after persisting to cumulative history
                mutationHistory.push(...interactionLogs);
                interactionLogs.length = 0;
            }

            // Final Checks (Traps)
            const ktIssues = InteractionHeuristics.checkKeyboardTrap(history, 'FINAL', pageSource, logger);
            allIssues.push(...this._filterHeuristicIssues(ktIssues, seenSet));

        } catch (discoveryError) {
            logger.warn(`Passive Explorer Discovery failed: ${discoveryError.message}`);
        }

        return allIssues;
    }
}

module.exports = new Scanner();
