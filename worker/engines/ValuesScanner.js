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
            metadata.values_metrics[val] = { score: 0, matches: 0, occurrences: 0, occurrences_core: 0, occurrences_expanded: 0 };
        });

        // Reformat dictionary if it contains objects instead of arrays
        const pluginDictionary = {};
        Object.keys(valuesDictionary).forEach(term => {
            const entry = valuesDictionary[term];
            pluginDictionary[term] = Array.isArray(entry) ? entry : (entry.keywords || []);
        });

        try {
            // Dynamic Imports for ESM packages inside CommonJS
            const { retext } = await import('retext');
            const retextEnglish = (await import('retext-english')).default;
            const customRetextValues = (await import('retext-values')).default; // Note: installed from github

            if (options.scanLog) options.scanLog.push(`Running Values NLP pipeline...`);

            const processor = retext()
                .use(retextEnglish)
                .use(customRetextValues, { 
                    dictionary: pluginDictionary,
                    expand: !!options.valuesThesaurus
                });

            const file = await processor.process(rawText);
            
            const categoriesDefs = {}; // category -> Set of definitions matched
            const categoriesCore = {}; // category -> Set of direct dictionary definitions matched
            const categoriesExpanded = {}; // category -> Set of expansion definitions matched

            // 2a. Aggregrate results from messages if rawScores is missing (fallback/custom)
            if (file.data.valuesAnalysis && file.data.valuesAnalysis.rawScores) {
                 metadata.values_metrics = file.data.valuesAnalysis.rawScores;
            } else {
                // Manual aggregation from markers/messages
            file.messages.forEach(msg => {
                const category = msg.ruleId || 'Value';
                if (!metadata.values_metrics[category]) return;
                
                metadata.values_metrics[category].occurrences++;
                
                // Track unique definitions (keyword/phrase from the dictionary)
                if (!categoriesDefs[category]) categoriesDefs[category] = new Set();
                if (!categoriesCore[category]) categoriesCore[category] = new Set();
                if (!categoriesExpanded[category]) categoriesExpanded[category] = new Set();
                
                if (msg.expected && msg.expected[0]) {
                    const primaryTerm = msg.expected[0];
                    categoriesDefs[category].add(primaryTerm);
                    
                    const isExpanded = msg.data && msg.data.isExpanded;
                    if (!isExpanded) {
                        categoriesCore[category].add(primaryTerm);
                        metadata.values_metrics[category].occurrences_core = (metadata.values_metrics[category].occurrences_core || 0) + 1;
                    } else {
                        categoriesExpanded[category].add(primaryTerm);
                        metadata.values_metrics[category].occurrences_expanded = (metadata.values_metrics[category].occurrences_expanded || 0) + 1;
                    }
                }
            });

            // Set final unique definition counts (matches)
            Object.keys(categoriesDefs).forEach(cat => {
                const m = metadata.values_metrics[cat];
                if (m) {
                    m.matches = categoriesDefs[cat] ? categoriesDefs[cat].size : 0;
                    m.matches_core = categoriesCore[cat] ? categoriesCore[cat].size : 0;
                    m.matches_expanded = categoriesExpanded[cat] ? categoriesExpanded[cat].size : 0;
                }
            });
            
            // Calculate scores based on unique definitions depth and density
            Object.keys(metadata.values_metrics).forEach(cat => {
                const m = metadata.values_metrics[cat];
                if (m.occurrences > 0) {
                    const wordCount = Math.max(1, rawText.split(/\s+/).length);
                    const dictCount = pluginDictionary[cat] ? pluginDictionary[cat].length : 1;
                    
                    // Weighted Matches: Core = 1.0, Expanded-Only = 0.5
                    const coreMatches = m.matches_core || 0;
                    const expandedOnlyMatches = Math.max(0, m.matches - coreMatches);
                    const weightedMatches = (coreMatches * 1.0) + (expandedOnlyMatches * 0.5);

                    const coverage = Math.min(100, (weightedMatches / dictCount) * 100);
                    const density = Math.min(100, (m.occurrences / (wordCount / 100)) * 10);
                    
                    m.score = Math.round((coverage * 0.7) + (density * 0.3));
                    if (m.score === 0) m.score = 5; // floor at 5 if anything found
                }
            });
            }

            if (options.scanLog) options.scanLog.push(`NLP Values processing complete. Found ${file.messages.length} occurrences across ${Object.values(categoriesDefs).reduce((a,b)=>a+b.size,0)} unique definitions.`);

            // 2b. Map snippets to bounding boxes for highlights
            const seenIssues = new Set();
            const valuesMaxNlpIssues = options.valuesMaxNlpIssues !== undefined ? options.valuesMaxNlpIssues : 100;
            const valuesRulesConfig = options.valuesRulesConfig || {};
            
            // Sort messages by priority ascending
            file.messages.sort((a, b) => {
                const categoryA = a.ruleId || 'Value';
                const categoryB = b.ruleId || 'Value';
                const priorityA = valuesRulesConfig[categoryA]?.priority !== undefined ? parseInt(valuesRulesConfig[categoryA].priority) : 99;
                const priorityB = valuesRulesConfig[categoryB]?.priority !== undefined ? parseInt(valuesRulesConfig[categoryB].priority) : 99;
                if (priorityA !== priorityB) return priorityA - priorityB;
                return categoryA.localeCompare(categoryB);
            });
            
            for (const msg of file.messages) {
                try {
                    // Extract category (ruleId should be the category name now)
                    const category = msg.ruleId || 'Value';
                    
                    // Skip if disabled by configuration
                    const isEnabled = valuesRulesConfig[category]?.enabled !== false;
                    if (!isEnabled) continue;

                    if (seenIssues.size >= valuesMaxNlpIssues) break;

                    const definition = (msg.expected && msg.expected[0]) ? msg.expected[0] : null;
                    
                    const matchString = msg.actual || '';
                    if (!matchString) continue;

                    const lineNum = (sourceHtml && matchString) ? HeuristicUtils.identifyLineNumber(sourceHtml, matchString) : 0;
                    
                    // Deduplicate: same category + same snippet + exact position
                    const offset = (msg.place && msg.place.start) ? msg.place.start.offset : 0;
                    const dupKey = `${category}|${matchString}|${offset}`;
                    if (seenIssues.has(dupKey)) continue;
                    seenIssues.add(dupKey);

                    // Generate context snippet to aid lookup matching
                    let contextSnippet = '';
                    const place = msg.place || msg.position;
                    if (place && place.start && place.end) {
                        const startOffset = place.start.offset;
                        const endOffset = place.end.offset;
                        const contextStart = Math.max(0, startOffset - 150);
                        const contextEnd = Math.min(rawText.length, endOffset + 150);
                        contextSnippet = rawText.substring(contextStart, contextEnd).replace(/\s+/g, ' ');
                    }

                    const matchData = await page.evaluate((actual, context) => {
                        const getSelector = (el) => {
                            if (!el || el.nodeType !== 1) return 'body';
                            if (el.id) return '#' + el.id.replace(/(:|\.|\[|\]|,|=|@)/g, '\\$1');
                            let path = [];
                            while (el && el.nodeType === 1 && el.tagName !== 'BODY') {
                                let tag = el.tagName.toLowerCase();
                                let siblings = Array.from(el.parentNode.children).filter(s => s.tagName === el.tagName);
                                if (siblings.length > 1) {
                                    let index = siblings.indexOf(el) + 1;
                                    tag += `:nth-of-type(${index})`;
                                }
                                path.unshift(tag);
                                el = el.parentNode;
                            }
                            return path.length ? 'body > ' + path.join(' > ') : 'body';
                        };

                        const escapeRegex = (s) => s.replace(/[-\/\\^$*+?.()|[\]{}]/g, '\\$&');
                        const wordPattern = new RegExp('(?:^|[^a-zA-Z0-9_])(' + escapeRegex(actual) + ')(?![a-zA-Z0-9_])', 'i');

                        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, null, false);
                        let node;
                        let bestNode = null;
                        let bestMatchIndex = -1;
                        let bestMatchLength = actual.length;
                        let bestScore = -1;
                        
                        const cleanContext = context.replace(/\.\.\./g, '').trim().toLowerCase();
                        
                        while (node = walker.nextNode()) {
                            const text = node.textContent;
                            let matchIdx = -1;
                            let matchLen = actual.length;

                            const m = wordPattern.exec(text);
                            if (m) {
                                matchIdx = m.index + (m[0].length - m[1].length);
                                matchLen = m[1].length;
                            } else if (text.toLowerCase().includes(actual.toLowerCase())) {
                                matchIdx = text.toLowerCase().indexOf(actual.toLowerCase());
                            }

                            if (matchIdx !== -1) {
                                const parentText = (node.parentElement?.innerText || node.parentElement?.textContent || '').toLowerCase();
                                let score = 0;
                                if (parentText.includes(cleanContext) || cleanContext.includes(parentText)) {
                                    score = 100;
                                } else {
                                    const words = cleanContext.split(/\s+/);
                                    words.forEach(w => {
                                        if (w && parentText.includes(w)) score++;
                                    });
                                }
                                
                                if (score > bestScore) {
                                    bestScore = score;
                                    bestNode = node;
                                    bestMatchIndex = matchIdx;
                                    bestMatchLength = matchLen;
                                }
                            }
                        }

                        if (bestNode && bestMatchIndex !== -1) {
                            const range = document.createRange();
                            range.setStart(bestNode, bestMatchIndex);
                            range.setEnd(bestNode, bestMatchIndex + bestMatchLength);
                            const rect = range.getBoundingClientRect();
                            
                            return {
                                selector: getSelector(bestNode.parentElement),
                                boundingBox: {
                                    x: rect.x + window.scrollX,
                                    y: rect.y + window.scrollY,
                                    width: rect.width,
                                    height: rect.height,
                                    docW: document.documentElement.scrollWidth,
                                    docH: document.documentElement.scrollHeight
                                }
                            };
                        }
                        return null;
                    }, matchString, contextSnippet);

                    msg.boundingBox = matchData ? matchData.boundingBox : null;
                    const specificSelector = matchData ? matchData.selector : 'body';

                    // Standard format: Snippet ||| Explanation ||| MetaJSON
                    let snippet = matchString;
                    if (place && place.start && place.end) {
                        const startOffset = place.start.offset;
                        const endOffset = place.end.offset;
                        const contextStart = Math.max(0, startOffset - 150);
                        const contextEnd = Math.min(rawText.length, endOffset + 150);
                        let extended = rawText.substring(contextStart, contextEnd);
                        if (contextStart > 0) extended = "..." + extended;
                        if (contextEnd < rawText.length) extended = extended + "...";
                        snippet = extended.replace(/\s+/g, ' ');
                    }
                    
                    const isExpanded = msg.data && msg.data.isExpanded;
                    const primaryTerm = (msg.data && msg.data.primaryTerm) || definition || 'Value';
                    
                    let meta = {};
                    if (msg.boundingBox) {
                        meta = { ...msg.boundingBox };
                    }
                    meta.actual = matchString;
                    meta.matchString = matchString;
                    meta.primaryTerm = primaryTerm;
                    meta.isExpanded = isExpanded;
                    meta.category = category;

                    let context = snippet + "||||||" + JSON.stringify(meta);

                    issues.push({
                        code: 'brand-value-' + category.toLowerCase().replace(/\s+/g, '-'),
                        type: isExpanded ? 'recommendation' : 'info',
                        message: isExpanded ? 'Brand Value Upgrade Option' : 'Brand Value Alignment',
                        context: context,
                        selector: specificSelector,
                        wcag: 'brand-value',
                        source_type: 'values',
                        line_number: lineNum
                    });
                } catch (err) {
                    logger.warn(`Failed to process individual value message: ${err.message}`);
                }
            }

        } catch (err) {
            const diag = `Node: ${process.version}, CWD: ${process.cwd()}`;
            logger.warn(`ValuesScanner NLP failed: ${err.message}. Diagnostics: ${diag}`);
            if (options.scanLog) options.scanLog.push(`ValuesScanner NLP failed: ${err.message}. [${diag}]`);
        }

        // Calculate missing value injections for categories scoring 0
        Object.keys(metadata.values_metrics).forEach(cat => {
            const m = metadata.values_metrics[cat];
            if (m.score === 0 && pluginDictionary[cat] && pluginDictionary[cat].length > 0) {
                m.suggested_injections = pluginDictionary[cat].slice(0, 5);
            }
        });

        // Stringify metrics for SQLite storage JSON
        metadata.values_metrics = JSON.stringify(metadata.values_metrics);

        return { issues, metadata };
    }
}

module.exports = ValuesScanner;
