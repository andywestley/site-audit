const Scanner = require('./scanner');
const fs = require('fs');

async function run() {
    try {
        const input = JSON.parse(fs.readFileSync('worker/debug_input_captcha.json', 'utf8'));
        const issues = await Scanner.scanJourney(input);

        // Filter for captcha issues
        const captchaIssues = issues.filter(i => i.code === 'visual-only-captcha');
        console.log('--- CAPTCHA ISSUES ---');
        console.log(JSON.stringify(captchaIssues, null, 2));

    } catch (e) {
        console.error(e);
    }
}

run();
