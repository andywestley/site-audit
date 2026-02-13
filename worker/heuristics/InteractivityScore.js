/**
 * Core scoring logic.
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

    try {
        // 1. Interactive Elements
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

        // 4. Event Handlers
        const handlers = doc.querySelectorAll('[onclick], [onchange], [onsubmit], [ng-click], [v-on], [data-action], [data-toggle], [hx-post], [hx-get]');
        details.handlers = handlers.length;
        score += (handlers.length * 2);

        // 5. Complexity (Scripts)
        const scripts = doc.querySelectorAll('script');
        details.scripts = scripts.length;
        if (scripts.length > 0) score += 2; // Base bonus for having any JS
        if (scripts.length > 5) score += 5; // SPA likelihood bonus

    } catch (e) {
        console.warn("InteractivityScore calculation error:", e.message);
    }

    return {
        score: Math.min(Math.round(score), 100),
        details: details
    };
}

const InteractivityScore = {
    async calculate(page) {
        try {
            // Self-contained logic inside evaluate for robustness
            return await page.evaluate(() => {
                let s = 0;
                const d = { buttons: 0, inputs: 0, links: 0, aria: 0, handlers: 0, scripts: 0 };
                try {
                    const btns = document.querySelectorAll('button:not([disabled]), [role="button"], .btn, .button, input[type="submit"], input[type="button"]');
                    d.buttons = btns.length;
                    s += (btns.length * 2);

                    const inps = document.querySelectorAll('input:not([type="hidden"]), select, textarea');
                    d.inputs = inps.length;
                    s += (inps.length * 2);

                    const lnks = document.querySelectorAll('a[href]');
                    d.links = lnks.length;
                    s += (lnks.length * 0.5);

                    const aria = document.querySelectorAll('[aria-expanded], [aria-checked], [aria-selected], [aria-controls]');
                    d.aria = aria.length;
                    s += (aria.length * 3);

                    const hands = document.querySelectorAll('[onclick], [onchange], [onsubmit], [ng-click], [v-on], [data-action], [data-toggle], [hx-post], [hx-get]');
                    d.handlers = hands.length;
                    s += (hands.length * 2);

                    const scrs = document.querySelectorAll('script');
                    d.scripts = scrs.length;
                    if (scrs.length > 0) s += 2;
                    if (scrs.length > 5) s += 5;
                } catch (e) { }

                return {
                    score: Math.min(Math.round(s), 100),
                    details: d
                };
            });
        } catch (e) {
            return { score: 0, details: {}, error: e.message };
        }
    },

    calculateFromDocument(doc) {
        return calculateScore(doc);
    }
};

module.exports = InteractivityScore;
