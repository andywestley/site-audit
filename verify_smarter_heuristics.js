const puppeteer = require('puppeteer');
const PageHeuristics = require('./worker/heuristics/PageHeuristics');
const InteractionHeuristics = require('./worker/heuristics/InteractionHeuristics');
const path = require('path');

async function verify() {
    const browser = await puppeteer.launch({ headless: "new" });
    const page = await browser.newPage();
    const testUrl = 'file://' + path.resolve(__dirname, 'test_heuristics.html');
    
    console.log(`Navigating to ${testUrl}...`);
    await page.goto(testUrl);

    // 1. Prepare history and logs for analysis
    const history = [
        { target: { selector: '#btn1', rect: { y: 500 }, tagName: 'BUTTON' } },
        { target: { selector: 'header > a', rect: { y: 10 }, tagName: 'A' } }, // Upward jump to header (should ignore if < 250px, but here it's 490px)
        { target: { selector: '#btn2', rect: { y: 100 }, tagName: 'BUTTON' } } // Upward jump to btn2 (90px) -> should ignore with 100px threshold
    ];

    const logs = [
        // Silent Update: Noise (Small text change)
        { type: 'click', timestamp: 1000, target: { selector: '#btn1', tagName: 'BUTTON' } },
        { type: 'mutation-visual', timestamp: 1100, target: { selector: '#status-dot', text: '•', tagName: 'SPAN' } },

        // Silent Update: Significant (Large text change)
        { type: 'click', timestamp: 2000, target: { selector: '#btn1', tagName: 'BUTTON' } },
        { type: 'mutation-visual', timestamp: 2100, target: { selector: '#announcement', text: 'Important: Item added to your cart successfully!', tagName: 'DIV' } },

        // Vanishing Content: Spinner
        { type: 'mutation-visual', timestamp: 3000, target: { selector: '.loading-spinner', visible: true, tagName: 'DIV' } },
        { type: 'mutation-removal', timestamp: 4000, target: { selector: '.loading-spinner', tagName: 'DIV' } },

        // Vanishing Content: Real Toast
        { type: 'mutation-visual', timestamp: 5000, target: { selector: '.toast-message', visible: true, text: 'Success!', tagName: 'DIV' } },
        { type: 'mutation-removal', timestamp: 7000, target: { selector: '.toast-message', tagName: 'DIV', text: 'Success!' } }
    ];

    console.log("Running PageHeuristics.analyze...");
    const pageIssues = await PageHeuristics.analyze(page, history, 0, await page.content());

    console.log("Running InteractionHeuristics.analyzeLogs...");
    const interactionIssues = InteractionHeuristics.analyzeLogs(logs, history, 0, '');

    const allIssues = [...pageIssues, ...interactionIssues];

    console.log("\n--- TEST RESULTS ---");
    console.log(`Total Issues: ${allIssues.length}`);
    
    allIssues.forEach(i => {
        console.log(`[${i.code}] Selector: ${i.selector} | Message: ${i.message}`);
    });

    /* EXPECTATIONS:
       1. focus-order-visual: 
          - btn1 -> header > a: Jump is 490px. Even with 250px threshold, this should catch it.
          - header > a -> btn2: Jump is ~90px. New 100px threshold should IGNORE this.
       2. silent-update:
          - Should IGNORE the status-dot mutation (< 10 chars).
          - Should FLAG the #announcement mutation (> 10 chars).
       3. vanishing-content:
          - Should IGNORE the .loading-spinner removal.
          - Should FLAG the .toast-message removal.
    */

    await browser.close();
}

verify().catch(console.error);
