const lighthouse = require('lighthouse').default || require('lighthouse');
const Logger = require('../../Logger');
const logger = new Logger();

class LighthouseScanner {
    static async run(page, options = {}) {
        try {
            if (options.scanLog) options.scanLog.push("Starting Lighthouse scan (Insights)...");

            const url = page.url();
            const browser = page.browser();
            const endpoint = browser.wsEndpoint();

            // Extract port for dynamic discovery
            const wsUrl = new URL(endpoint);
            const port = wsUrl.port;

            // Lighthouse 10+ support for puppeteer browsers via wsEndpoint
            // Note: We need to pass it in the flags or settings depending on LH version.
            // Using the recommended pattern for LH 10+
            const config = {
                extends: 'lighthouse:default',
                settings: {
                    onlyCategories: ['performance', 'best-practices', 'seo'],
                    // Explicitly skip accessibility to avoid duplication with Axe
                    skipAudits: ['accessibility-score', 'aria-allowed-attr', 'aria-hidden-body', 'aria-required-attr', 'aria-required-children', 'aria-required-parent', 'aria-roles', 'aria-valid-attr-value', 'aria-valid-attr', 'audio-caption', 'button-name', 'bypass', 'color-contrast', 'definition-list', 'dlitem', 'document-title', 'duplicate-id-active', 'duplicate-id-aria', 'frame-title', 'html-has-lang', 'html-lang-valid', 'image-alt', 'input-image-alt', 'label', 'layout-table', 'link-name', 'list', 'listitem', 'meta-refresh', 'meta-viewport', 'object-alt', 'tabindex', 'td-headers-attr', 'th-has-data-cells', 'valid-lang', 'video-caption']
                }
            };

            const result = await lighthouse(url, {
                port: port,
                disableStorageReset: true,
                output: 'json'
            }, config);

            if (!result || !result.lhr) {
                throw new Error("Lighthouse failed to produce a report.");
            }

            const lhr = result.lhr;
            const issues = [];

            // 1. Audit Failures as Issues
            for (const [id, audit] of Object.entries(lhr.audits)) {
                // Focus on failed audits that have a score
                if (audit.score !== null && audit.score < 0.9 && audit.score !== 1) {
                    issues.push({
                        code: id,
                        message: audit.title + (audit.displayValue ? `: ${audit.displayValue}` : ''),
                        context: audit.description,
                        selector: '',
                        type: audit.score < 0.5 ? 'error' : 'warning',
                        wcag: 'best-practice',
                        source_type: 'lighthouse'
                    });
                }
            }

            // 2. Scores as a Metric Issue
            const metrics = {
                performance: Math.round((lhr.categories.performance?.score || 0) * 100),
                seo: Math.round((lhr.categories.seo?.score || 0) * 100),
                bestPractices: Math.round((lhr.categories['best-practices']?.score || 0) * 100)
            };

            issues.push({
                code: 'METRIC_LIGHTHOUSE',
                message: JSON.stringify(metrics),
                source_type: 'lighthouse',
                type: 'info',
                wcag: 'best-practice'
            });

            if (options.scanLog) options.scanLog.push("Lighthouse scan complete.");
            return issues;

        } catch (error) {
            logger.error(`Lighthouse Scanner failed: ${error.message}`);
            if (options.scanLog) options.scanLog.push(`Lighthouse failed: ${error.message}`);
            return [];
        }
    }
}

module.exports = LighthouseScanner;
