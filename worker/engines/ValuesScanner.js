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
        Object.keys(valuesDictionary).forEach(val => {
            metadata.values_metrics[val] = { score: 0, matches: 0, occurrences: 0 };
        });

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
                .use(customRetextValues, { 
                    dictionary: pluginDictionary,
                    expand: !!options.valuesThesaurus
                });

            const file = await processor.process(rawText);
            
            // 2a. Aggregrate results from messages if rawScores is missing (fallback/custom)
            if (file.data.valuesAnalysis && file.data.valuesAnalysis.rawScores) {
                 metadata.values_metrics = file.data.valuesAnalysis.rawScores;
            } else {
                // Manual aggregation from markers/messages
                file.messages.forEach(msg => {
                    const ruleParts = (msg.ruleId || '').split(':');
                    const category = ruleParts.length > 1 ? ruleParts[1] : null;
                    if (category && metadata.values_metrics[category]) {
                        metadata.values_metrics[category].occurrences++;
                        // Matches = unique phrases. We'll handle unique in the UI or just count all for now.
                        // For simplicity, we increment 'matches' per unique phrase found in this scan
                    }
                });
                
                // Calculate simple scores based on occurrences vs total text length (placeholder logic)
                Object.keys(metadata.values_metrics).forEach(cat => {
                    const m = metadata.values_metrics[cat];
                    if (m.occurrences > 0) {
                        m.score = Math.min(100, Math.round((m.occurrences / (rawText.split(/\s+/).length / 100)) * 10)); 
                        // Note: actual score logic might depend on user preference, but we need something > 0
                        if (m.score === 0) m.score = 10; // floor at 10 if found
                    }
                });
            }

            if (options.scanLog) options.scanLog.push(`NLP Values processing complete. Found ${file.messages.length} value occurrences.`);

            // 2b. Map snippets to bounding boxes for highlights
            const seenIssues = new Set();
            const MAX_NLP_ISSUES = 100;
            
            for (const msg of file.messages) {
                if (seenIssues.size >= MAX_NLP_ISSUES) break;

                // Extract category from ruleId (e.g. "retext-values:Human Warmth")
                const ruleParts = (msg.ruleId || '').split(':');
                const category = ruleParts.length > 1 ? ruleParts[1] : 'Value';
                
                const matchString = msg.actual || '';
                const lineNum = (sourceHtml && matchString) ? HeuristicUtils.identifyLineNumber(sourceHtml, matchString) : 0;
                
                // Deduplicate: same category + same snippet + same line
                const dupKey = `${category}|${matchString}|${lineNum}`;
                if (seenIssues.has(dupKey)) continue;
                seenIssues.add(dupKey);

                if (!matchString) continue;

                // Update matches count for unique phrases found
                if (metadata.values_metrics[category]) {
                    metadata.values_metrics[category].matches = (metadata.values_metrics[category].matches || 0) + 1;
                }

                msg.boundingBox = await page.evaluate((snippet) => {
                    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, null, false);
                    let node;
                    while (node = walker.nextNode()) {
                        if (node.textContent.toLowerCase().includes(snippet.toLowerCase())) {
                            const range = document.createRange();
                            const start = node.textContent.toLowerCase().indexOf(snippet.toLowerCase());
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
                }, matchString);

                // Standard format: Snippet ||| Explanation ||| MetaJSON
                let context = matchString + "|||" + msg.reason;
                if (msg.boundingBox) {
                    context += "|||" + JSON.stringify(msg.boundingBox);
                }

                issues.push({
                    code: 'brand-value-' + category.toLowerCase().replace(/\s+/g, '-'),
                    type: 'info',
                    message: `Resonates with Brand Value: ${category} ("${matchString}")`,
                    context: context,
                    selector: 'body',
                    wcag: 'brand-value',
                    source_type: 'values',
                    line_number: lineNum
                });
            }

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
