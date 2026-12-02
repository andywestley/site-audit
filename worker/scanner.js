/**
 * @file scanner.js
 * @description Orchestrates the multi-engine scanning process (Puppeteer, Axe, JSDOM).
 * @author Site Audit
 */

console.log("DEBUG: Top of scanner.js");
const fs = require('fs');
const path = require('path');
const Logger = require('../Logger');
const logger = new Logger();

// Managers
const BrowserManager = require('./managers/BrowserManager');
const ConsentManager = require('./managers/ConsentManager');
const ScreenshotManager = require('./managers/ScreenshotManager');

// Engines
const Crawler = require('./engines/Crawler');
const StaticScanner = require('./engines/StaticScanner');
const HeuristicsScanner = require('./engines/HeuristicsScanner');
const LighthouseScanner = require('./engines/LighthouseScanner');
const JourneyScanner = require('./engines/JourneyScanner');
const JsDomScanner = require('./engines/JsDomScanner');
const OpenGraphScanner = require('./OpenGraphScanner');
const PageHeuristics = require('./heuristics/PageHeuristics');
const ContentScanner = require('./engines/ContentScanner');
const ValuesScanner = require('./engines/ValuesScanner');
const NeurodivergenceHeuristics = require('./heuristics/NeurodivergenceHeuristics');
const CogaScanner = require('./engines/CogaScanner');
const UxScanner = require('./engines/UxScanner');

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
        options._scanStartTime = Date.now();
        options._currentEngine = 'System';
        
        if (options.scanLog && Array.isArray(options.scanLog) && !options.scanLog._patched) {
            const originalPush = options.scanLog.push.bind(options.scanLog);
            options.scanLog.push = function(...args) {
                if (!args[0] || typeof args[0] !== 'string') return originalPush(...args);
                let msg = args[0];

                const hasTime = /^\[\d+\.\d+s\]/.test(msg);
                const hasEngine = hasTime ? /^\[\d+\.\d+s\] \[[a-zA-Z0-9\s/.-]+\]/.test(msg) : /^\[[a-zA-Z0-9\s/.-]+\]/.test(msg);
                const elapsed = ((Date.now() - options._scanStartTime) / 1000).toFixed(2);
                
                let finalMsg = msg;
                if (!hasEngine && options._currentEngine) {
                    finalMsg = `[${options._currentEngine}] ${finalMsg}`;
                }
                if (!hasTime) {
                    finalMsg = `[${elapsed}s] ${finalMsg}`;
                }
                return originalPush(finalMsg);
            };
            options.scanLog._patched = true;
        }

        const logPush = (msg) => {
            if (options.scanLog) options.scanLog.push(msg);
        };
        
        try {
            const browserMode = options.browser ? 'Shared Browser' : 'Dedicated Browser';
            const startMsg = `[v${VERSION}] Starting scan for: ${url} [Mode: ${browserMode}]`;
            logger.info(startMsg);
            logPush(startMsg);

            return await this.scanWithPuppeteer(url, options);
        } catch (error) {
            // 1. Pass through custom errors immediately (e.g. 404, Blocked, Binary)
            if (error.custom) throw error;

            options._isFallbackScan = true;
            options._fallbackReason = error.message || 'UnknownError';

            // 2. Check for known Puppeteer environment errors safe check
            const msg = error.message || '';
            const isEnvError = msg.includes('while loading shared libraries') ||
                msg.includes('Failed to launch the browser');

            if (isEnvError) {
                logger.error(`Puppeteer environment error. Falling back to JSDOM. Error: ${msg}`);
                if (options.scanLog) {
                    const elapsed = ((Date.now() - (options._scanStartTime || Date.now())) / 1000).toFixed(2);
                    options.scanLog.push(`[${elapsed}s] [WARNING: DEGRADED SCAN] Puppeteer environment error (${msg}). Retrying with JSDOM...`);
                }
                return await JsDomScanner.run(url, options);
            }

            // For other unknown errors, try fallback anyway to maximize robustness.
            const errorType = error.name || 'UnknownError';
            const logMsg = `Puppeteer failed [${errorType}: ${msg}]. Retrying with JSDOM...`;
            logger.error(logMsg);
            if (error.stack) logger.debug(`Puppeteer Error Stack: ${error.stack}`);

            if (options.scanLog) {
                const elapsed = ((Date.now() - (options._scanStartTime || Date.now())) / 1000).toFixed(2);
                options.scanLog.push(`[${elapsed}s] [WARNING: DEGRADED SCAN] Puppeteer scan failed (${errorType}: ${msg}). Retrying with JSDOM...`);
            }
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
            logger.info(`[v${VERSION}] [${options._currentEngine || 'PuppeteerSetup'}] ${msg}`);
            if (options.scanLog) options.scanLog.push(msg);
        };

        let browser;
        let page;
        let timeoutHandle;

        try {
            // Set a hard 180s timeout for this entire block (providing headroom for heavy SPA/Lighthouse scans)
            const timeoutPromise = new Promise((_, reject) => {
                timeoutHandle = setTimeout(() => reject(new Error('Global Scan Timeout (180s)')), 180000);
            });

            const workPromise = (async () => {
                options._currentEngine = 'BrowserManager';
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
                    if (options.scanLog) {
                        const elapsed = ((Date.now() - (options._scanStartTime || Date.now())) / 1000).toFixed(2);
                        options.scanLog.push(`[${elapsed}s] ERROR: No Response from Page`);
                    }
                    throw { custom: true, status: 'error', reason: 'No Response from Page' };
                }

                // Wait for web fonts to load to prevent layout shifts and missing text in screenshots
                try {
                    await page.evaluate(() => document.fonts.ready);
                } catch (fontErr) {
                    logger.warn(`Font load wait failed or timed out: ${fontErr.message}`);
                }

                const status = response.status();
                const headers = response.headers();
                let contentType = headers['content-type'] || '';

                // Fallback: If Content-Type header is missing/empty (e.g. 304 Not Modified, cached profile, or proxy stripping),
                // inspect the actual DOM document type.
                if (!contentType) {
                    try {
                        const domContentType = await page.evaluate(() => document.contentType || (document.documentElement ? 'text/html' : ''));
                        if (domContentType) {
                            contentType = domContentType;
                        }
                    } catch (domErr) {
                        logger.warn(`Failed to inspect DOM contentType: ${domErr.message}`);
                    }
                }

                logger.info(`Page loaded. Status: ${status}, Type: ${contentType}`);

                // 1. Check Status Code
                if (status >= 400) {
                    throw { custom: true, status: 'error', code: status, reason: `HTTP Error ${status}` };
                }

                // 1b. Check for Auth Redirects to Login
                const isAuthConfigured = options.authType === 'form' || !!options.authUsername;
                if (isAuthConfigured) {
                    const finalUrl = page.url();
                    try {
                        const requestedUrlObj = new URL(url);
                        const finalUrlObj = new URL(finalUrl);
                        const isLoginPageTarget = options.authLoginUrl && (
                            url === options.authLoginUrl || 
                            url.replace(/\/+$/, '') === options.authLoginUrl.replace(/\/+$/, '')
                        );

                        if (!isLoginPageTarget) {
                            const redirectedToExplicitLogin = options.authLoginUrl && (
                                finalUrl.replace(/\/+$/, '') === options.authLoginUrl.replace(/\/+$/, '') ||
                                finalUrlObj.pathname.replace(/\/+$/, '') === new URL(options.authLoginUrl, url).pathname.replace(/\/+$/, '')
                            );

                            const redirectedToLoginPath = /\/(login|signin|sign-in|auth|users?\/login|wp-login\.php)(\/|$|\?)/i.test(finalUrlObj.pathname) &&
                                !/\/(login|signin|sign-in|auth|users?\/login|wp-login\.php)(\/|$|\?)/i.test(requestedUrlObj.pathname);

                            const isDeepToRootRedirect = requestedUrlObj.pathname.length > 1 && (finalUrlObj.pathname === '/' || finalUrlObj.pathname === '');
                            let hasLoginForm = false;
                            if (redirectedToExplicitLogin || redirectedToLoginPath || isDeepToRootRedirect) {
                                hasLoginForm = await page.evaluate(() => {
                                    const passInput = document.querySelector('input[type="password"]');
                                    if (!passInput) return false;
                                    const style = window.getComputedStyle(passInput);
                                    return style.display !== 'none' && style.visibility !== 'hidden';
                                }).catch(() => false);
                            }

                            if (redirectedToExplicitLogin || redirectedToLoginPath || (isDeepToRootRedirect && hasLoginForm)) {
                                logger.warn(`Auth redirect detected: ${url} redirected to login screen at ${finalUrl}`);
                                if (options.scanLog) {
                                    const elapsed = ((Date.now() - (options._scanStartTime || Date.now())) / 1000).toFixed(2);
                                    options.scanLog.push(`[${elapsed}s] ERROR: Redirected to login page (${finalUrl}). Authentication lost, rejected, or required.`);
                                }
                                throw {
                                    custom: true,
                                    status: 'error',
                                    code: 401,
                                    reason: `Redirected to login page (${finalUrl}). Authentication lost or rejected.`
                                };
                            }
                        }
                    } catch (urlCheckErr) {
                        if (urlCheckErr.custom) throw urlCheckErr;
                        logger.warn(`Failed to parse URL for redirect detection: ${urlCheckErr.message}`);
                    }
                }

                // 2. Check Content Type (Binary Filter)
                const isHtml = status === 304 || contentType.includes('text/html') || contentType.includes('application/xhtml');
                if (!isHtml) {
                    logger.warn(`Skipping non-HTML content: ${contentType}`);
                    throw { custom: true, status: 'excluded', code: status || 0, reason: `Non-HTML Content (${contentType})` };
                }

                // --- COOKIE & MODAL HANDLING ---
                options._currentEngine = 'ConsentManager';
                await ConsentManager.setupPage(page, options);

                // --- INTERACTIVITY CHECK (Passive) ---
                options._currentEngine = 'Interaction Workout';
                const interactionLogs = [];
                const needsWorkout = !options.forcePassive && (options.engines?.heuristics !== false || options.engines?.static !== false);

                let midScanVisualIssues = [];
                
                if (needsWorkout) {
                    if (options.scanLog) {
                        options.scanLog.push(`Injecting interaction observers...`);
                    }
                    await HeuristicsScanner.setupInteractionObserver(page, interactionLogs);

                    // --- ACTIVE INTERACTIVITY WORKOUT (Exploratory with 15s hard ceiling) ---
                    if (options.scanLog) {
                        options.scanLog.push(`Performing active interactivity workout (exploratory)...`);
                    }
                    try {
                        let workoutAborted = false;
                        const workoutTimeout = new Promise((resolve) => setTimeout(() => {
                            workoutAborted = true;
                            resolve();
                        }, 15000));

                        const workoutWork = (async () => {
                            await new Promise(r => setTimeout(r, 600));

                            // 1. Tabbing Phase (Keyboard Traps)
                            for (let i = 0; i < 20; i++) {
                                if (page.isClosed() || workoutAborted) break;
                                await page.keyboard.press('Tab');
                                await new Promise(r => setTimeout(r, 50));
                            }

                            if (page.isClosed() || workoutAborted) return;

                            // 2. Smart Interaction Phase (Safe State Mutators)
                            const interactors = await page.evaluate(() => {
                                const nonClickableTags = new Set(['MAIN', 'BODY', 'HEADER', 'FOOTER', 'NAV', 'SECTION', 'ARTICLE', 'ASIDE', 'DIALOG', 'HTML', 'SVG', 'PATH']);
                                const isDestructiveOrAuthLogout = (el) => {
                                    const text = ((el.innerText || '') + ' ' + (el.getAttribute('aria-label') || '') + ' ' + (el.getAttribute('title') || '')).trim().toLowerCase();
                                    if (/\b(log\s*out|sign\s*out|logout|signout|disconnect)\b/i.test(text)) return true;
                                    if (el.matches('a[href], [data-href]')) {
                                        const h = (el.getAttribute('href') || el.getAttribute('data-href') || '').toLowerCase();
                                        if (h && !h.startsWith('#') && !h.startsWith('javascript:')) return true; // Navigating away
                                        if (/logout|sign-out|signout|log-out|exit/i.test(h)) return true;
                                    }
                                    return false;
                                };

                                const safeSelectors = [
                                    '[aria-expanded]', '[aria-controls]', '[data-bs-toggle]', '[data-toggle]',
                                    '[role="tab"]', '[role="switch"]', '[role="menuitem"]',
                                    '.dropdown-toggle', '.accordion-button', 'summary'
                                ].join(',');

                                const isCookieOrCmp = (el) => {
                                    return !!(el.closest && el.closest('#stcm-wrapper, #stcm-banner, #stcm-modal, #stcm-icon, #stcm-backdrop, #silktide-wrapper, #silktide-modal, #silktide-cookie-icon, #CybotCookiebotDialog, #CybotCookiebotDialogBodyUnderlay, [aria-label*="cookie" i], [id*="cookie" i], [class*="cookie" i], [id*="stcm" i], [class*="stcm" i]'));
                                };

                                let safeEls = Array.from(document.querySelectorAll(safeSelectors)).filter(el => {
                                    if (nonClickableTags.has(el.tagName)) return false;
                                    if (el.getAttribute('tabindex') === '-1') return false;
                                    if (isDestructiveOrAuthLogout(el)) return false;
                                    if (isCookieOrCmp(el)) return false;
                                    return true;
                                });

                                // Generic buttons/links/interactive but filter out destructives and navigations
                                let genericBtns = Array.from(document.querySelectorAll('button:not([type="submit"]), [role="button"]')).filter(el => {
                                    if (nonClickableTags.has(el.tagName)) return false;
                                    if (el.getAttribute('tabindex') === '-1') return false;
                                    if (el.closest('form')) return false; // Avoid submitting anything
                                    // Avoid media/lightbox modal openers that replace history or destroy execution contexts
                                    if (el.matches('[data-media-modal], [data-modal-opener], modal-opener, .product-media-modal__toggle, [aria-haspopup="dialog"]')) return false;
                                    if (isDestructiveOrAuthLogout(el)) return false;
                                    if (isCookieOrCmp(el)) return false;
                                    return true;
                                });

                                let mainBtns = genericBtns.filter(el => el.closest('main') || el.closest('#main-content') || el.closest('.container'));
                                let otherBtns = genericBtns.filter(el => !mainBtns.includes(el));

                                let allBtns = [...new Set([...safeEls, ...mainBtns, ...otherBtns])].slice(0, 15);
                                let inputs = Array.from(document.querySelectorAll('input:not([type="hidden"]):not([type="submit"]):not([type="password"]), select, textarea')).filter(inp => !inp.closest('form')).slice(0, 3);

                                const results = [];
                                allBtns.forEach((b, i) => {
                                    b.setAttribute('data-fc-interact', `click-${i}`);
                                    results.push({ selector: `[data-fc-interact="click-${i}"]`, type: 'click' });
                                });
                                inputs.forEach((inp, i) => {
                                    inp.setAttribute('data-fc-interact', `type-${i}`);
                                    results.push({ selector: `[data-fc-interact="type-${i}"]`, type: 'type' });
                                });

                                return results;
                            });

                            for (const inter of interactors) {
                                if (page.isClosed() || workoutAborted) break;
                                try {
                                    if (inter.type === 'click') {
                                        await page.$eval(inter.selector, el => el.scrollIntoView({ block: 'center' })).catch(() => {});
                                        await new Promise(r => setTimeout(r, 60));
                                        if (workoutAborted || page.isClosed()) break;
                                        await page.click(inter.selector, { delay: 20 });
                                        if (workoutAborted || page.isClosed()) break;
                                        const vIssues = await PageHeuristics.checkVisualHeuristics(page, 0).catch(() => []);
                                        if (vIssues && vIssues.length > 0) midScanVisualIssues.push(...vIssues);
                                    } else {
                                        await page.focus(inter.selector).catch(() => {});
                                        if (workoutAborted || page.isClosed()) break;
                                        await page.keyboard.type('Test').catch(() => {});
                                    }
                                    await new Promise(r => setTimeout(r, 200));
                                } catch (e) { /* skip individual failed interactions */ }
                            }

                            if (page.isClosed() || workoutAborted) return;

                            // 3. Settling Phase (Motion, Vanishing Content)
                            const baseSettling = 3000;
                            const addedDelay = (options.scanDelay || 0) * 1000;
                            await new Promise(r => setTimeout(r, baseSettling + addedDelay));
                        })();

                        await Promise.race([workoutWork, workoutTimeout]);
                    } catch (workoutErr) {
                        logger.warn(`Interactivity workout failed: ${workoutErr.message}`);
                    }
                    if (options.scanLog) {
                        options.scanLog.push(`Interactivity workout complete.`);
                    }

                    // Verify page did not navigate away during interactivity testing
                    try {
                        const currentUrl = page.url();
                        const currentPath = new URL(currentUrl).pathname;
                        const expectedPath = new URL(url).pathname;
                        if (currentPath !== expectedPath && !currentPath.startsWith(expectedPath.replace(/\/+$/, '') + '/')) {
                            logger.warn(`Interactivity workout caused navigation to ${currentUrl}. Restoring target URL: ${url}`);
                            await page.goto(url, { waitUntil: 'networkidle2', timeout: 15000 });
                        }
                    } catch (navCheckErr) {
                        logger.warn(`Failed to verify or restore URL after workout: ${navCheckErr.message}`);
                    }
                }

                // --- DOM & ANIMATION NORMALIZATION ---
                // Trigger natural IntersectionObservers, lazy loaders, and complete transitions universally
                try {
                    const normPromise = page.evaluate(async () => {
                        // 1. Universal CSS: Accelerate animations so scroll-in elements finish immediately
                        if (!document.getElementById('scanner-universal-motion-reset')) {
                            const style = document.createElement('style');
                            style.id = 'scanner-universal-motion-reset';
                            style.innerHTML = `
                                *, *::before, *::after {
                                    animation-duration: 0.001s !important;
                                    animation-delay: 0s !important;
                                    transition-duration: 0.001s !important;
                                    transition-delay: 0s !important;
                                }
                            `;
                            document.head.appendChild(style);
                        }

                        // 2. Universal Scroll Pass: triggers native IntersectionObserver and lazy-loading across all frameworks
                        await new Promise((resolve) => {
                            let totalHeight = 0;
                            const distance = 500;
                            let timer = null;
                            const safety = setTimeout(() => {
                                if (timer) clearInterval(timer);
                                resolve();
                            }, 3000);

                            timer = setInterval(() => {
                                try {
                                    const scrollHeight = document.body ? document.body.scrollHeight : 0;
                                    window.scrollBy(0, distance);
                                    totalHeight += distance;

                                    if (totalHeight >= scrollHeight || totalHeight > 15000) {
                                        clearTimeout(safety);
                                        clearInterval(timer);
                                        window.scrollTo(0, 0);
                                        resolve();
                                    }
                                } catch (e) {
                                    clearTimeout(safety);
                                    clearInterval(timer);
                                    resolve();
                                }
                            }, 25);
                        });
                    });

                    const normTimeout = new Promise((_, reject) => setTimeout(() => reject(new Error('DOM normalization timed out')), 5000));
                    await Promise.race([normPromise, normTimeout]);
                    await new Promise(r => setTimeout(r, 150));
                } catch (normErr) {
                    logger.warn(`DOM normalization failed: ${normErr.message}`);
                }

                // --- AXE SCAN (Static) ---
                options._currentEngine = 'Static Engine';
                let axeIssues = [];
                if (options.engines?.static !== false) {
                    try {
                        log("Analysis 1/6: Static accessibility (Axe Core)...");
                        axeIssues = await StaticScanner.run(page, options);
                        log(`Static accessibility Complete: Found ${axeIssues.length} violations.`);
                    } catch (axeErr) {
                        logger.error(`Static accessibility (Axe) failed: ${axeErr.message}`);
                        log(`Static accessibility (Axe) Failed: ${axeErr.message}`);
                    }
                } else {
                    log("Analysis 1/6: Static accessibility (Axe Core) skipped by configuration.");
                }

                options._currentEngine = 'Heuristics Engine';
                let heuristicIssues = [];
                if (options.engines?.heuristics !== false) {
                    try {
                        log("Analysis 2/6: Heuristic accessibility...");
                        heuristicIssues = await HeuristicsScanner.run(page, interactionLogs, options);
                        log(`Heuristic accessibility Complete: Found ${heuristicIssues.length} issues.`);

                        // Merge any issues caught intermittently during the click workout (e.g. modals that closed)
                        if (midScanVisualIssues && midScanVisualIssues.length > 0) {
                            heuristicIssues.push(...midScanVisualIssues);
                            // Deduplicate based on issue code and selector context
                            heuristicIssues = heuristicIssues.filter((v, i, a) => a.findIndex(t => t.code === v.code && t.selector === v.selector) === i);
                        }
                    } catch (heurErr) {
                        logger.warn(`Heuristic scan failed: ${heurErr.message}`);
                    }
                } else {
                    log("[Heuristics Engine] Analysis 2/6: Heuristic accessibility skipped by configuration.");
                }

                // --- NEURODIVERGENCE SCAN ---
                options._currentEngine = 'Neurodivergence Engine';
                let neuroIssues = [];
                if (options.includeNeurodivergence !== false && options.engines?.neurodivergence !== false) {
                    try {
                        log("Analysis 2b/6: Neurodivergent accessibility...");
                        const html = await page.content();
                        neuroIssues = await NeurodivergenceHeuristics.analyze(page, html);
                        log(`Neurodivergent accessibility Complete: Found ${neuroIssues.length} issues.`);
                    } catch (neuroErr) {
                        logger.warn(`Neurodivergent scan failed: ${neuroErr.message}`);
                    }
                } else {
                    log("Analysis 2b/6: Neurodivergent accessibility skipped by configuration.");
                }

                // --- COGA SCAN ---
                options._currentEngine = 'COGA Engine';
                let cogaIssues = [];
                if (options.engines?.coga !== false) {
                    try {
                        log("Analysis 2c/6: COGA Cognitive accessibility...");
                        cogaIssues = await CogaScanner.run(page, options);
                        log(`COGA Cognitive accessibility Complete: Found ${cogaIssues.length} issues.`);
                    } catch (cogaErr) {
                        logger.warn(`COGA scan failed: ${cogaErr.message}`);
                    }
                } else {
                    log("Analysis 2c/6: COGA Cognitive accessibility skipped by configuration.");
                }

                // --- VISUAL CAPTURE ---
                if (options.pageId) {
                    options._currentEngine = 'ScreenshotManager';
                    await this.captureVisuals(page, options.pageId, options);
                }

                // --- QUALITY & PERFORMANCE (Lighthouse) ---
                options._currentEngine = 'Lighthouse Engine';
                let lighthouseIssues = [];
                if (options.includeBestPractices && options.engines?.lighthouse !== false) {
                    log("Analysis 3/6: Lighthouse insights...");
                    try {
                        lighthouseIssues = await LighthouseScanner.run(page, options);
                        log(`Lighthouse insights Complete: Found ${lighthouseIssues.length} insights.`);
                    } catch (lhErr) {
                        log(`Lighthouse insights Failed: ${lhErr.message}`);
                        logger.warn(`Lighthouse failed: ${lhErr.message}`);
                    }
                } else {
                    log("Analysis 3/6: Lighthouse insights skipped by configuration.");
                }

                // --- METADATA SCAN (OG/Social) ---
                options._currentEngine = 'Metadata Engine';
                let metadataIssues = [];
                let metadataResult = { score: 0, data: {} };
                if (options.engines?.metadata !== false) {
                    try {
                        log("Analysis 4/6: Metadata and social insights...");
                        const html = await page.content();
                        metadataResult = await OpenGraphScanner.run(page, html, url);
                        metadataIssues = metadataResult.issues;
                        log(`Metadata and social insights Complete: Found ${metadataIssues.length} issues.`);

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
                } else {
                    log("Analysis 4/6: Metadata and social insights skipped by configuration.");
                }

                // --- CONTENT COMPLEXITY SCAN (WCAG 3.1) ---
                options._currentEngine = 'Content Engine';
                let contentIssues = [];
                let contentMetadata = null;
                if (options.engines?.content !== false) {
                    try {
                        log("Analysis 5/6: Content insights (NLP)...");
                        const html = await page.content();
                        const contentResult = await ContentScanner.run(page, url, { ...options, sourceHtml: html });
                        contentIssues = contentResult.issues;
                        contentMetadata = contentResult.metadata;
                        log(`Content insights Complete: Found ${contentIssues.length} insights.`);

                        if (contentMetadata) {
                            // Store the metadata so the outer processor can save it to the DB
                            metadataIssues.push({
                                code: 'METRIC_CONTENT_COMPLEXITY',
                                message: JSON.stringify(contentMetadata),
                                type: 'info',
                                context: 'Content Complexity Metrics',
                                selector: 'main',
                                wcag: 'wcag315',
                                source_type: 'content'
                            });
                        }
                    } catch (contentErr) {
                        logger.warn(`Content Complexity scan failed: ${contentErr.message}`);
                    }
                } else {
                    log("Analysis 5/6: Content insights (NLP) skipped by configuration.");
                }

                // --- VALUES ENGINE SCAN (7th Engine) ---
                options._currentEngine = 'Brand Resonance Engine';
                let valuesIssues = [];
                if (options.engines?.values !== false) {
                    try {
                        log("Analysis 6/7: Values / Brand adherence...");
                        const html = await page.content();
                        const valuesResult = await ValuesScanner.run(page, url, { ...options, sourceHtml: html });
                        valuesIssues = valuesResult.issues;
                        log(`Values insights Complete: Found ${valuesIssues.length} insights.`);

                        // Only push metric if valuesDictionary was actually present and scanned
                        if (valuesResult.metadata && valuesResult.metadata.values_metrics && options.valuesDictionary && Object.keys(options.valuesDictionary).length > 0) {
                            metadataIssues.push({
                                code: 'METRIC_VALUES_ADHERENCE',
                                message: valuesResult.metadata.values_metrics,
                                type: 'info',
                                context: 'Values Metric Data',
                                selector: 'main',
                                wcag: 'best-practice',
                                source_type: 'values'
                            });
                        }
                    } catch (valuesErr) {
                        logger.warn(`Values scan failed: ${valuesErr.message}`);
                    }
                } else {
                    log("Analysis 6/7: Values / Brand adherence skipped by configuration.");
                }

                // --- UX & USABILITY HEURISTICS SCAN ---
                options._currentEngine = 'UX Heuristics Engine';
                let uxIssues = [];
                if (options.engines?.ux !== false) {
                    try {
                        log("Analysis 7/8: UX & Usability Heuristics...");
                        uxIssues = await UxScanner.run(page, options);
                        log(`UX & Usability Complete: Found ${uxIssues.length} issues.`);
                    } catch (uxErr) {
                        logger.warn(`UX Heuristics scan failed: ${uxErr.message}`);
                    }
                } else {
                    log("Analysis 7/8: UX & Usability Heuristics skipped by configuration.");
                }

                // --- MERGE RESULTS ---
                options._currentEngine = 'System';
                if (options.scanLog) {
                    options.scanLog.push(`Merging results...Scan Complete.`);
                }
                return [...axeIssues, ...heuristicIssues, ...neuroIssues, ...cogaIssues, ...lighthouseIssues, ...metadataIssues, ...contentIssues, ...valuesIssues, ...uxIssues];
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
     * Delegates to ScreenshotManager.
     * 
     * @async
     * @param {Page} page - Puppeteer page instance.
     * @param {number|string} pageId - Database ID of the page.
     * @param {Object} options
     */
    async captureVisuals(page, pageId, options = {}) {
        return await ScreenshotManager.captureVisuals(page, pageId, options);
    }

    async scanJourney(journey, options = {}) {
        if (options.engines?.journey === false) {
            logger.info(`[v${VERSION}] [Journey] Skipping Journey analysis (Engine disabled by site configuration)`);
            return [];
        }
        let browser;
        let page;

        try {
            options._scanStartTime = Date.now();
            options._currentEngine = 'Journey Engine';
            const log = (msg) => {
                logger.info(`[v${VERSION}] [Journey Engine] ${msg}`);
                if (options.scanLog) {
                    options.scanLog.push(msg);
                }
            };

            log(`Analysis: Journey accessibility flow: ${journey.name || journey.id}`);
            browser = await BrowserManager.launch(options);
            page = await BrowserManager.createPage(browser, options);

            const results = await JourneyScanner.run(page, journey, options);

            log(`Journey accessibility Complete: Found ${results.length} issues during flow.`);
            await BrowserManager.close(browser, page, options);
            return results;
        } catch (error) {
            await BrowserManager.close(browser, page, options);
            throw error;
        }
    }
}

module.exports = new Scanner();
