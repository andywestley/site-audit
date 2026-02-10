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

        const filterHeuristicIssues = (issues) => {
            return issues.filter(issue => {
                // Key: Code + Selector + Message (Ignoring Step context for dedup)
                const key = `HEURISTIC::${issue.code}::${issue.selector}::${issue.message.split(' (')[0]}`;
                if (seenIssues.has(key)) return false;
                seenIssues.add(key);
                return true;
            });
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
                        const visualIssues = await this.checkVisualHeuristics(page, stepNum, pageSource);
                        allIssues.push(...filterHeuristicIssues(visualIssues));

                        // Run Occlusion Check
                        allIssues.push(...filterHeuristicIssues(this.checkFocusOcclusion(activeState, stepNum, pageSource)));

                        // TRACK FOCUS HISTORY FOR TRAPS
                        if (step.type === 'keyDown' && step.key && step.key.toLowerCase() === 'tab') {
                            logger.info(`[Focus Track] Tab pressed at Step ${stepNum}. Active: ${activeState.selector}`);
                            tabFocusHistory.push(activeState);
                            // Run Focus Order Check immediately
                            allIssues.push(...filterHeuristicIssues(this.checkFocusOrder(tabFocusHistory, stepNum, pageSource)));
                        }

                        // Run Modular Interactivity Checks
                        if (interactionLogs && interactionLogs.length > 0) {
                            allIssues.push(...filterHeuristicIssues(this.checkIntegrityFailures(interactionLogs, stepNum, pageSource)));
                            allIssues.push(...filterHeuristicIssues(this.checkFocusManagement(step, interactionLogs, activeState, stepNum, pageSource)));
                            allIssues.push(...filterHeuristicIssues(this.checkFormValidation(interactionLogs, stepNum, pageSource)));
                            allIssues.push(...filterHeuristicIssues(this.checkSilentUpdates(step, interactionLogs, stepNum, pageSource)));
                            allIssues.push(...filterHeuristicIssues(this.checkStateIntegrity(step, interactionLogs, stepNum, pageSource)));
                            allIssues.push(...filterHeuristicIssues(this.checkKeyboardTrap(tabFocusHistory, stepNum, pageSource)));
                            allIssues.push(...filterHeuristicIssues(this.checkLayoutShift(interactionLogs, stepNum, pageSource)));
                            allIssues.push(...filterHeuristicIssues(this.checkVanishingContent(interactionLogs, visualMutationHistory, stepNum, pageSource)));

                            // Check Unstoppable Motion
                            const motionIssues = await this.checkUnstoppableMotion(page, interactionLogs, stepNum);
                            allIssues.push(...filterHeuristicIssues(motionIssues));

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
                        allIssues.push(...filterHeuristicIssues(await this.checkFocusVisibility(page, activeState, stepNum, pageSource)));

                        // Page-level heuristics (Static analysis of current state)
                        allIssues.push(...filterHeuristicIssues(await this.checkColorDependency(page, stepNum)));
                        allIssues.push(...filterHeuristicIssues(await this.checkPointerGestures(page, stepNum)));
                        allIssues.push(...filterHeuristicIssues(await this.checkMotionActuation(page, stepNum)));
                        allIssues.push(...filterHeuristicIssues(await this.checkTimedSession(page, stepNum)));
                        allIssues.push(...filterHeuristicIssues(await this.checkVisualCaptcha(page, stepNum)));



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
        let browser = null;
        try {
            browser = await puppeteer.launch({
                headless: true,
                args: ['--no-sandbox', '--disable-setuid-sandbox']
            });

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
            const results = await page.evaluate(async (config) => {
                if (typeof axe === 'undefined') throw new Error('Axe not loaded');
                return await axe.run(document, config);
            }, AXE_CONFIG);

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

            // PASSIVE HEURISTICS
            try {
                // Focus State
                const activeState = await page.evaluate(() => {
                    const el = document.activeElement;
                    if (!el || el === document.body) return { tagName: 'body', selector: 'body', rect: null, tabindex: null, isOccluded: false };
                    const r = el.getBoundingClientRect();
                    const cx = r.left + r.width / 2;
                    const cy = r.top + r.height / 2;
                    const topEl = document.elementFromPoint(cx, cy);
                    let isOccluded = false;
                    let occludingSelector = '';
                    let parent = topEl;
                    while (parent && parent !== document.body) {
                        const style = window.getComputedStyle(parent);
                        if (style.position === 'fixed' || style.position === 'sticky') {
                            isOccluded = true;
                            occludingSelector = parent.id ? '#' + parent.id : parent.tagName;
                            break;
                        }
                        parent = parent.parentElement;
                    }
                    return {
                        tagName: el.tagName.toLowerCase(),
                        selector: el.id ? '#' + el.id : (el.classList.length > 0 ? '.' + el.classList[0] : el.tagName.toLowerCase()),
                        rect: { x: r.x, y: r.y, width: r.width, height: r.height },
                        tabindex: el.getAttribute('tabindex'),
                        isOccluded: isOccluded,
                        occludingSelector: occludingSelector,
                        outerHTML: el.outerHTML
                    };
                });

                // Interaction Logs
                const interactionLogs = await page.evaluate(() => window.__interactionLogs || []);

                allIssues.push(...await this.checkVisualHeuristics(page, 0, pageSource));
                allIssues.push(...this.checkFocusOcclusion(activeState, 0, pageSource));
                allIssues.push(...this.checkLayoutShift(interactionLogs, 0, pageSource));

                const motionIssues = await this.checkUnstoppableMotion(page, interactionLogs, 0);
                allIssues.push(...motionIssues);
            } catch (hError) {
                logger.warn(`Passive heuristics failed: ${hError.message}`);
            }

            return allIssues;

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

            return this.mapAxeResults(results, html, '', 'static');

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
        logger.info(`Starting Heuristic Monkey Test: ${url}`);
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
            const history = [];

            // 2. Monkey Testing Loop (20 steps)
            const MAX_STEPS = 20;
            logger.info("Monkey Manager: Finding interactive elements...");

            // Initial visual heuristics (Ghost Modals, etc)
            allIssues.push(...await this.checkVisualHeuristics(page, 0, pageSource));

            for (let i = 1; i <= MAX_STEPS; i++) {
                // Find candidates
                const handles = await page.$$('button, a, input[type="submit"], input[type="button"], [role="button"]');

                if (handles.length === 0) {
                    logger.info("Monkey Manager: No interactive elements found. Stopping.");
                    break;
                }

                // Pick Random
                const choiceIdx = Math.floor(Math.random() * handles.length);
                const targetHandle = handles[choiceIdx];

                // Get selector for logging
                const selector = await page.evaluate(el => el.tagName + (el.id ? '#' + el.id : ''), targetHandle);
                logger.info(`[Monkey Step ${i}] Clicking ${selector}`);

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
                            occludingRect: occludingRect
                        };
                    });

                    // Action
                    await targetHandle.click();

                    // Wait for any effects
                    await new Promise(r => setTimeout(r, 1000));

                    // Refresh source for line numbers if changed
                    pageSource = await page.content();

                } catch (e) {
                    logger.warn(`Monkey Click Failed: ${e.message}`);
                    continue;
                }

                // Run Heuristics for this step using the captured data
                if (activeState) {
                    history.push(activeState);

                    allIssues.push(...this.checkFocusManagement({ type: 'click', selector: selector }, interactionLogs, activeState, i, pageSource));
                    allIssues.push(...this.checkFocusOcclusion(activeState, i, pageSource));
                    allIssues.push(...await this.checkFocusVisibility(page, activeState, i, pageSource));
                }

                // General page checks
                allIssues.push(...await this.checkVisualHeuristics(page, i, pageSource)); // Modals
                allIssues.push(...this.checkLayoutShift(interactionLogs, i, pageSource));
                allIssues.push(...this.checkVanishingContent(interactionLogs, history, i, pageSource));
                allIssues.push(...await this.checkUnstoppableMotion(page, interactionLogs, i));

                // Stubs
                allIssues.push(...this.checkColorDependency(page, i));
                allIssues.push(...this.checkMotionActuation(page, i));
                allIssues.push(...this.checkTimedSession(page, i));
                allIssues.push(...this.checkVisualCaptcha(page, i));

                // Clear logs for next step
                interactionLogs.length = 0;
            }

            // Final Checks (Traps)
            allIssues.push(...this.checkKeyboardTrap(history, 'FINAL', pageSource));

            logger.info(`Monkey Test Complete. Found ${allIssues.length} heuristic issues.`);
            return allIssues;

        } catch (e) {
            logger.error(`Monkey Test Failed: ${e.message}`);
            return [];
        } finally {
            if (ownBrowser && browser) await browser.close();
        }
    }



    // --- Shared Helper Methods ---

    identifyLineNumber(sourceHtml, snippet) {
        if (!sourceHtml || !snippet) return 0;

        // Simple string search
        const index = sourceHtml.indexOf(snippet);
        if (index !== -1) {
            // Count newlines up to the match
            return sourceHtml.substring(0, index).split('\n').length;
        }
        return 0;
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

    // --- Helper Check Methods ---

    checkIntegrityFailures(logs, stepNum, pageSource = '') {
        const issues = [];
        const integrityFailures = logs.filter(l => l.type === 'integrity-check' && l.status !== 'pass');

        integrityFailures.forEach(fail => {
            let ln = 0;
            if (fail.target && fail.target.outerHTML && pageSource) ln = this.identifyLineNumber(pageSource, fail.target.outerHTML);

            issues.push({
                code: 'aria-integrity',
                message: fail.message,
                type: fail.status === 'fail' ? 'error' : 'warning',
                context: `[Step ${stepNum}: Integrity] ${fail.details?.trigger || 'Trigger'} state mismatch |||` + JSON.stringify(fail.details),
                selector: fail.target.selector,
                wcag: 'wcag412,wcag21a',
                lineNumber: ln,
                source_type: 'heuristic'
            });
        });
        return issues;
    }

    async checkUnstoppableMotion(page, logs, stepNum) {
        const issues = [];
        // 1. Identify Background Mutations (not triggered by user)
        // We look for clusters of visual mutations.
        const mutations = logs.filter(l => l.type === 'mutation-visual');

        if (mutations.length < 2) return issues; // Not enough movement

        // Group by second to see if it's periodic
        const buckets = {};
        mutations.forEach(m => {
            const sec = Math.floor(m.timestamp / 1000);
            buckets[sec] = (buckets[sec] || 0) + 1;
        });

        const activeSeconds = Object.keys(buckets).length;
        const timeSpan = mutations[mutations.length - 1].timestamp - mutations[0].timestamp;

        logger.info(`[Motion Check] Count: ${mutations.length}, ActiveSecs: ${activeSeconds}, Span: ${timeSpan}ms`);

        // HEURISTIC: Activity in at least 2 distinct seconds AND spanning > 2.0s
        if (activeSeconds >= 2 && timeSpan > 2000) {
            // 2. Check for Pause Mechanism
            const hasPause = await page.evaluate(() => {
                const keywords = ['pause', 'stop', 'freeze', 'suspend'];
                const buttons = Array.from(document.querySelectorAll('button, a[role="button"], input[type="button"]'));
                return buttons.some(b => {
                    const label = (b.innerText + ' ' + (b.getAttribute('aria-label') || '')).toLowerCase();
                    return keywords.some(k => label.includes(k));
                });
            });

            logger.info(`[Motion Check] Has Pause? ${hasPause}`);

            if (!hasPause) {
                // Find the most frequent target (the moving element)
                const target = mutations[0].target;
                issues.push({
                    code: 'motion-unstoppable',
                    message: 'Continuous motion detected (e.g. Carousel/Slider) lasting > 2.5 seconds with no "Pause" or "Stop" button found.',
                    type: 'error',
                    context: `[Step ${stepNum}: Motion] Element ${target.tagName} (${target.selector}) updated repeatedly (Span: ${Math.round(timeSpan)}ms).`,
                    selector: target.selector,
                    wcag: 'wcag222,wcag2a', // Pause, Stop, Hide
                    lineNumber: 0,
                    source_type: 'heuristic'
                });
            }
        }
        return issues;
    }

    checkFocusManagement(step, logs, activeState, stepNum, pageSource = '') {
        const issues = [];
        const focusEvents = logs.filter(l => l.type === 'focus');
        const lastFocus = focusEvents.length > 0 ? focusEvents[focusEvents.length - 1] : null;
        const explicitlyOnBody = activeState.tagName === 'body';

        // Flatten selectors to find if any target was body
        const targetSelector = step.selector || '';
        const allSelectors = (step.selectors || []).flat();
        const targetIsBody = targetSelector.includes('body') || allSelectors.some(s => s && s.includes('body'));

        if (!targetIsBody && (
            (lastFocus && lastFocus.target.tagName.toLowerCase() === 'body') ||
            (explicitlyOnBody && ['click', 'type', 'submit', 'keyDown'].includes(step.type))
        )) {
            issues.push({
                code: 'focus-reset',
                message: 'Focus was reset to the document body (Keyboard trap risk / Loss of context).',
                type: 'error',
                context: `[Step ${stepNum}: Focus] Focus dropped to <body> during this interaction (Active: ${activeState.tagName}).`,
                selector: 'body',
                wcag: 'wcag243,wcag21a,wcag2a',
                lineNumber: 0, // Body is usually line 1 or relevant to entire page, 0 is fine.
                source_type: 'heuristic'
            });
        }
        return issues;
    }

    checkFormValidation(logs, stepNum, pageSource = '') {
        const issues = [];
        const blockedSubmits = logs.filter(l => l.type === 'form-submission-blocked');

        blockedSubmits.forEach(sub => {
            const postBlockFocus = logs.find(l => l.type === 'focus-after-block' && l.timestamp > sub.timestamp);

            if (!postBlockFocus) {
                let ln = 0;
                if (sub.target.outerHTML && pageSource) ln = this.identifyLineNumber(pageSource, sub.target.outerHTML);

                issues.push({
                    code: 'validation-focus-fail',
                    message: 'Form submission was blocked, but focus did not move to an error or invalid field.',
                    type: 'error',
                    context: `[Step ${stepNum}: Validation] Submission blocked, but focus remained on sender.`,
                    selector: sub.target.selector,
                    wcag: 'wcag331,wcag333,wcag2a',
                    lineNumber: ln,
                    source_type: 'heuristic'
                });
            } else {
                const t = postBlockFocus.target;
                const hasErrorState = t.ariaInvalid === 'true' || t.ariaErrorMessage || t.ariaDescribedBy;

                let ln = 0;
                if (t.outerHTML && pageSource) ln = this.identifyLineNumber(pageSource, t.outerHTML);

                if (!hasErrorState) {
                    issues.push({
                        code: 'validation-association-fail',
                        message: 'Focus moved after blocked submission, but target lacks error association.',
                        type: 'error',
                        context: `[Step ${stepNum}: Validation] Focus moved to ${t.selector} without aria-invalid/describedby.`,
                        selector: t.selector,
                        wcag: 'wcag331,wcag333,wcag2a',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                } else {
                    issues.push({
                        code: 'validation-good',
                        message: 'Good Practice: Focus moved to invalid field.',
                        type: 'info',
                        context: `[Step ${stepNum}: Validation] Correctly focused invalid field.`,
                        selector: t.selector,
                        wcag: 'best-practice',
                        lineNumber: ln
                    });
                }
            }
        });
        return issues;
    }

    checkSilentUpdates(step, logs, stepNum, pageSource = '') {
        const issues = [];
        const actionTypes = ['click', 'type', 'submit', 'action-trigger'];
        const userActions = logs.filter(l => actionTypes.includes(l.type));

        userActions.forEach(action => {
            const subsequentMutations = logs.filter(l =>
                l.type === 'mutation-visual' &&
                l.timestamp > action.timestamp &&
                l.timestamp < (action.timestamp + 2000)
            );

            if (subsequentMutations.length > 0) {
                const liveRegionEvents = logs.filter(l =>
                    l.type === 'live-region' &&
                    l.timestamp > action.timestamp &&
                    l.timestamp < (action.timestamp + 2500)
                );

                if (liveRegionEvents.length === 0) {
                    const significant = subsequentMutations[0];
                    let ln = 0;
                    if (significant.target.outerHTML && pageSource) ln = this.identifyLineNumber(pageSource, significant.target.outerHTML);

                    issues.push({
                        code: 'silent-update',
                        message: 'Content updated dynamically without an ARIA live region announcement.',
                        type: 'error',
                        context: `[Step ${stepNum}: Silent Update] Action on ${action.target.tagName} triggered visible mutation on ${significant.target.tagName} without alert.`,
                        selector: significant.target.selector,
                        wcag: 'wcag413,wcag21a',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                }
            }
        });
        return issues;
    }

    checkStateIntegrity(step, logs, stepNum, pageSource = '') {
        const issues = [];
        const clicks = logs.filter(l => l.type === 'click');

        clicks.forEach(click => {
            const t = click.target;

            // Only check elements bearing state attributes
            const hasState = t.ariaExpanded !== null || t.ariaPressed !== null || t.ariaSelected !== null;

            if (hasState) {
                // Look for mutations AFTER the click
                const subsequentMutations = logs.filter(l =>
                    l.timestamp > click.timestamp &&
                    l.timestamp < (click.timestamp + 1000)
                );

                const visualChanges = subsequentMutations.filter(l => l.type === 'mutation-visual').length > 0;
                // We identify state attribute changes specifically on the clicked element or related controls
                const stateChanges = subsequentMutations.filter(l => l.type === 'mutation-state').length > 0;

                let ln = 0;
                if (t.outerHTML && pageSource) ln = this.identifyLineNumber(pageSource, t.outerHTML);

                if (stateChanges && !visualChanges) {
                    issues.push({
                        code: 'state-mismatch-ghost',
                        message: 'State changed (ARIA) but no visual update occurred.',
                        type: 'error',
                        context: `[Step ${stepNum}: State] Control ${t.tagName} toggled ARIA state but no content changed.`,
                        selector: t.selector,
                        wcag: 'wcag412,wcag21a',
                        lineNumber: ln
                    });
                } else if (visualChanges && !stateChanges) {
                    // This is tricky: visual change without state change might be okay (e.g. valid expansion),
                    // OR it might mean aria-expanded didn't toggle 'true' <-> 'false'.
                    // Without tracking the 'before' and 'after' value, we can only guess.
                    // But usually, if you click an accordion, aria-expanded SHOULD emit a mutation-state event.

                    // Let's degrade this to a warning or skip if unsure. 
                    // Better to flag "Silent Update" via checkSilentUpdates instead.
                } else if (!stateChanges && !visualChanges) {
                    issues.push({
                        code: 'state-mismatch-broken',
                        message: 'Interactive control failed to trigger any response (Broken?).',
                        type: 'warning',
                        context: `[Step ${stepNum}: State] Clicked ${t.tagName} (ARIA-enabled) but nothing happened.`,
                        selector: t.selector,
                        wcag: 'wcag412,wcag21a',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                }
                // If (stateChanges && visualChanges) -> SUCCESS (Good Practice)
            }
        });

        return issues;
    }

    checkKeyboardTrap(historyObjects, stepNum, pageSource = '') {
        // Map back to selectors for cycle detection
        const history = historyObjects.map(h => h.selector);

        // Minimum cycle to detect (e.g. A -> B -> A -> B)
        // We need at least 4 items to detect a 2-item cycle repeating twice.
        // Relaxed from 5 to 4 to catch quick traps.
        if (history.length < 4) return [];

        const issues = [];

        // Simple Cycle Detection
        // Look for the last N elements repeating
        const detectCycle = (arr) => {
            const len = arr.length;
            // Max cycle length to check = floor(len / 2)
            const maxCycleLen = Math.floor(len / 2);

            for (let cycleLen = 2; cycleLen <= maxCycleLen; cycleLen++) {
                // Check if the last chunk matches the one before it
                const lastChunk = arr.slice(len - cycleLen, len);
                const prevChunk = arr.slice(len - (2 * cycleLen), len - cycleLen);

                // Compare strings
                if (JSON.stringify(lastChunk) === JSON.stringify(prevChunk)) {
                    // We found a cycle repetition!
                    // Is it a strict trap? 
                    // To be sure, we might want to check if we've seen this cycle MORE than once, 
                    // but for now, 2 repetitions of a sequence is highly suspicious causing "Keyboard Trap"
                    return { found: true, cycle: lastChunk };
                }
            }
            return { found: false };
        };

        const result = detectCycle(history);
        if (result.found) {
            logger.info(`[Keyboard Trap] Cycle detected at step ${stepNum}: ${JSON.stringify(result.cycle)}`);
            // Check if we already reported this specific trap signature to avoid spamming?
            // For now, we return it, and let the UI handle deduplication or show it at the specific step it became obvious.

            const cycleString = result.cycle.join(' -> ');

            // Get line number of the element we are stuck on (last one)
            let ln = 0;
            const stuckObj = historyObjects[historyObjects.length - 1];
            if (stuckObj && stuckObj.outerHTML && pageSource) {
                ln = this.identifyLineNumber(pageSource, stuckObj.outerHTML);
            }

            issues.push({
                code: 'keyboard-trap',
                message: 'Keyboard Trap detected: Focus is cycling between a limited set of elements.',
                type: 'error',
                context: `[Step ${stepNum}: Focus History] Focus stuck in loop: ${cycleString}...`,
                selector: result.cycle[0], // Blame the first element in the cycle
                wcag: 'wcag212,wcag21a',
                lineNumber: ln,
                source_type: 'heuristic'
            });
        }
        return issues;
    }

    async checkVisualHeuristics(page, stepNum, pageSource = '') {
        const issues = [];

        try {
            const detectedModals = await page.evaluate(() => {
                const candidates = [];
                const all = document.querySelectorAll('div, section, article, aside');

                const cx = window.innerWidth / 2;
                const cy = window.innerHeight / 2;

                all.forEach(el => {
                    // Quick filter by size (must be decent size)
                    if (el.offsetWidth < 200 || el.offsetHeight < 100) return;

                    const style = window.getComputedStyle(el);
                    // Filter by Position: must be fixed/absolute
                    if (style.position !== 'fixed' && style.position !== 'absolute') return;

                    // Filter by Z-Index: must be somewhat high
                    const z = parseInt(style.zIndex, 10);
                    if (isNaN(z) || z < 10) return;

                    // Filter by Visibility
                    if (style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0') return;

                    // Refinement: Exclude bottom-aligned banners (typically cookies)
                    // If bottom is 0 or close to 0, and height is small relative to screen
                    // Cookie banners are usually width=100% (or close) and bottom=0.
                    const rect = el.getBoundingClientRect();
                    const isBottomBanner = (window.innerHeight - rect.bottom < 50) && (rect.height < 300);
                    if (isBottomBanner) return;

                    // Refinement: Exclude specific IDs
                    if (el.id === 'silktide-wrapper' || el.id === 'cookie-consent') return;

                    // Check Overlap with Center (Strong indicator of Modal)
                    const cx = window.innerWidth / 2;
                    const cy = window.innerHeight / 2;

                    if (rect.left < cx && rect.right > cx && rect.top < cy && rect.bottom > cy) {

                        // It covers the center. Now check semantics.
                        const role = el.getAttribute('role');
                        const ariaModal = el.getAttribute('aria-modal');
                        const isDialog = role === 'dialog' || role === 'alertdialog';
                        const isModal = ariaModal === 'true';

                        candidates.push({
                            selector: (el.id ? '#' + el.id : (el.className ? '.' + el.className.split(' ')[0] : el.tagName.toLowerCase())),
                            zIndex: z,
                            isDialog: isDialog,
                            isModal: isModal,
                            tagName: el.tagName,
                            outerHTML: el.outerHTML // Capture for line number
                        });
                    }
                });
                return candidates;
            });

            // Analyze Results
            for (const modal of detectedModals) {
                // Heuristic: If it looks like a modal but lacks semantics
                if (!modal.isDialog && !modal.isModal) {
                    let lineNumber = 0;
                    if (modal.outerHTML && pageSource) {
                        lineNumber = this.identifyLineNumber(pageSource, modal.outerHTML);
                    }

                    issues.push({
                        code: 'ghost-modal',
                        message: `Ghost Modal Detected: Visual overlay found without 'dialog' role or 'aria-modal'`,
                        type: 'error',
                        context: `[Step ${stepNum}: Visual Heuristics] Element '${modal.selector}' appears to be a modal (Fixed pos, Z-index ${modal.zIndex}, Centered) but lacks accessibility semantics.`,
                        selector: modal.selector,
                        wcag: 'wcag412,wcag2a', // Name, Role, Value (Level A)
                        lineNumber: lineNumber,
                        source_type: 'heuristic'
                    });
                }
            }

        } catch (e) {
            console.warn(`[Scanner] Visual Heuristics Error: ${e.message}`);
        }

        return issues;
    }

    checkLayoutShift(logs, stepNum, pageSource = '') {
        const issues = [];
        // Filter for Layout Shift events
        const shifts = logs.filter(l => l.type === 'layout-shift');

        shifts.forEach(shift => {
            // CLS Logic:
            // "Unexpected" shifts (bad UX) have hadRecentInput = false.
            const score = shift.details ? shift.details.score : 0;
            const hadInput = shift.details ? shift.details.hadRecentInput : false;
            const contextStr = shift.details ? shift.details.context : '';

            if (!hadInput && score > 0.005) {
                let ln = 0;
                if (shift.target && shift.target.outerHTML && pageSource) ln = this.identifyLineNumber(pageSource, shift.target.outerHTML);

                issues.push({
                    code: 'layout-shift',
                    message: `Unexpected Layout Shift detected (CLS: ${score.toFixed(3)})`,
                    type: score > 0.1 ? 'error' : 'warning',
                    context: `[Step ${stepNum}: Layout Shift] ${contextStr || 'Content'} shifted unexpectedly.`,
                    selector: shift.target && shift.target.selector ? shift.target.selector : 'body',
                    wcag: 'visual-stability',
                    lineNumber: ln,
                    source_type: 'heuristic'
                });
            }
        });

        return issues;
    }

    checkVanishingContent(logs, history, stepNum, pageSource = '') {
        const issues = [];
        // Time threshold: Content must disappear within 5s of appearing to be suspicious

        // 1. Find pairs of Visual Appearance (From History) -> Removal (From Current Logs)
        // Removals can be:
        // A) 'mutation-removal' event (DOM Node Removed)
        // B) 'mutation-visual' event where visible=false (CSS Hidden)
        const removals = logs.filter(l =>
            l.type === 'mutation-removal' ||
            (l.type === 'mutation-visual' && l.target.visible === false)
        );

        // Efficiency: We iterate REMOVALS and look back at HISTORY
        removals.forEach(rem => {
            // Find matching appearance in history
            const matchingApp = history.slice().reverse().find(app => {
                // Must be BEFORE removal
                if (app.timestamp >= rem.timestamp) return false;

                // Max time check
                if ((rem.timestamp - app.timestamp) > 5000) return false;

                // If app log happens to have visible=false, it's NOT an appearance.
                if (app.target.visible === false) return false;

                // Robust Matching (Selector OR TagName+Text)
                const selectorMatch = app.target.selector === rem.target.selector;
                const textMatch = app.target.tagName === rem.target.tagName &&
                    app.target.text && rem.target.text &&
                    app.target.text === rem.target.text;

                return selectorMatch || textMatch;
            });

            if (matchingApp) {
                // Check current step logs for recent interaction
                const recentInteraction = logs.some(l =>
                    ['click', 'type', 'keyDown'].includes(l.type) &&
                    l.timestamp > matchingApp.timestamp &&
                    l.timestamp < rem.timestamp
                );

                if (!recentInteraction) {
                    let ln = 0;
                    if (matchingApp.target.outerHTML && pageSource) ln = this.identifyLineNumber(pageSource, matchingApp.target.outerHTML);

                    issues.push({
                        code: 'vanishing-content',
                        message: 'Content appeared and vanished automatically within 5 seconds (Time Limit) without recent interaction.',
                        type: 'error',
                        context: `[Step ${stepNum}: Vanishing Content] Element ${matchingApp.target.tagName} ("${matchingApp.target.text}") vanished after ${(rem.timestamp - matchingApp.timestamp)}ms.`,
                        selector: matchingApp.target.selector,
                        wcag: 'wcag221,wcag224',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                }
            }
        });

        return issues;
    }
    checkFocusOrder(history, stepNum, pageSource = '') {
        if (history.length < 2) return [];

        const current = history[history.length - 1];
        const prev = history[history.length - 2];
        const issues = [];

        let currentLineNumber = 0;
        if (current.outerHTML && pageSource) {
            currentLineNumber = this.identifyLineNumber(pageSource, current.outerHTML);
        }

        // 1. Visual Order Check (Significant Upward Jump)
        // Ignoring small jumps (flex-wrap/grid rows) -> Threshold 50px?
        if (current.rect && prev.rect) {
            // If we jumped UP significantly (y decreases)
            if (current.rect.y < (prev.rect.y - 50)) {
                // Ensure it's not just a column wrap (x also changed significantly?)
                // Actually, strict top-to-bottom usually implies you don't jump UP.
                // Exception: Multi-column layouts where you finish col 1 and go to top of col 2.
                // We'll treat this as a warning for review.
                issues.push({
                    code: 'focus-order-visual',
                    message: 'Focus jumped significantly upwards (visual discontinuity). Check reading order.',
                    type: 'warning',
                    context: `[Step ${stepNum}: Focus Order] Focus moved UP from Y=${Math.round(prev.rect.y)} to Y=${Math.round(current.rect.y)} (gap > 50px).`,
                    selector: current.selector,
                    wcag: 'wcag132,wcag2a', // Meaningful Sequence
                    lineNumber: currentLineNumber,
                    source_type: 'heuristic'
                });
            }
        }

        // 2. Tabindex Check
        // If previous had specific positive tabindex, and current differs wildly?
        // Or if current has positive tabindex and it's NOT 0.
        // Simple check: Mixed usage.
        const curIdx = parseInt(current.tabindex || '0', 10);
        const prevIdx = parseInt(prev.tabindex || '0', 10);

        if (curIdx > 0 || prevIdx > 0) {
            // If we moved from positive to 0 (default), it usually means we fell off the explicitly ordered list checks
            // back to the start of the DOM?
            if (curIdx === 0 && prevIdx > 0) {
                issues.push({
                    code: 'focus-order-tabindex',
                    message: 'Focus dropped from positive tabindex to natural order (0). This often resets navigation to the top of the page.',
                    type: 'error',
                    context: `[Step ${stepNum}: Focus Order] Tabindex changed from ${prevIdx} to 0.`,
                    selector: current.selector,
                    wcag: 'wcag243,wcag2a',
                    lineNumber: currentLineNumber,
                    source_type: 'heuristic'
                });
            }
            // If we moved backwards in tabindex?
            if (curIdx > 0 && curIdx < prevIdx) {
                issues.push({
                    code: 'focus-order-tabindex',
                    message: 'Focus moved to a lower positive tabindex (Illogical Order).',
                    type: 'error',
                    context: `[Step ${stepNum}: Focus Order] Tabindex decreased from ${prevIdx} to ${curIdx}.`,
                    selector: current.selector,
                    wcag: 'wcag243,wcag2a',
                    lineNumber: currentLineNumber,
                    source_type: 'heuristic'
                });
            }
        }

        return issues;
    }

    checkFocusOcclusion(activeState, stepNum, pageSource = '') {
        const issues = [];
        if (activeState.isOccluded) {
            let lineNumber = 0;
            // Use outerHTML from activeState (captured in scanJourney)
            if (activeState.outerHTML && pageSource) {
                lineNumber = this.identifyLineNumber(pageSource, activeState.outerHTML);
            }

            issues.push({
                code: 'focus-occlusion',
                message: 'Focus is obscured by a sticky/fixed element (User cannot see what they are typing/clicking).',
                type: 'error',
                context: `[Step ${stepNum}: Focus Visibility] Active element ${activeState.selector} is covered by ${activeState.occludingSelector || 'an overlay'}.|||${JSON.stringify({ activeRect: activeState.rect, occludingRect: activeState.occludingRect })}`,
                selector: activeState.selector,
                wcag: 'wcag2411,wcag2aa', // Focus Not Obscured (Minimum)
                lineNumber: lineNumber,
                source_type: 'heuristic'
            });
        }
        return issues;
    }


    async checkFocusVisibility(page, activeState, stepNum, pageSource = '') {
        const issues = [];
        if (!activeState || activeState.tagName === 'body' || !activeState.selector) return issues;

        try {
            // Check computed styles for zero focus ring
            const styles = await page.evaluate((sel) => {
                const el = document.querySelector(sel);
                if (!el) return null;
                const s = window.getComputedStyle(el);
                return {
                    outlineStyle: s.outlineStyle,
                    outlineWidth: s.outlineWidth,
                    boxShadow: s.boxShadow
                };
            }, activeState.selector);

            if (styles) {
                // Heuristic: If outline is none/0 and no box-shadow, likely invisible unless custom border used (rare for focus only)
                const noOutline = styles.outlineStyle === 'none' || styles.outlineWidth === '0px';
                const noShadow = styles.boxShadow === 'none';

                if (noOutline && noShadow) {
                    let ln = 0;
                    if (activeState.outerHTML && pageSource) ln = this.identifyLineNumber(pageSource, activeState.outerHTML);

                    issues.push({
                        code: 'focus-invisible',
                        message: 'Active element has no visible focus indicator (outline: none && box-shadow: none).',
                        type: 'error',
                        context: `[Step ${stepNum}: Focus Visibility] Element ${activeState.selector} removed default focus ring without replacement.`,
                        selector: activeState.selector,
                        wcag: 'wcag247,wcag2aa',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                }
            }
        } catch (e) {
            // Element might have moved
        }
        return issues;
    }

    // --- STUBS FOR FUTURE COVERAGE ---

    async checkColorDependency(page, stepNum) {
        // Heuristic: Check for elements that use ONLY color for status.
        // 1. Class-based: .status-red, .bg-danger (with empty text)
        // 2. Style-based: background-color: #... (with empty text and small size)
        const issues = [];
        try {
            const suspects = await page.evaluate(() => {
                const heuristicColors = ['red', 'green', 'blue', 'yellow', 'orange', 'purple', 'danger', 'success', 'warning', 'info'];
                const candidates = [];
                const all = document.querySelectorAll('*');

                for (const el of all) {
                    // Filter out invisible
                    if (el.offsetWidth === 0 || el.offsetHeight === 0) continue;

                    // Text & ARIA Check
                    const text = (el.textContent || '').trim();
                    const aria = el.getAttribute('aria-label') || el.getAttribute('aria-labelledby');
                    // Exclude title from accessible name check to flag issues
                    if (text || aria) continue;

                    // Check 1: Class Name matches color
                    const cls = (typeof el.className === 'string') ? el.className : '';
                    const hasColorClass = heuristicColors.some(c => cls.includes(c));

                    // Check 2: Inline Style Background
                    const style = el.getAttribute('style') || '';
                    const hasInlineBg = style.includes('background');

                    if (!hasColorClass && !hasInlineBg) continue;

                    // Refinement: Size Check
                    const isSmall = el.offsetWidth < 50 && el.offsetHeight < 50;

                    if (isSmall && (hasColorClass || hasInlineBg)) {
                        // Check for icon classes
                        if (cls.includes('fa-') || cls.includes('material-icons') || cls.includes('icon')) continue;

                        candidates.push({
                            selector: (el.id ? '#' + el.id : (el.className ? '.' + el.className.split(' ')[0] : el.tagName.toLowerCase())),
                            className: cls,
                            style: style,
                            outerHTML: el.outerHTML // Capture outerHTML
                        });
                    }
                }
                return candidates;
            });

            if (suspects.length > 0) {
                suspects.forEach(s => {
                    issues.push({
                        code: 'color-dependency',
                        message: 'Element appears to rely on color/shape alone (e.g. colored dot) without text/ARIA alternatives.',
                        type: 'warning',
                        context: `[Step ${stepNum}: Color] Element ${s.selector} (Class: ${s.className}) has background but no text/label.`,
                        selector: s.selector,
                        wcag: 'wcag141,wcag2a',
                        lineNumber: 0,
                        source_type: 'heuristic'
                    });
                });
            }

        } catch (e) {
            console.error('[COLOR ERROR]', e);
        }
        return issues;
    }

    async checkPointerGestures(page, stepNum) {
        const issues = [];
        // Detect listeners for complex gestures where no click handler exists?
        // Hard to detect "no click handler" on same element vs parent.
        // Instead, check for 'touchstart'/'touchmove' on elements that are NOT standard inputs/buttons
        // and do NOT have a straight 'click' listener attached (approximate).

        // This is complex in Puppeteer as getEventListeners is CDPSession exclusive usually.
        // We'll use a simpler heuristic: Look for elements with specific "gesture" hints in code/attributes.
        // OR rely on the fact that we can scan for 'ontouchstart' etc.
        return issues; // Implementation defered to next iteration for complexity
    }

    async checkMotionActuation(page, stepNum) {
        const issues = [];
        const hasMotionListeners = await page.evaluate(() => {
            return !!(window.ondevicemotion || window.ondeviceorientation ||
                (window.getEventListeners && (window.getEventListeners(window).devicemotion || window.getEventListeners(window).deviceorientation)));
        });

        if (hasMotionListeners) {
            // Check if there's a button to disable/alternative? Hard.
            // Just flag it as a warning to check manually.
            issues.push({
                code: 'motion-actuation',
                message: 'Page listens for device motion/orientation. Verify alternative input methods exist.',
                type: 'warning',
                context: `[Step ${stepNum}: Motion] devicemotion/deviceorientation listeners detected.`,
                selector: 'body',
                wcag: 'wcag254,wcag21a',
                lineNumber: 0,
                source_type: 'heuristic'
            });
        }
        return issues;
    }

    async checkTimedSession(page, stepNum) {
        const issues = [];
        // 1. Check Meta Refresh
        const metaRefresh = await page.evaluate(() => {
            const m = document.querySelector('meta[http-equiv="refresh"]');
            return m ? m.content : null;
        });

        if (metaRefresh) {
            issues.push({
                code: 'meta-refresh',
                message: 'Meta-refresh detected. Users may not have time to extend session.',
                type: 'error',
                context: `[Step ${stepNum}: Time Limit] meta-refresh content="${metaRefresh}"`,
                selector: 'head > meta[http-equiv="refresh"]',
                wcag: 'wcag221,wcag2a',
                lineNumber: 0, // In head
                source_type: 'heuristic'
            });
        }

        // 2. Check for "Session" "Expire" in visible text (Warning)
        const sessionWarning = await page.evaluate(() => {
            const bodyText = document.body.innerText.toLowerCase();
            return bodyText.includes('session expiring') || bodyText.includes('session will expire');
        });

        if (sessionWarning) {
            issues.push({
                code: 'session-timeout',
                message: 'Potential Session Timeout warning detected. Verify user can extend time limit.',
                type: 'warning',
                context: `[Step ${stepNum}: Time Limit] Found "session expiring" text.`,
                selector: 'body',
                wcag: 'wcag221,wcag2a',
                lineNumber: 0,
                source_type: 'heuristic'
            });
        }

        return issues;
    }

    async checkVisualCaptcha(page, stepNum) {
        const issues = [];
        // Look for "captcha" in class/id/src
        // Also look for "Security Check" text which often precedes custom captchas
        const captchas = await page.evaluate(() => {
            const candidates = [];
            const all = document.querySelectorAll('img, iframe, div');
            all.forEach(el => {
                const str = (el.id + el.className + (el.src || '')).toLowerCase();
                if (str.includes('captcha') || str.includes('recaptcha') || str.includes('turnstile')) {
                    const alt = el.getAttribute('alt') || '';
                    if (!alt && el.tagName === 'IMG') {
                        candidates.push({ selector: el.id ? '#' + el.id : '.' + el.className, tagName: el.tagName });
                    }
                }

                // Text Check for custom captchas
                if (el.tagName === 'DIV' || el.tagName === 'P') {
                    const text = el.innerText.toLowerCase();
                    if (text.includes('security check') || text.includes('prove you are human')) {
                        // Check if it contains images/inputs
                        if (el.querySelector('img') || el.querySelector('input')) {
                            candidates.push({ selector: (el.className ? '.' + el.className : el.tagName), tagName: el.tagName, reason: 'text-match' });
                        }
                    }
                }
            });
            return candidates;
        });

        captchas.forEach(c => {
            issues.push({
                code: 'visual-only-captcha',
                message: 'Potential Visual-Only CAPTCHA detected (based on "captcha" keyword or "Security Check" text).',
                type: 'warning',
                context: `[Step ${stepNum}: CAPTCHA] Element ${c.tagName} identified as CAPTCHA.`,
                selector: c.selector,
                wcag: 'wcag111,wcag2a',
                lineNumber: 0,
                source_type: 'heuristic'
            });
        });

        return issues;
    }
}


module.exports = new Scanner();
