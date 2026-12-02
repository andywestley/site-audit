/**
 * @file Crawler.js
 * @description Web crawler engine for automated site discovery. Follows robots.txt and sitemap structures.
 * @author Site Audit
 * @addtogroup Worker_Engines
 */
const puppeteer = require('puppeteer');
const axios = require('axios');
const robotsParser = require('robots-parser');
const Logger = require('../../Logger');
const logger = new Logger();

class Crawler {
    /**
     * Crawls a domain starting at `startUrl` using a Breadth-First Search strategy.
     * Adheres to robots.txt and limits crawl based on `options.maxPages`.
     */
    static async crawl(startUrl, options = {}) {
        const discoveredUrls = new Set();
        const queue = [startUrl];
        const maxPages = options.maxPages || 100;
        const throttle = options.throttle || 2000;

        let excludedExtensions = [];
        if (options.excludedExtensions) {
            if (Array.isArray(options.excludedExtensions)) {
                excludedExtensions = options.excludedExtensions.map(e => String(e).trim().toLowerCase().replace(/^\./, '')).filter(Boolean);
            } else if (typeof options.excludedExtensions === 'string') {
                excludedExtensions = options.excludedExtensions.split(',').map(e => e.trim().toLowerCase().replace(/^\./, '')).filter(Boolean);
            }
        }

        const isExcludedUrl = (urlStr) => {
            if (!excludedExtensions || excludedExtensions.length === 0) return false;
            try {
                const parsed = new URL(urlStr);
                const pathname = parsed.pathname || '';
                const lastDot = pathname.lastIndexOf('.');
                if (lastDot !== -1 && lastDot < pathname.length - 1) {
                    const ext = pathname.substring(lastDot + 1).toLowerCase();
                    return excludedExtensions.includes(ext);
                }
            } catch (e) {}
            return false;
        };

        let runId = null;
        let db = null;
        if (options.siteId) {
            try {
                db = require('../database');
                await db.connect();
                runId = await db.startCrawlerRun(options.siteId);
            } catch (dbErr) {
                logger.error(`Crawler failed to start DB run tracking: ${dbErr.message}`);
            }
        }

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
        let isSharedBrowser = false;
        let page = null;
        const BrowserManager = require('../managers/BrowserManager');

        try {
            if (options.browser) {
                browser = options.browser;
                isSharedBrowser = true;
                logger.info("Crawler: Reusing shared browser instance.");
            } else {
                logger.info("Crawler: Launching dedicated browser instance...");
                browser = await BrowserManager.launch();
            }

            // Perform form login if configured
            if (options.authType === 'form' && options.authUsername && options.authPassword) {
                const authCookies = await BrowserManager.performFormLogin(browser, {
                    baseUrl: startUrl,
                    ...options
                });
                if (authCookies && authCookies.length > 0) {
                    options.cookies = authCookies;
                }
            }

            page = await BrowserManager.createPage(browser, options);

            let pagesCrawled = 0;
            while (queue.length > 0 && discoveredUrls.size < maxPages) {
                const url = queue.shift();
                if (discoveredUrls.has(url) || isExcludedUrl(url)) continue;

                // Robots check
                if (robots && !robots.isAllowed(url, 'AccessibilityAnalyser/3.0 (Crawler)')) {
                    logger.info(`Skipping blocked URL (robots.txt): ${url}`);
                    continue;
                }

                // Page Recycling Logic
                pagesCrawled++;
                if (pagesCrawled % 20 === 0) {
                    logger.info(`Crawler: Recycling page after ${pagesCrawled} URLs to maintain memory efficiency...`);
                    try {
                        await page.close();
                        page = await BrowserManager.createPage(browser, options);
                    } catch (pErr) {
                        logger.warn(`Failed to recycle page: ${pErr.message}. Attempting to continue with existing state.`);
                    }
                }

                logger.info(`Crawling: ${url}`);
                if (runId && db) {
                    try {
                        await db.updateCrawlerRunProgress(runId, url, discoveredUrls.size);
                    } catch (dbErr) {}
                }

                try {
                    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 15000 });
                    
                    const finalUrl = page.url();
                    try {
                        const finalUrlObj = new URL(finalUrl);
                        const requestedUrlObj = new URL(url);
                        const redirectedToLogin = /\/(login|signin|sign-in|auth|users?\/login|wp-login\.php)(\/|$|\?)/i.test(finalUrlObj.pathname) &&
                            !/\/(login|signin|sign-in|auth|users?\/login|wp-login\.php)(\/|$|\?)/i.test(requestedUrlObj.pathname);
                        if (redirectedToLogin) {
                            logger.warn(`Crawler: ${url} redirected to login screen (${finalUrl}). Skipping link extraction.`);
                            continue;
                        }
                    } catch (uErr) {}

                    discoveredUrls.add(url);

                    // Extract Links
                    const links = await page.evaluate(() => {
                        return Array.from(document.querySelectorAll('a[href]'))
                            .map(a => a.href)
                            .filter(href => href.startsWith('http'));
                    });

                    logger.info(`Found ${links.length} links on: ${url}`);

                    let queuedCount = 0;
                    links.forEach(link => {
                        try {
                            const linkUrl = new URL(link);
                            // Same domain check
                            if (linkUrl.hostname === allowedHost && !discoveredUrls.has(link)) {
                                // Filter out common static assets and junk query params if needed
                                const cleanLink = link.split('#')[0]; // Remove fragment
                                if (!isExcludedUrl(cleanLink) && !discoveredUrls.has(cleanLink) && !queue.includes(cleanLink)) {
                                    queue.push(cleanLink);
                                    queuedCount++;
                                }
                            }
                        } catch (e) { }
                    });

                    if (queuedCount > 0) {
                        logger.info(`Queued ${queuedCount} new URLs for discovery.`);
                    }

                    // Heartbeat callback prevents the worker from timing out during long crawls
                    if (options.heartbeatCallback) options.heartbeatCallback();

                    // Throttle
                    await new Promise(resolve => setTimeout(resolve, throttle));

                } catch (e) {
                    logger.warn(`Failed to crawl ${url}: ${e.message}`);
                }
            }

            if (runId && db) {
                try {
                    await db.finishCrawlerRun(runId, 'completed', discoveredUrls.size);
                } catch (dbErr) {}
            }

        } catch (error) {
            logger.error(`Crawler Error: ${error.message}`);
            if (runId && db) {
                try {
                    await db.finishCrawlerRun(runId, 'failed', discoveredUrls.size, error.message);
                } catch (dbErr) {}
            }
            throw error;
        } finally {
            if (page) {
                try {
                    await page.close();
                } catch (e) { }
            }
            if (browser && !isSharedBrowser) {
                logger.info("Crawler: Closing dedicated browser instance.");
                await browser.close();
            }
        }

        return Array.from(discoveredUrls);
    }
}

module.exports = Crawler;
