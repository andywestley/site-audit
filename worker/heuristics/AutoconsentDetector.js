/**
 * @file AutoconsentDetector.js
 * @description Integrates DuckDuckGo Autoconsent rules database for CMP detection and suppression.
 * @author Site Audit
 */

const Logger = require('../../Logger');
const logger = new Logger();

let cachedCandidates = null;
let cachedPrehideSelectors = null;

class AutoconsentDetector {
    /**
     * Human-friendly formatter for CMP rule names.
     */
    static formatCmpName(rawName) {
        if (!rawName) return 'Unknown CMP';
        const overrides = {
            'onetrust': 'OneTrust',
            'cookiebot': 'Cookiebot',
            'cookiebot-be': 'Cookiebot',
            'cookieyes': 'CookieYes',
            'civic-cookie-control': 'Civic Cookie Control',
            'cookiehub': 'CookieHub',
            'cookiefirst': 'CookieFirst',
            'cookieinformation': 'Cookie Information',
            'trustarc-newcm': 'TrustArc',
            'trust360': 'Trust360',
            'axeptio': 'Axeptio',
            'appconsent': 'AppConsent',
            'quantcast': 'Quantcast Choice',
            'didomi': 'Didomi',
            'usercentrics': 'Usercentrics',
            'klaro': 'Klaro',
            'complianz': 'Complianz',
            'iubenda': 'Iubenda',
            'borlabs': 'Borlabs Cookie',
            'real-cookie-banner': 'Real Cookie Banner',
            'sourcepoint': 'Sourcepoint'
        };

        const clean = rawName.toLowerCase().trim();
        if (overrides[clean]) return overrides[clean];

        // Format slug-like names: 'my-cookie-banner' -> 'My Cookie Banner'
        return clean
            .replace(/[-_.]+/g, ' ')
            .replace(/\b\w/g, c => c.toUpperCase())
            .replace(/\bCmp\b/i, 'CMP')
            .replace(/\bGdpr\b/i, 'GDPR')
            .trim();
    }

    /**
     * Recursively extracts the first clickable button selector from optIn actions.
     */
    static extractOptInSelector(optInSteps) {
        if (!optInSteps || !Array.isArray(optInSteps)) return null;

        for (const step of optInSteps) {
            if (typeof step.waitForThenClick === 'string') return step.waitForThenClick;
            if (typeof step.click === 'string') return step.click;
            if (step.then) {
                const inner = this.extractOptInSelector(step.then);
                if (inner) return inner;
            }
            if (step.else) {
                const inner = this.extractOptInSelector(step.else);
                if (inner) return inner;
            }
        }
        return null;
    }

    /**
     * Initializes and caches candidate rules for high-speed in-browser evaluation.
     */
    static getCandidates() {
        if (cachedCandidates) return cachedCandidates;

        try {
            const rulesData = require('@duckduckgo/autoconsent/rules/rules.json');
            const rules = rulesData.autoconsent || rulesData || [];

            cachedCandidates = rules
                .filter(r => r.detectCmp && Array.isArray(r.detectCmp) && r.detectCmp.length > 0)
                .map(r => {
                    // Extract first selector condition
                    const condition = r.detectCmp.find(c => c.exists || c.visible) || {};
                    const selector = condition.exists || condition.visible || null;
                    const optInSelector = this.extractOptInSelector(r.optIn);
                    const prehide = Array.isArray(r.prehideSelectors) ? r.prehideSelectors.join(', ') : null;

                    return {
                        name: r.name,
                        displayName: this.formatCmpName(r.name),
                        selector: selector,
                        actionSelector: optInSelector || prehide || (typeof selector === 'string' ? selector : null)
                    };
                })
                .filter(c => !!c.selector);

            return cachedCandidates;
        } catch (e) {
            logger.warn(`AutoconsentDetector: Failed to load rules: ${e.message}`);
            return [];
        }
    }

    /**
     * Retrieves all prehide CSS selectors from DuckDuckGo Autoconsent.
     */
    static getPrehideSelectors() {
        if (cachedPrehideSelectors) return cachedPrehideSelectors;

        try {
            const rulesData = require('@duckduckgo/autoconsent/rules/rules.json');
            const rules = rulesData.autoconsent || rulesData || [];
            const set = new Set();

            rules.forEach(r => {
                if (Array.isArray(r.prehideSelectors)) {
                    r.prehideSelectors.forEach(s => {
                        if (typeof s === 'string' && s.trim()) set.add(s.trim());
                    });
                }
            });

            cachedPrehideSelectors = Array.from(set);
            return cachedPrehideSelectors;
        } catch (e) {
            return [];
        }
    }

    /**
     * Evaluates candidate rules against the current Puppeteer page.
     * @param {object} page - Puppeteer page
     * @returns {Promise<{platform: string, selector: string}|null>}
     */
    static async detect(page) {
        try {
            const candidates = this.getCandidates();
            if (!candidates.length) return null;

            const matched = await page.evaluate((list) => {
                function matchSelector(doc, sel) {
                    if (typeof sel === 'string') {
                        return !!doc.querySelector(sel);
                    }
                    if (Array.isArray(sel)) {
                        let curr = doc;
                        for (const s of sel) {
                            if (!curr) return false;
                            if (curr.shadowRoot) curr = curr.shadowRoot;
                            if (curr.contentDocument) curr = curr.contentDocument;
                            const el = curr.querySelector(s);
                            if (!el) return false;
                            curr = el;
                        }
                        return true;
                    }
                    return false;
                }

                for (const item of list) {
                    try {
                        if (matchSelector(document, item.selector)) {
                            return {
                                name: item.displayName || item.name,
                                selector: item.actionSelector || (typeof item.selector === 'string' ? item.selector : '')
                            };
                        }
                    } catch (e) {}
                }
                return null;
            }, candidates);

            if (matched) {
                return {
                    platform: matched.name,
                    selector: matched.selector
                };
            }

            return null;
        } catch (error) {
            logger.warn(`AutoconsentDetector: Evaluation error: ${error.message}`);
            return null;
        }
    }
}

module.exports = AutoconsentDetector;
