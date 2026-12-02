/**
 * @file cli_detect_cookies.js
 * @description CLI utility for detecting cookie consent platforms on a given URL.
 * @author Site Audit
 */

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

        // Add realistic User-Agent to prevent basic WAF blocks that might happen from PHP's shell
        await page.setUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');

        // Navigate
        const response = await page.goto(url, { waitUntil: 'networkidle2', timeout: 30000 });

        // Wait for any known cookie banner selector to appear (up to 8 seconds)
        const knownSelectors = [
            '#stcm-wrapper', '#stcm-banner', '#stcm-icon',
            '#CybotCookiebotDialog',
            '#silktide-wrapper', '#silktide-modal', '.silktide-banner',
            '#onetrust-banner-sdk',
            '#shopify-pc__banner',
            '.cc-window', '.cc-banner',
            '.cky-consent-container', '#axeptio_overlay'
        ].join(', ');

        try {
            await page.waitForSelector(knownSelectors, { timeout: 8000 });
        } catch (e) {
            // If timeout occurs, we proceed to check anyway as a fallback
        }

        // Detect
        const result = await CookieDetector.detect(page);

        if (result) {
            console.log(JSON.stringify({ success: true, platform: result.platform, selector: result.selector }));
        } else {
            const html = await page.content();
            const snippet = html.substring(0, 500).replace(/[\n\r]+/g, ' ').trim();
            const title = await page.title();
            const currentUrl = page.url();
            const statusCode = response ? response.status() : 'null';
            console.log(JSON.stringify({
                success: false,
                message: `No known cookie banner detected.\nURL: ${currentUrl}\nStatus: ${statusCode}\nPage Title: ${title}\nHTML Length: ${html.length}\nSnippet: ${snippet}...`
            }));
        }

    } catch (e) {
        console.log(JSON.stringify({ success: false, error: e.message }));
    } finally {
        if (browser) await browser.close();
        process.exit(0);
    }
})();
