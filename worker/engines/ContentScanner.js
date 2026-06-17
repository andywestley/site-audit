const HeuristicUtils = require('../heuristics/HeuristicUtils');
const Logger = require('../../Logger');
const logger = new Logger();

function getPassivePhrase(text, startOffset, endOffset) {
    const beforeText = text.substring(0, startOffset);
    const wordsBefore = beforeText.trim().split(/\s+/);
    const auxVerbs = ['is', 'are', 'was', 'were', 'be', 'been', 'being', 'am', 'get', 'gets', 'got', 'gotten', 'has', 'have', 'had'];
    let phraseWords = [text.substring(startOffset, endOffset)];
    
    let idx = wordsBefore.length - 1;
    while (idx >= 0) {
        const word = wordsBefore[idx].toLowerCase().replace(/[^a-z]/g, '');
        if (auxVerbs.includes(word)) {
            phraseWords.unshift(wordsBefore[idx]);
            idx--;
        } else if (word === 'not' || word === 'only' || word === 'just' || word === 'already') {
            phraseWords.unshift(wordsBefore[idx]);
            idx--;
        } else {
            break;
        }
    }
    return phraseWords.join(' ');
}

const stopWords = new Set([
    'to', 'for', 'in', 'at', 'on', 'with', 'by', 'from', 'about', 'against', 'through', 'during', 'before', 'after', 'above', 'below',
    'and', 'but', 'or', 'so', 'yet',
    'which', 'that', 'who', 'whom', 'whose',
    'very', 'extremely', 'actually', 'basically', 'really', 'quite', 'so', 'too', 'rather', 'somewhat', 'fairly', 'just', 'soon',
    'is', 'are', 'was', 'were', 'be', 'been', 'being', 'am', 'will', 'would', 'shall', 'should', 'can', 'could', 'may', 'might', 'must', 'has', 'have', 'had', 'do', 'does', 'did'
]);

function getActiveSuggestion(text, startOffset, endOffset, participle) {
    let sentenceStart = 0;
    for (let i = startOffset - 1; i >= 0; i--) {
        if (['.', '!', '?', '\n', '\r'].includes(text[i])) {
            sentenceStart = i + 1;
            break;
        }
    }
    let sentenceEnd = text.length;
    for (let i = endOffset; i < text.length; i++) {
        if (['.', '!', '?', '\n', '\r'].includes(text[i])) {
            sentenceEnd = i;
            break;
        }
    }
    
    const sentence = text.substring(sentenceStart, sentenceEnd).trim();
    const passivePhrase = getPassivePhrase(text, startOffset, endOffset);
    
    const passiveIndexInSentence = sentence.indexOf(passivePhrase);
    if (passiveIndexInSentence === -1) return null;
    
    const beforePart = sentence.substring(0, passiveIndexInSentence).trim();
    const afterPart = sentence.substring(passiveIndexInSentence + passivePhrase.length).trim();
    
    const pastTenseMap = {
        'written': 'wrote',
        'built': 'built',
        'given': 'gave',
        'created': 'created',
        'taken': 'took',
        'done': 'did',
        'made': 'made',
        'seen': 'saw',
        'chosen': 'chose',
        'broken': 'broke',
        'driven': 'drove',
        'eaten': 'ate',
        'known': 'knew',
        'shown': 'showed',
        'stated': 'stated',
        'used': 'used',
        'found': 'found',
        'produced': 'produced',
        'delivered': 'delivered',
        'completed': 'completed',
        'developed': 'developed'
    };
    
    const activeVerb = pastTenseMap[participle.toLowerCase()] || participle.toLowerCase();
    
    const byMatch = afterPart.match(/^by\s+([A-Za-z0-9\s'-]+)/i);
    if (byMatch) {
        const fullMatchedString = byMatch[1];
        const words = fullMatchedString.split(/\s+/);
        let agentWords = [];
        let stopIdx = -1;
        for (let i = 0; i < words.length; i++) {
            const cleanWord = words[i].toLowerCase().replace(/[^a-z]/g, '');
            if (stopWords.has(cleanWord)) {
                stopIdx = i;
                break;
            }
            agentWords.push(words[i]);
        }
        
        const agent = agentWords.join(' ').trim();
        let remainingAfter = '';
        if (stopIdx !== -1) {
            const stoppedWord = words[stopIdx];
            const agentLength = agentWords.join(' ').length;
            const searchStart = 3 + agentLength;
            const stopOffset = afterPart.toLowerCase().indexOf(stoppedWord.toLowerCase(), searchStart);
            if (stopOffset !== -1) {
                remainingAfter = afterPart.substring(stopOffset).trim();
            } else {
                remainingAfter = afterPart.substring(byMatch[0].length).trim();
            }
        } else {
            remainingAfter = afterPart.substring(byMatch[0].length).trim();
        }
        
        let cleanBefore = beforePart;
        let commaPrefix = '';
        if (cleanBefore.toLowerCase().startsWith('in conclusion,')) {
            commaPrefix = 'In conclusion, ';
            cleanBefore = cleanBefore.substring('in conclusion,'.length).trim();
        }
        
        let result = `"${commaPrefix}${agent} ${activeVerb} ${cleanBefore.toLowerCase()}${remainingAfter ? ' ' + remainingAfter : ''}"`;
        result = result.charAt(0) + result.charAt(1).toUpperCase() + result.slice(2);
        return result;
    }
    
    const cleanBefore = beforePart.toLowerCase() || 'it';
    const cleanAfter = afterPart.trim() ? ' ' + afterPart.trim() : '';
    return `"${activeVerb} ${cleanBefore}${cleanAfter}" (e.g. "We ${activeVerb} ${cleanBefore}${cleanAfter}" or "They ${activeVerb} ${cleanBefore}${cleanAfter}")`;
}


class ContentScanner {
    /**
     * Extracts text from the page and runs Cognitive & Readability NLP analysis.
     */
    static async run(page, url, options = {}) {
        const sourceHtml = options.sourceHtml || '';
        logger.info("Running Content Complexity Analysis...");

        // 1. Extract clean text from the page
        const extractionResult = await page.evaluate(() => {
            const getCleanText = (root) => {
                if (!root) return '';
                
                // Only extract text from elements that typically contain prose/long-form content
                // This avoids extracting UI microcopy (buttons, tooltips, small labels, etc.)
                const proseSelectors = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li', 'blockquote', 'article', 'section > span'];
                const excludeSelectors = ['nav', 'footer', 'header', 'pre', 'code', 'script', 'style', 'noscript', 'sup', 'sub', '.cookie-banner', '#cookie-consent'];
                
                const clone = root.cloneNode(true);
                excludeSelectors.forEach(sel => {
                    const elements = clone.querySelectorAll(sel);
                    elements.forEach(el => el.remove());
                });

                let extractedText = [];
                const proseElements = clone.querySelectorAll(proseSelectors.join(', '));
                
                if (proseElements.length === 0) {
                    // Fallback to all text if no prose elements exist, but still avoid buttons/inputs/links
                    ['button', 'input', 'a', 'select', 'label'].forEach(sel => {
                        const elements = clone.querySelectorAll(sel);
                        elements.forEach(el => el.remove());
                    });
                    return clone.innerText || clone.textContent || '';
                }

                // If we found prose elements, extract only their text
                proseElements.forEach(el => {
                    const text = (el.innerText || el.textContent || '').trim();
                    if (text.length > 10) { // Only keep meaningful chunks
                        extractedText.push(text);
                    }
                });
                
                return extractedText.join('\n\n');
            };

            const main = document.querySelector('main') || document.querySelector('[role="main"]') || document.querySelector('article');
            const contentRoot = main || document.body;
            
            return {
                text: getCleanText(contentRoot),
                declaredLang: document.documentElement.getAttribute('lang') || 'en',
                usedMain: !!main,
                rootTag: contentRoot.tagName
            };
        });

        const rawText = extractionResult.text.trim();
        const declaredLang = extractionResult.declaredLang.toLowerCase().split('-')[0];

        console.log(`[ContentScanner] Extracted ${rawText.length} chars of text for NLP.`);

        if (options.scanLog) options.scanLog.push(`Text extraction complete. Word count: ${rawText.split(/\s+/).length}. Declared lang: ${declaredLang}`);
        logger.info(`Extracted ${rawText.length} chars of text for NLP.`);

        if (!rawText || rawText.length < 50) {
            logger.info("Content too short or empty for complexity analysis.");
            return { issues: [], metadata: { word_count: 0, reading_time_minutes: 0, flesch_kincaid_grade: 0, primary_language_detected: declaredLang } };
        }

        const issues = [];
        let metadata = {
            word_count: 0,
            reading_time_minutes: 0,
            flesch_kincaid_grade: 0,
            primary_language_detected: declaredLang
        };

        try {
            // Dynamic Imports for ESM packages inside CommonJS
            const { retext } = await import('retext');
            const retextEnglish = (await import('retext-english')).default;
            const retextReadability = (await import('retext-readability')).default;
            const retextSimplify = (await import('retext-simplify')).default;
            const retextPassive = (await import('retext-passive')).default;
            const retextEquality = (await import('retext-equality')).default;
            const retextProfanities = (await import('retext-profanities')).default;
            const retextKeywords = (await import('retext-keywords')).default;
            const retextOveruse = (await import('retext-overuse')).default;
            const retextPos = (await import('retext-pos')).default;
            const retextIntensify = (await import('retext-intensify')).default;
            const { polarity } = await import('polarity');
            const { visit } = await import('unist-util-visit');
            const { toString: nlcstToString } = await import('nlcst-to-string');
            const clichesMatcher = (await import('no-cliches')).default;
            const { franc } = await import('franc');
            const { fleschKincaid } = await import('flesch-kincaid');
            const { syllable } = await import('syllable');

            // 2. Language Detection
            const detectedLang3 = franc(rawText, { minLength: 50 }); // Returns ISO 639-3 (e.g. 'spa', 'eng')

            // Basic mapping ISO 639-3 to ISO 639-1
            const langMap = { 'eng': 'en', 'spa': 'es', 'fra': 'fr', 'deu': 'de', 'ita': 'it', 'nld': 'nl' };
            const detectedLang1 = langMap[detectedLang3] || detectedLang3;
            metadata.primary_language_detected = detectedLang1;

            if (options.scanLog) options.scanLog.push(`Language detection: ${detectedLang1} (detected) vs ${declaredLang} (declared).`);

            if (declaredLang && detectedLang1 !== 'und' && detectedLang1 !== declaredLang && detectedLang3 !== 'und' && detectedLang1.length === 2) {
                issues.push({
                    code: 'language-mismatch',
                    type: 'error',
                    message: `Declared HTML language does not match detected primary text language.`,
                    context: `Language Mismatch|||Detected: ${detectedLang1}, Declared: ${declaredLang}. This will break screen reader pronunciation.|||${JSON.stringify({ declared: declaredLang, detected: detectedLang1 })}`,
                    selector: 'html[lang]',
                    wcag: 'wcag312aa',
                    source_type: 'content',
                    line_number: sourceHtml ? HeuristicUtils.identifyLineNumber(sourceHtml, '<html') : 0
                });
            }

            // 3. Flesch-Kincaid Grade Level & Metrics
            const words = rawText.split(/\s+/).filter(w => w.length > 0);
            const wordCount = words.length;
            const sentences = rawText.split(/[.!?]+/).filter(s => s.trim().length > 0).length || 1;
            const totalSyllables = words.reduce((acc, word) => acc + syllable(word), 0);

            metadata.word_count = wordCount;
            metadata.reading_time_minutes = Math.max(1, Math.ceil(wordCount / 250));

            const fkGrade = fleschKincaid({ sentence: sentences, word: wordCount, syllable: totalSyllables });
            metadata.flesch_kincaid_grade = Number(fkGrade.toFixed(1));

            if (metadata.flesch_kincaid_grade > 9 && metadata.flesch_kincaid_grade < 100) {
                issues.push({
                    code: 'reading-level-high',
                    type: 'warning',
                    message: `Reading level exceeds lower secondary education level.`,
                    context: `Grade Level: ${metadata.flesch_kincaid_grade}|||Consider adding a summary or simplified version to satisfy WCAG 3.1.5.|||${JSON.stringify({ grade: metadata.flesch_kincaid_grade, words: wordCount, sentences: sentences })}`,
                    selector: 'main',
                    wcag: 'wcag315aaa',
                    source_type: 'content',
                    line_number: sourceHtml ? HeuristicUtils.identifyLineNumber(sourceHtml, '<main') : 0
                });
            }

            // 4. Retext NLP Analysis (Jargon, Complexity, Insensitive Language, Sentiment, Keywords, Overuse)
            const processor = retext()
                .use(retextEnglish)
                .use(retextReadability)
                .use(retextSimplify)
                .use(retextPassive)
                .use(retextEquality)
                .use(retextProfanities)
                .use(retextPos)
                .use(retextKeywords)
                .use(retextIntensify)
                .use(() => (tree, file) => {
                    const rawText = file.toString();
                    const matches = clichesMatcher(rawText);
                    matches.forEach(match => {
                        const message = file.message('Avoid clichés like “' + match.match + '”.', {
                            start: { offset: match.index },
                            end: { offset: match.index + match.match.length }
                        });
                        message.ruleId = 'cliche';
                        message.source = 'retext-cliches';
                        message.actual = match.match;
                        message.reason = message.message;
                    });
                })
                .use(() => (tree, file) => {
                    // Shim for older plugins like retext-overuse that use file.warn instead of file.message
                    if (typeof file.warn !== 'function') file.warn = file.message.bind(file);
                })
                .use(retextOveruse)
                .use(() => (tree, file) => {
                    let totalPolarity = 0;
                    visit(tree, 'WordNode', (node) => {
                        const value = nlcstToString(node).toLowerCase();
                        const result = polarity([value]);
                        if (result.polarity !== 0) {
                            totalPolarity += result.polarity;
                        }
                    });
                    file.data.sentimentPolarity = totalPolarity;
                    file.data.sentimentValence = totalPolarity > 0 ? 'positive' : (totalPolarity < 0 ? 'negative' : 'neutral');
                });

            if (options.scanLog) options.scanLog.push(`Running NLP pipelines (Readability, Equality, Sentiment, etc)...`);
            const file = await processor.process(rawText);
            if (options.scanLog) options.scanLog.push(`NLP processing complete. Found ${file.messages.length} content suggestions.`);

            // Append new metadata from plugins
            metadata.sentiment_polarity = file.data.sentimentPolarity || 0;
            
            // Extract Keywords and Keyphrases correctly
            const keywords = [];
            if (file.data.keywords) {
                file.data.keywords.forEach(word => {
                    if (word.matches && word.matches[0]) {
                        const node = word.matches[0].node || word.matches[0].nodes;
                        if (node) keywords.push(nlcstToString(node));
                    }
                });
            }
            if (file.data.keyphrases) {
                file.data.keyphrases.forEach(phrase => {
                    if (phrase.matches && phrase.matches[0] && phrase.matches[0].nodes) {
                        keywords.push(nlcstToString(phrase.matches[0].nodes));
                    }
                });
            }
            // Dereplicate keywords manually since keyphrases might overlap
            metadata.keywords = [...new Set(keywords)];

            // 2b. Map snippets to bounding boxes for highlights
            for (const msg of file.messages) {
                if (!msg.actual) continue;
                
                // Determine highlight term: use the full passive phrase if passive voice
                let highlightTerm = msg.actual;
                const rid = (msg.ruleId || '').toLowerCase();
                const src = (msg.source || '').toLowerCase();
                const isPassive = src.includes('passive') || rid.includes('passive');
                
                if (isPassive) {
                    const start = msg.place?.start?.offset;
                    const end = msg.place?.end?.offset;
                    if (start !== undefined && end !== undefined) {
                        highlightTerm = getPassivePhrase(rawText, start, end);
                    }
                }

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

                msg.boundingBox = await page.evaluate((actual, context) => {
                    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, null, false);
                    let node;
                    let bestNode = null;
                    let bestScore = -1;
                    
                    const cleanContext = context.replace(/\.\.\./g, '').trim().toLowerCase();
                    
                    while (node = walker.nextNode()) {
                        const text = node.textContent;
                        if (text.includes(actual)) {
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
                            }
                        }
                    }
                    
                    if (bestNode) {
                        const range = document.createRange();
                        const start = bestNode.textContent.indexOf(actual);
                        range.setStart(bestNode, start);
                        range.setEnd(bestNode, start + actual.length);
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
                    return null;
                }, highlightTerm, contextSnippet);
            }

            // Map all NLP suggestions to issues first
            const rawIssues = [];
            file.messages.forEach(msg => {
                let type = 'info';
                let code = 'coga-' + (msg.ruleId || 'complex-text');
                let wcag = 'best-practice';
                let message = msg.reason;
                const src = (msg.source || '').toLowerCase();
                const rid = (msg.ruleId || '').toLowerCase();

                if (src.includes('readability') || rid.includes('readability')) {
                    type = 'warning';
                    wcag = 'wcag315aaa';
                    code = 'coga-readability';
                    message = 'Review complex sentence structure';
                } else if (src.includes('simplify') || src.includes('equality') || rid.includes('simplify') || rid.includes('equality') ||
                    rid === 'function' || rid === 'provide' || rid === 'require' || rid === 'aforementioned' || rid === 'for-the-purpose-of') {
                    if (src.includes('equality') || rid.includes('equality')) {
                        type = 'warning';
                        wcag = 'best-practice';
                        code = 'coga-equality';
                        message = 'Use inclusive and sensitive language';
                    } else {
                        type = 'info';
                        wcag = 'wcag313aaa';
                        code = 'coga-simplify';
                        message = 'Simplify complex vocabulary';
                    }
                } else if (src.includes('passive') || rid.includes('passive')) {
                    type = 'info';
                    wcag = 'best-practice';
                    code = 'coga-passive';
                    message = 'Use active voice where possible';
                } else if (src.includes('profanities') || rid.includes('profanities') || rid === 'profane') {
                    type = 'warning';
                    wcag = 'best-practice';
                    code = 'coga-profane';
                    message = 'Remove inappropriate or profane language';
                } else if (src.includes('overuse') || rid.includes('overuse')) {
                    type = 'info';
                    wcag = 'wcag313aaa';
                    code = 'coga-overuse';
                    message = 'Avoid repetitive use of the same word';
                } else if (src.includes('intensify') || rid.includes('intensify') || rid.includes('weasel') || rid.includes('filler') || rid.includes('hedge') || rid.includes('weasel')) {
                    type = 'info';
                    wcag = 'wcag313aaa';
                    code = 'coga-intensify';
                    message = 'Avoid weak, mitigating, or filler wording';
                } else if (src.includes('cliche') || rid.includes('cliche')) {
                    type = 'info';
                    wcag = 'wcag313aaa';
                    code = 'coga-cliches';
                    message = 'Avoid clichés to improve clarity';
                }

                // Standard format: Snippet ||| Explanation ||| MetaJSON
                let snippet = msg.actual || '';
                const place = msg.place || msg.position;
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

                let meta = {};
                if (msg.boundingBox) {
                    meta = { ...msg.boundingBox };
                }
                meta.actual = msg.actual || '';

                if (code === 'coga-passive') {
                    const start = msg.place?.start?.offset;
                    const end = msg.place?.end?.offset;
                    if (start !== undefined && end !== undefined) {
                        const passivePhrase = getPassivePhrase(rawText, start, end);
                        meta.passivePhrase = passivePhrase;
                        const activeSuggestion = getActiveSuggestion(rawText, start, end, msg.actual);
                        if (activeSuggestion) {
                            meta.activeSuggestion = activeSuggestion;
                        }
                    }
                }

                let context = snippet + "|||" + msg.reason + "|||" + JSON.stringify(meta);

                const lineNum = (sourceHtml && msg.actual) ? HeuristicUtils.identifyLineNumber(sourceHtml, msg.actual) : 0;
                
                rawIssues.push({
                    code: code,
                    type: type,
                    message: message,
                    context: context,
                    selector: 'body',
                    wcag: wcag,
                    source_type: 'content',
                    line_number: lineNum
                });
            });

            // Filter, prioritize, and slice
            const contentMaxNlpIssues = options.contentMaxNlpIssues !== undefined ? options.contentMaxNlpIssues : 20;
            const rulesConfig = options.contentRulesConfig || [];
            
            // Map configuration for easy lookup
            const configMap = {};
            rulesConfig.forEach(r => {
                configMap[r.code] = {
                    enabled: r.enabled !== false,
                    priority: r.priority !== undefined ? parseInt(r.priority) : 99
                };
            });

            // Filter out disabled rules
            const filteredIssues = rawIssues.filter(issue => {
                const conf = configMap[issue.code];
                if (conf) {
                    return conf.enabled;
                }
                return true; // default to enabled if not configured
            });

            // Sort by priority ascending
            filteredIssues.sort((a, b) => {
                const priorityA = configMap[a.code]?.priority !== undefined ? configMap[a.code].priority : 99;
                const priorityB = configMap[b.code]?.priority !== undefined ? configMap[b.code].priority : 99;
                return priorityA - priorityB;
            });

            // Slice to max NLP issues threshold
            const finalIssues = filteredIssues.slice(0, contentMaxNlpIssues);
            issues.push(...finalIssues);

        } catch (err) {
            const diag = `Node: ${process.version}, CWD: ${process.cwd()}, Main: ${require.main?.filename || 'unknown'}`;
            logger.warn(`ContentScanner NLP failed: ${err.message}. Diagnostics: ${diag}`);
            if (options.scanLog) options.scanLog.push(`ContentScanner NLP failed: ${err.message}. [${diag}]`);
        }

        return { issues, metadata };
    }
}

module.exports = ContentScanner;
