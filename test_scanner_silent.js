
const scanner = require('./worker/scanner.js');
const fs = require('fs');
const path = require('path');

const journey = require('./interactivity journeys -json/05 - silent update.json');

// Mock a journey ID for screenshot saving
journey.id = 'test_silent_update_' + Date.now();
journey.name = 'Test Silent Update';
journey.start_url = "https://inaccessible.andrewwestley.co.uk/journeys/silent_update.php";

// Normalize steps if needed (though scanner now handles Chrome format directly)
// We need to ensure 'navigate' step sets the start URL logic in scanner.js
// Scanner.js expects: steps array in journey object.

(async () => {
    console.log("Starting Test Scan...");
    try {
        // Force hide Silktide banner using CSS to prevent click interception
        const issues = await scanner.scanJourney(journey, {
            extraCss: '#silktide-backdrop, #silktide-bar { display: none !important; pointer-events: none !important; visibility: hidden !important; }'
        });

        console.log("\n--- Issues Found ---\n");
        issues.forEach(i => {
            console.log(`[${i.type.toUpperCase()}] ${i.code}: ${i.message}`);
            console.log(`Context: ${i.context}`);
            if (i.selector) console.log(`Selector: ${i.selector}`);
            console.log('---');
        });

        // Check for specific silent update expectation
        const silentUpdates = issues.filter(i => i.code === 'silent-update');
        if (silentUpdates.length > 0) {
            console.log(`\nSUCCESS: Found ${silentUpdates.length} silent update warnings.`);
            silentUpdates.forEach(su => console.log('Found:', su.message));
        } else {
            console.log("\nFAIL: No silent update warnings found.");
        }

    } catch (e) {
        console.error("Scan Failed:", e);
    }
})();
