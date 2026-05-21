/**
 * @file InteractivityScore.js
 * @description Logic for calculating a page's "Interactivity Score" based on the density of interactive elements and script complexity.
 * @author Site Audit
 */
/**
 * Shared scoring rules and weights.
 */
const SCORING_RULES = {
    // 1. Elements (Selector, Weight)
    elements: [
        { selector: 'button:not([disabled])', weight: 2, label: 'buttons' },
        { selector: '[role="button"]', weight: 2, label: 'buttons' },
        { selector: '.btn, .button', weight: 2, label: 'buttons' },
        { selector: 'input:not([type="hidden"])', weight: 2, label: 'inputs' },
        { selector: 'select, textarea', weight: 2, label: 'inputs' },
        { selector: 'summary', weight: 1.5, label: 'buttons' },
        { selector: 'a[href]', weight: 0.5, label: 'links' }
    ],
    // 2. ARIA States (Indicative of App-like behavior)
    aria: [
        { selector: '[aria-expanded]', weight: 3 },
        { selector: '[aria-checked]', weight: 3 },
        { selector: '[aria-selected]', weight: 3 },
        { selector: '[aria-controls]', weight: 3 },
        { selector: '[aria-haspopup]', weight: 3 },
        { selector: '[aria-pressed]', weight: 3 }
    ],
    // 3. Event Handlers & Dynamic Bindings
    handlers: [
        { selector: '[onclick], [onchange], [onsubmit], [oninput]', weight: 2 },
        { selector: '[onkeydown], [onkeyup], [onkeypress]', weight: 1.5 },
        { selector: '[onfocus], [onblur]', weight: 1 },
        { selector: '[ng-click], [v-on], [\\@click], [data-action], [data-toggle]', weight: 2 },
        { selector: '[hx-post], [hx-get], [hx-trigger], [hx-swap]', weight: 2 }
    ]
};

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
        // 1. Elements
        SCORING_RULES.elements.forEach(rule => {
            const count = doc.querySelectorAll(rule.selector).length;
            if (count > 0) {
                details[rule.label] = (details[rule.label] || 0) + count;
                score += (count * rule.weight);
            }
        });

        // 2. ARIA
        SCORING_RULES.aria.forEach(rule => {
            const count = doc.querySelectorAll(rule.selector).length;
            if (count > 0) {
                details.aria += count;
                score += (count * rule.weight);
            }
        });

        // 3. Handlers
        SCORING_RULES.handlers.forEach(rule => {
            const count = doc.querySelectorAll(rule.selector).length;
            if (count > 0) {
                details.handlers += count;
                score += (count * rule.weight);
            }
        });

        // 4. Complexity (Scripts)
        const scripts = doc.querySelectorAll('script');
        details.scripts = scripts.length;
        if (scripts.length > 0) score += 2;
        if (scripts.length > 5) score += 5;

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
            // Pass the SCORING_RULES to the browser context
            return await page.evaluate((rules) => {
                let s = 0;
                const d = { buttons: 0, inputs: 0, links: 0, aria: 0, handlers: 0, scripts: 0 };
                try {
                    rules.elements.forEach(r => {
                        const c = document.querySelectorAll(r.selector).length;
                        if (c > 0) {
                            d[r.label] = (d[r.label] || 0) + c;
                            s += (c * r.weight);
                        }
                    });
                    rules.aria.forEach(r => {
                        const c = document.querySelectorAll(r.selector).length;
                        if (c > 0) {
                            d.aria += c;
                            s += (c * r.weight);
                        }
                    });
                    rules.handlers.forEach(r => {
                        const c = document.querySelectorAll(r.selector).length;
                        if (c > 0) {
                            d.handlers += c;
                            s += (c * r.weight);
                        }
                    });
                    const scrs = document.querySelectorAll('script');
                    d.scripts = scrs.length;
                    if (scrs.length > 0) s += 2;
                    if (scrs.length > 5) s += 5;
                } catch (e) { }

                return {
                    score: Math.min(Math.round(s), 100),
                    details: d
                };
            }, SCORING_RULES);
        } catch (e) {
            return { score: 0, details: {}, error: e.message };
        }
    },

    calculateFromDocument(doc) {
        return calculateScore(doc);
    }
};

module.exports = InteractivityScore;
