/**
 * @file fetch_sitemap.js
 * @description Command-line utility to fetch sitemap XML content using Puppeteer to bypass Cloudflare.
 */
const puppeteer = require('puppeteer');

const url = process.argv[2];
if (!url) {
    console.error("Usage: node fetch_sitemap.js <url>");
    process.exit(1);
}

let options = {};
if (process.argv[3]) {
    try {
        options = JSON.parse(process.argv[3]);
    } catch (e) {}
}

const BrowserManager = require('./managers/BrowserManager');

(async () => {
    let browser;
    try {
        browser = await BrowserManager.launch();

        const page = await BrowserManager.createPage(browser, {
            headers: options.headers
        });

        // 1. Form-Based Authentication if configured
        const isFormAuth = options.authType === 'form' || (!options.authType && (options.authLoginUrl || options.authUserSelector));
        const username = options.authUsername || options.username;
        const password = options.authPassword || options.password;

        if (isFormAuth && username && password) {
            try {
                const cookies = await BrowserManager.performFormLogin(browser, {
                    baseUrl: options.baseUrl || url,
                    authUsername: username,
                    authPassword: password,
                    authLoginUrl: options.authLoginUrl,
                    authUserSelector: options.authUserSelector,
                    authPassSelector: options.authPassSelector,
                    authSubmitSelector: options.authSubmitSelector,
                    cookieSelector: options.cookieSelector,
                    cookieStrategy: options.cookieStrategy,
                    headers: options.headers
                });
                if (cookies && cookies.length > 0) {
                    await page.setCookie(...cookies);
                }
            } catch (authErr) {
                console.error("Warning: Form login failed during sitemap fetch:", authErr.message);
            }
        } else if (username && password) {
            // HTTP Basic Auth
            await page.authenticate({ username, password });
        }

        const response = await page.goto(url, {
            waitUntil: 'networkidle2',
            timeout: 30000
        });

        if (!response) {
            console.error("Error: No response from sitemap URL.");
            process.exit(1);
        }

        const status = response.status();
        if (status >= 400) {
            console.error(`Error: HTTP Status ${status}`);
            process.exit(1);
        }

        const rawText = await response.text();
        // Print the raw XML content to stdout so PHP can capture it
        process.stdout.write(rawText);
        process.exit(0);

    } catch (err) {
        console.error("Error fetching sitemap:", err.message);
        process.exit(1);
    } finally {
        if (browser) {
            await BrowserManager.close(browser, null);
        }
    }
})();
