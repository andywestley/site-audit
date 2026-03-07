/**
 * @file scanner.js
 * @description Orchestrates the multi-engine scanning process (Puppeteer, Axe, JSDOM).
 * @author FourCore
 */

const fs = require('fs');
const path = require('path');
const Logger = require('../Logger');
const logger = new Logger();

// Managers
const BrowserManager = require('./managers/BrowserManager');
const ConsentManager = require('./managers/ConsentManager');

// Engines
const Crawler = require('./engines/Crawler');
const StaticScanner = require('./engines/StaticScanner');
const HeuristicsScanner = require('./engines/HeuristicsScanner');
const LighthouseScanner = require('./engines/LighthouseScanner');
const JourneyScanner = require('./engines/JourneyScanner');
const JsDomScanner = require('./engines/JsDomScanner');
const OpenGraphScanner = require('./OpenGraphScanner');

const VERSION = '3.1.2-DEBUG';

/**
 * Scanning Orchestration Engine
 */
class Scanner {
    constructor() {
    }

    /**
     * High-level scan method. Routes to Puppeteer with JSDOM fallback.
     * 
     * @async
     * @param {string} url - Target URL.
     * @param {Object} options - Scan configuration and hooks.
     * @returns {Promise<Array>} List of found issues.
     */
    async scan(url, options = {}) {
        try {
            const browserMode = options.browser ? 'Shared Browser' : 'Dedicated Browser';
            const startMsg = `[v${VERSION}] Starting scan for: ${url} [Mode: ${browserMode}]`;
            logger.info(startMsg);
            if (options.scanLog) options.scanLog.push(startMsg);

            return await this.scanWithPuppeteer(url, options);
        } catch (error) {
            // 1. Pass through custom errors immediately (e.g. 404, Blocked, Binary)
            if (error.custom) throw error;

            // 2. Check for known Puppeteer environment errors safe check
            const msg = error.message || '';
            const isEnvError = msg.includes('while loading shared libraries') ||
                msg.includes('Failed to launch the browser');

            if (isEnvError) {
                logger.error(`Puppeteer environment error. Falling back to JSDOM. Error: ${msg}`);
                if (options.scanLog) options.scanLog.push(`Puppeteer environment error. Falling back to JSDOM...`);
                return await JsDomScanner.run(url, options);
            }

            // For other unknown errors, try fallback anyway to maximize robustness.
            const errorType = error.name || 'UnknownError';
            const logMsg = `Puppeteer failed [${errorType}: ${msg}]. Retrying with JSDOM...`;
            logger.error(logMsg);
            if (error.stack) logger.debug(`Puppeteer Error Stack: ${error.stack}`);

            if (options.scanLog) options.scanLog.push(`Puppeteer scan failed (${errorType}). Retrying with JSDOM...`);
            return await JsDomScanner.run(url, options);
        }
    }

    async crawl(startUrl, options = {}) {
        return await Crawler.crawl(startUrl, options);
    }

    /**
     * Inner Puppeteer scan logic. Handles browser lifecycle and engine execution.
     * 
     * @async
     * @param {string} url
     * @param {Object} options
     * @returns {Promise<Array>}
     */
    async scanWithPuppeteer(url, options = {}) {
        const log = (msg) => {
            logger.info(`[v${VERSION}] [PuppeteerSetup] ${msg}`);
            if (options.scanLog) options.scanLog.push(msg);
        };

        let browser;
        let page;
        let timeoutHandle;

        try {
            // Set a hard 120s timeout for this entire block
            const timeoutPromise = new Promise((_, reject) => {
                timeoutHandle = setTimeout(() => reject(new Error('Global Scan Timeout (120s)')), 120000);
            });

            const workPromise = (async () => {
                log("Phase 1: Launching/Acquiring Browser...");
                browser = await BrowserManager.launch(options);
                log("Phase 2: Creating New Page...");
                page = await BrowserManager.createPage(browser, options);
                log("Phase 3: Page Created Successfully.");

                // --- NAVIGATION ---
                log("Phase 4: Navigating to target URL...");
                // Note: the individual goto already has its own 30s timeout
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
                await ConsentManager.setupPage(page, options);

                // --- INTERACTIVITY CHECK (Passive) ---
                const interactionLogs = [];
                if (!options.forcePassive) {
                    if (options.scanLog) options.scanLog.push(`Injecting interaction observers...`);
                    await HeuristicsScanner.setupInteractionObserver(page, interactionLogs);

                    // --- ACTIVE INTERACTIVITY WORKOUT (Exploratory) ---
                    if (options.scanLog) options.scanLog.push(`Performing active interactivity workout (exploratory)...`);
                    try {
                        await new Promise(r => setTimeout(r, 1000));

                        // 1. Tabbing Phase (Keyboard Traps)
                        for (let i = 0; i < 10; i++) {
                            await page.keyboard.press('Tab');
                            await new Promise(r => setTimeout(r, 150));
                        }

                        // 2. Interaction Phase (Silent Updates, State Mismatches)
                        // Find elements that look like interactive controls but aren't navigation links
                        const interactors = await page.evaluate(() => {
                            const btns = Array.from(document.querySelectorAll('button, [role="button"], .btn, .button')).slice(0, 10);
                            const inputs = Array.from(document.querySelectorAll('input:not([type="hidden"]), select, textarea')).slice(0, 5);

                            const getSel = (el) => {
                                if (el.id) return '#' + el.id;
                                if (el.tagName === 'INPUT' && el.name) return `input[name="${el.name}"]`;
                                return (el.className && typeof el.className === 'string' && el.className.trim()) ? '.' + el.className.trim().split(/\s+/)[0] : el.tagName.toLowerCase();
                            };

                            return [
                                ...btns.map(b => ({ selector: getSel(b), type: 'click' })),
                                ...inputs.map(i => ({ selector: getSel(i), type: 'type' }))
                            ];
                        });

                        for (const inter of interactors) {
                            try {
                                if (inter.type === 'click') {
                                    await page.click(inter.selector);
                                } else {
                                    await page.focus(inter.selector);
                                    await page.keyboard.type('Exploratory Test');
                                }
                                await new Promise(r => setTimeout(r, 600)); // slightly faster
                            } catch (e) { /* skip individual failed interactions */ }
                        }

                        // 3. Settling Phase (Motion, Vanishing Content)
                        // 4.5 seconds to ensure we catch 2.5s motion and 4s vanishing toasts
                        await new Promise(r => setTimeout(r, 4500));

                    } catch (workoutErr) {
                        logger.warn(`Interactivity workout failed: ${workoutErr.message}`);
                    }
                }

                // --- AXE SCAN ---
                const axeIssues = await StaticScanner.run(page, options);

                // --- HEURISTIC ANALYSIS (AI-Lite) ---
                const heuristicIssues = await HeuristicsScanner.run(page, interactionLogs, options);

                // --- VISUAL CAPTURE ---
                if (options.pageId) {
                    await this.captureVisuals(page, options.pageId, options);
                }

                // --- QUALITY & PERFORMANCE (Lighthouse) ---
                let lighthouseIssues = [];
                if (options.includeBestPractices) {
                    if (options.scanLog) options.scanLog.push(`Running Lighthouse integration...`);
                    try {
                        lighthouseIssues = await LighthouseScanner.run(page, options);
                    } catch (lhErr) {
                        logger.warn(`Lighthouse failed: ${lhErr.message}`);
                    }
                }

                // --- METADATA SCAN (OG/Social) ---
                let metadataIssues = [];
                let metadataResult = { score: 0, data: {} };
                try {
                    if (options.scanLog) options.scanLog.push("Running Metadata engine...");
                    const html = await page.content();
                    metadataResult = await OpenGraphScanner.run(page, html, url);
                    metadataIssues = metadataResult.issues;

                    // Add Metric to issues for index.js extraction
                    metadataIssues.push({
                        code: 'METRIC_METADATA',
                        message: JSON.stringify({
                            score: metadataResult.score,
                            data: metadataResult.data
                        }),
                        type: 'info',
                        context: 'Metadata Metric Data',
                        selector: 'head',
                        wcag: 'best-practice',
                        source_type: 'metadata'
                    });
                } catch (metaErr) {
                    logger.warn(`Metadata scan failed: ${metaErr.message}`);
                }

                // --- MERGE RESULTS ---
                if (options.scanLog) options.scanLog.push(`Merging results... Scan Complete.`);
                return [...axeIssues, ...heuristicIssues, ...lighthouseIssues, ...metadataIssues];
            })();

            const finalIssues = await Promise.race([workPromise, timeoutPromise]);
            clearTimeout(timeoutHandle);

            await BrowserManager.close(browser, page, options);
            return finalIssues;

        } catch (error) {
            await BrowserManager.close(browser, page, options);
            throw error;
        }
    }

    /**
     * Capture desktop, mobile, and accessibility-specific (spacing) screenshots.
     * 
     * @async
     * @param {Page} page - Puppeteer page instance.
     * @param {number|string} pageId - Database ID of the page.
     * @param {Object} options
     */
    async captureVisuals(page, pageId, options = {}) {
        try {
            const dir = path.join(__dirname, '..', 'public', 'data', 'screenshots', 'pages', pageId.toString());
            if (!fs.existsSync(dir)) fs.mkdirSync(dir, { recursive: true });

            const log = (msg) => {
                logger.info(`[Visuals] ${msg}`);
                if (options.scanLog) options.scanLog.push(msg);
            };

            // 1. Desktop Screenshot
            await page.setViewport({ width: 1280, height: 1024 });
            await page.screenshot({ path: path.join(dir, 'desktop.webp'), type: 'webp', quality: 60 });
            log(`Desktop screenshot captured (1280px)`);

            // 2. Mobile Screenshot (Reflow)
            await page.setViewport({ width: 320, height: 800 });
            await page.screenshot({ path: path.join(dir, 'mobile.webp'), type: 'webp', quality: 60 });
            log(`Mobile screenshot captured (320px)`);

            // 3. Spacing Screenshot (WCAG 1.4.12)
            await page.setViewport({ width: 1280, height: 1024 }); // Back to desktop
            await page.addStyleTag({
                content: `
                * { line-height: 1.5 !important; }
                p { margin-bottom: 2em !important; }
                * { letter-spacing: 0.12em !important; }
                * { word-spacing: 0.16em !important; }
            `});
            await page.screenshot({ path: path.join(dir, 'spacing.webp'), type: 'webp', quality: 60 });
            log(`Text-spacing screenshot captured`);

        } catch (err) {
            logger.warn(`Visual capture failed for page ${pageId}: ${err.message}`);
            if (options.scanLog) options.scanLog.push(`Warning: Visual capture failed: ${err.message}`);
        }
    }

    async scanJourney(journey, options = {}) {
        let browser;
        let page;

        try {
            browser = await BrowserManager.launch(options);
            page = await BrowserManager.createPage(browser, options);

            const results = await JourneyScanner.run(page, journey, options);

            await BrowserManager.close(browser, page, options);
            return results;
        } catch (error) {
            await BrowserManager.close(browser, page, options);
            throw error;
        }
    }
}

module.exports = new Scanner();
