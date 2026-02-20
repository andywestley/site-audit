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
const CookieDetector = require('./heuristics/CookieDetector');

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
                if (options.scanLog) options.scanLog.push(`Puppeteer environment error. Falling back to JSDOM...`);
                return await this.scanWithJsdom(url, options);
            }

            // If it's a timeout or HTTP error, JSDOM won't help, so re-throw
            // (Already handled by custom check above, but keeping structure if needed for future logic)

            // For other unknown errors, try fallback anyway? 
            // Better to try fallback to maximize robustness.
            logger.error(`Puppeteer failed [${msg}]. Retrying with JSDOM...`);
            if (options.scanLog) options.scanLog.push(`Puppeteer scan failed. Retrying with JSDOM...`);
            return await this.scanWithJsdom(url, options);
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

                // Robots check
                if (robots && !robots.isAllowed(url, 'AccessibilityAnalyser/3.0 (Crawler)')) {
                    logger.info(`Skipping blocked URL (robots.txt): ${url}`);
                    continue;
                }

                logger.info(`Crawling: ${url}`);
                try {
                    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 15000 });
                    discoveredUrls.add(url);

                    // Extract Links
                    const links = await page.evaluate(() => {
                        return Array.from(document.querySelectorAll('a[href]'))
                            .map(a => a.href)
                            .filter(href => href.startsWith('http'));
                    });

                    links.forEach(link => {
                        try {
                            const linkUrl = new URL(link);
                            // Same domain check
                            if (linkUrl.hostname === allowedHost && !discoveredUrls.has(link)) {
                                // Filter out common static assets and junk query params if needed
                                const cleanLink = link.split('#')[0]; // Remove fragment
                                if (!discoveredUrls.has(cleanLink) && !queue.includes(cleanLink)) {
                                    queue.push(cleanLink);
                                }
                            }
                        } catch (e) { }
                    });

                    // Heartbeat callback?
                    if (options.heartbeatCallback) options.heartbeatCallback();

                    // Throttle
                    await new Promise(resolve => setTimeout(resolve, throttle));

                } catch (e) {
                    logger.warn(`Failed to crawl ${url}: ${e.message}`);
                }
            }

        } catch (error) {
            logger.error(`Crawler Error: ${error.message}`);
            throw error;
        } finally {
            if (browser) await browser.close();
        }

        return Array.from(discoveredUrls);
    }

    async scanWithPuppeteer(url, options = {}) {
        let browser;
        let page;
        const browserMode = options.browser ? 'Shared' : 'Dedicated';

        try {
            if (options.scanLog) options.scanLog.push("Initializing browser instance...");
            if (options.browser) {
                browser = options.browser;
            } else {
                browser = await puppeteer.launch({
                    headless: true,
                    args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage']
                });
            }

            page = await browser.newPage();

            // Viewport & User Agent
            if (options.mobile) {
                await page.setViewport({ width: 375, height: 812, isMobile: true, hasTouch: true });
                await page.setUserAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 15_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.0 Mobile/15E148 Safari/604.1');
            } else {
                await page.setViewport({ width: 1280, height: 800 });
                await page.setUserAgent('AccessibilityAnalyser/3.0 (Puppeteer)');
            }

            // Auth Headers?
            if (options.headers) {
                await page.setExtraHTTPHeaders(options.headers);
            }

            // HTTP Authentication?
            if (options.username && options.password) {
                await page.authenticate({ username: options.username, password: options.password });
            }

            // Cookie Injection?
            if (options.cookies && Array.isArray(options.cookies)) {
                await page.setCookie(...options.cookies);
            }

            // --- NAVIGATION ---
            // Handle binary file checks before full load if possible using 'response' event?
            // Puppeteer verification is complex for headers-only without navigation.
            // We'll navigate and catch errors.

            if (options.scanLog) options.scanLog.push(`Navigating to target URL...`);
            const response = await page.goto(url, { waitUntil: 'networkidle2', timeout: 30000 });

            if (!response) {
                if (options.scanLog) options.scanLog.push(`ERROR: No Response from Page`);
                throw { custom: true, status: 'error', reason: 'No Response from Page' };
            }

            const status = response.status();
            const headers = response.headers();
            const contentType = headers['content-type'] || '';

            logger.info(`Page loaded. Status: ${status}, Type: ${contentType}`);

            // 1. Check Status Code
            if (status >= 400) {
                throw { custom: true, status: 'error', code: status, reason: `HTTP Error ${status}` };
            }

            // 2. Check Content Type (Binary Filter)
            const isHtml = contentType.includes('text/html') || contentType.includes('application/xhtml');
            if (!isHtml) {
                logger.warn(`Skipping non-HTML content: ${contentType}`);
                throw { custom: true, status: 'excluded', reason: `Non-HTML Content (${contentType})` };
            }

            // --- COOKIE & MODAL HANDLING ---
            if (options.scanLog) options.scanLog.push(`Executing page setup (Cookies/Modals)...`);
            await this.setupPage(page, options);

            // --- INTERACTIVITY CHECK (Passive) ---
            if (options.scanLog) options.scanLog.push(`Injecting interaction observers...`);
            if (!options.forcePassive) {
                // If not forced to be passive (like in a fast scan), we might do Interaction checks here?
                // Actually, InteractionHeuristics is usually run parallel or before Axe.
                // For now, let's inject observer if needed for metrics.
                // We'll assume metrics are collected via page evaluation later.
            }
            // For standard scans, we might want to attach a listener logger?
            const interactionLogs = [];
            await this._injectPassiveObservers(page, interactionLogs);


            // --- AXE SCAN ---
            // Inject Axe
            // await page.addScriptTag({ path: require.resolve('axe-core') }); // Often problematic with paths
            // Better: Inject source
            await page.evaluate(axeSource);

            // Run Axe
            if (options.scanLog) options.scanLog.push(`Running Axe Analysis (Automated WCAG Checks)...`);
            logger.info("Running Axe Analysis...");

            // Build Axe Config with exclusions if needed
            const runOption = { ...AXE_CONFIG };
            // If options.exclude (CSS selectors), add them to axe context? 
            // Axe run accepts context: document, or selector, or include/exclude obj.
            let context = null; // null = document
            if (options.excludeSelectors) {
                context = { exclude: options.excludeSelectors.map(s => [s]) };
            }

            const results = await page.evaluate(async (config, context) => {
                return await axe.run(context || document, config);
            }, runOption, context);

            logger.info(`Axe finished. Found ${results.violations.length} violation types.`);

            // --- HEURISTIC ANALYSIS (AI-Lite) ---
            if (options.scanLog) options.scanLog.push(`Running Heuristic Analysis (Page & Interactions)...`);
            logger.info("Running Heuristic Analysis...");

            // 1. Page-Level Heuristics (Visual, Structure)
            const pageHeuristics = await PageHeuristics.analyze(page);

            // 2. Interaction Heuristics (Click listeners handled by Observer usually, 
            //    but here we might do static checks for un-labeled interactive elements)
            const interactionIssues = await InteractionHeuristics.analyzeStatic(page);

            // 3. Process Interaction Logs (if any collected during load/setup)
            // (Wait a small bit for any delayed hydration events?)
            await new Promise(r => setTimeout(r, 1000));
            const dynamicIssues = InteractionHeuristics.analyzeLogs ? InteractionHeuristics.analyzeLogs(interactionLogs) : [];

            // --- MERGE RESULTS ---
            if (options.scanLog) options.scanLog.push(`Merging results... Scan Complete.`);
            const finalIssues = this.processResults(results, pageHeuristics, interactionIssues, dynamicIssues);

            if (!options.browser) {
                await browser.close();
            } else {
                await page.close(); // Close page, keep browser open
            }

            return finalIssues;

        } catch (error) {
            // Cleanup
            try {
                if (page) await page.close();
                if (browser && !options.browser) await browser.close();
            } catch (e) { }
            throw error;
        }
    }

    async scanJourney(journey, options = {}) {
        let browser;
        let page;
        const scanResults = []; // Store issues per step or aggregated?
        // Usually we want a single report for the journey? Or individual?
        // Existing logic suggests we return a flat list of issues from the *final* state or specific checks?
        // "Trinity" likely wants comprehensive coverage.
        // Let's assume we want to catch issues that appear during the flow.
        const aggregatedIssues = [];

        try {
            if (options.browser) {
                browser = options.browser;
            } else {
                browser = await puppeteer.launch({
                    headless: true,
                    args: ['--no-sandbox', '--disable-setuid-sandbox']
                });
            }

            page = await browser.newPage();
            await page.setViewport({ width: 1280, height: 800 });

            // 1. Start URL
            // UserJourney table stores steps. Where is the start URL? 
            // Usually step 0 is "Navigate to..." or we have a base URL.
            // Let's look at steps.
            const steps = journey.steps || [];
            if (steps.length === 0) throw { custom: true, status: 'error', reason: 'Empty Journey' };

            // Find Start
            const startStep = steps.find(s => s.action === 'navigate');
            if (!startStep) throw { custom: true, status: 'error', reason: 'No Navigation Start Step' };

            logger.info(`Journey [${journey.name}]: Starting at ${startStep.value}`);
            await page.goto(startStep.value, { waitUntil: 'networkidle2' });

            // Cookie Handling (Site Level)
            await this.setupPage(page, options);

            // 2. Execute Steps
            for (let i = 0; i < steps.length; i++) {
                const step = steps[i];
                logger.info(`Journey Step ${i + 1}: ${step.action} -> ${step.selector || step.value || 'N/A'}`);

                try {
                    if (step.action === 'navigate') {
                        // Already done for step 0, but if it happens later:
                        if (i > 0) await page.goto(step.value, { waitUntil: 'networkidle2' });
                    }
                    else if (step.action === 'click') {
                        await page.waitForSelector(step.selector, { visible: true, timeout: 5000 });
                        await page.click(step.selector);
                        // Wait for reaction?
                        await new Promise(r => setTimeout(r, 1000));
                    }
                    else if (step.action === 'type') {
                        await page.waitForSelector(step.selector, { visible: true });
                        await page.type(step.selector, step.value);
                    }
                    else if (step.action === 'wait') {
                        await new Promise(r => setTimeout(r, parseInt(step.value) || 1000));
                    }
                    else if (step.action === 'scan') {
                        // Explicit scan requested at this state
                        logger.info(`Journey Step ${i + 1}: Running Snapshot Scan...`);
                        // Inject Axe
                        await page.evaluate(axeSource);
                        const results = await page.evaluate(async (cfg) => await axe.run(document, cfg), AXE_CONFIG);
                        const issues = this.processResults(results);

                        // Tag issues with Step ID
                        issues.forEach(issue => issue.context = `[Step ${i + 1}] ${issue.context}`);
                        aggregatedIssues.push(...issues);
                    }
                } catch (stepErr) {
                    logger.error(`Journey Step Failed: ${stepErr.message}`);
                    // Continue or Abort? Abort provides clearer fail signal.
                    throw { custom: true, status: 'error', reason: `Step ${i + 1} Failed: ${stepErr.message}` };
                }
            }

            // Implicit Final Scan if no explicit scans occurred?
            if (aggregatedIssues.length === 0) {
                logger.info("Journey: No explicit scan steps. Running final state scan.");
                await page.evaluate(axeSource);
                const results = await page.evaluate(async (cfg) => await axe.run(document, cfg), AXE_CONFIG);
                aggregatedIssues.push(...this.processResults(results));
            }

            if (!options.browser) await browser.close();
            else await page.close();

            // Dedup Aggregated Issues?
            // Simple dedup by code + selector
            const uniqueIssues = [];
            const seen = new Set();
            aggregatedIssues.forEach(issue => {
                const k = `${issue.code}|${issue.selector}`;
                if (!seen.has(k)) {
                    seen.add(k);
                    uniqueIssues.push(issue);
                }
            });

            return uniqueIssues;

        } catch (error) {
            try {
                if (page) await page.close();
                if (browser && !options.browser) await browser.close();
            } catch (e) { }
            throw error;
        }
    }

    async scanWithJsdom(url, options = {}) {
        try {
            if (options.scanLog) options.scanLog.push(`Starting JSDOM scan for ${url}...`);
            const resp = await axios.get(url, { timeout: 30000 });
            const source = resp.data;

            // JSDOM
            if (options.scanLog) options.scanLog.push(`JSDOM parsing page source...`);
            const dom = new JSDOM(source, { runScripts: 'dangerously', resources: 'usable' });

            // Axe requires window, document, Node, and Element to be global in Node environments
            // to satisfy its environment checks.
            global.window = dom.window;
            global.document = dom.window.document;
            global.Node = dom.window.Node;
            global.Element = dom.window.Element;

            // Allow JSDOM to process (scripts etc)
            // ...

            // FIX: Re-require axe-core to pick up the new globals (window, document, etc)
            // This is necessary because axe-core captures the environment on first require.
            delete require.cache[require.resolve('axe-core')];
            const axeCoreInstance = require('axe-core');

            // Configure Axe for JSDOM
            const jsdomConfig = { ...AXE_CONFIG };
            jsdomConfig.rules['color-contrast'] = { enabled: false };

            if (options.scanLog) options.scanLog.push(`Running Axe Analysis inside JSDOM...`);
            let results;
            try {
                results = await axeCoreInstance.run(dom.window.document, jsdomConfig);
            } finally {
                // Cleanup globals to avoid side effects in other parts of the worker
                delete global.window;
                delete global.document;
                delete global.Node;
                delete global.Element;

                // Cleanup axe-core from cache to avoid polluting future requires
                delete require.cache[require.resolve('axe-core')];
            }

            logger.info(`JSDOM Scan finished. Found ${results.violations.length} violations.`);
            if (options.scanLog) options.scanLog.push(`JSDOM Scan finished. Complete.`);

            // Cleanup
            dom.window.close();

            return this.processResults(results, [], [], []);

        } catch (error) {
            logger.error(`JSDOM Scan Failed: ${error.message}`);
            if (options.scanLog) options.scanLog.push(`ERROR: JSDOM Scan Failed: ${error.message}`);
            throw { custom: true, status: 'error', reason: `JSDOM Failed: ${error.message}` };
        }
    }

    processResults(axeResults, pageHeuristics = [], interactionIssues = [], dynamicIssues = []) {
        const issues = [];

        // 1. Axe Violations
        if (axeResults && axeResults.violations) {
            axeResults.violations.forEach(v => {
                v.nodes.forEach(node => {
                    issues.push({
                        code: v.id,
                        type: 'error',
                        message: v.help + " (" + v.helpUrl + ")",
                        context: node.html,
                        selector: node.target.join(', '),
                        wcag: v.tags.join(','),
                        source_type: 'axe'
                    });
                });
            });
        }

        // 2. Heuristics
        const heuristics = [...pageHeuristics, ...interactionIssues, ...dynamicIssues];

        // Dedup Heuristics?
        // Sometimes static and dynamic find same element.
        // We'll trust the list for now.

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

        // Dedup final list (optional but proper)
        // ...

        return issues;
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
                const detected = await CookieDetector.detect(page);
                if (detected) {
                    logger.info(`Auto-Detected: ${detected.platform}`);
                    await options.onCookieDetected(detected.platform, detected.selector);
                    await page.addStyleTag({ content: hidePatterns });
                    return;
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
            // [Included interaction-observer.js logic would normally specific here]
            // For now, assume this is handled by loading the external file or string
            // We'll skip implementation details here to keep it short.
        };
        // In real impl, we readFileSync the observer JS and evaluate it.
        const observerPath = path.resolve(__dirname, 'client-side/interaction-observer.js');
        if (fs.existsSync(observerPath)) {
            const scriptContent = fs.readFileSync(observerPath, 'utf8');
            await page.evaluate(scriptContent);
        }
    }
}

module.exports = new Scanner();
