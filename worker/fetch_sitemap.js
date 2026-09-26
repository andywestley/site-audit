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

(async () => {
    let browser;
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

        const page = await browser.newPage();
        await page.setUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');

        if (options.headers && typeof options.headers === 'object') {
            await page.setExtraHTTPHeaders(options.headers);
        }

        if (options.username && options.password) {
            await page.authenticate({ username: options.username, password: options.password });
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
            await browser.close();
        }
    }
})();
