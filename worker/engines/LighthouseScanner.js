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
                }
            };

            const result = await lighthouse(url, {
                port: port,
                disableStorageReset: true,
                output: 'json',
                throttlingMethod: 'simulate',
                throttling: {
                    cpuSlowdownMultiplier: 2,
                    requestLatencyMs: 150,
                    downloadThroughputKbps: 1600,
                    uploadThroughputKbps: 750,
                }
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
                    // Normalize: Use static title for message, move dynamic values/details to context
                    // Format: DisplayValue ||| DetailsJSON ||| Description
                    const detailsStr = audit.details ? JSON.stringify(audit.details) : "{}";
                    const context = (audit.displayValue || "") + "|||" + detailsStr + "|||" + (audit.description || "");

                    issues.push({
                        code: id,
                        message: audit.title, // Static Title (e.g. "Max Potential First Input Delay")
                        context: context,
                        selector: '',
                        type: audit.score < 0.5 ? 'error' : 'warning',
                        wcag: 'best-practice',
                        source_type: 'lighthouse',
                        match_hash: id // Unique per audit type on a page
                    });
                }
            }

            // 2. Scores and Lab Data as a Metric Issue
            const metrics = {
                performance: Math.round((lhr.categories.performance?.score || 0) * 100),
                bestPractices: Math.round((lhr.categories['best-practices']?.score || 0) * 100),
                seo: Math.round((lhr.categories.seo?.score || 0) * 100),
                // Lab Data
                fcp: lhr.audits['first-contentful-paint']?.displayValue,
                lcp: lhr.audits['largest-contentful-paint']?.displayValue,
                cls: lhr.audits['cumulative-layout-shift']?.displayValue,
                tbt: lhr.audits['total-blocking-time']?.displayValue,
                si: lhr.audits['speed-index']?.displayValue,
                // Passing audit IDs for the "Passed Audits" section
                passedAudits: Object.keys(lhr.audits).filter(id => lhr.audits[id].score === 1).map(id => ({
                    id: id,
                    title: lhr.audits[id].title
                }))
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
