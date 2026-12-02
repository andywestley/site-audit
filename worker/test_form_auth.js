/**
 * @file test_form_auth.js
 * @description Diagnostic script for validating and testing form-based and basic authentication workflows.
 */
const puppeteer = require('puppeteer');

// Preserve clean JSON stdout for calling scripts / PHP
const emitJson = console.log;
console.log = () => {};
console.warn = () => {};
console.error = () => {};

(async () => {
    let rawInput = '';
    if (process.argv[2]) {
        rawInput = process.argv[2];
        if (rawInput.startsWith('base64:')) {
            try {
                rawInput = Buffer.from(rawInput.substring(7), 'base64').toString('utf8');
            } catch(e) {}
        }
    } else {
        // Read from stdin if piped
        const fs = require('fs');
        try {
            rawInput = fs.readFileSync(0, 'utf-8');
        } catch(e) {}
    }

    let options = {};
    try {
        options = JSON.parse(rawInput);
    } catch(e) {
        emitJson(JSON.stringify({
            success: false,
            error: "Invalid JSON input: " + e.message,
            steps: []
        }));
        process.exit(1);
    }

    const result = {
        success: false,
        auth_type: options.authType || 'form',
        steps: [],
        cookies: [],
        landing_url: null,
        landing_status: null,
        target_url: options.testUrl || null,
        target_status: null,
        screenshot: null,
        message: ''
    };

    let browser = null;
    let page = null;

    try {
        const launchOpts = {
            headless: true,
            args: [
                '--no-sandbox',
                '--disable-setuid-sandbox',
                '--disable-dev-shm-usage',
                '--disable-gpu',
                '--disable-software-rasterizer',
                '--disable-extensions'
            ]
        };

        if (options.siteId) {
            try {
                const BrowserManager = require('./managers/BrowserManager');
                const profileDir = BrowserManager.getProfileDir(options.siteId);
                if (profileDir) {
                    BrowserManager.cleanStaleLocks(profileDir);
                    launchOpts.userDataDir = profileDir;
                }
            } catch (e) {}
        }

        browser = await puppeteer.launch(launchOpts);

        page = await browser.newPage();
        await page.setViewport({ width: 1280, height: 800 });
        await page.setUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36 AccessibilityAnalyser/3.0 (AuthTester)');

        if (options.headers && typeof options.headers === 'object') {
            try { await page.setExtraHTTPHeaders(options.headers); } catch(e){}
        }

        const username = options.authUsername;
        const password = options.authPassword;

        // Resolve login URL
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
        if (!loginUrl) {
            throw new Error("No login URL provided.");
        }

        // STEP 1: Navigate to Login Page
        result.steps.push({
            name: "Load Login Page",
            status: "running",
            detail: `Navigating to ${loginUrl}...`
        });

        let loginResp = await page.goto(loginUrl, { waitUntil: 'networkidle2', timeout: 25000 });
        let loginStatus = loginResp ? loginResp.status() : 0;
        let loginTitle = await page.title();

        // If auto-defaulted /login returned 404, fallback to baseUrl
        if (isDefaultedUrl && loginStatus === 404 && options.baseUrl) {
            loginUrl = options.baseUrl;
            result.steps[0].detail = `Defaulted /login returned 404. Retrying at baseUrl: ${loginUrl}...`;
            loginResp = await page.goto(loginUrl, { waitUntil: 'networkidle2', timeout: 25000 });
            loginStatus = loginResp ? loginResp.status() : 0;
            loginTitle = await page.title();
        }

        if (loginStatus >= 400) {
            result.steps[0].status = "error";
            result.steps[0].detail = `Login page returned HTTP ${loginStatus} (${loginTitle || 'No title'})`;
            throw new Error(`Login page failed to load with HTTP ${loginStatus}`);
        } else {
            result.steps[0].status = "ok";
            result.steps[0].detail = `HTTP ${loginStatus} - "${loginTitle}" (${loginUrl})`;
        }

        // Handle Cookie Consent (Silktide first, then Cookiebot/OneTrust/Shopify/Osano, fallback to DuckDuckGo Autoconsent)
        try {
            const ConsentManager = require('./managers/ConsentManager');
            await ConsentManager.setupPage(page, {
                cookieSelector: options.cookieSelector,
                cookieStrategy: options.cookieStrategy || 'default',
                onCookieDetected: options.onCookieDetected
            });
        } catch (consentErr) {
            // Non-fatal, proceed with form locating
        }

        // STEP 2: Locate Form Fields
        result.steps.push({
            name: "Locate Form Selectors",
            status: "running",
            detail: "Detecting username, password, and submit controls..."
        });

        let userEl = null;
        let passEl = null;
        let submitEl = null;
        let matchedUserSel = options.authUserSelector || '';
        let matchedPassSel = options.authPassSelector || '';
        let matchedSubmitSel = options.authSubmitSelector || '';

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
                        const userInput = userCandidates.find(u => /user|email|login|account|name/i.test((u.name || '') + (u.id || '') + (u.placeholder || '') + (u.getAttribute('autocomplete') || ''))) || userCandidates[0];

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
                    const userInput = userCandidates.find(u => /user|email|login|account|name/i.test((u.name || '') + (u.id || '') + (u.placeholder || '') + (u.getAttribute('autocomplete') || ''))) || userCandidates[0];

                    return {
                        userSel: getUniqueSelector(userInput),
                        passSel: getUniqueSelector(visiblePass),
                        submitSel: resolveSubmitButton(container, visiblePass.closest('form'))
                    };
                }

                return null;
            });

            if (detectedForm) {
                if (!userEl && detectedForm.userSel) {
                    userEl = await page.$(detectedForm.userSel);
                    matchedUserSel = detectedForm.userSel;
                }
                if (!passEl && detectedForm.passSel) {
                    passEl = await page.$(detectedForm.passSel);
                    matchedPassSel = detectedForm.passSel;
                }
                if (!submitEl && detectedForm.submitSel) {
                    submitEl = await page.$(detectedForm.submitSel);
                    matchedSubmitSel = detectedForm.submitSel;
                }
            }
        }

        // Strategy C: Fallback to list of standard selectors (filtered for visibility and not password toggle)
        if (!userEl) {
            const userSelectors = ['#login-email', 'input[name="identifier"]', 'input[name="username"]', 'input[name="email"]', 'input[name="user"]', 'input[name="login"]', '#username', '#email', 'input[type="email"]', 'input[type="text"]'];
            for (const sel of userSelectors) {
                const candidates = await page.$$(sel);
                for (const c of candidates) {
                    const isVis = await page.evaluate(el => el.offsetWidth > 0 && el.offsetHeight > 0 && window.getComputedStyle(el).display !== 'none' && window.getComputedStyle(el).visibility !== 'hidden', c);
                    if (isVis) {
                        userEl = c;
                        matchedUserSel = sel;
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
                        matchedPassSel = sel;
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
                        matchedSubmitSel = sel;
                        break;
                    }
                }
                if (submitEl) break;
            }
        }

        let isAlreadyAuthenticated = false;
        if (!userEl || !passEl) {
            const currentUrl = page.url();
            const currentCookies = await page.cookies();
            const isProfileAuth = await page.evaluate(() => {
                const pass = !!document.querySelector('input[type="password"]');
                if (pass) return false;
                return !!document.querySelector('a[href*="logout"], button[id*="logout"], .logout') || !!localStorage.getItem('ptolemy_user') || !!localStorage.getItem('user');
            });

            if (isProfileAuth || (!currentUrl.includes('/login') && !currentUrl.endsWith('/login.php') && currentCookies.length > 0)) {
                isAlreadyAuthenticated = true;
                result.steps[1].status = "ok";
                result.steps[1].detail = `Persistent profile session is active (Landed: <code>${currentUrl}</code>). Form bypass active.`;
            } else {
                result.steps[1].status = "error";
                result.steps[1].detail = `Missing inputs: ${!userEl ? 'Username field not found. ' : ''}${!passEl ? 'Password field not found.' : ''}`;
                throw new Error("Could not find login form inputs.");
            }
        } else {
            result.steps[1].status = "ok";
            result.steps[1].detail = `Found: User (<code>${matchedUserSel}</code>), Password (<code>${matchedPassSel}</code>), Submit (<code>${matchedSubmitSel || 'Enter key'}</code>)`;
        }

        // STEP 3: Fill Credentials & Submit Form (or reuse existing session)
        result.steps.push({
            name: "Submit Credentials",
            status: "running",
            detail: isAlreadyAuthenticated ? "Reusing active session from persistent profile..." : `Entering credentials for "${username}" and submitting...`
        });

        let isLoginSuccess = false;
        if (isAlreadyAuthenticated) {
            const currentCookies = await page.cookies();
            result.cookies = currentCookies.map(c => ({
                name: c.name,
                value: c.value ? (c.value.length > 20 ? c.value.substring(0, 10) + '...' + c.value.substring(c.value.length - 6) : c.value) : '',
                domain: c.domain,
                path: c.path,
                httpOnly: c.httpOnly,
                secure: c.secure
            }));
            result.landing_url = page.url();
            result.landing_status = 200;
            result.steps[2].status = "ok";
            result.steps[2].detail = `Active session reused from persistent Chrome profile (${currentCookies.length} session cookie${currentCookies.length === 1 ? '' : 's'})`;
            result.success = true;
            result.message = 'Authentication verified successfully via persistent profile.';
            isLoginSuccess = true;
        } else {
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

            const postLoginUrl = page.url();
            const postLoginTitle = await page.title();
            const postLoginCookies = await page.cookies();
            result.cookies = postLoginCookies.map(c => ({
                name: c.name,
                value: c.value ? (c.value.length > 20 ? c.value.substring(0, 10) + '...' + c.value.substring(c.value.length - 6) : c.value) : '',
                domain: c.domain,
                path: c.path,
                httpOnly: c.httpOnly,
                secure: c.secure
            }));

            result.landing_url = postLoginUrl;
            result.landing_status = 200;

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
            const isStillOnLoginForm = authStatus.hasVisiblePass && (postLoginUrl === loginUrl || postLoginUrl.replace(/\/+$/, '') === loginUrl.replace(/\/+$/, '') || !authStatus.hasStorageUser);
            isLoginSuccess = !hasVisibleError && (!isStillOnLoginForm || authStatus.hasStorageUser);

            if (!isLoginSuccess) {
                result.steps[2].status = "error";
                result.steps[2].detail = authStatus.errorText ? `Form rejected: "${authStatus.errorText}"` : `Landed back on login screen at <code>${postLoginUrl}</code>. Check credentials.`;
                result.success = false;
                result.message = authStatus.errorText ? `Login rejected: ${authStatus.errorText}` : 'Login failed: Valid session could not be established. Please verify credentials.';
            } else {
                result.steps[2].status = "ok";
                result.steps[2].detail = `Authenticated! Redirected to <code>${postLoginUrl}</code> (${postLoginCookies.length} session cookie${postLoginCookies.length === 1 ? '' : 's'} set)`;
                result.success = true;
                result.message = 'Authentication verified successfully.';
            }
        }

        // STEP 4: Protected Test URL Verification (ONLY run if login succeeded)
        let targetUrlToTest = options.testUrl || options.baseUrl;
        if (targetUrlToTest && !targetUrlToTest.startsWith('http://') && !targetUrlToTest.startsWith('https://')) {
            const base = options.baseUrl || loginUrl;
            try {
                targetUrlToTest = new URL(targetUrlToTest, base).href;
            } catch (e) {
                targetUrlToTest = (base.replace(/\/+$/, '')) + '/' + (targetUrlToTest.replace(/^\/+/, ''));
            }
        }
        if (isLoginSuccess && targetUrlToTest && targetUrlToTest !== loginUrl && targetUrlToTest.replace(/\/+$/, '') !== loginUrl.replace(/\/+$/, '')) {
            result.steps.push({
                name: "Verify Protected Page Access",
                status: "running",
                detail: `Requesting ${targetUrlToTest} with authenticated session...`
            });

            let finalTestUrl = page.url();
            let testStatus = 200;
            let testTitle = await page.title();

            // If post-login redirect already reached the target URL, avoid redundant navigation
            if (finalTestUrl.replace(/\/+$/, '') !== targetUrlToTest.replace(/\/+$/, '')) {
                const testResp = await page.goto(targetUrlToTest, { waitUntil: 'networkidle2', timeout: 20000 });
                testStatus = testResp ? testResp.status() : 200;
                testTitle = await page.title();
                finalTestUrl = page.url();
            }

            result.target_status = testStatus;
            result.target_url = finalTestUrl;

            const isRedirectedToLogin = await page.evaluate((reqUrl, finUrl) => {
                const reqHasAuth = /login|signin|auth/i.test(reqUrl);
                const finHasAuth = /login|signin|auth/i.test(finUrl);
                if (!reqHasAuth && finHasAuth) return true;

                const reqPath = new URL(reqUrl).pathname.replace(/\/+$/, '');
                const finPath = new URL(finUrl).pathname.replace(/\/+$/, '');
                if (reqPath !== '' && (finPath === '' || finPath === '/')) {
                    const pass = document.querySelector('input[type="password"]');
                    if (pass) {
                        const style = window.getComputedStyle(pass);
                        return style.display !== 'none' && style.visibility !== 'hidden';
                    }
                }
                return false;
            }, targetUrlToTest, finalTestUrl);

            if (testStatus === 401 || testStatus === 403) {
                result.steps[3].status = "error";
                result.steps[3].detail = `Access Denied: HTTP ${testStatus} (${testStatus === 403 ? 'Forbidden - Insufficient permissions/role' : 'Unauthorized'}) on <code>${targetUrlToTest}</code>`;
                result.message = `Login succeeded, but the target page returned HTTP ${testStatus} Forbidden. Check user role permissions.`;
                result.success = false;
            } else if (isRedirectedToLogin) {
                result.steps[3].status = "error";
                result.steps[3].detail = `Redirected back to login screen (<code>${finalTestUrl}</code>). Session was rejected or expired.`;
                result.message = `Access Denied: Target route redirected back to login page. Valid session not established.`;
                result.success = false;
            } else if (testStatus >= 400) {
                result.steps[3].status = "error";
                result.steps[3].detail = `HTTP ${testStatus} on <code>${targetUrlToTest}</code> ("${testTitle}")`;
                result.message = `Target page returned HTTP ${testStatus}.`;
                result.success = false;
            } else {
                result.steps[3].status = "ok";
                result.steps[3].detail = `HTTP ${testStatus} OK - "${testTitle}" (<code>${finalTestUrl}</code>)`;
                result.success = true;
                result.message = "Authentication verified successfully! Protected page is accessible.";
            }
        }

        // Capture screenshot
        try {
            const buffer = await page.screenshot({ type: 'jpeg', quality: 70, encoding: 'base64' });
            result.screenshot = `data:image/jpeg;base64,${buffer}`;
        } catch(sErr) {}

    } catch(err) {
        result.success = false;
        result.message = err.message;
        if (result.steps.length > 0 && result.steps[result.steps.length - 1].status === 'running') {
            result.steps[result.steps.length - 1].status = 'error';
            result.steps[result.steps.length - 1].detail = err.message;
        }
    } finally {
        if (page) {
            try { await page.close(); } catch(e){}
        }
        if (browser) {
            try { await browser.close(); } catch(e){}
        }
    }

    emitJson(JSON.stringify(result));
})();
