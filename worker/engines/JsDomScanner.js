const { JSDOM } = require('jsdom');
const axios = require('axios');
const Logger = require('../../Logger');
const logger = new Logger();
const StaticScanner = require('./StaticScanner');

class JsDomScanner {
    /**
     * Fallback scanner that bypasses Puppeteer and evaluates accessibility 
     * on statically fetched HTML using JSDOM.
     */
    static async run(url, options = {}) {
        try {
            if (options.scanLog) options.scanLog.push(`Starting JSDOM scan for ${url}...`);
            const resp = await axios.get(url, { timeout: 30000 });
            const source = resp.data;

            if (options.scanLog) options.scanLog.push(`JSDOM parsing page source...`);
            const dom = new JSDOM(source, { runScripts: 'dangerously', resources: 'usable' });

            // Axe requires window, document, Node, and Element to be global in Node environments
            // to satisfy its environment checks.
            global.window = dom.window;
            global.document = dom.window.document;
            global.Node = dom.window.Node;
            global.Element = dom.window.Element;

            // FIX: Re-require axe-core to pick up the new globals
            delete require.cache[require.resolve('axe-core')];
            const axeCoreInstance = require('axe-core');

            // Configure Axe for JSDOM
            const availableRules = axeCoreInstance.getRules().map(r => r.ruleId);
            const jsdomConfig = { ...StaticScanner.AXE_CONFIG };
            
            // Filter out unknown rules 
            const verifiedRules = {};
            if (jsdomConfig.rules) {
                for (const [ruleId, ruleConfig] of Object.entries(jsdomConfig.rules)) {
                    if (availableRules.includes(ruleId)) {
                        verifiedRules[ruleId] = ruleConfig;
                    }
                }
            }
            jsdomConfig.rules = verifiedRules;
            
            // Always disable color-contrast in JSDOM as it requires layout
            jsdomConfig.rules['color-contrast'] = { enabled: false };

            if (options.scanLog) options.scanLog.push(`Running Axe Analysis inside JSDOM...`);
            let results;
            try {
                results = await axeCoreInstance.run(dom.window.document, jsdomConfig);
            } finally {
                // Cleanup globals to avoid side effects in other parts of the worker
                delete global.window;
                delete global.document;
                delete global.Node;
                delete global.Element;

                // Cleanup axe-core from cache to avoid polluting future requires
                delete require.cache[require.resolve('axe-core')];
            }

            logger.info(`JSDOM Scan finished. Found ${results.violations.length} violations.`);
            if (options.scanLog) options.scanLog.push(`JSDOM Scan finished. Complete.`);

            // Cleanup
            dom.window.close();

            return StaticScanner.processResults(results, source);

        } catch (error) {
            logger.error(`JSDOM Scan Failed: ${error.message}`);
            if (options.scanLog) options.scanLog.push(`ERROR: JSDOM Scan Failed: ${error.message}`);
            throw { custom: true, status: 'error', reason: `JSDOM Failed: ${error.message}` };
        }
    }
}

module.exports = JsDomScanner;
