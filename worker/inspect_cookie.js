const puppeteer = require('puppeteer');

(async () => {
    const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
    const page = await browser.newPage();
    await page.setUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36');

    console.log("Navigating...");
    await page.goto('https://inaccessible.andrewwestley.co.uk/journeys/vanishing_toast.php', { waitUntil: 'networkidle0' });

    console.log("Waiting for cookie banner...");
    try {
        await page.waitForSelector('#silktide-wrapper', { timeout: 5000 });
        const html = await page.$eval('#silktide-wrapper', el => el.innerHTML);
        console.log("--- Cookie Banner HTML ---");
        console.log(html);
        console.log("--------------------------");
    } catch (e) {
        console.log("Cookie banner not found or timeout: " + e.message);
    }

    await browser.close();
})();
