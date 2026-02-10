const Scanner = require('./scanner');
const fs = require('fs');

async function run() {
    try {
        const input = JSON.parse(fs.readFileSync('worker/debug_input_color.json', 'utf8'));
        const issues = await Scanner.scanJourney(input);

        // Filter for color-dependency issues
        const colorIssues = issues.filter(i => i.code === 'color-dependency');
        console.log('--- COLOR DEPENDENCY ISSUES ---');
        console.log(JSON.stringify(colorIssues, null, 2));

    } catch (e) {
        console.error(e);
    }
}

run();
