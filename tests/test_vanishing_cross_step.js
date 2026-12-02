const scanner = require('../worker/scanner');

// Mock History (Step 1)
const mockHistory = [
    {
        timestamp: 1000,
        type: 'mutation-visual',
        target: {
            selector: 'div.toast.show',
            tagName: 'DIV',
            text: 'Vanishing Toast'
        }
    }
];

// Mock Logs (Step 2 - The Wait Step)
const mockLogsStep2 = [
    {
        timestamp: 3000,
        type: 'mutation-removal',
        target: {
            selector: 'div.toast', // Class changed
            tagName: 'DIV',
            text: 'Vanishing Toast'
        }
    }
];

console.log("--- Test Case 4: Cross-Step Vanishing (Should Fail) ---");
// Simulate Step 2 Check
const issues4 = scanner.checkVanishingContent(mockLogsStep2, mockHistory, 2);
console.log(JSON.stringify(issues4, null, 2));

console.log("\n--- Test Case 5: Cross-Step with Interaction (Should Pass) ---");
const mockLogsInteraction = [
    {
        timestamp: 2500,
        type: 'click',
        target: { tagName: 'BODY' }
    },
    {
        timestamp: 3000,
        type: 'mutation-removal',
        target: { selector: 'div.toast', tagName: 'DIV', text: 'Vanishing Toast' }
    }
];
const issues5 = scanner.checkVanishingContent(mockLogsInteraction, mockHistory, 2);
console.log(JSON.stringify(issues5, null, 2));
