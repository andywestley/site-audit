/**
 * @file BrowserManager.js
 * @description Manages the lifecycle of Puppeteer browser and page instances, including configuration and cleanup.
 * @author Site Audit
 * @addtogroup Worker_Managers
 */
const puppeteer = require('puppeteer');
const fs = require('fs');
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
        const launchOptions = {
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
        };

        // System Chrome / Chromium auto-discovery if installed
        const candidatePaths = [
            process.env.PUPPETEER_EXECUTABLE_PATH,
            '/usr/bin/google-chrome-stable',
            '/usr/bin/google-chrome',
            '/usr/bin/chromium-browser',
            '/usr/bin/chromium',
            '/opt/google/chrome/chrome'
        ];
        for (const cPath of candidatePaths) {
            if (cPath && fs.existsSync(cPath)) {
                launchOptions.executablePath = cPath;
                log(`Using system Chrome executable: ${cPath}`);
                break;
            }
        }

        const browser = await puppeteer.launch(launchOptions);

        try {
            const pid = browser.process() ? browser.process().pid : 'Unknown';
            log(`Puppeteer Browser Launched (PID: ${pid})`);
        } catch (e) { }

        return browser;
    }

    /**
     * Creates and configures a new page (Device scaling, Emulation, Headers, Cookies, Authentication).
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

        // Auth credentials resolution
        const username = options.authUsername || options.username;
        const password = options.authPassword || options.password;
        const authType = options.authType || (username && password ? 'basic' : 'none');

        let headers = options.headers ? { ...options.headers } : {};

        // HTTP Authentication (Basic / Digest)
        if (username && password) {
            try {
                await page.authenticate({ username, password });
            } catch (e) {
                logger.warn(`Failed to set page.authenticate: ${e.message}`);
            }

            if (authType === 'basic' && !headers['Authorization']) {
                headers['Authorization'] = 'Basic ' + Buffer.from(`${username}:${password}`).toString('base64');
            }
        }

        // Auth & Custom Headers
        if (Object.keys(headers).length > 0) {
            try {
                await page.setExtraHTTPHeaders(headers);
            } catch (e) {
                logger.warn(`Failed to set headers: ${e.message}`);
            }
        }

        // Cookie Injection
        if (options.cookies && Array.isArray(options.cookies) && options.cookies.length > 0) {
            try {
                await page.setCookie(...options.cookies);
            } catch (e) {
                logger.warn(`Failed to inject cookies: ${e.message}`);
            }
        }

        return page;
    }

    /**
     * Performs form-based authentication on the target site and returns extracted session cookies.
     */
    static async performFormLogin(browser, options = {}) {
        const username = options.authUsername || options.username;
        const password = options.authPassword || options.password;
        if (!username || !password) return [];

        let loginUrl = options.authLoginUrl;
        if (!loginUrl && options.baseUrl) {
            loginUrl = options.baseUrl.replace(/\/+$/, '') + '/login';
        }
        if (!loginUrl && options.url) {
            try {
                const u = new URL(options.url);
                loginUrl = `${u.origin}/login`;
            } catch (e) {}
        }
        if (!loginUrl) return [];

        logger.info(`[BrowserManager] Attempting form login at: ${loginUrl}`);
        let page = null;
        try {
            page = await browser.newPage();
            await page.setUserAgent('AccessibilityAnalyser/3.0 (AuthWorker)');
            if (options.headers) {
                try { await page.setExtraHTTPHeaders(options.headers); } catch(e){}
            }

            await page.goto(loginUrl, { waitUntil: 'networkidle2', timeout: 30000 });

            // 1. Locate username / email field
            const userSelectors = options.authUserSelector 
                ? [options.authUserSelector]
                : ['input[type="email"]', 'input[name="username"]', 'input[name="email"]', 'input[name="user"]', 'input[name="login"]', '#username', '#email', 'input[type="text"]'];
            
            let userEl = null;
            for (const sel of userSelectors) {
                userEl = await page.$(sel);
                if (userEl) break;
            }

            // 2. Locate password field
            const passSelectors = options.authPassSelector
                ? [options.authPassSelector]
                : ['input[type="password"]', 'input[name="password"]', 'input[name="pass"]', '#password'];
            
            let passEl = null;
            for (const sel of passSelectors) {
                passEl = await page.$(sel);
                if (passEl) break;
            }

            if (!userEl || !passEl) {
                logger.warn(`[BrowserManager] Form login fields not found on ${loginUrl}`);
                return [];
            }

            await userEl.click({ clickCount: 3 });
            await userEl.type(username);
            await passEl.click({ clickCount: 3 });
            await passEl.type(password);

            // 3. Submit
            const submitSelectors = options.authSubmitSelector
                ? [options.authSubmitSelector]
                : ['button[type="submit"]', 'input[type="submit"]', 'form button', 'button.btn-primary', 'button.login-btn'];

            let submitEl = null;
            for (const sel of submitSelectors) {
                submitEl = await page.$(sel);
                if (submitEl) break;
            }

            if (submitEl) {
                await Promise.all([
                    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 20000 }).catch(() => {}),
                    submitEl.click()
                ]);
            } else {
                await Promise.all([
                    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 20000 }).catch(() => {}),
                    passEl.press('Enter')
                ]);
            }

            const cookies = await page.cookies();
            logger.info(`[BrowserManager] Form login completed. Retrieved ${cookies.length} session cookies.`);
            return cookies;
        } catch (err) {
            logger.error(`[BrowserManager] Form login failed on ${loginUrl}: ${err.message}`);
            return [];
        } finally {
            if (page) {
                try { await page.close(); } catch(e){}
            }
        }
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
