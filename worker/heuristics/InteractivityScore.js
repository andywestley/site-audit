const InteractivityScore = {
    /**
     * Analyzes the page DOM to calculate an interactivity score.
     * @param {object} page Puppeteer page object
     * @returns {Promise<object>} Score and breakdown details
     */
    async calculate(page) {
        return await page.evaluate(() => {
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
            const buttons = document.querySelectorAll('button, [role="button"]');
            details.buttons = buttons.length;
            score += (buttons.length * 2);

            const inputs = document.querySelectorAll('input:not([type="hidden"]), select, textarea');
            details.inputs = inputs.length;
            score += (inputs.length * 2);

            // 2. Navigation (Lower weight, as links are standard)
            const links = document.querySelectorAll('a[href]');
            details.links = links.length;
            score += (links.length * 0.5);

            // 3. State Indicators (High value for Apps)
            const ariaState = document.querySelectorAll('[aria-expanded], [aria-checked], [aria-selected], [aria-controls]');
            details.aria = ariaState.length;
            score += (ariaState.length * 3);

            // 4. Event Handlers (Heuristic: Check for common angular/vue/react patterns in attributes)
            // Note: We can't easily see .addEventListener w/o CDP, but we can see attributes.
            const handlers = document.querySelectorAll('[onclick], [ng-click], [v-on], [data-action], [data-toggle]');
            details.handlers = handlers.length;
            score += (handlers.length * 2);

            // 5. Complexity (Scripts)
            const scripts = document.querySelectorAll('script[src]');
            details.scripts = scripts.length;
            if (scripts.length > 5) score += 5; // SPA likelihood bonus

            return {
                score: Math.min(Math.round(score), 100), // Cap at 100
                details: details
            };
        });
    }
};

module.exports = InteractivityScore;
