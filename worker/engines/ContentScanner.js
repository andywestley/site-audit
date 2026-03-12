const Logger = require('../../Logger');
const logger = new Logger();

class ContentScanner {
    /**
     * Extracts text from the page and runs Cognitive & Readability NLP analysis.
     */
    static async run(page, url, options = {}) {
        if (options.scanLog) options.scanLog.push(`Running Content Complexity Engine...`);
        logger.info("Running Content Complexity Analysis...");

        // 1. Extract clean text from the page
        const extractionResult = await page.evaluate(() => {
            // Helper to get text without nav, footer, scripts, etc.
            const getCleanText = (root) => {
                if (!root) return '';
                const clone = root.cloneNode(true);
                const excludeSelectors = ['nav', 'footer', 'header', 'pre', 'code', 'script', 'style', 'noscript', 'sup', 'sub', '.cookie-banner', '#cookie-consent'];

                excludeSelectors.forEach(sel => {
                    // querySelectorAll in evaluate context
                    const elements = clone.querySelectorAll(sel);
                    elements.forEach(el => el.remove());
                });
                return clone.innerText || clone.textContent || '';
            };

            // Prefer <main> or <article>, fallback to <body>
            let contentRoot = document.querySelector('main') || document.querySelector('[role="main"]') || document.querySelector('article');
            if (!contentRoot) {
                contentRoot = document.body;
            }

            const pageLang = document.documentElement.getAttribute('lang') || 'en';
            return {
                text: getCleanText(contentRoot),
                declaredLang: pageLang
            };
        });

        const rawText = extractionResult.text.trim();
        const declaredLang = extractionResult.declaredLang.toLowerCase().split('-')[0]; // 'en-gb' -> 'en'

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
            const retextSentiment = (await import('retext-sentiment')).default;
            const retextKeywords = (await import('retext-keywords')).default;
            const retextOveruse = (await import('retext-overuse')).default;
            const retextPos = (await import('retext-pos')).default;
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
                    message: `Declared HTML language does not match detected primary text language. This will break screen reader pronunciation.`,
                    context: `Declared: ${declaredLang}, Detected: ${detectedLang1}. Text: "${rawText.substring(0, 80)}..."`,
                    selector: 'html[lang]',
                    wcag: 'wcag312aa',
                    source_type: 'content'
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
                    message: `Reading level exceeds lower secondary education level. Consider adding a summary or simplified version to satisfy WCAG 3.1.5.`,
                    context: `Grade Level: ${metadata.flesch_kincaid_grade}. Page contains ${wordCount} words and ${sentences} sentences.`,
                    selector: 'main',
                    wcag: 'wcag315aaa',
                    source_type: 'content'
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
                .use(retextSentiment)
                .use(() => (tree, file) => {
                    // Shim for older plugins like retext-overuse that use file.warn instead of file.message
                    if (typeof file.warn !== 'function') file.warn = file.message.bind(file);
                })
                .use(retextOveruse)
                .use(() => (tree, file) => {
                    file.data.sentimentPolarity = tree.data && tree.data.polarity ? tree.data.polarity : 0;
                    file.data.sentimentValence = tree.data && tree.data.valence ? tree.data.valence : 'neutral';
                });

            if (options.scanLog) options.scanLog.push(`Running NLP pipelines (Readability, Equality, Sentiment, etc)...`);
            const file = await processor.process(rawText);
            if (options.scanLog) options.scanLog.push(`NLP processing complete. Found ${file.messages.length} content suggestions.`);

            // Append new metadata from plugins
            metadata.sentiment_polarity = file.data.sentimentPolarity || 0;
            metadata.keywords = file.data.keywords ? file.data.keywords.map(k => k.stem) : [];

            // Extract issues up to a max limit to prevent DB bloat
            const MAX_NLP_ISSUES = 20;
            let nlpIssueCount = 0;

            file.messages.forEach(msg => {
                if (nlpIssueCount >= MAX_NLP_ISSUES) return;

                let type = 'info';
                let code = 'coga-' + (msg.ruleId || 'complex-text');
                let wcag = 'best-practice';
                let message = msg.reason;
                let context = 'Text: "' + (msg.actual || '') + '"';

                const src = (msg.source || '').toLowerCase();
                const rid = (msg.ruleId || '').toLowerCase();

                if (src.includes('readability') || rid.includes('readability')) {
                    type = 'warning';
                    wcag = 'wcag315aaa';
                    code = 'coga-readability';
                    message = 'Review complex sentence structure';
                    context = msg.reason + ' (Found: "' + (msg.actual || '') + '")';
                } else if (src.includes('simplify') || src.includes('equality') || rid.includes('simplify') || rid.includes('equality') ||
                    rid === 'function' || rid === 'provide' || rid === 'require' || rid === 'aforementioned' || rid === 'for-the-purpose-of') {
                    // Force retext-simplify and retext-equality into meaningful groups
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
                    context = msg.reason + ' (Found: "' + (msg.actual || '') + '")';
                } else if (src.includes('passive') || rid.includes('passive')) {
                    type = 'info';
                    wcag = 'best-practice';
                    code = 'coga-passive';
                    message = 'Use active voice where possible';
                    context = msg.reason + ' (Found: "' + (msg.actual || '') + '")';
                } else if (src.includes('profanities') || rid.includes('profanities') || rid === 'profane') {
                    type = 'warning';
                    wcag = 'best-practice';
                    code = 'coga-profane';
                    message = 'Remove inappropriate or profane language';
                    context = msg.reason + ' (Found: "' + (msg.actual || '') + '")';
                } else if (src.includes('overuse') || rid.includes('overuse')) {
                    type = 'info';
                    wcag = 'wcag313aaa';
                    code = 'coga-overuse';
                    message = 'Avoid repetitive use of the same word';
                    context = msg.reason + ' (Found: "' + (msg.actual || '') + '")';
                }

                issues.push({
                    code: code,
                    type: type,
                    message: message,
                    context: context,
                    selector: 'body',
                    wcag: wcag,
                    source_type: 'content'
                });
                nlpIssueCount++;
            });

        } catch (err) {
            const diag = `Node: ${process.version}, CWD: ${process.cwd()}, Main: ${require.main?.filename || 'unknown'}`;
            logger.warn(`ContentScanner NLP failed: ${err.message}. Diagnostics: ${diag}`);
            if (options.scanLog) options.scanLog.push(`ContentScanner NLP failed: ${err.message}. [${diag}]`);
        }

        return { issues, metadata };
    }
}

module.exports = ContentScanner;
