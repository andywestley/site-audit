/**
 * Core scoring logic that can run in both Node (JSDOM) and Browser contexts.
 */
function calculateScore(doc) {
    let score = 0;
    const details = {
        buttons: 0,
        inputs: 0,
        links: 0,
        aria: 0,
        handlers: 0,
        scripts: 0
    };

    // 1. Interactive Elements
    // Broadened to include common button classes and submit inputs
    const buttons = doc.querySelectorAll('button:not([disabled]), [role="button"], .btn, .button, input[type="submit"], input[type="button"]');
    details.buttons = buttons.length;
    score += (buttons.length * 2);

    const inputs = doc.querySelectorAll('input:not([type="hidden"]), select, textarea');
    details.inputs = inputs.length;
    score += (inputs.length * 2);

    // 2. Navigation (Lower weight, as links are standard)
    const links = doc.querySelectorAll('a[href]');
    details.links = links.length;
    score += (links.length * 0.5);

    // 3. State Indicators (High value for Apps)
    const ariaState = doc.querySelectorAll('[aria-expanded], [aria-checked], [aria-selected], [aria-controls]');
    details.aria = ariaState.length;
    score += (ariaState.length * 3);

    // 4. Event Handlers (Heuristic: Check for common angular/vue/react/htmx patterns in attributes)
    const handlers = doc.querySelectorAll('[onclick], [onchange], [onsubmit], [ng-click], [v-on], [data-action], [data-toggle], [hx-post], [hx-get]');
    details.handlers = handlers.length;
    score += (handlers.length * 2);

    // 5. Complexity (Scripts)
    const scripts = doc.querySelectorAll('script');
    details.scripts = scripts.length;
    if (scripts.length > 0) score += 2; // Base bonus for having any JS
    if (scripts.length > 5) score += 5; // SPA likelihood bonus

    return {
        score: Math.min(Math.round(score), 100), // Cap at 100
        details: details
    };
}

const InteractivityScore = {
    /**
     * Analyzes the page DOM to calculate an interactivity score via Puppeteer.
     * @param {object} page Puppeteer page object
     * @returns {Promise<object>} Score and breakdown details
     */
    async calculate(page) {
        try {
            return await page.evaluate((fnString) => {
                const runner = new Function('doc', 'return (' + fnString + ')(doc)');
                return runner(document);
            }, calculateScore.toString());
        } catch (e) {
            return { score: 0, details: {}, error: e.message };
        }
    },

    /**
     * Analyzes a DOM document object directly (for JSDOM fallback).
     * @param {object} doc DOM Document object
     * @returns {object} Score and breakdown details
     */
    calculateFromDocument(doc) {
        return calculateScore(doc);
    }
};

module.exports = InteractivityScore;
