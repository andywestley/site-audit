/**
 * @file BrowserManager.js
 * @description Manages the lifecycle of Puppeteer browser and page instances, including configuration and cleanup.
 * @author Site Audit
 * @addtogroup Worker_Managers
 */
const puppeteer = require('puppeteer');
const fs = require('fs');
const path = require('path');
const Logger = require('../../Logger');
const logger = new Logger();

class BrowserManager {
    /**
     * Resolves the persistent profile directory for a given site ID.
     */
    static getProfileDir(siteId) {
        if (!siteId) return null;
        const profileDir = path.resolve(__dirname, '../../public/data/profiles/site_' + siteId);
        try {
            if (!fs.existsSync(profileDir)) {
                fs.mkdirSync(profileDir, { recursive: true });
            }
        } catch (e) {
            logger.warn(`Failed to create profile dir ${profileDir}: ${e.message}`);
        }
        return profileDir;
    }

    /**
     * Cleans up stale Chrome lock files left by previous aborted processes.
     */
    static cleanStaleLocks(profileDir) {
        if (!profileDir || !fs.existsSync(profileDir)) return;
        const lockFiles = ['SingletonLock', 'SingletonCookie', 'SingletonSocket'];
        for (const file of lockFiles) {
            const lockPath = path.join(profileDir, file);
            try {
                if (fs.existsSync(lockPath)) {
                    fs.unlinkSync(lockPath);
                }
            } catch (e) {}
        }
    }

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
                '--disable-gpu',
                '--disable-software-rasterizer',
                '--disable-extensions',
                '--disable-background-timer-throttling',
                '--disable-backgrounding-occluded-windows',
                '--disable-renderer-backgrounding'
            ]
        };

        let profileDir = options.userDataDir || null;
        if (!profileDir && options.siteId) {
            profileDir = BrowserManager.getProfileDir(options.siteId);
        }

        if (profileDir) {
            BrowserManager.cleanStaleLocks(profileDir);
            launchOptions.userDataDir = profileDir;
            log(`Using persistent Chrome profile: ${profileDir}`);
        }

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

        // Auto-dismiss unexpected alerts/confirms/prompts to prevent CDP deadlocks
        page.on('dialog', async (dialog) => {
            logger.info(`[BrowserManager] Auto-dismissing ${dialog.type()} dialog: "${dialog.message()}"`);
            try {
                await dialog.dismiss();
            } catch (e) {
                logger.warn(`Failed to dismiss dialog: ${e.message}`);
            }
        });

        // Disable HTTP caching to ensure audit scans always fetch live assets rather than stale profile disk cache
        try {
            await page.setCacheEnabled(false);
        } catch (cacheErr) {
            logger.warn(`Failed to disable page cache: ${cacheErr.message}`);
        }

        // Viewport & User Agent
        if (options.mobile) {
            await page.setViewport({ width: 375, height: 812, isMobile: true, hasTouch: true });
            await page.setUserAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 15_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.0 Mobile/15E148 Safari/604.1');
        } else {
            await page.setViewport({ width: 1280, height: 800 });
            await page.setUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36 AccessibilityAnalyser/3.0');
        }

        // Auth credentials resolution
        const username = options.authUsername || options.username;
        const password = options.authPassword || options.password;
        const authType = options.authType || ((options.authLoginUrl || options.authUserSelector) ? 'form' : (username && password ? 'basic' : 'none'));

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

        // LocalStorage Injection (for SPAs and web apps that persist auth state in localStorage)
        const storageData = options.localStorage || (options.cookies && options.cookies.localStorage);
        if (storageData && typeof storageData === 'object' && Object.keys(storageData).length > 0) {
            try {
                await page.evaluateOnNewDocument((stored) => {
                    for (const [k, v] of Object.entries(stored)) {
                        try { localStorage.setItem(k, v); } catch (e) {}
                    }
                }, storageData);
            } catch (e) {
                logger.warn(`Failed to inject localStorage: ${e.message}`);
            }
        }

        return page;
    }

    /**
     * Performs form-based authentication on the target site and returns extracted session cookies.
     */
    static async performFormLogin(browser, options = {}) {
        const log = (msg) => {
            logger.info(msg);
            if (options.scanLog && Array.isArray(options.scanLog)) {
                options.scanLog.push(msg);
            }
        };
        const logWarn = (msg) => {
            logger.warn(msg);
            if (options.scanLog && Array.isArray(options.scanLog)) {
                options.scanLog.push(msg);
            }
        };
        const logError = (msg) => {
            logger.error(msg);
            if (options.scanLog && Array.isArray(options.scanLog)) {
                options.scanLog.push(msg);
            }
        };

        const username = options.authUsername || options.username;
        const password = options.authPassword || options.password;
        if (!username || !password) {
            const res = [];
            res.success = false;
            res.errorMessage = 'Missing authentication username or password';
            return res;
        }

        let loginUrl = options.authLoginUrl;
        let isDefaultedUrl = false;
        if (!loginUrl && options.baseUrl) {
            try {
                loginUrl = new URL('/login', options.baseUrl).href;
            } catch (e) {
                loginUrl = options.baseUrl.replace(/\/+$/, '') + '/login';
            }
            isDefaultedUrl = true;
        } else if (loginUrl && !loginUrl.startsWith('http://') && !loginUrl.startsWith('https://') && options.baseUrl) {
            try {
                loginUrl = new URL(loginUrl, options.baseUrl).href;
            } catch (e) {}
        }
        if (!loginUrl && options.url) {
            try {
                const u = new URL(options.url);
                loginUrl = `${u.origin}/login`;
                isDefaultedUrl = true;
            } catch (e) {}
        }
        if (!loginUrl) {
            const res = [];
            res.success = false;
            res.errorMessage = 'Could not resolve login URL';
            return res;
        }

        log(`[BrowserManager] Attempting form login at: ${loginUrl}`);
        let page = null;
        try {
            page = await browser.newPage();
            await page.setViewport({ width: 1280, height: 800 });
            await page.setUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36 AccessibilityAnalyser/3.0');
            if (options.headers) {
                try { await page.setExtraHTTPHeaders(options.headers); } catch(e){}
            }

            let loginResp = null;
            try {
                loginResp = await page.goto(loginUrl, { waitUntil: 'networkidle2', timeout: 30000 });
            } catch (navErr) {
                if (navErr.message && navErr.message.includes('ERR_ABORTED')) {
                    log(`[BrowserManager] Navigation redirected or aborted: ${navErr.message}. Current URL: ${page.url()}`);
                    await new Promise(r => setTimeout(r, 1000));
                } else {
                    throw navErr;
                }
            }
            let loginStatus = loginResp ? loginResp.status() : 0;

            // If auto-defaulted /login returned 404, fallback to baseUrl
            if (isDefaultedUrl && loginStatus === 404 && options.baseUrl) {
                log(`[BrowserManager] Defaulted /login returned 404, falling back to baseUrl: ${options.baseUrl}`);
                loginUrl = options.baseUrl;
                try {
                    loginResp = await page.goto(loginUrl, { waitUntil: 'networkidle2', timeout: 30000 });
                } catch (navErr) {
                    if (navErr.message && navErr.message.includes('ERR_ABORTED')) {
                        await new Promise(r => setTimeout(r, 1000));
                    } else {
                        throw navErr;
                    }
                }
            }

            // Check if already authenticated via persistent profile
            const currentLandingUrl = page.url();
            const initialCookies = await page.cookies();
            const preAuthCheck = await page.evaluate(() => {
                const passInputs = Array.from(document.querySelectorAll('input[type="password"]'));
                const hasVisiblePass = passInputs.some(el => {
                    const style = window.getComputedStyle(el);
                    return style.display !== 'none' && style.visibility !== 'hidden' && el.offsetWidth > 0 && el.offsetHeight > 0;
                });
                const hasLogout = !!document.querySelector('a[href*="logout"], button[id*="logout"], .logout, [data-action="logout"]');
                const ptolemyUser = !!localStorage.getItem('ptolemy_user');
                const genericUser = !!localStorage.getItem('user') || !!localStorage.getItem('auth_token') || !!localStorage.getItem('token');
                return {
                    hasVisiblePass,
                    isLoggedIn: hasLogout || ptolemyUser || genericUser
                };
            });

            if (preAuthCheck.isLoggedIn || (!preAuthCheck.hasVisiblePass && initialCookies.length > 0 && !currentLandingUrl.includes('/login') && !currentLandingUrl.endsWith('/login.php') && currentLandingUrl !== loginUrl)) {
                log(`[BrowserManager] Active authenticated session detected via persistent profile (URL: ${currentLandingUrl}, Cookies: ${initialCookies.length})`);
                const storageData = await page.evaluate(() => {
                    const data = {};
                    try {
                        for (let i = 0; i < localStorage.length; i++) {
                            const k = localStorage.key(i);
                            data[k] = localStorage.getItem(k);
                        }
                    } catch (e) {}
                    return data;
                });
                initialCookies.success = true;
                initialCookies.localStorage = storageData;
                initialCookies.landingUrl = currentLandingUrl;
                initialCookies.errorMessage = '';
                return initialCookies;
            }

            // Handle Cookie Consent (Silktide first, then Cookiebot/OneTrust/Shopify/Osano, fallback to DuckDuckGo Autoconsent)
            try {
                const ConsentManager = require('./ConsentManager');
                await ConsentManager.setupPage(page, {
                    cookieSelector: options.cookieSelector,
                    cookieStrategy: options.cookieStrategy || 'default',
                    onCookieDetected: options.onCookieDetected
                });
            } catch (consentErr) {
                logWarn(`[BrowserManager] ConsentManager setup failed during form login: ${consentErr.message}`);
            }

            let userEl = null;
            let passEl = null;
            let submitEl = null;

            // If explicit selectors are provided, locate those directly
            if (options.authUserSelector) userEl = await page.$(options.authUserSelector);
            if (options.authPassSelector) passEl = await page.$(options.authPassSelector);
            if (options.authSubmitSelector) submitEl = await page.$(options.authSubmitSelector);

            // Smart Form-Aware Discovery for any unset fields
            if (!userEl || !passEl) {
                const detectedForm = await page.evaluate(() => {
                    const isVisible = (el) => {
                        if (!el) return false;
                        const style = window.getComputedStyle(el);
                        if (style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0') return false;
                        if (el.offsetWidth === 0 && el.offsetHeight === 0 && !el.getClientRects().length) return false;
                        if (el.closest('.tab-pane:not(.active):not(.show), [aria-hidden="true"], .modal:not(.show), .d-none')) return false;
                        return true;
                    };

                    const isNotToggle = (b) => {
                        if (!b) return false;
                        const text = (b.className || '') + ' ' + (b.id || '') + ' ' + (b.getAttribute('aria-label') || '');
                        return !/toggle.*pass|show.*pass|eye|password.*toggle/i.test(text);
                    };

                    const getUniqueSelector = (el) => {
                        if (!el) return null;
                        if (el.id) return `#${CSS.escape(el.id)}`;
                        if (el.name) return `${el.tagName.toLowerCase()}[name="${CSS.escape(el.name)}"]`;
                        return null;
                    };

                    const resolveSubmitButton = (container, formEl) => {
                        // Priority 1: Explicit submit buttons
                        let btn = Array.from(container.querySelectorAll('button[type="submit"], input[type="submit"]')).find(b => isVisible(b) && isNotToggle(b));
                        // Priority 2: Buttons without type attribute (defaults to submit in HTML forms)
                        if (!btn) {
                            btn = Array.from(container.querySelectorAll('button:not([type])')).find(b => isVisible(b) && isNotToggle(b));
                        }
                        // Priority 3: Buttons or .btn elements with login/sign in/submit wording
                        if (!btn) {
                            btn = Array.from(container.querySelectorAll('button, input[type="button"], .btn, a.btn')).find(b => {
                                if (!isVisible(b) || !isNotToggle(b)) return false;
                                const text = (b.innerText || '') + ' ' + (b.value || '') + ' ' + (b.id || '') + ' ' + (b.className || '');
                                return /sign\s*in|log\s*in|login|submit|continue|enter/i.test(text);
                            });
                        }
                        // Priority 4: Any visible button that is not an eye toggle or cancel button
                        if (!btn) {
                            btn = Array.from(container.querySelectorAll('button, input[type="button"], .btn')).find(b => isVisible(b) && isNotToggle(b) && !/cancel|back|close/i.test(b.innerText || b.id || b.className));
                        }

                        if (!btn) return formEl && formEl.id ? `#${CSS.escape(formEl.id)} button[type="submit"]` : 'button[type="submit"]';

                        if (btn.id) return `#${CSS.escape(btn.id)}`;
                        if (btn.name) return `${btn.tagName.toLowerCase()}[name="${CSS.escape(btn.name)}"]`;
                        if (formEl && formEl.id) {
                            return btn.type === 'submit' ? `#${CSS.escape(formEl.id)} button[type="submit"], #${CSS.escape(formEl.id)} input[type="submit"]` : `#${CSS.escape(formEl.id)} button:not([type="button"])`;
                        }
                        return btn.type === 'submit' ? 'button[type="submit"]' : 'button:not([type="button"])';
                    };

                    // Strategy A: Find a visible <form> that contains a visible password field
                    const forms = Array.from(document.querySelectorAll('form')).filter(isVisible);
                    for (const f of forms) {
                        const passInput = Array.from(f.querySelectorAll('input[type="password"]')).find(isVisible);
                        if (passInput) {
                            const userCandidates = Array.from(f.querySelectorAll('input:not([type="password"]):not([type="hidden"]):not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="button"])')).filter(isVisible);
                            const userInput = userCandidates.find(u => /user|email|login|account|name|identifier/i.test((u.name || '') + (u.id || '') + (u.placeholder || '') + (u.getAttribute('autocomplete') || ''))) || userCandidates[0];

                            return {
                                userSel: getUniqueSelector(userInput) || 'input:not([type="password"])',
                                passSel: getUniqueSelector(passInput) || 'input[type="password"]',
                                submitSel: resolveSubmitButton(f, f)
                            };
                        }
                    }

                    // Strategy B: No visible form wrapper, check document-wide visible inputs
                    const visiblePass = Array.from(document.querySelectorAll('input[type="password"]')).find(isVisible);
                    if (visiblePass) {
                        const container = visiblePass.closest('form, div, section, main') || document.body;
                        const userCandidates = Array.from(container.querySelectorAll('input:not([type="password"]):not([type="hidden"]):not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="button"])')).filter(isVisible);
                        const userInput = userCandidates.find(u => /user|email|login|account|name|identifier/i.test((u.name || '') + (u.id || '') + (u.placeholder || '') + (u.getAttribute('autocomplete') || ''))) || userCandidates[0];

                        return {
                            userSel: getUniqueSelector(userInput),
                            passSel: getUniqueSelector(visiblePass),
                            submitSel: resolveSubmitButton(container, visiblePass.closest('form'))
                        };
                    }

                    return null;
                });

                if (detectedForm) {
                    if (!userEl && detectedForm.userSel) userEl = await page.$(detectedForm.userSel);
                    if (!passEl && detectedForm.passSel) passEl = await page.$(detectedForm.passSel);
                    if (!submitEl && detectedForm.submitSel) submitEl = await page.$(detectedForm.submitSel);
                }
            }

            // Strategy C: Fallback to standard selectors filtered for visibility and not password toggle
            if (!userEl) {
                const userSelectors = ['#login-email', 'input[name="identifier"]', 'input[name="username"]', 'input[name="email"]', 'input[name="user"]', 'input[name="login"]', '#username', '#email', 'input[type="email"]', 'input[type="text"]'];
                for (const sel of userSelectors) {
                    const candidates = await page.$$(sel);
                    for (const c of candidates) {
                        const isVis = await page.evaluate(el => el.offsetWidth > 0 && el.offsetHeight > 0 && window.getComputedStyle(el).display !== 'none' && window.getComputedStyle(el).visibility !== 'hidden', c);
                        if (isVis) {
                            userEl = c;
                            break;
                        }
                    }
                    if (userEl) break;
                }
            }

            if (!passEl) {
                const passSelectors = ['#login-password', 'input[type="password"]', 'input[name="password"]', 'input[name="pass"]', '#password'];
                for (const sel of passSelectors) {
                    const candidates = await page.$$(sel);
                    for (const c of candidates) {
                        const isVis = await page.evaluate(el => el.offsetWidth > 0 && el.offsetHeight > 0 && window.getComputedStyle(el).display !== 'none' && window.getComputedStyle(el).visibility !== 'hidden', c);
                        if (isVis) {
                            passEl = c;
                            break;
                        }
                    }
                    if (passEl) break;
                }
            }

            if (!submitEl) {
                const submitSelectors = [
                    '#login-btn', 'button#login-btn', 'button[type="submit"]', 'input[type="submit"]', 
                    'button.login-btn', '.btn-login', 'button.btn-primary', 
                    'form button:not([type="button"])', 'form button'
                ];
                for (const sel of submitSelectors) {
                    const candidates = await page.$$(sel);
                    for (const c of candidates) {
                        const isMatch = await page.evaluate(el => {
                            if (!el) return false;
                            const isVis = el.offsetWidth > 0 && el.offsetHeight > 0 && window.getComputedStyle(el).display !== 'none' && window.getComputedStyle(el).visibility !== 'hidden';
                            if (!isVis) return false;
                            const text = (el.className || '') + ' ' + (el.id || '') + ' ' + (el.getAttribute('aria-label') || '');
                            return !/toggle.*pass|show.*pass|eye|password.*toggle/i.test(text);
                        }, c);
                        if (isMatch) {
                            submitEl = c;
                            break;
                        }
                    }
                    if (submitEl) break;
                }
            }

            if (!userEl || !passEl) {
                const postCheckUrl = page.url();
                const postCheckCookies = await page.cookies();
                const isProfileAuth = await page.evaluate(() => {
                    const pass = !!document.querySelector('input[type="password"]');
                    if (pass) return false;
                    return !!document.querySelector('a[href*="logout"], button[id*="logout"], .logout') || !!localStorage.getItem('ptolemy_user') || !!localStorage.getItem('user');
                });

                if (isProfileAuth || (!postCheckUrl.includes('/login') && !postCheckUrl.endsWith('/login.php') && postCheckCookies.length > 0)) {
                    log(`[BrowserManager] Form fields absent because user is already authenticated via persistent profile at ${postCheckUrl}`);
                    const storageData = await page.evaluate(() => {
                        const data = {};
                        try {
                            for (let i = 0; i < localStorage.length; i++) {
                                const k = localStorage.key(i);
                                data[k] = localStorage.getItem(k);
                            }
                        } catch (e) {}
                        return data;
                    });
                    postCheckCookies.success = true;
                    postCheckCookies.localStorage = storageData;
                    postCheckCookies.landingUrl = postCheckUrl;
                    postCheckCookies.errorMessage = '';
                    return postCheckCookies;
                }

                const missing = [!userEl ? 'Username field' : '', !passEl ? 'Password field' : ''].filter(Boolean).join(' and ');
                const errMsg = `${missing} not found on ${loginUrl} (Landed: ${postCheckUrl}, Title: "${await page.title()}")`;
                logWarn(`[BrowserManager] ${errMsg}`);
                const res = [];
                res.success = false;
                res.errorMessage = errMsg;
                res.landingUrl = postCheckUrl;
                return res;
            }

            await userEl.scrollIntoViewIfNeeded().catch(() => {});
            try {
                await userEl.click({ clickCount: 3 });
            } catch (e) {
                await page.evaluate(el => { el.focus(); el.value = ''; }, userEl);
            }
            await userEl.type(username);

            await passEl.scrollIntoViewIfNeeded().catch(() => {});
            try {
                await passEl.click({ clickCount: 3 });
            } catch (e) {
                await page.evaluate(el => { el.focus(); el.value = ''; }, passEl);
            }
            await passEl.type(password);

            // Submit form: prefer form.requestSubmit() or button.click(), fallback to form submit dispatch
            if (submitEl) {
                await submitEl.scrollIntoViewIfNeeded().catch(() => {});
            }
            await page.evaluate(() => {
                const pass = document.querySelector('input[type="password"]');
                const form = pass ? pass.closest('form') : document.querySelector('form');
                const btn = form ? form.querySelector('button[type="submit"], input[type="submit"], button#login-btn, #login-btn') : null;
                if (form && typeof form.requestSubmit === 'function' && btn) {
                    form.requestSubmit(btn);
                } else if (btn && typeof btn.click === 'function') {
                    btn.click();
                } else if (form) {
                    form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
                }
            });

            // Wait for navigation or auth API response or settle
            await Promise.race([
                page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 8000 }).catch(() => null),
                page.waitForResponse(res => res.url().includes('login') || res.url().includes('auth') || res.url().includes('signin'), { timeout: 8000 }).catch(() => null),
                new Promise(r => setTimeout(r, 4000))
            ]);

            // Allow asynchronous auth requests, localStorage writes and redirects to settle
            await new Promise(r => setTimeout(r, 1500));

            const cookies = await page.cookies();
            const storageData = await page.evaluate(() => {
                const data = {};
                try {
                    for (let i = 0; i < localStorage.length; i++) {
                        const key = localStorage.key(i);
                        data[key] = localStorage.getItem(key);
                    }
                } catch (e) {}
                return data;
            });
            const currentUrl = page.url();

            const authStatus = await page.evaluate(() => {
                const passInputs = Array.from(document.querySelectorAll('input[type="password"]'));
                const hasVisiblePass = passInputs.some(el => {
                    const style = window.getComputedStyle(el);
                    return style.display !== 'none' && style.visibility !== 'hidden' && el.offsetWidth > 0 && el.offsetHeight > 0;
                });

                const errEls = Array.from(document.querySelectorAll('.alert-danger, #error-alert, .error-message, [role="alert"]'));
                const visibleErr = errEls.find(el => {
                    const style = window.getComputedStyle(el);
                    return style.display !== 'none' && style.visibility !== 'hidden' && el.offsetWidth > 0 && el.offsetHeight > 0;
                });
                const errorText = visibleErr ? (visibleErr.innerText || visibleErr.textContent || '').trim() : '';
                const ptolemyUser = localStorage.getItem('ptolemy_user');

                return {
                    hasVisiblePass,
                    errorText,
                    hasStorageUser: !!ptolemyUser
                };
            });

            const hasVisibleError = !!authStatus.errorText;
            const isStillOnLoginForm = authStatus.hasVisiblePass && (currentUrl === loginUrl || currentUrl.replace(/\/+$/, '') === loginUrl.replace(/\/+$/, '') || !authStatus.hasStorageUser);
            const isSuccess = !hasVisibleError && (!isStillOnLoginForm || authStatus.hasStorageUser);

            cookies.localStorage = storageData;
            cookies.success = isSuccess;
            cookies.errorMessage = authStatus.errorText || (isStillOnLoginForm ? 'Login form was rejected or still displayed' : (!isSuccess ? 'Authentication could not establish active session' : ''));
            cookies.landingUrl = currentUrl;
            log(`[BrowserManager] Form login completed. Landing: ${currentUrl}. Success: ${isSuccess}. Cookies: ${cookies.length}. Storage: ${Object.keys(storageData).length}. Error: ${cookies.errorMessage || 'none'}`);
            return cookies;
        } catch (err) {
            const errMsg = `Form login failed on ${loginUrl}: ${err.message}`;
            logError(`[BrowserManager] ${errMsg}`);
            const res = [];
            res.success = false;
            res.errorMessage = errMsg;
            return res;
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
