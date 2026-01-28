const Scanner = require('./worker/scanner');
const fs = require('fs');
const path = require('path');

(async () => {
    try {
        const journeyPath = path.join(__dirname, 'interactivity journeys -json/05 - silent update.json');
        const journeyRaw = fs.readFileSync(journeyPath, 'utf8');
        const journey = JSON.parse(journeyRaw);

        // Add ID and Name as expected by scanner
        journey.id = 999;
        journey.name = "Test Silent Update";
        journey.start_url = "https://inaccessible.andrewwestley.co.uk/journeys/silent_update.php";

        console.log("Starting Scan...");
        const issues = await Scanner.scanJourney(journey);

        console.log("Scan Complete. Analyzing results...");
        const silentUpdates = issues.filter(i => i.code === 'silent-update');

        if (silentUpdates.length > 0) {
            console.log("SUCCESS: Detected Silent Update(s)!");
            silentUpdates.forEach(i => {
                console.log(`- ${i.message} (Selector: ${i.selector})`);
            });
        } else {
            console.error("FAILURE: No Silent Update detected.");
            const logIssue = issues.find(i => i.code === 'interaction-log');
            if (logIssue) {
                fs.writeFileSync('debug_interaction_logs.json', logIssue.context.split('|||')[1] || '{}');
                console.log("Saved interaction logs to debug_interaction_logs.json");
            }
            fs.writeFileSync('debug_all_issues.json', JSON.stringify(issues, null, 2));
        }

    } catch (e) {
        console.error("Error:", e);
    }
})();
