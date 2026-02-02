const puppeteer = require('puppeteer');
const fs = require('fs');
const path = require('path');

// Mock Logger
const logger = {
    info: (msg) => console.log('[INFO]', msg),
    warn: (msg) => console.log('[WARN]', msg),
    error: (msg) => console.error('[ERROR]', msg)
};

async function runDebug() {
    const url = 'https://inaccessible.andrewwestley.co.uk/journeys/carousel_autoplay.php';
    logger.info(`Navigating to ${url}`);

    const browser = await puppeteer.launch({
        headless: true,
        args: ['--no-sandbox', '--disable-setuid-sandbox']
    });
    const page = await browser.newPage();
    await page.setViewport({ width: 1280, height: 1024 });

    // Inject Observer Source
    const observerScript = fs.readFileSync(path.join(__dirname, 'worker/client-side/interaction-observer.js'), 'utf8');

    await page.goto(url, { waitUntil: 'networkidle0' });

    // Inject
    await page.evaluateOnNewDocument(observerScript);
    await page.evaluate(observerScript);

    logger.info('Waiting 7 seconds to capture carousel...');
    await new Promise(r => setTimeout(r, 7000));

    const logs = await page.evaluate(() => window.__interactionLogs);
    logger.info(`Captured ${logs.length} logs.`);

    // Filter Visual Mutations
    const mutations = logs.filter(l => l.type === 'mutation-visual');
    logger.info(`Visual Mutations: ${mutations.length}`);

    mutations.forEach((m, i) => {
        logger.info(`[${i}] T=${m.timestamp} Target=${m.target.tagName}.${m.target.id} Type=${m.type}`);
    });

    // Run Heuristic Logic (Ported from Scanner.js)
    if (mutations.length < 2) {
        logger.warn("FAIL: Not enough mutations.");
    } else {
        const buckets = {};
        mutations.forEach(m => {
            const sec = Math.floor(m.timestamp / 1000);
            buckets[sec] = (buckets[sec] || 0) + 1;
        });

        const activeSeconds = Object.keys(buckets).length;
        const timeSpan = mutations[mutations.length - 1].timestamp - mutations[0].timestamp;

        logger.info(`Active Seconds: ${activeSeconds}`);
        logger.info(`Time Span: ${timeSpan}ms`);

        if (activeSeconds >= 2 && timeSpan > 2500) {
            logger.info("SUCCESS: Heuristic Triggered!");
        } else {
            logger.warn("FAIL: Heuristic NOT Triggered.");
        }
    }

    await browser.close();
}

runDebug();
