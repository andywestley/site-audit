const Logger = require('../../Logger');
const logger = new Logger();

class CogaScanner {
    static async run(page, options = {}) {
        if (options.scanLog) options.scanLog.push("Starting COGA Cognitive Accessibility Analysis...");
        logger.info("Running COGA Scanner...");

        const issues = [];
        
        try {
            const pageIssues = await page.evaluate(() => {
                const results = [];
                
                const addIssue = (code, message, element, wcagTag) => {
                    let snippet = '';
                    let selector = '';
                    if (element) {
                        const clone = element.cloneNode(false);
                        snippet = clone.outerHTML || '';
                        
                        // Simple selector generation
                        if (element.id) {
                            selector = `#${element.id}`;
                        } else {
                            let path = [];
                            let curr = element;
                            while (curr && curr.nodeType === Node.ELEMENT_NODE) {
                                let tag = curr.tagName.toLowerCase();
                                if (curr.id) {
                                    tag += `#${curr.id}`;
                                    path.unshift(tag);
                                    break;
                                }
                                if (curr.className && typeof curr.className === 'string') {
                                    tag += `.${curr.className.trim().replace(/\s+/g, '.')}`;
                                }
                                path.unshift(tag);
                                curr = curr.parentNode;
                            }
                            selector = path.join(' > ');
                        }
                    }
                    
                    results.push({
                        code,
                        message,
                        snippet,
                        selector,
                        wcag: wcagTag,
                        type: 'error',
                        source_type: 'coga'
                    });
                };

                // G1: Inconsistent Interactive Element Semantics
                document.querySelectorAll('div[onclick], span[onclick], p[onclick]').forEach(el => {
                    const role = el.getAttribute('role');
                    const tabindex = el.getAttribute('tabindex');
                    if (role !== 'button' && role !== 'link') {
                        addIssue('COGA_G1_SEMANTICS', 'Interactive element missing appropriate role (e.g., role="button").', el, 'coga-simplify');
                    }
                    if (tabindex === null) {
                        addIssue('COGA_G1_FOCUS', 'Interactive element missing tabindex for keyboard focus.', el, 'coga-simplify');
                    }
                });

                document.querySelectorAll('a').forEach(el => {
                    if (!el.hasAttribute('href') && (el.hasAttribute('onclick') || el.getAttribute('role') === 'button')) {
                         addIssue('COGA_G1_EMPTY_LINK', 'Anchor tag acting as a button without an href attribute. Use a <button> element instead.', el, 'coga-simplify');
                    }
                });

                // G1: Ambiguous or Unlabelled Icons
                document.querySelectorAll('button, a[href]').forEach(el => {
                    const textContent = el.innerText.trim();
                    const ariaLabel = el.getAttribute('aria-label');
                    const ariaLabelledby = el.getAttribute('aria-labelledby');
                    
                    // Check if it only contains icons
                    const icons = el.querySelectorAll('svg, img, i.fa, i.fas, i.far, i.fal, i.fab, span.material-icons');
                    const hasIcon = icons.length > 0;
                    
                    if (hasIcon && !textContent && !ariaLabel && !ariaLabelledby) {
                        let hasAlt = false;
                        icons.forEach(icon => {
                            if (icon.tagName.toLowerCase() === 'img' && icon.hasAttribute('alt') && icon.getAttribute('alt').trim() !== '') {
                                hasAlt = true;
                            }
                            if (icon.tagName.toLowerCase() === 'svg' && icon.querySelector('title')) {
                                hasAlt = true;
                            }
                        });
                        
                        if (!hasAlt) {
                            addIssue('COGA_G1_ICON_LABEL', 'Interactive icon-only element missing accessible name.', el, 'coga-simplify');
                        }
                    }
                });

                // G2: Poor Heading Hierarchy
                const headings = Array.from(document.querySelectorAll('h1, h2, h3, h4, h5, h6'));
                let lastLevel = 0;
                headings.forEach(h => {
                    const level = parseInt(h.tagName.substring(1));
                    if (lastLevel !== 0 && level > lastLevel + 1) {
                        addIssue('COGA_G2_HEADING_SKIP', `Skipped heading level. H${lastLevel} followed directly by H${level}.`, h, 'coga-readability');
                    }
                    lastLevel = level;
                });
                
                const h1s = document.querySelectorAll('h1');
                if (h1s.length > 1) {
                    addIssue('COGA_G2_MULTIPLE_H1', 'Multiple <h1> elements found. There should ideally be only one main heading per page.', h1s[1], 'coga-readability');
                }

                // G2: Navigation Aids
                const navs = document.querySelectorAll('nav, [role="navigation"]');
                if (navs.length === 0) {
                    addIssue('COGA_G2_NO_NAV', 'No <nav> landmark found on the page.', document.body, 'coga-readability');
                } else if (navs.length > 3) {
                    addIssue('COGA_HEURISTIC_EXCESSIVE_NAV', `Excessive navigation landmarks found (${navs.length}). This can scatter attention.`, navs[0], 'coga-simplify');
                }

                // Overloaded menus
                navs.forEach(nav => {
                    const links = nav.querySelectorAll('a');
                    if (links.length > 9) {
                         addIssue('COGA_HEURISTIC_OVERLOADED_MENU', `Navigation menu contains more than 9 links (${links.length}), which can overload working memory.`, nav, 'coga-simplify');
                    }
                    
                    // Depth check
                    let maxDepth = 0;
                    const uls = nav.querySelectorAll('ul, ol');
                    uls.forEach(ul => {
                        let depth = 0;
                        let curr = ul;
                        while (curr && nav.contains(curr)) {
                            if (curr.tagName && (curr.tagName.toLowerCase() === 'ul' || curr.tagName.toLowerCase() === 'ol')) {
                                depth++;
                            }
                            curr = curr.parentNode;
                        }
                        if (depth > maxDepth) maxDepth = depth;
                    });
                    
                    if (maxDepth >= 3) {
                        addIssue('COGA_HEURISTIC_MENU_DEPTH', `Navigation menu has deep nesting (depth: ${maxDepth}). Track deep hierarchies requires high working memory.`, nav, 'coga-simplify');
                    }
                });

                // G3: Walls of Text
                document.querySelectorAll('p').forEach(p => {
                    const wordCount = (p.innerText.match(/\S+/g) || []).length;
                    if (wordCount > 150) {
                        addIssue('COGA_G3_WALL_OF_TEXT', `Paragraph exceeds 150 words (${wordCount} words). Break up content into smaller chunks.`, p, 'coga-readability');
                    }
                });

                // G4: Inflexible Form Validation
                document.querySelectorAll('input[pattern]').forEach(input => {
                    const id = input.id;
                    let hasDesc = false;
                    if (id) {
                        const describedBy = input.getAttribute('aria-describedby');
                        if (describedBy) {
                            const descEl = document.getElementById(describedBy);
                            if (descEl && descEl.innerText.trim().length > 0) hasDesc = true;
                        }
                    }
                    // Also check for a general hint nearby
                    if (!hasDesc) {
                        const parent = input.parentElement;
                        if (parent && parent.innerText.length > input.value.length + 10) {
                             hasDesc = true; // rough heuristic for nearby text
                        }
                    }
                    
                    if (!hasDesc) {
                        addIssue('COGA_G4_STRICT_PATTERN', 'Input has strict regex pattern validation but no descriptive helper text or examples.', input, 'coga-simplify');
                    }
                });

                // G4: Non-Semantic Error Summaries
                document.querySelectorAll('input[aria-invalid="true"]').forEach(input => {
                    const describedBy = input.getAttribute('aria-describedby');
                    if (!describedBy) {
                        addIssue('COGA_G4_MISSING_ERROR_DESC', 'Input is marked invalid (aria-invalid="true") but missing aria-describedby pointing to the error message.', input, 'coga-simplify');
                    } else {
                        const descEl = document.getElementById(describedBy);
                        if (!descEl) {
                            addIssue('COGA_G4_INVALID_ERROR_DESC', `Input is marked invalid, but the element referenced by aria-describedby (${describedBy}) does not exist.`, input, 'coga-simplify');
                        }
                    }
                });

                // G5: Autoplay Media
                document.querySelectorAll('video[autoplay], audio[autoplay]').forEach(media => {
                    addIssue('COGA_G5_AUTOPLAY', 'Media element has autoplay enabled. This can be highly distracting.', media, 'coga-simplify');
                });

                // G6: Paste Events Blocked
                document.querySelectorAll('input[onpaste]').forEach(input => {
                    const pasteCode = input.getAttribute('onpaste').toLowerCase();
                    if (pasteCode.includes('return false') || pasteCode.includes('preventdefault')) {
                        addIssue('COGA_G6_PASTE_BLOCKED', 'Pasting is disabled on this input, which forces users to rely on memory to re-type data.', input, 'coga-simplify');
                    }
                });

                // G6: Missing Autocomplete
                const personalInputs = document.querySelectorAll('input[type="text"], input[type="email"], input[type="tel"]');
                personalInputs.forEach(input => {
                    const name = (input.name || '').toLowerCase();
                    const id = (input.id || '').toLowerCase();
                    const isPersonal = name.includes('name') || name.includes('email') || name.includes('phone') || name.includes('address') ||
                                       id.includes('name') || id.includes('email') || id.includes('phone') || id.includes('address');
                    
                    if (isPersonal && !input.hasAttribute('autocomplete')) {
                        addIssue('COGA_G6_MISSING_AUTOCOMPLETE', 'Personal data field is missing the autocomplete attribute.', input, 'coga-simplify');
                    }
                });

                // G7: Lack of Support Channels
                const forms = document.querySelectorAll('form');
                if (forms.length > 0) {
                    let hasSupport = false;
                    document.querySelectorAll('a, button').forEach(el => {
                        const text = el.innerText.toLowerCase();
                        const href = (el.getAttribute('href') || '').toLowerCase();
                        if (text.includes('help') || text.includes('support') || text.includes('contact') || text.includes('faq') || text.includes('feedback') ||
                            href.includes('help') || href.includes('support') || href.includes('contact') || href.includes('faq') || href.includes('feedback')) {
                            hasSupport = true;
                        }
                    });
                    
                    if (!hasSupport) {
                        addIssue('COGA_G7_NO_SUPPORT', 'Page contains forms but lacks visible support/help links.', document.body, 'coga-simplify');
                    }
                }

                // G8: Prevented User Scaling
                const viewports = document.querySelectorAll('meta[name="viewport"]');
                viewports.forEach(meta => {
                    const content = (meta.getAttribute('content') || '').toLowerCase();
                    if (content.includes('user-scalable=no') || content.includes('user-scalable=0')) {
                        addIssue('COGA_G8_NO_SCALE', 'Viewport prevents zooming (user-scalable=no).', meta, 'coga-readability');
                    }
                    const maxScaleMatch = content.match(/maximum-scale=([0-9.]+)/);
                    if (maxScaleMatch && parseFloat(maxScaleMatch[1]) < 2.0) {
                        addIssue('COGA_G8_MAX_SCALE', 'Viewport restricts zooming to less than 2x (maximum-scale < 2.0).', meta, 'coga-readability');
                    }
                });

                // Complex Forms
                forms.forEach(form => {
                    const inputCount = form.querySelectorAll('input, select, textarea').length;
                    const fieldsets = form.querySelectorAll('fieldset').length;
                    if (inputCount > 7 && fieldsets === 0) {
                        addIssue('COGA_HEURISTIC_COMPLEX_FORM', `Form has more than 7 inputs (${inputCount}) without fieldset grouping, increasing cognitive load.`, form, 'coga-simplify');
                    }
                });

                // Ambiguous Links
                const linkTexts = {};
                document.querySelectorAll('a[href]').forEach(a => {
                    const text = a.innerText.trim().toLowerCase();
                    const ariaLabel = a.getAttribute('aria-label');
                    const ariaDescribedBy = a.getAttribute('aria-describedby');
                    
                    if (text && !ariaLabel && !ariaDescribedBy) {
                        if (!linkTexts[text]) {
                            linkTexts[text] = [];
                        }
                        linkTexts[text].push(a);
                    }
                });
                
                Object.keys(linkTexts).forEach(text => {
                    const links = linkTexts[text];
                    if (links.length > 1) {
                        // Check if hrefs are different
                        const firstHref = links[0].getAttribute('href');
                        const different = links.some(a => a.getAttribute('href') !== firstHref);
                        if (different) {
                            links.forEach(a => {
                                addIssue('COGA_HEURISTIC_AMBIGUOUS_LINK', `Ambiguous link text "${text}" used multiple times pointing to different destinations. Add aria-label or aria-describedby context.`, a, 'coga-readability');
                            });
                        }
                    }
                });

                return results;
            });

            // Format issues for the global system
            pageIssues.forEach(issue => {
                issues.push({
                    code: issue.code,
                    type: 'error',
                    message: issue.message,
                    context: `${issue.snippet} ||| COGA Guideline Failure ||| {}`,
                    selector: issue.selector,
                    wcag: `${issue.wcag},neurodivergence`,
                    source_type: 'coga'
                });
            });

            // Metric
            issues.push({
                code: 'METRIC_COGA',
                message: JSON.stringify({ issuesFound: pageIssues.length }),
                source_type: 'coga',
                type: 'info',
                wcag: 'neurodivergence'
            });

        } catch (error) {
            logger.error(`COGA Scanner failed: ${error.message}`);
            if (options.scanLog) options.scanLog.push(`COGA scan failed: ${error.message}`);
        }

        if (options.scanLog) options.scanLog.push(`COGA scan complete. Found ${issues.length > 1 ? issues.length - 1 : 0} issues.`);
        return issues;
    }
}

module.exports = CogaScanner;
