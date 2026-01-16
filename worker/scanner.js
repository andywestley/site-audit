const axios = require('axios');
const https = require('https');
const { JSDOM } = require('jsdom');
const axe = require('axe-core');
const Logger = require('../Logger');
const logger = new Logger();

const AXE_CONFIG = {
    runOnly: {
        type: 'tag',
        values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice']
    },
    rules: {
        'color-contrast': { enabled: false } // Disabled because JSDOM cannot render colors accurately
    }
};

class Scanner {
    async scan(url) {
        try {
            // 1. Fetch Content
            const response = await axios.get(url, {
                timeout: 30000,
                headers: { 'User-Agent': 'AccessibilityAnalyser/2.0 (Node)' },
                httpsAgent: new https.Agent({ rejectUnauthorized: false }),
                validateStatus: function (status) {
                    return status < 500; // Resolve 404s/403s so we can check them manually
                }
            });

            // Check Status explicitly
            if (response.status >= 400) {
                const isUnscannable = [401, 403, 404, 405, 410].includes(response.status);
                if (isUnscannable) {
                    throw { custom: true, status: 'unscannable', code: response.status };
                } else {
                    throw new Error(`HTTP ${response.status}`);
                }
            }

            // Check Content Type
            const contentType = response.headers['content-type'] || '';
            if (
                contentType.includes('application/pdf') ||
                contentType.includes('image/') ||
                contentType.includes('video/') ||
                contentType.includes('audio/') ||
                contentType.includes('application/zip') ||
                contentType.includes('application/octet-stream')
            ) {
                throw { custom: true, status: 'excluded', reason: 'content-type' };
            }

            const html = response.data;
            if (typeof html !== 'string') {
                // Attempted to parse binary as text?
                throw { custom: true, status: 'excluded', reason: 'binary' };
            }

            // 2. Analyze
            // Wrap analysis in a timeout to prevent AXE/JSDOM hangs on complex pages
            const analysisPromise = this.analyzeHtml(html, url);
            const timeoutPromise = new Promise((_, reject) => {
                setTimeout(() => reject({ custom: true, status: 'error', reason: 'analysis_timeout' }), 60000); // 60s limit
            });

            return await Promise.race([analysisPromise, timeoutPromise]);

        } catch (error) {
            if (error.custom) throw error; // Re-throw our custom status
            logger.error(`Scanner Error [${url}]`, { error: error.message });
            throw error;
        }
    }

    async analyzeHtml(html, url) {
        const dom = new JSDOM(html, {
            url: url,
            runScripts: "outside-only"
        });
        const { window } = dom;

        // Polyfills
        global.window = window;
        global.document = window.document;
        global.Node = window.Node;
        global.Element = window.Element;
        global.NodeList = window.NodeList;
        global.getComputedStyle = window.getComputedStyle;

        const results = await axe.run(window.document.documentElement, AXE_CONFIG);

        const mappedIssues = [];

        results.violations.forEach(v => {
            v.nodes.forEach(node => {
                // Calculate Line Number
                let lineNumber = null;
                if (node.html) {
                    const index = html.indexOf(node.html);
                    if (index !== -1) {
                        lineNumber = html.substring(0, index).split('\n').length;
                    }
                }

                mappedIssues.push({
                    code: v.id,
                    message: v.help,
                    type: 'error',
                    context: node.html,
                    selector: node.target.join(', '),
                    // Save ALL tags that are relevant (wcag, best-practice, section508, aria)
                    // Filter out internal axe tags if needed, but usually we want them all for reporting
                    wcag: v.tags.filter(t =>
                        t.startsWith('wcag') ||
                        t === 'best-practice' ||
                        t === 'section508' ||
                        t.startsWith('cat.')
                    ).join(', '),
                    lineNumber: lineNumber
                });
            });
        });

        return mappedIssues;
    }
}

module.exports = new Scanner();
