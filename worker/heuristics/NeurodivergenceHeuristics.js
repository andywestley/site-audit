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
                    if (!el || el.nodeType !== 1) return '';
                    const path = [];
                    let curr = el;
                    while (curr && curr.tagName && curr.tagName.toLowerCase() !== 'html' && path.length < 5) {
                        let s = curr.tagName.toLowerCase();
                        if (curr.id) {
                            s += '#' + curr.id;
                            path.unshift(s);
                            break;
                        } else {
                            if (curr.className && typeof curr.className === 'string' && curr.className.trim()) {
                                const firstClass = curr.className.trim().split(/\s+/)[0];
                                if (firstClass) s += '.' + firstClass;
                            }
                            const parent = curr.parentNode;
                            if (parent && parent.children) {
                                const siblings = Array.from(parent.children).filter(c => c.tagName === curr.tagName);
                                if (siblings.length > 1) {
                                    const index = siblings.indexOf(curr) + 1;
                                    s += `:nth-of-type(${index})`;
                                }
                            }
                        }
                        path.unshift(s);
                        curr = curr.parentNode;
                    }
                    return path.join(' > ');
                };

                const getRect = (el) => {
                    if (!el) return null;
                    const rect = el.getBoundingClientRect();
                    return {
                        x: rect.left + window.scrollX,
                        y: rect.top + window.scrollY,
                        width: rect.width,
                        height: rect.height,
                        docW: document.documentElement.scrollWidth,
                        docH: document.documentElement.scrollHeight
                    };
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
                                wcag: 'wcag148,wcag2aaa',
                                rect: getRect(el)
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
                                wcag: 'wcag144,wcag2aa',
                                rect: getRect(el)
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

                    // Skip off-screen skip links that only become visible on focus
                    const isSkipLink = el.classList.contains('skip-link') || el.classList.contains('screen-reader-text') || el.classList.contains('sr-only');
                    if (isSkipLink && (rect.top < -10 || rect.left < -10 || rect.height <= 1 || rect.width <= 1)) return;

                    // WCAG 2.5.8 Exception: Inline targets inside sentences/paragraphs/lists
                    if (el.tagName === 'A') {
                        const style = window.getComputedStyle(el);
                        if (style.display === 'inline') {
                            const parent = el.parentElement;
                            if (parent && (parent.tagName === 'P' || parent.tagName === 'LI' || parent.tagName === 'BLOCKQUOTE')) {
                                return;
                            }
                        }
                    }

                    if (rect.width < 24 || rect.height < 24) {
                        candidates.push({
                            code: 'COG.TARGET_SIZE',
                            message: `Small interactive click target detected (${Math.round(rect.width)}x${Math.round(rect.height)}px). Target size must be at least 24x24px to prevent accidental clicks for users with motor or cognitive impairments.`,
                            type: 'warning',
                            selector: getSelector(el),
                            outerHTML: el.outerHTML.substring(0, 300),
                            wcag: 'wcag258,wcag22aa',
                            rect: {
                                x: rect.left + window.scrollX,
                                y: rect.top + window.scrollY,
                                width: rect.width,
                                height: rect.height,
                                docW: document.documentElement.scrollWidth,
                                docH: document.documentElement.scrollHeight
                            }
                        });
                    }
                });

                // 5. Walls of Text (COG.WALL_OF_TEXT)
                const paragraphs = document.querySelectorAll('p');
                paragraphs.forEach(el => {
                    const text = el.innerText.trim();
                    const words = text.split(/\s+/).filter(Boolean);
                    if (words.length > 150) {
                        const excerpt = text.length > 300 ? text.substring(0, 300) + '...' : text;
                        const paragraphCopy = text.length > 600 ? text.substring(0, 600) + '...' : text;
                        candidates.push({
                            code: 'COG.WALL_OF_TEXT',
                            message: `Wall of text detected (${words.length} words). Large blocks of text without visual breaks or bullet points exhaust reading comprehension.`,
                            type: 'warning',
                            selector: getSelector(el),
                            outerHTML: el.outerHTML.substring(0, 300),
                            wcag: 'wcag148,wcag2aaa',
                            rect: getRect(el),
                            meta: {
                                wordCount: words.length,
                                excerpt,
                                sampleText: excerpt,
                                paragraphCopy
                            }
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
                            wcag: 'wcag338,wcag22aa',
                            rect: getRect(el)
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
                            wcag: 'wcag315,wcag2aaa',
                            rect: getRect(el)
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
                                        let rectVal = null;
                                        if (rule.selectorText) {
                                            try {
                                                const matchingEl = document.querySelector(rule.selectorText);
                                                if (matchingEl) {
                                                    rectVal = getRect(matchingEl);
                                                }
                                            } catch (e) {
                                                // Selector might be invalid/pseudo-element
                                            }
                                        }
                                        candidates.push({
                                            code: 'COG.RAPID_FLASHING',
                                            message: `Rapid CSS animation detected (${seconds}s duration). Flashing/pulsing animations faster than 3Hz can cause seizures or sensory distress.`,
                                            type: 'error',
                                            selector: rule.selectorText || 'style',
                                            outerHTML: 'N/A',
                                            wcag: 'wcag231,wcag2a',
                                            rect: rectVal
                                        });
                                    }
                                }
                            }
                        }
                    } catch (e) {
                        // Ignore CORS stylesheet errors
                    }
                }

                // 9. Colour Dependency / Use of Colour (COG.COLOR_DEPENDENCY)
                // Check 9a: Elements that appear to rely on color alone (e.g. colored status dot) without text/labels
                const heuristicColors = ['red', 'green', 'blue', 'yellow', 'orange', 'purple', 'danger', 'success', 'warning', 'info'];
                const all = document.querySelectorAll('*');
                all.forEach(el => {
                    if (el.offsetWidth === 0 || el.offsetHeight === 0) return;

                    // Skip common container / interactive elements that are not simple status indicators
                    if (['HTML', 'BODY', 'SCRIPT', 'STYLE', 'IFRAME', 'NOSCRIPT', 'A', 'BUTTON', 'INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName)) return;

                    const text = (el.textContent || '').trim();
                    const aria = el.getAttribute('aria-label') || el.getAttribute('aria-labelledby') || el.getAttribute('title');
                    if (text || aria) return;

                    const cls = (typeof el.className === 'string') ? el.className : '';
                    const hasColorClass = heuristicColors.some(c => cls.includes(c));
                    const style = el.getAttribute('style') || '';
                    const hasInlineBg = style.includes('background') || style.includes('color');

                    if (!hasColorClass && !hasInlineBg) return;

                    // Size check to target status dots/indicators
                    const isSmall = el.offsetWidth < 50 && el.offsetHeight < 50;
                    if (isSmall) {
                        if (cls.includes('fa-') || cls.includes('material-icons') || cls.includes('icon') || cls.includes('bi-')) return;

                        candidates.push({
                            code: 'COG.COLOR_DEPENDENCY',
                            message: 'Status indicator relies only on color without text or ARIA alternative label.',
                            type: 'warning',
                            selector: getSelector(el),
                            outerHTML: el.outerHTML.substring(0, 300),
                            wcag: 'wcag141,wcag2a',
                            rect: getRect(el)
                        });
                    }
                });

                // Check 9b: Links inside text blocks distinguished only by color (no underline or non-color indicator)
                const links = document.querySelectorAll('p a, article a, main a, section a, .content a, .entry-content a, .post-content a');
                links.forEach(el => {
                    if (el.offsetWidth === 0 || el.offsetHeight === 0) return;

                    // Skip links inside navigation landmarks, headers, menus, breadcrumbs, or buttons
                    if (el.closest('nav, [role="navigation"], .nav, .navbar, .menu, .pagination, .breadcrumbs, button, .btn')) return;

                    // Skip button-styled links
                    const cls = typeof el.className === 'string' ? el.className.toLowerCase() : '';
                    if (cls.includes('btn') || cls.includes('button')) return;

                    // Skip image-only / logo links with no text
                    if (el.querySelector('img, svg') && (el.innerText || '').trim() === '') return;

                    const style = window.getComputedStyle(el);
                    // If element has a visible background or border, it has a non-color visual cue
                    if (style.backgroundColor && style.backgroundColor !== 'rgba(0, 0, 0, 0)' && style.backgroundColor !== 'transparent') return;
                    if (parseFloat(style.borderWidth) > 0 && style.borderStyle !== 'none') return;

                    const textDec = style.textDecorationLine || style.textDecoration || '';
                    if (textDec.includes('underline')) return;

                    const parent = el.parentElement;
                    if (parent) {
                        const parentStyle = window.getComputedStyle(parent);
                        if (style.color !== parentStyle.color) {
                            const parentText = (parent.innerText || '').trim();
                            const linkText = (el.innerText || '').trim();
                            if (parentText.length > linkText.length + 5 && linkText.length > 0) {
                                candidates.push({
                                    code: 'COG.COLOR_DEPENDENCY',
                                    message: 'Link inside text block is distinguished only by color (no underline or other non-color indicator).',
                                    type: 'warning',
                                    selector: getSelector(el),
                                    outerHTML: el.outerHTML.substring(0, 300),
                                    wcag: 'wcag141,wcag2a',
                                    rect: getRect(el)
                                });
                            }
                        }
                    }
                });

                // Check 9c: Inputs with active error/success validation states that rely only on border/outline color without helper text or ARIA descriptions
                const inputs = document.querySelectorAll('input, select, textarea');
                inputs.forEach(el => {
                    if (el.offsetWidth === 0 || el.offsetHeight === 0) return;
                    
                    // Check for ACTIVE validation error/success states (e.g. aria-invalid="true", .is-invalid, .is-valid, .has-error)
                    const isAriaInvalid = el.getAttribute('aria-invalid') === 'true';
                    const cls = typeof el.className === 'string' ? el.className.toLowerCase() : '';
                    
                    // Match specific active validation status classes, avoiding false matches on 'validate', 'validation', 'validates-as'
                    const hasActiveClass = /\b(is-invalid|is-valid|has-error|has-success|field-error|field-success)\b/.test(cls);

                    if (isAriaInvalid || hasActiveClass) {
                        // Check for associated text description or feedback message
                        const describedBy = el.getAttribute('aria-describedby');
                        let hasFeedback = false;

                        if (describedBy) {
                            const descEl = document.getElementById(describedBy);
                            if (descEl && (descEl.textContent || '').trim().length > 0) {
                                hasFeedback = true;
                            }
                        }

                        if (!hasFeedback) {
                            // Check form container or parent wrapper for feedback elements
                            const formContainer = el.closest('form, .wpcf7, .form-group, .mb-3, .col-12, fieldset') || el.parentElement;
                            if (formContainer) {
                                const feedbackEl = formContainer.querySelector('.invalid-feedback, .valid-feedback, .error-message, .wpcf7-not-valid-tip, .help-block.error');
                                if (feedbackEl && (feedbackEl.textContent || '').trim().length > 0) {
                                    hasFeedback = true;
                                }
                            }
                        }

                        if (!hasFeedback) {
                            candidates.push({
                                code: 'COG.COLOR_DEPENDENCY',
                                message: 'Form validation status is indicated only by input border color without descriptive text or ARIA feedback.',
                                type: 'warning',
                                selector: getSelector(el),
                                outerHTML: el.outerHTML.substring(0, 300),
                                wcag: 'wcag141,wcag2a',
                                rect: getRect(el)
                            });
                        }
                    }
                });

                return candidates;
            });

            // Post-process in Node.js to resolve line numbers
            results.forEach(res => {
                let ln = 0;
                if (res.outerHTML && res.outerHTML !== 'N/A' && pageSource) {
                    ln = HeuristicUtils.identifyLineNumber(pageSource, res.outerHTML);
                }

                const metaObj = Object.assign({ html: res.outerHTML }, res.meta || {});
                if (res.rect) {
                    Object.assign(metaObj, res.rect);
                }

                issues.push({
                    code: res.code,
                    message: res.message,
                    type: res.type,
                    context: `${res.selector}|||${res.message}|||${JSON.stringify(metaObj)}`,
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
