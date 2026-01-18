const scanner = require('./scanner');

// Get URL from command line arg or default to example.com
const url = process.argv[2] || 'https://example.com';

console.log(`\n--- Starting Manual Scan Test ---`);
console.log(`Target: ${url}`);
console.log(`Using Node environment to run scanner.js...\n`);

async function runTest() {
    try {
        const issues = await scanner.scan(url);

        console.log(`\n✅ Scan Complete!`);
        console.log(`----------------------------------------`);
        console.log(`Total Issues Found: ${issues.length}`);

        // Count by type
        const errors = issues.filter(i => i.type === 'error').length;
        const warnings = issues.filter(i => i.type === 'warning').length;
        console.log(`Errors:   ${errors}`);
        console.log(`Warnings: ${warnings}`);
        console.log(`----------------------------------------`);

        if (issues.length > 0) {
            console.log('First 3 issues found:');
            issues.slice(0, 3).forEach(i => {
                console.log(` - [${i.code}] ${i.message} (${i.selector})`);
            });
        }

    } catch (error) {
        console.error(`\n❌ Scan Failed!`);
        console.error(`----------------------------------------`);
        console.error(error);
        if (error.response) {
            console.error('Response Status:', error.response.status);
        }
    }
}

runTest();
