/**
 * @file LighthouseScanner.js
 * @description Performance, SEO, and Best Practice engine using Google Lighthouse. Translates LH audits into system-compatible issues.
 * @author Site Audit
 */
const lighthouse = require('lighthouse').default || require('lighthouse');
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const zlib = require('zlib');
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

            // Save pruned, gzip-compressed LHR for on-demand export without duplicating viewer assets
            if (options.pageId) {
                try {
                    const storageDir = path.resolve(__dirname, '../../data/lighthouse');
                    if (!fs.existsSync(storageDir)) {
                        fs.mkdirSync(storageDir, { recursive: true });
                    }

                    // Clone and prune heavy screenshot filmstrips
                    const pruned = JSON.parse(JSON.stringify(lhr));
                    if (pruned.audits) {
                        delete pruned.audits['screenshot-thumbnails'];
                        delete pruned.audits['final-screenshot'];
                    }
                    if (pruned.artifacts) {
                        delete pruned.artifacts;
                    }

                    const compressed = zlib.gzipSync(Buffer.from(JSON.stringify(pruned)));
                    const targetFile = path.join(storageDir, `${options.pageId}.json.gz`);
                    fs.writeFileSync(targetFile, compressed);
                    logger.info(`Saved compressed Lighthouse snapshot for page [${options.pageId}] (${Math.round(compressed.length / 1024)} KB)`);
                } catch (saveErr) {
                    logger.warn(`Failed to save compressed Lighthouse snapshot for page [${options.pageId}]: ${saveErr.message}`);
                }
            }

            const issues = [];

            // 0. Pre-process Categories for audit mapping
            const auditToCategory = {};
            for (const [catId, category] of Object.entries(lhr.categories)) {
                category.auditRefs.forEach(ref => {
                    if (!auditToCategory[ref.id]) auditToCategory[ref.id] = [];
                    auditToCategory[ref.id].push(category.title);
                });
            }

            // 1. Audit Failures as Issues
            const fullHtml = await page.content();

            for (const [id, audit] of Object.entries(lhr.audits)) {
                // Focus on failed audits that have a score
                if (audit.score !== null && audit.score < 0.9 && audit.score !== 1) {
                    const items = audit.details?.items || [];
                    const categories = auditToCategory[id] || ['Lighthouse'];
                    const categoryTag = categories.join(', ');

                    // If we have items and they contain node information, expand them
                    if (items.length > 0 && items.some(item => item.node)) {
                        for (const item of items) {
                            if (!item.node) continue;

                            const selector = item.node.selector || '';
                            const snippet = item.node.snippet || '';
                            const explanation = item.explanation || '';

                            // Standard format: Snippet ||| Explanation ||| MetaJSON
                            const context = snippet + "|||" + (explanation || audit.description || "") + "|||" + JSON.stringify(item);

                            // Line Number Detection
                            let lineNumber = 0;
                            if (fullHtml && snippet) {
                                const pos = fullHtml.indexOf(snippet);
                                if (pos !== -1) {
                                    lineNumber = fullHtml.substring(0, pos).split('\n').length;
                                }
                            }

                            // Stable match_hash: MD5(auditId + selector)
                            const match_hash = crypto.createHash('md5').update(id + ":" + selector).digest('hex');

                            issues.push({
                                code: id,
                                message: audit.title, // Static Title
                                context: context,
                                selector: selector,
                                type: audit.score < 0.5 ? 'error' : 'warning',
                                wcag: `best-practice,level-element,${categoryTag}`,
                                source_type: 'lighthouse',
                                match_hash: match_hash,
                                group: audit.group || '',
                                line_number: lineNumber
                            });
                        }
                    } else {
                        // Original mode: Single record for the audit or non-element audits
                        const detailsStr = audit.details ? JSON.stringify(audit.details) : "{}";
                        // Standard format: Snippet ||| Explanation ||| MetaJSON
                        const context = (audit.displayValue || "") + "|||" + (audit.description || "") + "|||" + detailsStr;

                        issues.push({
                            code: id,
                            message: audit.title,
                            context: context,
                            selector: '',
                            type: audit.score < 0.5 ? 'error' : 'warning',
                            wcag: `best-practice,level-page,${categoryTag}`,
                            source_type: 'lighthouse',
                            match_hash: id,
                            group: audit.group || ''
                        });
                    }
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
