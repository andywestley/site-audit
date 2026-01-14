const axios = require('axios');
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
                headers: { 'User-Agent': 'AccessibilityAnalyser/2.0 (Node)' }
            });
            const html = response.data;

            // 2. Analyze
            return await this.analyzeHtml(html, url);

        } catch (error) {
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
                mappedIssues.push({
                    code: v.id,
                    message: v.help,
                    type: 'error',
                    context: node.html,
                    wcag: v.tags.filter(t => t.startsWith('wcag')).join(', ')
                });
            });
        });

        return mappedIssues;
    }
}

module.exports = new Scanner();
