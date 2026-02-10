const scanner = require('./scanner');
const puppeteer = require('puppeteer');

(async () => {
    try {
        const browser = await puppeteer.launch({ headless: true });
        const page = await browser.newPage();
        await page.setContent(`
            <html><body>
            <div style="padding: 20px;">
                <ul class="list-group">
                    <li class="list-group-item">
                        API Gateway
                        <span id="target" style="width: 20px; height: 20px; display: inline-block; background-color: #28a745; border-radius: 50%;" title="Status Indicator"></span>
                    </li>
                </ul>
            </div>
            </body></html>
        `);

        console.log('Running checkColorDependency...');
        const issues = await scanner.checkColorDependency(page, 1);
        console.log('Issues found:', JSON.stringify(issues, null, 2));

        await browser.close();
    } catch (e) {
        console.error(e);
    }
})();
