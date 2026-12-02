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

function isLikelyProseSentence(text) {
    if (!text || typeof text !== 'string') return false;
    const trimmed = text.trim();
    if (!trimmed) return false;

    // Straplines often use separator symbols like —, |, or •
    const separators = /[—|•]|\s-\s/g;
    const separatorCount = (trimmed.match(separators) || []).length;
    if (separatorCount >= 1) {
        // If there's a separator and it doesn't end with sentence punctuation (. ! ?)
        // or has multiple separators, it is likely a strapline/title/metadata list
        if (separatorCount >= 2 || !/[.!?]$/.test(trimmed)) {
            return false;
        }
    }

    // A real prose sentence must contain at least a few words
    const words = trimmed.split(/\s+/).filter(w => w.length > 0);
    if (words.length < 3) return false; // Too short to be a grammatical sentence

    // If it is in ALL CAPS or Title Case without ending punctuation, it might be a header/strapline
    const hasPunctuation = /[.!?]/.test(trimmed);
    const isTitleCased = words.every(w => {
        const firstLetter = w.charAt(0);
        return firstLetter === firstLetter.toUpperCase() && /[a-zA-Z]/.test(firstLetter);
    });
    if (isTitleCased && !hasPunctuation && words.length < 8) {
        return false;
    }

    return true;
}

const stopWords = new Set([
    'to', 'for', 'in', 'at', 'on', 'with', 'by', 'from', 'about', 'against', 'through', 'during', 'before', 'after', 'above', 'below',
    'and', 'but', 'or', 'so', 'yet',
    'which', 'that', 'who', 'whom', 'whose',
    'very', 'extremely', 'actually', 'basically', 'really', 'quite', 'so', 'too', 'rather', 'somewhat', 'fairly', 'just', 'soon',
    'is', 'are', 'was', 'were', 'be', 'been', 'being', 'am', 'will', 'would', 'shall', 'should', 'can', 'could', 'may', 'might', 'must', 'has', 'have', 'had', 'do', 'does', 'did'
]);

const defaultOveruseIgnore = new Set([
    'price', 'prices', 'item', 'items', 'order', 'orders', 'cart', 'checkout', 'buy', 'buying',
    'shipping', 'free', 'delivery', 'returns', 'stock', 'product', 'products',
    'collection', 'collections', 'category', 'categories', 'review', 'reviews',
    'rating', 'ratings', 'filter', 'filters', 'sort', 'search', 'page', 'pages',
    'details', 'detail', 'print', 'prints', 'card', 'cards', 'size', 'sizes',
    'color', 'colors', 'colour', 'colours', 'pack', 'packs', 'gift', 'gifts',
    'sale', 'sales', 'shop', 'shopping', 'newsletter', 'account', 'sign', 'view', 'views',
    'image', 'images', 'photo', 'photos', 'add', 'added', 'select', 'selected', 'option', 'options',
    'home', 'menu', 'close', 'open', 'more', 'read', 'share', 'email', 'contact', 'help', 'faq',
    'term', 'terms', 'condition', 'conditions', 'policy', 'privacy', 'rights', 'reserved', 'copyright',
    'width', 'height', 'cm', 'mm', 'in', 'kg', 'g', 'oz', 'snapshot', 'snapshots', 'post', 'posts'
]);

function isOveruseExempt(term, overuseIgnoreSet, titleWordsSet) {
    if (!term || typeof term !== 'string') return true;
    const clean = term.toLowerCase().trim();
    // Too short (under 4 chars, e.g. art, set, box, top, bag, off, etc.)
    if (clean.length < 4) return true;
    // Contains digits (e.g. 28, 28cm, £28, 2024, A4, 100%)
    if (/\d/.test(clean)) return true;
    // Pure punctuation / symbols
    if (/^[^a-z]+$/i.test(clean)) return true;
    // Match against default e-commerce set, custom ignore list, or title/H1 words
    if (defaultOveruseIgnore.has(clean) || (clean.endsWith('s') && defaultOveruseIgnore.has(clean.slice(0, -1)))) return true;
    if (overuseIgnoreSet && (overuseIgnoreSet.has(clean) || (clean.endsWith('s') && overuseIgnoreSet.has(clean.slice(0, -1))))) return true;
    if (titleWordsSet && (titleWordsSet.has(clean) || (clean.endsWith('s') && titleWordsSet.has(clean.slice(0, -1))))) return true;
    return false;
}

class ContentScanner {
    /**
     * Extracts text from the page and runs Cognitive & Readability NLP analysis.
     */
    static async run(page, url, options = {}) {
        const sourceHtml = options.sourceHtml || '';
        logger.info("Running Content Complexity Analysis...");

        // 1. Extract clean text from the page
        const extractionResult = await page.evaluate((ignoreUgc, customExcludeSelectors) => {
            const getCleanText = (root) => {
                if (!root) return { allText: '', proseText: '' };
                
                // Only extract text from distinct leaf elements that contain prose/long-form content
                // Avoid container tags (like article, section, div) to prevent parent-child duplication
                const proseSelectors = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li', 'blockquote', 'dd', 'figcaption'];
                const excludeSelectors = [
                    'nav', 'footer', 'header', 'pre', 'code', 'script', 'style', 'noscript', 'sup', 'sub',
                    '.cookie-banner', '#cookie-consent',
                    '.product-grid', '.collection-grid', '.pagination', '.breadcrumbs',
                    '.card__information', '.price', '.product-card',
                    '[aria-hidden="true"]', '.small-hide', '.visually-hidden'
                ];

                if (ignoreUgc) {
                    excludeSelectors.push(
                        '[data-ugc]', '.ugc', '[data-user-generated]', 
                        '[data-audit-ignore="content"]', '[data-audit-ignore="true"]', '.audit-ignore'
                    );
                }

                if (customExcludeSelectors && typeof customExcludeSelectors === 'string') {
                    customExcludeSelectors.split(',').forEach(s => {
                        const trimmed = s.trim();
                        if (trimmed) excludeSelectors.push(trimmed);
                    });
                }
                
                const clone = root.cloneNode(true);
                excludeSelectors.forEach(sel => {
                    const elements = clone.querySelectorAll(sel);
                    elements.forEach(el => el.remove());
                });

                const extractedText = [];
                const proseChunks = [];
                const seenParagraphs = new Set();
                const proseElements = clone.querySelectorAll(proseSelectors.join(', '));
                
                if (proseElements.length === 0) {
                    // Fallback to all text if no prose elements exist, but still avoid buttons/inputs/links
                    ['button', 'input', 'a', 'select', 'label'].forEach(sel => {
                        const elements = clone.querySelectorAll(sel);
                        elements.forEach(el => el.remove());
                    });
                    const fallback = (clone.innerText || clone.textContent || '').trim();
                    return { allText: fallback, proseText: '' };
                }

                // If we found prose elements, extract only their text and deduplicate identical responsive blocks
                proseElements.forEach(el => {
                    const text = (el.innerText || el.textContent || '').trim();
                    if (text.length > 10) { // Only keep meaningful chunks
                        const normalized = text.toLowerCase().replace(/\s+/g, ' ');
                        if (!seenParagraphs.has(normalized)) {
                            seenParagraphs.add(normalized);
                            extractedText.push(text);

                            const tag = el.tagName.toLowerCase();
                            if (tag === 'p' || tag === 'blockquote') {
                                proseChunks.push(text);
                            }
                        }
                    }
                });
                
                return {
                    allText: extractedText.join('\n\n'),
                    proseText: proseChunks.join('\n\n')
                };
            };

            const main = document.querySelector('main') || document.querySelector('[role="main"]') || document.querySelector('article');
            const contentRoot = main || document.body;
            
            const headingElements = Array.from(document.querySelectorAll('h1, h2, h3, h4, h5, h6'));
            const headingsText = headingElements.map(h => (h.innerText || h.textContent || '').trim()).join(' ');
            const pageTitle = document.title || '';
            const ogTitleEl = document.querySelector('meta[property="og:title"], meta[name="og:title"]');
            const ogTitle = ogTitleEl ? ogTitleEl.getAttribute('content') || '' : '';

            const cleanResult = getCleanText(contentRoot);

            return {
                text: cleanResult.allText,
                proseText: cleanResult.proseText,
                declaredLang: document.documentElement.getAttribute('lang') || 'en',
                usedMain: !!main,
                rootTag: contentRoot.tagName,
                pageTitle: pageTitle,
                headingsText: headingsText,
                ogTitle: ogTitle
            };
        }, !!options.contentIgnoreUgc, options.contentExcludeSelectors || '');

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
            const extractSentences = (text) => {
                if (!text || typeof text !== 'string') return [];
                return text
                    .split(/(?:[.!?]+(?:\s+|$))|[\r\n]+/)
                    .map(s => s.trim())
                    .filter(s => s.length > 0 && /\w+/.test(s));
            };

            const words = rawText.split(/\s+/).filter(w => w.length > 0);
            const wordCount = words.length;
            const sentences = extractSentences(rawText);
            const sentenceCount = sentences.length || 1;
            const totalSyllables = words.reduce((acc, word) => acc + syllable(word), 0);

            metadata.word_count = wordCount;
            metadata.reading_time_minutes = Math.max(1, Math.ceil(wordCount / 250));

            // Evaluate Flesch-Kincaid on continuous prose paragraphs (<p>, <blockquote>) if substantial,
            // or on overall page text with newline-aware sentence extraction.
            const proseText = (extractionResult.proseText || '').trim();
            const proseWords = proseText ? proseText.split(/\s+/).filter(w => w.length > 0) : [];
            const proseSentences = extractSentences(proseText);

            let targetWords = words;
            let targetSentenceCount = sentenceCount;
            let targetSyllables = totalSyllables;
            let isEvaluatingProse = false;

            if (proseWords.length >= 80 && proseSentences.length >= 2) {
                targetWords = proseWords;
                targetSentenceCount = proseSentences.length;
                targetSyllables = proseWords.reduce((acc, word) => acc + syllable(word), 0);
                isEvaluatingProse = true;
            }

            const fkGrade = fleschKincaid({ 
                sentence: targetSentenceCount, 
                word: targetWords.length, 
                syllable: targetSyllables 
            });
            metadata.flesch_kincaid_grade = Number(fkGrade.toFixed(1));

            // WCAG 3.1.5 (Reading Level - Level AAA) requires evaluating continuous reading passages (prose text)
            // after removal of proper names and titles. Pages consisting primarily of headings, rosters, short metadata
            // cards, or without substantial prose (< 80 prose words or < 100 overall words across multiple sentences)
            // do not constitute continuous reading copy and should not trigger reading-level-high.
            const hasSubstantialProse = (isEvaluatingProse && proseWords.length >= 80) || (!proseText && wordCount >= 100 && sentenceCount >= 5);

            if (hasSubstantialProse && metadata.flesch_kincaid_grade > 9 && metadata.flesch_kincaid_grade < 100) {
                const sampleProse = (isEvaluatingProse && proseText ? proseText : rawText).trim();
                const excerpt = sampleProse.length > 800 ? sampleProse.slice(0, 800) + '…' : sampleProse;
                issues.push({
                    code: 'reading-level-high',
                    type: 'warning',
                    message: `Reading level exceeds lower secondary education level.`,
                    context: `${excerpt}|||This content requires a higher reading grade level (Flesch-Kincaid Grade ${metadata.flesch_kincaid_grade}). WCAG 3.1.5 recommends providing a simplified version or summary for texts above a lower secondary education level.|||${JSON.stringify({ grade: metadata.flesch_kincaid_grade, words: targetWords.length, sentences: targetSentenceCount, sampleText: excerpt })}`,
                    selector: 'main',
                    wcag: 'wcag315aaa',
                    source_type: 'content',
                    line_number: sourceHtml ? HeuristicUtils.identifyLineNumber(sourceHtml, '<main') : 0
                });
            }

            // 4. Retext NLP Analysis (Jargon, Complexity, Insensitive Language, Sentiment, Keywords, Overuse)
            let allowedMatrix = [];
            const rawWhitelist = (options.contentWhitelist || '').trim();
            if (rawWhitelist.startsWith('[') || rawWhitelist.startsWith('{')) {
                try {
                    const parsed = JSON.parse(rawWhitelist);
                    if (Array.isArray(parsed)) {
                        allowedMatrix = parsed.map(item => {
                            if (typeof item === 'string') return { word: item.trim().toLowerCase(), scopes: ['all'] };
                            return { word: (item.word || '').trim().toLowerCase(), scopes: Array.isArray(item.scopes) ? item.scopes : ['all'] };
                        }).filter(t => t.word.length > 0);
                    }
                } catch (e) {
                    allowedMatrix = [];
                }
            }
            if (allowedMatrix.length === 0 && rawWhitelist) {
                allowedMatrix = rawWhitelist
                    .split(/[,\r\n]+/)
                    .map(w => ({ word: w.trim().toLowerCase(), scopes: ['all'] }))
                    .filter(t => t.word.length > 0);
            }

            const getIgnoreList = (scopeName) => {
                return allowedMatrix
                    .filter(t => t.scopes.includes('all') || t.scopes.includes(scopeName))
                    .map(t => t.word);
            };

            // Extract prominent words from page title, H1-H6 headings, and OG title to exempt product/section/topic names from overuse checks
            const titleWords = new Set();
            const prominentStrings = [extractionResult.pageTitle, extractionResult.headingsText, extractionResult.ogTitle];
            prominentStrings.forEach(str => {
                if (!str || typeof str !== 'string') return;
                const tokens = str.toLowerCase().split(/[^a-z0-9'-]+/);
                tokens.forEach(tok => {
                    const clean = tok.replace(/^['"-]+|['"-]+$/g, '').trim();
                    if (clean.length >= 2) {
                        titleWords.add(clean);
                        if (clean.endsWith('s') && clean.length > 3) {
                            titleWords.add(clean.slice(0, -1));
                        } else {
                            titleWords.add(clean + 's');
                        }
                    }
                });
            });

            const defaultEqualityIgnore = ['christian', 'church', 'he', 'she', 'his', 'her', 'him', 'hers', 'himself', 'herself'];
            const equalityIgnore = Array.from(new Set([...defaultEqualityIgnore, ...getIgnoreList('equality')]));
            const profanityIgnore = getIgnoreList('profane');
            const overuseIgnore = Array.from(new Set([
                ...Array.from(stopWords),
                ...Array.from(defaultOveruseIgnore),
                ...getIgnoreList('overuse'),
                ...Array.from(titleWords)
            ]));
            const overuseIgnoreSet = new Set(overuseIgnore);
            const overuseLimit = Math.max(10, Math.ceil(wordCount * 0.03));
            const simplifyIgnore = getIgnoreList('simplify');
            const clichesIgnore = getIgnoreList('cliches');
            const intensifyIgnore = getIgnoreList('intensify');
            const universalIgnore = getIgnoreList('all');

            const processor = retext()
                .use(retextEnglish)
                .use(retextReadability)
                .use(retextSimplify)
                .use(retextPassive)
                .use(retextEquality, { ignore: equalityIgnore })
                .use(retextProfanities, { ignore: profanityIgnore })
                .use(retextPos)
                .use(retextKeywords)
                .use(retextIntensify)
                .use(() => (tree, file) => {
                    const rawText = file.toString();
                    const matches = clichesMatcher(rawText);
                    matches.forEach(match => {
                        if (clichesIgnore.includes(match.match.toLowerCase())) return;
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
                .use(retextOveruse, { ignore: overuseIgnore, limit: overuseLimit })
                .use(() => (tree, file) => {
                    file.data.sentences = [];
                    visit(tree, 'SentenceNode', (node) => {
                        if (node.position) {
                            file.data.sentences.push({
                                start: node.position.start.offset,
                                end: node.position.end.offset,
                                text: nlcstToString(node)
                            });
                        }
                    });
                })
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
                            // Fallback for phrases or non-alphanumeric punctuation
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
                        const parentEl = bestNode.parentElement;
                        const isHeading = !!(parentEl && parentEl.closest('h1, h2, h3, h4, h5, h6'));
                        const range = document.createRange();
                        range.setStart(bestNode, bestMatchIndex);
                        range.setEnd(bestNode, bestMatchIndex + bestMatchLength);
                        const rect = range.getBoundingClientRect();

                        const getSelector = (el) => {
                            if (!el || el.nodeType !== 1) return '';
                            if (el === document.body) return 'body';
                            if (el.id) return `#${el.id}`;
                            const path = [];
                            let curr = el;
                            while (curr && curr.nodeType === 1 && curr !== document.body && curr !== document.documentElement && path.length < 5) {
                                let tag = curr.tagName.toLowerCase();
                                if (curr.id) {
                                    tag += `#${curr.id}`;
                                    path.unshift(tag);
                                    break;
                                }
                                if (curr.className && typeof curr.className === 'string') {
                                    const cleanClass = curr.className.trim().split(/\s+/).filter(c => c && !c.includes(':') && !c.includes('[') && !c.includes('(')).slice(0, 2).join('.');
                                    if (cleanClass) tag += `.${cleanClass}`;
                                }
                                const parent = curr.parentNode;
                                if (parent && parent.children) {
                                    const siblings = Array.from(parent.children).filter(c => c.tagName === curr.tagName);
                                    if (siblings.length > 1) {
                                        const index = siblings.indexOf(curr) + 1;
                                        tag += `:nth-of-type(${index})`;
                                    }
                                }
                                path.unshift(tag);
                                curr = curr.parentNode;
                            }
                            return path.join(' > ') || el.tagName.toLowerCase();
                        };

                        return {
                            selector: getSelector(parentEl),
                            x: rect.x + window.scrollX,
                            y: rect.y + window.scrollY,
                            width: rect.width,
                            height: rect.height,
                            docW: document.documentElement.scrollWidth,
                            docH: document.documentElement.scrollHeight,
                            isHeading: isHeading
                        };
                    }
                    return null;
                }, highlightTerm, contextSnippet);
            }

            // Map all NLP suggestions to issues first
            const rawIssues = [];
            const seenOveruseTerms = new Set();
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

                // Discard issue if flagged term matches scoped ignore list or default ignore list
                const flaggedTerm = (msg.actual || '').toLowerCase().trim();
                if (flaggedTerm) {
                    if (universalIgnore.some(w => flaggedTerm === w || flaggedTerm === w + 's' || (w.length > 3 && flaggedTerm.includes(w)))) {
                        return;
                    }
                    if (code === 'coga-overuse') {
                        if (isOveruseExempt(flaggedTerm, overuseIgnoreSet, titleWords)) return;
                        if (seenOveruseTerms.has(flaggedTerm)) return;
                        seenOveruseTerms.add(flaggedTerm);
                    }
                    if (code === 'coga-equality' && equalityIgnore.some(w => flaggedTerm === w || flaggedTerm === w + 's')) return;
                    if (code === 'coga-profane' && profanityIgnore.some(w => flaggedTerm === w || flaggedTerm === w + 's')) return;
                    if (code === 'coga-simplify' && simplifyIgnore.some(w => flaggedTerm === w || flaggedTerm === w + 's')) return;
                    if (code === 'coga-cliches' && clichesIgnore.some(w => flaggedTerm === w || flaggedTerm === w + 's')) return;
                    if (code === 'coga-intensify' && intensifyIgnore.some(w => flaggedTerm === w || flaggedTerm === w + 's')) return;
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
                        const containingSentence = file.data.sentences.find(s => s.start <= start && s.end >= end);
                        if (containingSentence) {
                            meta.sentence = containingSentence.text;
                        }
                    }
                } else if (code === 'coga-simplify' || code === 'coga-equality') {
                    if (msg.expected && msg.expected.length > 0) {
                        meta.expected = msg.expected;
                    }
                }
                // Skip sentence complexity warning for text elements inside headings (false positives)
                // or if the text does not resemble a standard grammatical prose sentence (e.g. straplines/titles in <p> tags)
                if (code === 'coga-readability') {
                    if (meta.isHeading || !isLikelyProseSentence(msg.actual)) {
                        return;
                    }
                }

                let context = snippet + "|||" + msg.reason + "|||" + JSON.stringify(meta);

                const lineNum = (sourceHtml && msg.actual) ? HeuristicUtils.identifyLineNumber(sourceHtml, msg.actual) : 0;
                
                rawIssues.push({
                    code: code,
                    type: type,
                    message: message,
                    context: context,
                    selector: (msg.boundingBox && msg.boundingBox.selector) ? msg.boundingBox.selector : 'body',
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
