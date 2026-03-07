const puppeteer = require('puppeteer');
const fs = require('fs');
const path = require('path');

// Mock Logger
class MockLogger {
    info(m) { console.log(`[INFO] ${m}`); }
    warn(m) { console.warn(`[WARN] ${m}`); }
    error(m) { console.error(`[ERROR] ${m}`); }
    debug(m) { /* console.log(`[DEBUG] ${m}`); */ }
}
const logger = new MockLogger();

// Import Scanner Components (Using absolute paths to avoid module resolution issues)
const BASE_DIR = 'C:/Users/Andrew/Documents/github/fourcore/worker';
const HeuristicsScanner = require(path.join(BASE_DIR, 'engines/HeuristicsScanner.js'));
const InteractionHeuristics = require(path.join(BASE_DIR, 'heuristics/InteractionHeuristics.js'));
const PageHeuristics = require(path.join(BASE_DIR, 'heuristics/PageHeuristics.js'));

const TEST_URLS = [
    { name: "Invisible Focus Indicator", url: "https://inaccessible.andrewwestley.co.uk/heuristics/focus_hidden.php" },
    { name: "Keyboard Trap", url: "https://inaccessible.andrewwestley.co.uk/heuristics/keyboard_trap.php" },
    { name: "Motion Actuation Failure", url: "https://inaccessible.andrewwestley.co.uk/heuristics/shake_fail.php" },
    { name: "Complex Pointer Gestures", url: "https://inaccessible.andrewwestley.co.uk/heuristics/complex_gestures.php" },
    { name: "Focus Management Failure", url: "https://inaccessible.andrewwestley.co.uk/heuristics/focus_failure.php" },
    { name: "Silent Status Updates", url: "https://inaccessible.andrewwestley.co.uk/heuristics/silent_update.php" },
    { name: "State Mismatch", url: "https://inaccessible.andrewwestley.co.uk/heuristics/state_mismatch.php" },
    { name: "Meaning by Color Alone", url: "https://inaccessible.andrewwestley.co.uk/heuristics/color_only.php" },
    { name: "The Sticky Tooltip", url: "https://inaccessible.andrewwestley.co.uk/heuristics/sticky_tooltip.php" },
    { name: "Layout Shift (CLS)", url: "https://inaccessible.andrewwestley.co.uk/heuristics/layout_shift.php" },
    { name: "Accordion Yo-Yo", url: "https://inaccessible.andrewwestley.co.uk/heuristics/accordion_yoyo.php" },
    { name: "The Ghost Modal", url: "https://inaccessible.andrewwestley.co.uk/heuristics/ghost_modal.php" },
    { name: "Unstoppable Carousel", url: "https://inaccessible.andrewwestley.co.uk/heuristics/carousel_autoplay.php" },
    { name: "The Vanishing Toast", url: "https://inaccessible.andrewwestley.co.uk/heuristics/vanishing_toast.php" },
    { name: "Mouse-Only Sortable", url: "https://inaccessible.andrewwestley.co.uk/heuristics/sortable_list.php" },
    { name: "Timed Session Expiry", url: "https://inaccessible.andrewwestley.co.uk/heuristics/session_expiry.php" },
    { name: "Complex Date Picker", url: "https://inaccessible.andrewwestley.co.uk/heuristics/datepicker_trap.php" },
    { name: "Visual-Only CAPTCHA", url: "https://inaccessible.andrewwestley.co.uk/heuristics/captcha_visual.php" }
];

async function runTest(test) {
    console.log(`\n================================================================`);
    console.log(`TESTING: ${test.name}`);
    console.log(`URL: ${test.url}`);
    console.log(`================================================================`);

    const browser = await puppeteer.launch({
        headless: true, // Set to false if you want to see it happen
        args: ['--no-sandbox', '--disable-setuid-sandbox']
    });
    const page = await browser.newPage();
    page.on('console', msg => {
        const text = msg.text();
        if (text.includes('[Observer]') || text.includes('[Heuristic]')) {
            console.log(`BROWSER: ${text}`);
        } else {
            // Optional: log other page messages for debugging
            // console.log(`PAGE: ${text}`);
        }
    });

    // Set viewport for consistent occlusion checks
    const interactionLogs = [];

    try {
        // Setup observer
        await HeuristicsScanner.setupInteractionObserver(page, interactionLogs);

        // Navigate
        await page.goto(test.url, { waitUntil: 'networkidle2', timeout: 30000 });
        console.log(`Page loaded.`);

        // --- INTERACTION WORKOUT ---
        // 0. Dismiss Cookie Banners (Silktide)
        try {
            await page.waitForSelector('.st-button--primary, #silktide-accept', { timeout: 3000 }).catch(() => { });

            const dismissed = await page.evaluate(() => {
                const btn = document.querySelector('.accept-all, .st-button--primary, #silktide-accept, [aria-label*="Accept"]');
                if (btn) {
                    btn.click();
                    return true;
                }
                return false;
            });

            if (dismissed) {
                console.log('Dismissed Silktide cookie banner.');
                await new Promise(r => setTimeout(r, 2000));
            }

            // Fallback: Remove it if it still exists and is occluding
            await page.evaluate(() => {
                const wrapper = document.getElementById('silktide-wrapper');
                if (wrapper) wrapper.remove();
                const backdrop = document.querySelector('.st-backdrop');
                if (backdrop) backdrop.remove();
            });
        } catch (e) {
            console.log('Error dismissing banner:', e.message);
        }

        // 1. Tabbing Phase
        console.log(`Performing tabbing workout...`);
        for (let i = 0; i < 100; i++) {
            await page.keyboard.press('Tab');
            await new Promise(r => setTimeout(r, 100));
        }

        // 2. Initial Analysis (Static & Scripts)
        console.log(`Running initial analysis (Static/Scripts)...`);
        const initialResults = await HeuristicsScanner.run(page, interactionLogs, { scanLog: [] });

        // 3. Specific Interaction Phase (Avoid Navigating)
        const buttons = await page.$$('button, [role="button"], #testbed-trigger, input[type="button"], input[type="submit"]');
        if (buttons.length > 0) {
            console.log(`Found ${buttons.length} potential interactors (excluding <a> for navigation safety).`);
            for (let btn of buttons.slice(0, 5)) {
                try {
                    const isVisible = await btn.isIntersectingViewport();
                    if (isVisible) {
                        console.log(`Triggering click on element...`);
                        await btn.click({ delay: 50 });
                        await new Promise(r => setTimeout(r, 500));
                    }
                } catch (e) { }
            }
        }

        // 4. Settling Phase (Motion, Vanishing Content)
        console.log(`Settling for 3s...`);
        await new Promise(r => setTimeout(r, 3000));

        // Evaluate Final Scan
        console.log(`Running final analysis...`);
        const finalResults = await HeuristicsScanner.run(page, interactionLogs, { scanLog: [] });

        // Merge results
        const results = [...initialResults, ...finalResults].filter((v, i, a) => a.findIndex(t => (t.code === v.code && t.context === v.context)) === i);

        console.log(`\nResults for ${test.name}:`);
        if (results.length === 0) {
            console.log(`❌ NO HEURISTICS DETECTED`);
        } else {
            results.forEach(r => {
                console.log(`✅ [${r.code}] ${r.message}`);
                console.log(`   Context: ${r.context}`);
            });
        }

    } catch (e) {
        console.error(`ERROR running test ${test.name}: ${e.message}`);
    } finally {
        await browser.close();
    }
}

async function main() {
    for (const test of TEST_URLS) {
        await runTest(test);
    }
}

main().catch(console.error);
