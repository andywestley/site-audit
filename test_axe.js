const { JSDOM } = require('jsdom');
const axe = require('axe-core');

// Sample HTML to test (representative of a real page)
const SAMPLE_HTML = `
<!DOCTYPE html>
<html lang="en">
<head><title>Test Page</title></head>
<body>
    <h1>Welcome</h1>
    <img src="logo.png"> <!-- Fail: Missing alt -->
    <button>Click me</button>
    <a href="#">Read more</a> <!-- Potentially suspicious link text -->
</body>
</html>
`;

(async () => {
    console.log("Starting Axe-core (JSDOM) Test...");
    console.log("1. Creating Virtual DOM with JSDOM...");

    try {
        const dom = new JSDOM(SAMPLE_HTML, { runScripts: "outside-only" });
        const { window } = dom;

        // Polyfill window required by axe-core
        global.window = window;
        global.document = window.document;
        global.Node = window.Node;
        global.Element = window.Element;
        global.NodeList = window.NodeList;

        console.log("2. Running Axe-core Analysis...");

        // Run Axe
        const results = await axe.run(window.document.documentElement);

        console.log(`   [SUCCESS] Analysis Complete.`);
        console.log(`   Violations Found: ${results.violations.length}`);

        if (results.violations.length > 0) {
            console.log("\n   --- VIOLATIONS REPORT ---");
            results.violations.forEach((v, i) => {
                console.log(`   ${i + 1}. [${v.id}] ${v.help}`);
                console.log(`      Impact: ${v.impact}`);
                console.log(`      Tags: ${v.tags.join(', ')}`);
            });
        }

        console.log("\nTEST PASSED: Axe-core is running successfully in JSDOM mode!");

    } catch (e) {
        console.error("\n[ERROR] Test Failed:");
        console.error(e);
        console.error(e.message);
    }
})();
