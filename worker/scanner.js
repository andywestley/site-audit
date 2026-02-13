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

            const response = await page.goto(url, { waitUntil: 'networkidle2', timeout: 60000 });

            // HANDLE COOKIE CONSENT / EXTRA CSS
            await this.setupPage(page, options);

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

            // INJECT INTERACTION OBSERVER (For Passive Heuristics)
            const observerScript = fs.readFileSync(path.join(__dirname, 'client-side/interaction-observer.js'), 'utf8');
            try {
                await page.evaluateOnNewDocument(observerScript);
                await page.evaluate(observerScript);
            } catch (e) { }

            // Allow observations to accumulate (CLS, Motion)
            await new Promise(r => setTimeout(r, 1500));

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

            // PASSIVE HEURISTICS (Pillar 1: Breadth)
            try {
                // Wait for transitions/toasts to finish (WCAG 2.2.1/2.2.4)
                await new Promise(r => setTimeout(r, 5000));

                // Determine stepNum for static scan (0)
                const sNum = 0;

                // 1. Visual Heuristics (Ghost Modals)
                allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkVisualHeuristics(page, sNum, pageSource)));

                // 2. Focus Occlusion (Truly Passive - Scans DOM)
                allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkFocusOcclusion(page, null, sNum, pageSource)));

                // 3. Focus Visibility (Truly Passive - Scans DOM)
                allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkFocusVisibility(page, null, sNum, pageSource)));

                // 4. Content & Interaction Stubs (Now Truly Passive)
                allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkColorDependency(page, sNum)));
                allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkMotionActuation(page, sNum)));
                allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkTimedSession(page, sNum)));
                allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkVisualCaptcha(page, sNum)));

                // 5. Interaction-derived Passive (Layout Shift, Motion)
                const interactionLogs = await page.evaluate(() => window.__interactionLogs || []);
                allIssues.push(...this._filterHeuristicIssues(InteractionHeuristics.checkLayoutShift(interactionLogs, sNum, pageSource)));

                const motionIssues = await InteractionHeuristics.checkUnstoppableMotion(page, interactionLogs, sNum, logger);
                allIssues.push(...this._filterHeuristicIssues(motionIssues));

                // 6. Vanishing Content (Now possible in static scan due to wait + observer update)
                allIssues.push(...this._filterHeuristicIssues(InteractionHeuristics.checkVanishingContent(interactionLogs, interactionLogs, sNum, pageSource)));

            } catch (hError) {
                logger.warn(`Passive heuristics failed: ${hError.message}`);
            }

            // 6. Passive Heuristics Log
            logger.info("Passive Heuristics analysis complete.");

            // 7. Interactivity Analysis (New Pivot)
            const InteractivityScore = require('./heuristics/InteractivityScore');
            const interactivity = await InteractivityScore.calculate(page);
            logger.info(`Interactivity Score: ${interactivity.score} (Buttons: ${interactivity.details.buttons}, Inputs: ${interactivity.details.inputs})`);

            // Inject Score into Results (Standardized "Metric" Issue)
            // The PHP backend needs to extract this. We'll use a specific code.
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

            // PASSIVE EXPLORER (Pillar 2: Discovery)
            try {
                // Allow passive if not explicitly disabled, or if it's a number (max steps)
                const isPassiveEnabled = options.passive !== false;

                // NEW: Interactivity Threshold
                // Trigger if score >= 4 (to catch single-button apps) 
                // OR if user explicitly requested a specific number of steps.
                // OR if forcePassive is explicitly true (Manual Override)
                const isInteractive = interactivity.score >= 4 || typeof options.passive === 'number' || options.forcePassive === true;

                if (isPassiveEnabled && isInteractive) {

                    const MAX_PASSIVE_STEPS = (typeof options.passive === 'number') ? options.passive : 20;

                    const visualMutationHistory = [];
                    for (let m = 1; m <= MAX_PASSIVE_STEPS; m++) {
                        // MEMORY GUARD
                        const heapUsed = v8.getHeapStatistics().used_heap_size;
                        if (heapUsed > HEAP_LIMIT) {
                            logger.warn(`[Passive] Stopping early: Memory usage critical (${Math.round(heapUsed / 1024 / 1024)}MB)`);
                            break;
                        }

                        // 1. Identify Candidates (Prefer in-page interactions)
                        const candidates = await page.$$('button:not([disabled]), a[href^="#"], [role="button"], summary, [aria-expanded], [onclick], .btn, .button, input[type="submit"], input[type="button"]');

                        // If no interactive elements, try inputs
                        if (candidates.length === 0) {
                            const inputs = await page.$$('input:not([type="hidden"]), select, textarea');
                            if (inputs.length > 0) candidates.push(...inputs);
                        }

                        if (candidates.length === 0) break;

                        const choice = candidates[Math.floor(Math.random() * candidates.length)];

                        // 2. Interact
                        try {
                            const tagName = await choice.evaluate(el => el.tagName.toLowerCase());
                            if (Math.random() > 0.5 || tagName === 'a' || tagName === 'button') {
                                await choice.click();
                            } else {
                                await choice.focus();
                                await page.keyboard.press('Enter');
                            }
                        } catch (e) { continue; }

                        await new Promise(r => setTimeout(r, 1000)); // Longer pause for stability and to catch transitions

                        // 3. Navigation Check (Stop if left page)
                        if (page.url() !== initialUrl) {
                            logger.info("[Passive] Navigation detected. Stopping exploration.");
                            break;
                        }

                        // 4. Analyze New State
                        const subStepSource = await page.content();
                        const subStepLogs = await page.evaluate(() => {
                            const logs = [...(window.__interactionLogs || [])];
                            window.__interactionLogs = []; // Clear for next step
                            return logs;
                        });
                        visualMutationHistory.push(...subStepLogs);

                        const activeState = await page.evaluate(() => {
                            const el = document.activeElement;
                            if (!el || el === document.body) return null;
                            const r = el.getBoundingClientRect();
                            return {
                                tagName: el.tagName.toLowerCase(),
                                selector: (el.id ? '#' + el.id : (el.className ? '.' + el.className.split(' ')[0] : el.tagName.toLowerCase())),
                                outerHTML: el.outerHTML,
                                rect: { x: r.x, y: r.y, width: r.width, height: r.height },
                                visible: (r.width > 0 && r.height > 0)
                            };
                        });

                        // Run Passive Heuristics on this step's transitions
                        allIssues.push(...this._filterHeuristicIssues(InteractionHeuristics.checkVanishingContent(subStepLogs, visualMutationHistory, m, subStepSource)));
                        allIssues.push(...this._filterHeuristicIssues(InteractionHeuristics.checkLayoutShift(subStepLogs, m, subStepSource)));

                        // Run Active Heuristics on this specific state
                        allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkVisualHeuristics(page, m, subStepSource)));

                        if (activeState) {
                            allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkFocusVisibility(page, activeState, m, subStepSource)));
                            allIssues.push(...this._filterHeuristicIssues(await PageHeuristics.checkFocusOcclusion(page, activeState, m, subStepSource)));
                        }
                    }
                }
            } catch (passiveError) {
                logger.warn(`Passive Explorer encountered an error: ${passiveError.message}`);
            }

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
        const screenshotDir = path.join(__dirname, '../public/data/screenshots/heuristic');
        fs.mkdirSync(screenshotDir, { recursive: true });

        // Launch own browser if not provided
        let browser = options.browser || null;
        let ownBrowser = false;

        if (!browser) {
            browser = await puppeteer.launch({
                headless: true,
                args: ['--no-sandbox', '--disable-setuid-sandbox']
            });
            ownBrowser = true;
        }

        const allIssues = [];

        try {
            const page = await browser.newPage();
            await page.setViewport({ width: 1280, height: 800 });

            // 1. Load Page with Monitoring
            const interactionLogs = [];
            // Expose a function to log interactions from the browser context
            await page.exposeFunction('logInteraction', (data) => {
                interactionLogs.push(data);
            });

            // Inject MutationObserver & Event Listeners
            await page.evaluateOnNewDocument(() => {
                window.interactionLogs = [];
                const log = (type, details = {}, target = null) => {
                    const entry = {
                        timestamp: Date.now(),
                        type,
                        details,
                        target: target ? {
                            tagName: target.tagName,
                            id: target.id,
                            className: target.className,
                            selector: target.tagName + (target.id ? '#' + target.id : '') + (target.className ? '.' + target.className.split(' ').join('.') : ''),
                            outerHTML: target.outerHTML, // For line number ID
                            visible: target.offsetParent !== null
                        } : null
                    };
                    window.logInteraction(entry); // Send to Node
                };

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
                                log('mutation-visual', { action: 'style-change' }, m.target);
                            } else if (m.attributeName.startsWith('aria-')) {
                                log('mutation-state', { attr: m.attributeName }, m.target);
                            }
                        }
                    });
                });
                observer.observe(document, { subprocess: true, childList: true, attributes: true, subtree: true });

                // Track Layout Shifts
                const ro = new PerformanceObserver((list) => {
                    for (const entry of list.getEntries()) {
                        if (!entry.hadRecentInput) {
                            log('layout-shift', { score: entry.value, hadRecentInput: entry.hadRecentInput });
                        }
                    }
                });
                ro.observe({ type: 'layout-shift', buffered: true });
            });

            await page.goto(url, { waitUntil: 'networkidle2', timeout: 30000 });
            await this.setupPage(page, options);

            let pageSource = await page.content();
            const history = []; // Interaction history (focus/click)
            const mutationHistory = []; // Cumulative mutation history

            // 2. Passive Testing Loop (20 steps)
            const MAX_STEPS = 20;
            logger.info("Passive Manager: Finding interactive elements...");

            // Initial visual heuristics (Ghost Modals, etc)
            allIssues.push(...await PageHeuristics.checkVisualHeuristics(page, 0, pageSource));

            for (let i = 1; i <= MAX_STEPS; i++) {
                // Find candidates
                const handles = await page.$$('button, a, input[type="submit"], input[type="button"], [role="button"]');

                if (handles.length === 0) {
                    logger.info("Passive Manager: No interactive elements found. Stopping.");
                    break;
                }

                // Pick Random
                const choiceIdx = Math.floor(Math.random() * handles.length);
                const targetHandle = handles[choiceIdx];

                // Get selector for logging
                const selector = await page.evaluate(el => el.tagName + (el.id ? '#' + el.id : ''), targetHandle);
                logger.info(`[Passive Step ${i}] Clicking ${selector}`);

                // Focus & Click
                let activeState = null;
                try {
                    await targetHandle.focus();

                    // Capture Active State after Focus (used for Focus Visibility check)
                    activeState = await page.evaluate(() => {
                        const el = document.activeElement;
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

                    // Action
                    await targetHandle.click();

                    // Wait for any effects
                    await new Promise(r => setTimeout(r, 1000));

                    // Refresh source for line numbers if changed
                    pageSource = await page.content();

                } catch (e) {
                    logger.warn(`Passive Click Failed: ${e.message}`);
                    continue;
                }

                // Run Heuristics for this step using the captured data
                if (activeState) {
                    history.push({ target: activeState, timestamp: Date.now() });

                    allIssues.push(...InteractionHeuristics.checkFocusManagement({ type: 'click', selector: selector }, interactionLogs, activeState, i, pageSource));
                    allIssues.push(...await PageHeuristics.checkFocusOcclusion(page, activeState, i, pageSource));
                    allIssues.push(...await PageHeuristics.checkFocusVisibility(page, activeState, i, pageSource));
                }

                // General page checks
                allIssues.push(...await PageHeuristics.checkVisualHeuristics(page, i, pageSource)); // Modals
                allIssues.push(...InteractionHeuristics.checkLayoutShift(interactionLogs, i, pageSource));

                // Vanishing Content Check (Uses cumulative mutation history)
                const searchSpace = [...mutationHistory, ...interactionLogs];
                const vanishingIssues = InteractionHeuristics.checkVanishingContent(interactionLogs, searchSpace, i, pageSource);
                if (vanishingIssues.length > 0) {
                    logger.info(`[Passive Step ${i}] DETECTED ${vanishingIssues.length} vanishing content issues!`);
                    allIssues.push(...vanishingIssues);
                }

                allIssues.push(...await InteractionHeuristics.checkUnstoppableMotion(page, interactionLogs, i, logger));

                // Stubs (Added await)
                allIssues.push(...await PageHeuristics.checkColorDependency(page, i));
                allIssues.push(...await PageHeuristics.checkMotionActuation(page, i));
                allIssues.push(...await PageHeuristics.checkTimedSession(page, i));
                allIssues.push(...await PageHeuristics.checkVisualCaptcha(page, i));


                // Clear logs for next step after persisting to cumulative history
                mutationHistory.push(...interactionLogs);
                interactionLogs.length = 0;
            }

            // Final Checks (Traps)
            allIssues.push(...InteractionHeuristics.checkKeyboardTrap(history, 'FINAL', pageSource, logger));

            logger.info(`Passive Test Complete. Found ${allIssues.length} heuristic issues.`);
            return allIssues;

        } catch (e) {
            console.error('Passive Test Failed Error:', e);
            logger.error(`Passive Test Failed: ${e.message}`, e);
            return [];
        } finally {
            if (page && !page.isClosed()) await page.close();
            if (ownBrowser && browser) await browser.close();
        }
    }



    async setupPage(page, options) {
        // Strategy Override Logic
        const strategy = options.cookieStrategy || 'default';

        if (strategy === 'hide') {
            logger.info("Cookie Strategy: Force Hide (Injecting CSS)");
            await page.addStyleTag({ content: '#silktide-wrapper, .cookie-banner, [aria-label*="cookie"], #cookie-consent { display: none !important; }' });
            // Also apply extraCss if provided
            if (options.extraCss) await page.addStyleTag({ content: options.extraCss });
            return; // Skip click logic
        }

        if (strategy === 'none') {
            logger.info("Cookie Strategy: None (Leaving banner visible)");
            if (options.extraCss) await page.addStyleTag({ content: options.extraCss });
            return; // Skip click logic
        }

        // Default Behavior
        if (options.extraCss) {
            logger.info("Injecting Extra CSS...");
            await page.addStyleTag({ content: options.extraCss });
        }

        if (options.cookieSelector) {
            try {
                logger.info(`Attempting to click cookie consent: ${options.cookieSelector}`);
                // Wait for it to be visible
                const cookieBtn = await page.waitForSelector(options.cookieSelector, { visible: true, timeout: 5000 });
                if (cookieBtn) {
                    await cookieBtn.click();
                    // Wait for fade out / removal
                    await new Promise(r => setTimeout(r, 2000));
                }
            } catch (e) {
                logger.warn(`Cookie consent click failed (or not found): ${e.message}`);
            }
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


}


module.exports = new Scanner();
