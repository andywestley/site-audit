const puppeteer = require('puppeteer');
const CookieDetector = require('./heuristics/CookieDetector');

// CLI Args: node cli_detect_cookies.js <URL>
const url = process.argv[2];

if (!url) {
    console.log(JSON.stringify({ error: 'No URL provided' }));
    process.exit(1);
}

(async () => {
    let browser;
    try {
        browser = await puppeteer.launch({
            headless: true,
            args: ['--no-sandbox', '--disable-setuid-sandbox']
        });
        const page = await browser.newPage();

        // Mobile viewport by default for banners? Or desktop? Desktop usually better for robust selectors.
        await page.setViewport({ width: 1280, height: 800 });

        // Navigate
        await page.goto(url, { waitUntil: 'networkidle2', timeout: 30000 });
        await new Promise(r => setTimeout(r, 2000));

        // Detect
        const result = await CookieDetector.detect(page);

        if (result) {
            console.log(JSON.stringify({ success: true, platform: result.platform, selector: result.selector }));
        } else {
            console.log(JSON.stringify({ success: false, message: 'No known cookie banner detected.' }));
        }

    } catch (e) {
        console.log(JSON.stringify({ success: false, error: e.message }));
    } finally {
        if (browser) await browser.close();
        process.exit(0);
    }
})();
