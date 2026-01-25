const fs = require('fs');
const path = require('path');
const scanner = require('./scanner');
const Logger = require('../Logger');

// Mock Logger to output to console
const logger = new Logger();
logger.info = (msg) => console.log(`[INFO] ${msg}`);
logger.warn = (msg) => console.warn(`[WARN] ${msg}`);
logger.error = (msg, meta) => console.error(`[ERROR] ${msg}`, meta || '');
logger.debug = (msg) => console.log(`[DEBUG] ${msg}`);

// Helper: Convert Chrome JSON to Internal Format
function convertChromeSteps(json) {
    if (typeof json === 'string') json = JSON.parse(json);
    const newSteps = [];

    if (json.steps && Array.isArray(json.steps)) {
        json.steps.forEach(s => {
            if (s.type === 'navigate') {
                newSteps.push({ type: 'navigate', url: s.url, value: s.url });
            } else if (s.type === 'click') {
                const selector = pickSelector(s.selectors);
                newSteps.push({ type: 'click', selector: selector });
            } else if (s.type === 'change') {
                const selector = pickSelector(s.selectors);
                newSteps.push({ type: 'type', selector: selector, value: s.value });
            } else if (s.type === 'keyDown') {
                // Ignore for now
            }
        });
    }
    return newSteps;
}

function pickSelector(selectors) {
    if (!selectors || !selectors.length) return 'body';
    const flat = selectors.flat();
    const idSel = flat.find(s => s.startsWith('#'));
    if (idSel) return idSel;
    const classSel = flat.find(s => s.startsWith('.'));
    if (classSel) return classSel;
    return flat[0];
}

async function runDebug() {
    const inputPath = path.join(__dirname, 'debug_input.json');

    if (!fs.existsSync(inputPath)) {
        console.error("Error: 'worker/debug_input.json' not found. Please create it with your Chrome Recording JSON.");
        process.exit(1);
    }

    const rawJson = fs.readFileSync(inputPath, 'utf8');
    let journeyData;

    try {
        journeyData = JSON.parse(rawJson);
    } catch (e) {
        console.error("Invalid JSON:", e.message);
        process.exit(1);
    }

    console.log("--- Starting Debug Scan ---");
    console.log(`Title: ${journeyData.title}`);

    // Convert
    const steps = convertChromeSteps(journeyData);
    console.log(`Converted ${steps.length} steps.`);

    const journeyMock = {
        id: 'DEBUG_' + Date.now(),
        name: journeyData.title || 'Debug Journey',
        steps: steps,
        start_url: steps.find(s => s.type === 'navigate')?.url
    };

    try {
        // Mock Options - Assuming the user accepts cookies in real journey
        const options = {
            cookieSelector: '.accept-all'
        };
        const issues = await scanner.scanJourney(journeyMock, options);

        console.log("\n--- Debug Results ---");
        console.log(`Total Issues Found: ${issues.length}`);

        issues.forEach((issue, i) => {
            const color = issue.type === 'error' ? '\x1b[31m' : (issue.type === 'warning' ? '\x1b[33m' : '\x1b[36m');
            const reset = '\x1b[0m';
            console.log(`\n${color}[${issue.type.toUpperCase()}] ${issue.message}${reset}`);
            console.log(`   Code: ${issue.code}`);
            console.log(`   Context: ${issue.context}`);
            console.log(`   Selector: ${issue.selector}`);
        });

    } catch (err) {
        console.error("Scan Failed:", err);
    }
}

runDebug();
