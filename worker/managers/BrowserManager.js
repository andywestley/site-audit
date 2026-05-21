/**
 * @file BrowserManager.js
 * @description Manages the lifecycle of Puppeteer browser and page instances, including configuration and cleanup.
 * @author Site Audit
 * @addtogroup Worker_Managers
 */
const puppeteer = require('puppeteer');
const Logger = require('../../Logger');
const logger = new Logger();

class BrowserManager {
    /**
     * Initializes the browser instance.
     * Reuses the provided browser if `options.browser` is supplied.
     */
    static async launch(options = {}) {
        const log = (msg) => {
            logger.info(`[BrowserManager] ${msg}`);
            if (options.scanLog) options.scanLog.push(msg);
        };

        log("Attempting to acquire browser...");

        // Check if shared browser is provided AND still connected
        if (options.browser) {
            try {
                const isConnected = options.browser.isConnected();
                if (isConnected) {
                    log("Shared browser instance detected and CONNECTED.");
                    return options.browser;
                } else {
                    log("Shared browser instance detected but DISCONNECTED. Falling back to dedicated launch.");
                }
            } catch (e) {
                logger.error(`Error checking shared browser status: ${e.message}`);
                log(`Error checking shared browser status: ${e.message}`);
            }
        } else {
            log("No shared browser instance provided. Launching dedicated instance...");
        }

        log("Launching Puppeteer (headless: true)...");
        const browser = await puppeteer.launch({
            headless: true,
            args: [
                '--no-sandbox',
                '--disable-setuid-sandbox',
                '--disable-dev-shm-usage',
                '--remote-debugging-port=9222',
                '--disable-gpu',
                '--disable-software-rasterizer',
                '--disable-extensions'
            ]
        });

        try {
            const pid = browser.process() ? browser.process().pid : 'Unknown';
            log(`Puppeteer Browser Launched (PID: ${pid})`);
        } catch (e) { }

        return browser;
    }

    /**
     * Creates and configures a new page (Device scaling, Emulation, Headers, Cookies).
     */
    static async createPage(browser, options = {}) {
        const page = await browser.newPage();

        // Viewport & User Agent
        if (options.mobile) {
            await page.setViewport({ width: 375, height: 812, isMobile: true, hasTouch: true });
            await page.setUserAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 15_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.0 Mobile/15E148 Safari/604.1');
        } else {
            await page.setViewport({ width: 1280, height: 800 });
            await page.setUserAgent('AccessibilityAnalyser/3.0 (Puppeteer)');
        }

        // Auth Headers
        if (options.headers) {
            await page.setExtraHTTPHeaders(options.headers);
        }

        // HTTP Authentication
        if (options.username && options.password) {
            await page.authenticate({ username: options.username, password: options.password });
        }

        // Cookie Injection
        if (options.cookies && Array.isArray(options.cookies)) {
            await page.setCookie(...options.cookies);
        }

        return page;
    }

    /**
     * Safely closes the page and the browser (if not running in shared mode).
     */
    static async close(browser, page, options = {}) {
        try {
            if (page) await page.close();
            // Only keep it open if it IS the shared browser instance we were passed
            if (browser && browser !== options.browser) {
                await browser.close();
            }
        } catch (e) {
            // Safe ignore of cleanup errors
        }
    }
}

module.exports = BrowserManager;
