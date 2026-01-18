const puppeteer = require('puppeteer');
const axeCore = require('axe-core');
const fs = require('fs');
const Logger = require('../Logger');
const logger = new Logger();

// Map axe-core source (or read from node_modules if needed)
// Actually requiring axe-core in node context gives us the object, we need existing source to inject.
// puppeteer needs the *string* content of the script.
// Fortunately `axe-core` package usually has `axe.source`.
const axeSource = axeCore.source;

const AXE_CONFIG = {
    runOnly: {
        type: 'tag',
        values: [
            'wcag2a', 'wcag2aa', 'wcag2aaa',
            'wcag21a', 'wcag21aa', 'wcag21aaa',
            'wcag22a', 'wcag22aa', 'wcag22aaa',
            'best-practice', 'section508', 'cat.aria'
        ]
    },
    rules: {
        'color-contrast': { enabled: true }
    }
};

class Scanner {
    async scan(url) {
        let browser = null;
        try {
            logger.info(`Starting scan for: ${url}`);

            // Launch Browser
            browser = await puppeteer.launch({
                headless: 'new',
                args: ['--no-sandbox', '--disable-setuid-sandbox'] // Helper for some Linux envs (e.g. Docker)
            });

            const page = await browser.newPage();

            // Set Viewport to standard Desktop
            await page.setViewport({ width: 1280, height: 1024 });

            // Set User Agent
            await page.setUserAgent('AccessibilityAnalyser/3.0 (Puppeteer)');

            // Navigate
            // Using networkidle0 to ensure mostly finished loading (good for contrast)
            // Timeout 60s
            const response = await page.goto(url, { waitUntil: 'networkidle0', timeout: 60000 });

            // Check Status
            const status = response ? response.status() : 0;
            if (status >= 400) {
                const isUnscannable = [401, 403, 404, 405, 410].includes(status);
                if (isUnscannable) throw { custom: true, status: 'unscannable', code: status };
                throw new Error(`HTTP ${status}`);
            }

            // Inject Axe
            await page.evaluate(axeSource);

            // Run Axe
            // We pass config into evaluate context
            const results = await page.evaluate(async (config) => {
                // Ensure axe is defined
                if (typeof axe === 'undefined') throw new Error('Axe not loaded');
                return await axe.run(document, config);
            }, AXE_CONFIG);

            // Map Results
            const mappedIssues = [];
            const processViolation = (v, type) => {
                v.nodes.forEach(node => {
                    // Try to guess line number from HTML source string if possible?
                    // Puppeteer doesn't easily give line numbers for DOM elements. 
                    // We can accept null line numbers for now (the UI handles "Line Unknown").
                    // Or we could fetch raw HTML separately just for line mapping (expensive).

                    const tags = v.tags.filter(t =>
                        t.startsWith('wcag') ||
                        t === 'best-practice' ||
                        t === 'section508' ||
                        t.startsWith('cat.')
                    );

                    if (type === 'warning' && !tags.includes('review-item')) {
                        tags.push('review-item');
                    }

                    // Context / Failure Summary
                    let context = node.html;
                    if (node.failureSummary) {
                        const cleanSummary = node.failureSummary.replace(/^Fix (any|all) of the following:\s*/i, '').trim();
                        context += '|||' + cleanSummary;
                    }

                    mappedIssues.push({
                        code: v.id,
                        message: v.help,
                        type: type,
                        context: context,
                        selector: node.target.join(', '),
                        wcag: tags.join(', '),
                        lineNumber: null // Puppeteer doesn't support source line mapping natively
                    });
                });
            };

            results.violations.forEach(v => processViolation(v, 'error'));
            results.incomplete.forEach(v => processViolation(v, 'warning'));

            logger.info(`Scan complete for ${url}. Found ${mappedIssues.length} issues.`);
            return mappedIssues;

        } catch (error) {
            if (error.custom) throw error;
            logger.error(`Scanner Error [${url}]`, { error: error.message });
            throw error;
        } finally {
            if (browser) await browser.close();
        }
    }
}

module.exports = new Scanner();
