/**
 * @file test_form_auth.js
 * @description Diagnostic script for validating and testing form-based and basic authentication workflows.
 */
const puppeteer = require('puppeteer');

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
        console.log(JSON.stringify({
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
        browser = await puppeteer.launch({
            headless: true,
            args: [
                '--no-sandbox',
                '--disable-setuid-sandbox',
                '--disable-dev-shm-usage',
                '--disable-gpu',
                '--disable-software-rasterizer',
                '--disable-extensions'
            ]
        });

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
        if (!loginUrl && options.baseUrl) {
            loginUrl = options.baseUrl.replace(/\/+$/, '') + '/login';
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

        const loginResp = await page.goto(loginUrl, { waitUntil: 'networkidle2', timeout: 25000 });
        const loginStatus = loginResp ? loginResp.status() : 0;
        const loginTitle = await page.title();

        if (loginStatus >= 400) {
            result.steps[0].status = "error";
            result.steps[0].detail = `Login page returned HTTP ${loginStatus} (${loginTitle || 'No title'})`;
            throw new Error(`Login page failed to load with HTTP ${loginStatus}`);
        } else {
            result.steps[0].status = "ok";
            result.steps[0].detail = `HTTP ${loginStatus} - "${loginTitle}" (${loginUrl})`;
        }

        // STEP 2: Locate Form Fields
        result.steps.push({
            name: "Locate Form Selectors",
            status: "running",
            detail: "Detecting username, password, and submit controls..."
        });

        const userSelectors = options.authUserSelector 
            ? [options.authUserSelector]
            : ['input[type="email"]', 'input[name="username"]', 'input[name="email"]', 'input[name="user"]', 'input[name="login"]', '#username', '#email', 'input[type="text"]'];
        
        let userEl = null;
        let matchedUserSel = '';
        for (const sel of userSelectors) {
            userEl = await page.$(sel);
            if (userEl) {
                matchedUserSel = sel;
                break;
            }
        }

        const passSelectors = options.authPassSelector
            ? [options.authPassSelector]
            : ['input[type="password"]', 'input[name="password"]', 'input[name="pass"]', '#password'];
        
        let passEl = null;
        let matchedPassSel = '';
        for (const sel of passSelectors) {
            passEl = await page.$(sel);
            if (passEl) {
                matchedPassSel = sel;
                break;
            }
        }

        const submitSelectors = options.authSubmitSelector
            ? [options.authSubmitSelector]
            : ['button[type="submit"]', 'input[type="submit"]', 'form button', 'button.btn-primary', 'button.login-btn', '.btn-login'];
        
        let submitEl = null;
        let matchedSubmitSel = '';
        for (const sel of submitSelectors) {
            submitEl = await page.$(sel);
            if (submitEl) {
                matchedSubmitSel = sel;
                break;
            }
        }

        if (!userEl || !passEl) {
            result.steps[1].status = "error";
            result.steps[1].detail = `Missing inputs: ${!userEl ? 'Username field not found. ' : ''}${!passEl ? 'Password field not found.' : ''}`;
            throw new Error("Could not find login form inputs.");
        } else {
            result.steps[1].status = "ok";
            result.steps[1].detail = `Found: User (<code>${matchedUserSel}</code>), Password (<code>${matchedPassSel}</code>), Submit (<code>${matchedSubmitSel || 'Enter key'}</code>)`;
        }

        // STEP 3: Fill Credentials & Submit Form
        result.steps.push({
            name: "Submit Credentials",
            status: "running",
            detail: `Entering credentials for "${username}" and submitting...`
        });

        await userEl.click({ clickCount: 3 });
        await userEl.type(username);
        await passEl.click({ clickCount: 3 });
        await passEl.type(password);

        let submitResp = null;
        if (submitEl) {
            [submitResp] = await Promise.all([
                page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 20000 }).catch(() => null),
                submitEl.click()
            ]);
        } else {
            [submitResp] = await Promise.all([
                page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 20000 }).catch(() => null),
                passEl.press('Enter')
            ]);
        }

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
        result.landing_status = submitResp ? submitResp.status() : 200;

        const stillOnLogin = postLoginUrl.includes('login') && postLoginCookies.length === 0;

        if (stillOnLogin) {
            result.steps[2].status = "warning";
            result.steps[2].detail = `Submitted, but landed back on "${postLoginUrl}". Check username/password.`;
        } else {
            result.steps[2].status = "ok";
            result.steps[2].detail = `Authenticated! Redirected to <code>${postLoginUrl}</code> (${postLoginCookies.length} session cookie${postLoginCookies.length === 1 ? '' : 's'} set)`;
        }

        // STEP 4: Protected Test URL Verification
        const targetUrlToTest = options.testUrl || options.baseUrl;
        if (targetUrlToTest && targetUrlToTest !== loginUrl) {
            result.steps.push({
                name: "Verify Protected Page Access",
                status: "running",
                detail: `Requesting ${targetUrlToTest} with authenticated session...`
            });

            const testResp = await page.goto(targetUrlToTest, { waitUntil: 'networkidle2', timeout: 20000 });
            const testStatus = testResp ? testResp.status() : 200;
            const testTitle = await page.title();
            const finalTestUrl = page.url();

            result.target_status = testStatus;
            result.target_url = finalTestUrl;

            if (testStatus === 401 || testStatus === 403) {
                result.steps[3].status = "error";
                result.steps[3].detail = `Access Denied: HTTP ${testStatus} (${testStatus === 403 ? 'Forbidden - Insufficient permissions/role' : 'Unauthorized'}) on <code>${targetUrlToTest}</code>`;
                result.message = `Login succeeded, but the target page returned HTTP ${testStatus} Forbidden. Check user role permissions.`;
            } else if (finalTestUrl.includes('login')) {
                result.steps[3].status = "warning";
                result.steps[3].detail = `Redirected back to login page (<code>${finalTestUrl}</code>). Session may not have been accepted for this route.`;
                result.message = `Redirected back to login page. Session cookie may have been rejected or expired.`;
            } else if (testStatus >= 400) {
                result.steps[3].status = "error";
                result.steps[3].detail = `HTTP ${testStatus} on <code>${targetUrlToTest}</code> ("${testTitle}")`;
                result.message = `Target page returned HTTP ${testStatus}.`;
            } else {
                result.steps[3].status = "ok";
                result.steps[3].detail = `HTTP ${testStatus} OK - "${testTitle}" (<code>${finalTestUrl}</code>)`;
                result.success = true;
                result.message = "Authentication verified successfully!";
            }
        } else {
            result.success = !stillOnLogin;
            result.message = result.success ? "Authentication successful." : "Login form submitted but no session was established.";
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

    console.log(JSON.stringify(result));
})();
