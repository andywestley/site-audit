const puppeteer = require('puppeteer');
const axeCore = require('axe-core');

// Sample URL to test
const URL_TO_TEST = 'https://example.com';

(async () => {
    console.log("Starting Axe-core Test...");
    console.log("1. Launching Puppeteer (Headless Chrome)...");

    try {
        const browser = await puppeteer.launch({
            headless: "new",
            args: ['--no-sandbox', '--disable-setuid-sandbox'] // Critical for server environments
        });

        console.log("   [SUCCESS] Browser Launched.");

        const page = await browser.newPage();
        console.log(`2. Navigating to ${URL_TO_TEST}...`);
        await page.goto(URL_TO_TEST);

        console.log("3. Injecting Axe-core...");
        await page.addScriptTag({ path: require.resolve('axe-core') });

        console.log("4. Running Analysis...");
        const results = await page.evaluate(async () => {
            return await axe.run();
        });

        console.log(`   [SUCCESS] Analysis Complete.`);
        console.log(`   Violations Found: ${results.violations.length}`);

        if (results.violations.length > 0) {
            console.log("   Example Violation:");
            console.log("   Id: " + results.violations[0].id);
            console.log("   Help: " + results.violations[0].help);
        }

        await browser.close();
        console.log("\nTEST PASSED: Your server is capable of running the full Axe-core engine.");

    } catch (e) {
        console.error("\n[ERROR] Test Failed:");
        console.error(e.message);

        if (e.message.includes('libnss3.so') || e.message.includes('library')) {
            console.error("\nDiagnosis: Missing system libraries for Chrome.");
            console.error("Plan B: We can use JSDOM (no visual rendering) but still standard Axe-core.");
        }
    }
})();
