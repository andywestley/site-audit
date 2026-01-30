const scanner = require('./worker/scanner.js');
const fs = require('fs');
const path = require('path');

async function run() {
    const journeyPath = path.join(__dirname, 'interactivity journeys -json/07 - keyboard trap.json');
    const journey = JSON.parse(fs.readFileSync(journeyPath, 'utf8'));
    // Add dummy ID if needed
    journey.id = 999;

    try {
        console.log("Starting scan...");
        const issues = await scanner.scanJourney(journey);
        const traps = issues.filter(i => i.code === 'keyboard-trap');

        console.log("\n--- Results ---");
        if (traps.length > 0) {
            console.log(`PASS: Detected ${traps.length} keyboard trap(s).`);
            traps.forEach(t => console.log(`- Step ${t.context}: ${t.message}`));
        } else {
            console.log("FAIL: No keyboard traps detected.");
        }
        process.exit(0);
    } catch (e) {
        console.error(e);
        process.exit(1);
    }
}

run();
