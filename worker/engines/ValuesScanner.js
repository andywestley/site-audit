const HeuristicUtils = require('../heuristics/HeuristicUtils');
const Logger = require('../../Logger');
const logger = new Logger();

class ValuesScanner {
    /**
     * Extracts text from the page and runs Values/Brand analysis using retext-values.
     */
    static async run(page, url, options = {}) {
        const sourceHtml = options.sourceHtml || '';
        const valuesDictionary = options.valuesDictionary || {}; // Extracted from job payload
        
        logger.info("Running Values Engine Analysis...");

        // 1. Extract clean text from the page
        const extractionResult = await page.evaluate(() => {
            const getCleanText = (root) => {
                if (!root) return '';
                const clone = root.cloneNode(true);
                const excludeSelectors = ['nav', 'footer', 'header', 'pre', 'code', 'script', 'style', 'noscript', 'sup', 'sub', '.cookie-banner', '#cookie-consent'];

                excludeSelectors.forEach(sel => {
                    const elements = clone.querySelectorAll(sel);
                    elements.forEach(el => el.remove());
                });
                return clone.innerText || clone.textContent || '';
            };

            const main = document.querySelector('main') || document.querySelector('[role="main"]') || document.querySelector('article');
            const contentRoot = main || document.body;
            
            return {
                text: getCleanText(contentRoot)
            };
        });

        const rawText = extractionResult.text.trim();
        if (options.scanLog) options.scanLog.push(`Text extraction complete. Character count: ${rawText.length}.`);
        logger.info(`Extracted ${rawText.length} chars of text for Values analysis.`);

        if (!rawText || rawText.length < 10) {
            logger.info("Content too short or empty for values analysis.");
            return { issues: [], metadata: { values_metrics: {} } };
        }

        const issues = [];
        let metadata = {
            values_metrics: {}
        };
        
        // Initialize empty metrics map per value so each value shows up with at least 0
        Object.keys(valuesDictionary).forEach(val => metadata.values_metrics[val] = 0);

        try {
            // Dynamic Imports for ESM packages inside CommonJS
            const { retext } = await import('retext');
            const retextEnglish = (await import('retext-english')).default;
            const customRetextValues = (await import('retext-values')).default; // Note: installed from github

            if (options.scanLog) options.scanLog.push(`Running Values NLP pipeline...`);
            
            // Reformat dictionary if it contains objects instead of arrays
            const pluginDictionary = {};
            Object.keys(valuesDictionary).forEach(term => {
                const entry = valuesDictionary[term];
                pluginDictionary[term] = Array.isArray(entry) ? entry : (entry.keywords || []);
            });

            const processor = retext()
                .use(retextEnglish)
                .use(customRetextValues, { dictionary: pluginDictionary });

            const file = await processor.process(rawText);
            
            // Map the parsed data back to metadata.
            if (file.data.valuesAnalysis && file.data.valuesAnalysis.rawScores) {
                 metadata.values_metrics = file.data.valuesAnalysis.rawScores;
            }

            if (options.scanLog) options.scanLog.push(`NLP Values processing complete. Found ${file.messages.length} value occurrences.`);

            // 2b. Map snippets to bounding boxes for highlights
            for (const msg of file.messages) {
                if (!msg.actual) continue;
                msg.boundingBox = await page.evaluate((snippet) => {
                    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, null, false);
                    let node;
                    while (node = walker.nextNode()) {
                        if (node.textContent.includes(snippet)) {
                            const range = document.createRange();
                            const start = node.textContent.indexOf(snippet);
                            range.setStart(node, start);
                            range.setEnd(node, start + snippet.length);
                            const rect = range.getBoundingClientRect();
                            return {
                                x: rect.x + window.scrollX,
                                y: rect.y + window.scrollY,
                                width: rect.width,
                                height: rect.height,
                                docW: document.documentElement.scrollWidth,
                                docH: document.documentElement.scrollHeight
                            };
                        }
                    }
                    return null;
                }, msg.actual);
            }

            // Extract issues up to a max limit to prevent DB bloat
            const MAX_NLP_ISSUES = 100;
            let nlpIssueCount = 0;

            file.messages.forEach(msg => {
                if (nlpIssueCount >= MAX_NLP_ISSUES) return;

                // Typical ruleId might be the value category itself e.g., "innovation"
                const mappedCategory = msg.ruleId || 'value';

                // Standard format: Snippet ||| Explanation ||| MetaJSON
                let context = (msg.actual || '') + "|||" + msg.reason;
                if (msg.boundingBox) {
                    context += "|||" + JSON.stringify(msg.boundingBox);
                }

                const lineNum = (sourceHtml && msg.actual) ? HeuristicUtils.identifyLineNumber(sourceHtml, msg.actual) : 0;
                
                issues.push({
                    code: 'brand-value-' + mappedCategory,
                    type: 'info', // These are not errors, they are additive infos
                    message: msg.reason || `Mentions core value: ${mappedCategory}`,
                    context: context,
                    selector: 'body',
                    wcag: 'best-practice', // Used to denote non-wcag items
                    source_type: 'values', // distinct source type for this engine
                    line_number: lineNum
                });
                nlpIssueCount++;
            });

        } catch (err) {
            const diag = `Node: ${process.version}, CWD: ${process.cwd()}`;
            logger.warn(`ValuesScanner NLP failed: ${err.message}. Diagnostics: ${diag}`);
            if (options.scanLog) options.scanLog.push(`ValuesScanner NLP failed: ${err.message}. [${diag}]`);
        }

        // Stringify metrics for SQLite storage JSON
        metadata.values_metrics = JSON.stringify(metadata.values_metrics);

        return { issues, metadata };
    }
}

module.exports = ValuesScanner;
