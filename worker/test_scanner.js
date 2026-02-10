const Scanner = require('./scanner');
const fs = require('fs');

async function run() {
    try {
        const input = JSON.parse(fs.readFileSync('worker/debug_input.json', 'utf8'));
        const issues = await Scanner.scanJourney(input);
        console.log(JSON.stringify(issues, null, 2));
    } catch (e) {
        console.error(e);
    }
}

run();
