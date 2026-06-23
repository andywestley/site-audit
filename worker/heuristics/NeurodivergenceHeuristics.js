/**
 * @file NeurodivergenceHeuristics.js
 * @description Evaluates neurodivergence-related accessibility heuristics like small click targets, justified text, walls of text, blocked paste, and zoom restriction.
 * @author Site Audit
 * @addtogroup Worker_Heuristics
 */

const HeuristicUtils = require('./HeuristicUtils');
const Logger = require('../../Logger');
const logger = new Logger();

class NeurodivergenceHeuristics {
    /**
     * Run neurodivergence audits on the page.
     * 
     * @param {Page} page Puppeteer page instance
     * @param {string} pageSource Raw HTML page source
     * @returns {Promise<Array>} List of violations
     */
    static async analyze(page, pageSource = '') {
        const issues = [];
        logger.info('Running Neurodivergence Heuristics Scanner...');

        try {
            // Run checks inside page context
            const results = await page.evaluate(() => {
                const candidates = [];

                // Helper to build a unique selector for elements
                const getSelector = (el) => {
                    if (el.id) return '#' + el.id;
                    if (el.className) {
                        const firstClass = el.className.split(' ')[0];
                        if (firstClass && typeof firstClass === 'string') return '.' + firstClass;
                    }
                    return el.tagName.toLowerCase();
                };

                // 1. Zoom Blocking (COG.NO_ZOOM)
                const viewport = document.querySelector('meta[name="viewport"]');
                if (viewport) {
                    const content = viewport.getAttribute('content') || '';
                    if (content.includes('user-scalable=no') || /maximum-scale=\s*1(\.0)?/.test(content)) {
                        candidates.push({
                            code: 'COG.NO_ZOOM',
                            message: 'Viewport zoom is restricted (user-scalable=no or maximum-scale=1.0). This prevents users with reading and visual impairments from magnifying text.',
                            type: 'error',
                            selector: 'meta[name="viewport"]',
                            outerHTML: viewport.outerHTML,
                            wcag: 'wcag144,wcag2aa'
                        });
                    }
                }

                // 2. Justified Text (COG.JUSTIFIED_TEXT)
                const textBlocks = document.querySelectorAll('p, div, section, article');
                textBlocks.forEach(el => {
                    if (el.offsetWidth === 0 || el.offsetHeight === 0) return;
                    const style = window.getComputedStyle(el);
                    if (style.textAlign === 'justify') {
                        const text = el.innerText.trim();
                        if (text.length > 50) {
                            candidates.push({
                                code: 'COG.JUSTIFIED_TEXT',
                                message: 'Justified text alignment detected. Uneven spacing between words ("rivers of white") makes it difficult for dyslexic readers to scan text.',
                                type: 'warning',
                                selector: getSelector(el),
                                outerHTML: el.outerHTML.substring(0, 300),
                                wcag: 'wcag148,wcag2aaa'
                            });
                        }
                    }
                });

                // 3. Absolute Font Size (COG.ABS_FONT_SIZE)
                const allElements = document.querySelectorAll('*');
                allElements.forEach(el => {
                    const inlineStyle = el.getAttribute('style') || '';
                    if (/font-size\s*:\s*\d+(px|pt)/.test(inlineStyle)) {
                        const text = el.innerText ? el.innerText.trim() : '';
                        if (text.length > 10) {
                            candidates.push({
                                code: 'COG.ABS_FONT_SIZE',
                                message: `Absolute font size (px/pt) defined inline: "${inlineStyle}". Use relative units (rem/em/%) to allow browser-based resizing.`,
                                type: 'warning',
                                selector: getSelector(el),
                                outerHTML: el.outerHTML.substring(0, 300),
                                wcag: 'wcag144,wcag2aa'
                            });
                        }
                    }
                });

                // 4. Small Click Targets (COG.TARGET_SIZE)
                const clickables = document.querySelectorAll('a, button, input:not([type="hidden"]), select, textarea, [role="button"]');
                clickables.forEach(el => {
                    const rect = el.getBoundingClientRect();
                    if (rect.width === 0 || rect.height === 0) return;
                    
                    // Ignore elements that are purely decorative or screen reader helpers
                    if (el.tagName === 'A' && !el.getAttribute('href') && !el.getAttribute('onclick')) return;

                    if (rect.width < 24 || rect.height < 24) {
                        candidates.push({
                            code: 'COG.TARGET_SIZE',
                            message: `Small interactive click target detected (${Math.round(rect.width)}x${Math.round(rect.height)}px). Target size must be at least 24x24px to prevent accidental clicks for users with motor or cognitive impairments.`,
                            type: 'warning',
                            selector: getSelector(el),
                            outerHTML: el.outerHTML.substring(0, 300),
                            wcag: 'wcag258,wcag22aa'
                        });
                    }
                });

                // 5. Walls of Text (COG.WALL_OF_TEXT)
                const paragraphs = document.querySelectorAll('p');
                paragraphs.forEach(el => {
                    const text = el.innerText.trim();
                    const words = text.split(/\s+/).filter(Boolean);
                    if (words.length > 150) {
                        candidates.push({
                            code: 'COG.WALL_OF_TEXT',
                            message: `Wall of text detected (${words.length} words). Large blocks of text without visual breaks or bullet points exhaust reading comprehension.`,
                            type: 'warning',
                            selector: getSelector(el),
                            outerHTML: el.outerHTML.substring(0, 300),
                            wcag: 'wcag148,wcag2aaa'
                        });
                    }
                });

                // 6. Forced Memorisation / Blocked Copy-Paste (COG.BLOCKED_PASTE)
                const textInputs = document.querySelectorAll('input[type="text"], input[type="email"], input[type="password"], textarea');
                textInputs.forEach(el => {
                    const onpaste = el.getAttribute('onpaste') || '';
                    if (onpaste.includes('false') || onpaste.includes('preventDefault')) {
                        candidates.push({
                            code: 'COG.BLOCKED_PASTE',
                            message: 'Copy-paste function is restricted on this input field. Blocking paste forces manual transcription, creating cognitive stress and typing errors.',
                            type: 'error',
                            selector: getSelector(el),
                            outerHTML: el.outerHTML.substring(0, 300),
                            wcag: 'wcag338,wcag22aa'
                        });
                    }
                });

                // 7. Complex Wording (COG.COMPLEX_WORDING)
                paragraphs.forEach(el => {
                    const text = el.innerText.trim();
                    if (text.length < 100) return;
                    const sentences = text.split(/[.!?]+/).filter(s => s.trim().length > 0);
                    if (sentences.length === 0) return;
                    
                    let totalWords = 0;
                    sentences.forEach(s => {
                        totalWords += s.trim().split(/\s+/).length;
                    });
                    const avgSentenceLength = totalWords / sentences.length;

                    if (avgSentenceLength > 30) {
                        candidates.push({
                            code: 'COG.COMPLEX_WORDING',
                            message: `Complex sentence structure detected (average sentence length: ${Math.round(avgSentenceLength)} words). Consider simplifying language.`,
                            type: 'warning',
                            selector: getSelector(el),
                            outerHTML: el.outerHTML.substring(0, 300),
                            wcag: 'wcag315,wcag2aaa'
                        });
                    }
                });

                // 8. Rapid Flashing Content (COG.RAPID_FLASHING)
                for (let i = 0; i < document.styleSheets.length; i++) {
                    const sheet = document.styleSheets[i];
                    try {
                        const rules = sheet.cssRules || sheet.rules;
                        if (!rules) continue;
                        for (let j = 0; j < rules.length; j++) {
                            const rule = rules[j];
                            // Check for rapid animation speed (< 0.3s) with infinite iteration
                            if (rule.style && rule.style.animation) {
                                const anim = rule.style.animation.toLowerCase();
                                const durationMatch = anim.match(/(\d*\.?\d+)s/);
                                if (durationMatch) {
                                    const seconds = parseFloat(durationMatch[1]);
                                    if (seconds > 0 && seconds <= 0.33 && anim.includes('infinite')) {
                                        candidates.push({
                                            code: 'COG.RAPID_FLASHING',
                                            message: `Rapid CSS animation detected (${seconds}s duration). Flashing/pulsing animations faster than 3Hz can cause seizures or sensory distress.`,
                                            type: 'error',
                                            selector: rule.selectorText || 'style',
                                            outerHTML: 'N/A',
                                            wcag: 'wcag231,wcag2a'
                                        });
                                    }
                                }
                            }
                        }
                    } catch (e) {
                        // Ignore CORS stylesheet errors
                    }
                }

                return candidates;
            });

            // Post-process in Node.js to resolve line numbers
            results.forEach(res => {
                let ln = 0;
                if (res.outerHTML && res.outerHTML !== 'N/A' && pageSource) {
                    ln = HeuristicUtils.identifyLineNumber(pageSource, res.outerHTML);
                }

                issues.push({
                    code: res.code,
                    message: res.message,
                    type: res.type,
                    context: `${res.selector}|||${res.message}|||${JSON.stringify({ html: res.outerHTML })}`,
                    selector: res.selector,
                    wcag: res.wcag,
                    lineNumber: ln,
                    source_type: 'neurodivergence'
                });
            });

            logger.info(`Neurodivergence scan complete. Found ${issues.length} issues.`);

        } catch (err) {
            logger.error(`Error executing NeurodivergenceHeuristics: ${err.message}`, { stack: err.stack });
        }

        return issues;
    }
}

module.exports = NeurodivergenceHeuristics;
