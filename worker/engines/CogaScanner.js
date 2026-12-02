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
                
                const getSelector = (element) => {
                    if (!element || element === document.body) return 'body';
                    if (element.id) return `#${element.id}`;
                    let path = [];
                    let curr = element;
                    while (curr && curr.nodeType === Node.ELEMENT_NODE && curr !== document.body) {
                        let tag = curr.tagName.toLowerCase();
                        if (curr.id) {
                            tag += `#${curr.id}`;
                            path.unshift(tag);
                            break;
                        }
                        if (curr.className && typeof curr.className === 'string') {
                            const cleanClass = curr.className.trim().split(/\s+/).slice(0, 2).join('.');
                            if (cleanClass) tag += `.${cleanClass}`;
                        }
                        path.unshift(tag);
                        curr = curr.parentNode;
                    }
                    return path.join(' > ') || element.tagName.toLowerCase();
                };

                const getElementSnippet = (element, maxLen = 400) => {
                    if (!element) return '';
                    try {
                        const tag = element.tagName ? element.tagName.toLowerCase() : '';
                        if (tag === 'body' || tag === 'html') return `<${tag}>`;
                        const full = element.outerHTML || '';
                        if (full.length <= maxLen) return full;
                        
                        const openTagMatch = full.match(/^<[a-z0-9\-_]+(?:\s+[^>]*)?>/i);
                        const openTag = openTagMatch ? openTagMatch[0] : `<${tag}>`;
                        const closeTag = `</${tag}>`;
                        const inner = (element.innerText || element.textContent || '').trim().replace(/\s+/g, ' ');
                        const maxInner = Math.max(20, maxLen - openTag.length - closeTag.length - 10);
                        const excerpt = inner.length > maxInner ? inner.substring(0, maxInner) + '...' : inner;
                        return `${openTag}${excerpt}${closeTag}`;
                    } catch (e) {
                        return (element.outerHTML || '').substring(0, maxLen);
                    }
                };

                const addIssue = (code, message, element, wcagTag, metadata = {}) => {
                    let snippet = '';
                    let selector = '';
                    if (element) {
                        snippet = getElementSnippet(element);
                        selector = getSelector(element);
                    }
                    
                    results.push({
                        code,
                        message,
                        snippet,
                        selector,
                        wcag: wcagTag,
                        type: 'error',
                        source_type: 'coga',
                        metadata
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
                    const textContent = (el.innerText || el.textContent || '').trim();
                    const ariaLabel = (el.getAttribute('aria-label') || '').trim();
                    const ariaLabelledby = el.getAttribute('aria-labelledby');
                    const title = (el.getAttribute('title') || '').trim();

                    // If it has accessible text directly or via aria/title attributes, it is not unlabelled
                    if (textContent || ariaLabel || title) {
                        return;
                    }

                    if (ariaLabelledby) {
                        const parts = ariaLabelledby.trim().split(/\s+/).map(id => {
                            const ref = document.getElementById(id);
                            return ref ? (ref.innerText || ref.textContent || '').trim() : '';
                        }).filter(Boolean);
                        if (parts.length > 0) {
                            return;
                        }
                    }
                    
                    // Check if it only contains icons
                    const icons = el.querySelectorAll('svg, img, i.fa, i.fas, i.far, i.fal, i.fab, span.material-icons');
                    const hasIcon = icons.length > 0;
                    
                    if (hasIcon) {
                        let hasAlt = false;
                        icons.forEach(icon => {
                            if (icon.tagName.toLowerCase() === 'img') {
                                if (icon.hasAttribute('alt') && icon.getAttribute('alt').trim() !== '') {
                                    hasAlt = true;
                                }
                                if (icon.hasAttribute('title') && icon.getAttribute('title').trim() !== '') {
                                    hasAlt = true;
                                }
                            }
                            if (icon.tagName.toLowerCase() === 'svg') {
                                const svgTitle = icon.querySelector('title');
                                if (svgTitle && (svgTitle.textContent || '').trim() !== '') {
                                    hasAlt = true;
                                }
                                if (icon.getAttribute('aria-label') && icon.getAttribute('aria-label').trim() !== '') {
                                    hasAlt = true;
                                }
                            }
                            if (icon.getAttribute('aria-label') && icon.getAttribute('aria-label').trim() !== '') {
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
                let lastHeading = null;
                headings.forEach(h => {
                    const level = parseInt(h.tagName.substring(1));
                    if (lastHeading) {
                        const lastLevel = parseInt(lastHeading.tagName.substring(1));
                        if (level > lastLevel + 1) {
                            addIssue('COGA_G2_HEADING_SKIP', `Skipped heading level. H${lastLevel} followed directly by H${level}.`, h, 'coga-readability', {
                                previous: { tag: `H${lastLevel}`, text: (lastHeading.innerText || '').trim().substring(0, 60), selector: getSelector(lastHeading) },
                                current: { tag: `H${level}`, text: (h.innerText || '').trim().substring(0, 60), selector: getSelector(h) }
                            });
                        }
                    }
                    lastHeading = h;
                });
                
                const h1s = Array.from(document.querySelectorAll('h1'));
                if (h1s.length > 1) {
                    const h1Items = h1s.map(h => ({
                        text: (h.innerText || '').trim().substring(0, 80),
                        selector: getSelector(h)
                    }));
                    addIssue('COGA_G2_MULTIPLE_H1', `Multiple <h1> elements found (${h1s.length}). There should ideally be only one main heading per page.`, h1s[1], 'coga-readability', {
                        items: h1Items,
                        count: h1s.length
                    });
                }

                // G2: Navigation Aids
                const navs = Array.from(document.querySelectorAll('nav, [role="navigation"]'));
                if (navs.length === 0) {
                    addIssue('COGA_G2_NO_NAV', 'No <nav> landmark found on the page.', document.body, 'coga-readability');
                } else if (navs.length > 3) {
                    const navItems = navs.map(el => {
                        const label = el.getAttribute('aria-label') || el.getAttribute('aria-labelledby') || el.className || el.tagName.toLowerCase();
                        return {
                            tag: el.tagName.toLowerCase(),
                            label: (typeof label === 'string' ? label : el.tagName.toLowerCase()).substring(0, 50),
                            selector: getSelector(el)
                        };
                    });
                    addIssue('COGA_HEURISTIC_EXCESSIVE_NAV', `Excessive navigation landmarks found (${navs.length}). This can scatter attention.`, navs[0], 'coga-simplify', {
                        items: navItems,
                        count: navs.length
                    });
                }

                // Overloaded menus
                navs.forEach(nav => {
                    const links = Array.from(nav.querySelectorAll('a'));
                    if (links.length > 9) {
                        const sampleLinks = links.slice(0, 8).map(a => (a.innerText || '').trim()).filter(Boolean);
                        addIssue('COGA_HEURISTIC_OVERLOADED_MENU', `Navigation menu contains more than 9 links (${links.length}), which can overload working memory.`, nav, 'coga-simplify', {
                            count: links.length,
                            sampleLinks
                        });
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
                        addIssue('COGA_HEURISTIC_MENU_DEPTH', `Navigation menu has deep nesting (depth: ${maxDepth}). Track deep hierarchies requires high working memory.`, nav, 'coga-simplify', {
                            depth: maxDepth
                        });
                    }
                });

                // G3: Walls of Text
                document.querySelectorAll('p').forEach(p => {
                    const rawText = (p.innerText || p.textContent || '').trim();
                    const words = rawText.match(/\S+/g) || [];
                    const wordCount = words.length;
                    if (wordCount > 150) {
                        const excerpt = rawText.length > 300 ? rawText.substring(0, 300) + '...' : rawText;
                        const paragraphCopy = rawText.length > 600 ? rawText.substring(0, 600) + '...' : rawText;
                        addIssue('COGA_G3_WALL_OF_TEXT', `Paragraph exceeds 150 words (${wordCount} words). Break up content into smaller chunks.`, p, 'coga-readability', {
                            wordCount,
                            excerpt,
                            sampleText: excerpt,
                            paragraphCopy
                        });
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
                    const formInputs = Array.from(form.querySelectorAll('input, select, textarea'));
                    const fieldsets = form.querySelectorAll('fieldset').length;
                    if (formInputs.length > 7 && fieldsets === 0) {
                        const fieldNames = formInputs.map(i => i.name || i.id || i.type).filter(Boolean).slice(0, 10);
                        addIssue('COGA_HEURISTIC_COMPLEX_FORM', `Form has more than 7 inputs (${formInputs.length}) without fieldset grouping, increasing cognitive load.`, form, 'coga-simplify', {
                            inputCount: formInputs.length,
                            fieldNames
                        });
                    }
                });

                // Ambiguous Links - URL Normalizer for comparing destinations
                const normalizeUrl = (rawHref, baseLocation) => {
                    if (!rawHref || typeof rawHref !== 'string') return '';
                    const trimmed = rawHref.trim();
                    if (!trimmed || trimmed === '#' || trimmed.startsWith('javascript:')) {
                        return '';
                    }

                    try {
                        const base = baseLocation || window.location.href;
                        const url = new URL(trimmed, base);

                        // Special schemes
                        if (url.protocol === 'mailto:') {
                            return `mailto:${url.pathname.toLowerCase().trim()}`;
                        }
                        if (url.protocol === 'tel:') {
                            return `tel:${url.pathname.replace(/[\s\-()]/g, '')}`;
                        }
                        if (url.protocol !== 'http:' && url.protocol !== 'https:') {
                            return url.href.toLowerCase();
                        }

                        // Host normalization: lowercase and strip leading www.
                        let host = url.hostname.toLowerCase().replace(/^www\./, '');
                        if (url.port && url.port !== '80' && url.port !== '443') {
                            host += `:${url.port}`;
                        }

                        // Path normalization
                        let pathname = url.pathname || '/';
                        pathname = pathname.replace(/\/+/g, '/');

                        // Normalize index and default files to root/folder
                        pathname = pathname.replace(/\/(index|default)\.(html?|php|aspx?|jsp)$/i, '/');

                        // Strip trailing slash for non-root paths
                        if (pathname.length > 1 && pathname.endsWith('/')) {
                            pathname = pathname.slice(0, -1);
                        }

                        // Filter tracking, recommendation and analytics query parameters
                        let search = '';
                        if (url.search) {
                            const params = new URLSearchParams(url.search);
                            const trackingPrefixes = ['utm_', 'pr_', 'mc_', 'ga_', 'hsa_', 'ad_', 'igshid'];
                            const trackingKeys = new Set([
                                'gclid', 'fbclid', 'msclkid', 'twclid', 'dclid', '_ga', '_gl', 'ref', 'source',
                                'preview_theme_id', 'variant', 'v', 'pr_prod_strat', 'pr_rec_id', 'pr_rec_pid',
                                'pr_ref_pid', 'pr_seq'
                            ]);

                            const cleanParams = new URLSearchParams();
                            params.forEach((val, key) => {
                                const lowerKey = key.toLowerCase();
                                const isTracking = trackingKeys.has(lowerKey) || trackingPrefixes.some(prefix => lowerKey.startsWith(prefix));
                                if (!isTracking) {
                                    cleanParams.append(lowerKey, val);
                                }
                            });

                            cleanParams.sort();
                            const qs = cleanParams.toString();
                            if (qs) search = `?${qs}`;
                        }

                        // Hash normalization (ignore trivial/empty jump anchors)
                        let hash = '';
                        if (url.hash && !['#', '#top', '#main', '#content', '#!', '#root', '#app'].includes(url.hash.toLowerCase())) {
                            hash = url.hash.toLowerCase();
                        }

                        return `${host}${pathname}${search}${hash}`;
                    } catch (e) {
                        return trimmed.toLowerCase()
                            .replace(/^https?:\/\//, '')
                            .replace(/^www\./, '')
                            .replace(/\/+/g, '/')
                            .replace(/\/(index|default)\.(html?|php|aspx?|jsp)$/i, '/')
                            .replace(/\/$/, '');
                    }
                };

                // Helper to resolve accessible link name
                const getAccessibleLinkText = (a) => {
                    // 1. aria-label
                    const ariaLabel = (a.getAttribute('aria-label') || '').trim();
                    if (ariaLabel) return { text: ariaLabel.toLowerCase().replace(/\s+/g, ' '), isDisambiguated: true };

                    // 2. aria-labelledby
                    const ariaLabelledBy = a.getAttribute('aria-labelledby');
                    if (ariaLabelledBy) {
                        const parts = ariaLabelledBy.trim().split(/\s+/).map(id => {
                            const el = document.getElementById(id);
                            return el ? (el.innerText || el.textContent || '').trim() : '';
                        }).filter(Boolean);
                        if (parts.length > 0) {
                            return { text: parts.join(' ').toLowerCase().replace(/\s+/g, ' '), isDisambiguated: true };
                        }
                    }

                    // 3. aria-describedby
                    const ariaDescribedBy = a.getAttribute('aria-describedby');
                    if (ariaDescribedBy) {
                        return { text: '', isDisambiguated: true };
                    }

                    // 4. Inner text / textContent
                    let text = (a.innerText || a.textContent || '').trim();

                    // 5. Image alt if link text is empty
                    if (!text) {
                        const imgs = a.querySelectorAll('img[alt]');
                        if (imgs.length > 0) {
                            text = Array.from(imgs).map(img => (img.getAttribute('alt') || '').trim()).filter(Boolean).join(' ');
                        }
                    }

                    // 6. Title attribute
                    if (!text && a.getAttribute('title')) {
                        text = a.getAttribute('title').trim();
                    }

                    return { text: text.toLowerCase().replace(/\s+/g, ' '), isDisambiguated: false };
                };

                const linkTexts = {};
                document.querySelectorAll('a[href]').forEach(a => {
                    const rawHref = a.getAttribute('href');
                    if (!rawHref || rawHref.trim() === '#' || rawHref.startsWith('javascript:')) {
                        return;
                    }

                    const { text, isDisambiguated } = getAccessibleLinkText(a);
                    if (text && !isDisambiguated) {
                        if (!linkTexts[text]) {
                            linkTexts[text] = [];
                        }
                        linkTexts[text].push(a);
                    }
                });
                
                Object.keys(linkTexts).forEach(text => {
                    const links = linkTexts[text];
                    if (links.length > 1) {
                        const destinationsMap = new Map();
                        links.forEach(a => {
                            const rawHref = a.getAttribute('href') || '';
                            const normalized = normalizeUrl(a.href || rawHref, window.location.href);
                            if (normalized) {
                                if (!destinationsMap.has(normalized)) {
                                    destinationsMap.set(normalized, []);
                                }
                                destinationsMap.get(normalized).push(a);
                            }
                        });

                        // Only report if there are actually 2 or more distinct destination targets
                        if (destinationsMap.size > 1) {
                            const destinations = links.map(a => {
                                const rawHref = a.getAttribute('href') || '';
                                const canonical = normalizeUrl(a.href || rawHref, window.location.href);
                                return {
                                    href: rawHref,
                                    resolvedHref: a.href || '',
                                    canonicalDestination: canonical,
                                    selector: getSelector(a)
                                };
                            });
                            links.forEach(a => {
                                addIssue('COGA_HEURISTIC_AMBIGUOUS_LINK', 'Ambiguous link text used multiple times pointing to different destinations. Add aria-label or aria-describedby context.', a, 'coga-readability', {
                                    text,
                                    destinations,
                                    distinctDestinations: Array.from(destinationsMap.keys()),
                                    distinctDestinationsCount: destinationsMap.size,
                                    count: links.length
                                });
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
                    context: `${issue.snippet} ||| ${issue.message} ||| ${JSON.stringify(issue.metadata || {})}`,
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
