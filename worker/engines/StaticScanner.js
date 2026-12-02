const axeCore = require('axe-core');
const Logger = require('../../Logger');
const logger = new Logger();

const axeSource = axeCore.source;

const AXE_CONFIG = {
    runOnly: {
        type: 'tag',
        values: [
            'wcag2a', 'wcag2aa', 'wcag2aaa',
            'wcag21a', 'wcag21aa',
            'wcag22a', 'wcag22aa', 'wcag22aaa',
            'best-practice', 'section508', 'cat.aria'
        ]
    },
    rules: {
        'color-contrast': { enabled: true },
        'target-size': { enabled: true },
        'focus-not-obscured': { enabled: true },
        'accessible-authentication': { enabled: true }
    }
};

class StaticScanner {
    /**
     * Executes Axe-core against the provided page.
     */
    static async run(page, options = {}) {
        if (options.scanLog) options.scanLog.push(`Running Axe Analysis (Automated WCAG Checks)...`);
        logger.info("Running Axe Analysis...");

        // Inject Axe
        await page.evaluate(axeSource);

        // Build Axe Config with exclusions if needed
        const runOption = { ...AXE_CONFIG };
        let context = null;
        if (options.excludeSelectors) {
            context = { exclude: options.excludeSelectors.map(s => [s]) };
        }

        const axePromise = page.evaluate(async (config, context) => {
            // 1. Universal Web Standard: accelerate animations & transitions so all final states are reached
            if (!document.getElementById('scanner-universal-motion-reset')) {
                const style = document.createElement('style');
                style.id = 'scanner-universal-motion-reset';
                style.innerHTML = `
                    *, *::before, *::after {
                        animation-duration: 0.001s !important;
                        animation-delay: 0s !important;
                        transition-duration: 0.001s !important;
                        transition-delay: 0s !important;
                    }
                `;
                document.head.appendChild(style);
            }

            // Filter out unknown rules to avoid crashes (e.g. if axe version is older than config)
            const availableRules = axe.getRules().map(r => r.ruleId);
            const verifiedRules = {};
            if (config.rules) {
                for (const [ruleId, ruleConfig] of Object.entries(config.rules)) {
                    if (availableRules.includes(ruleId)) {
                        verifiedRules[ruleId] = ruleConfig;
                    }
                }
            }
            config.rules = verifiedRules;

            const axeResults = await axe.run(context || document, config);
            
            // 1. Color Parser & Normalizer
            const parseColor = (colorStr) => {
                if (!colorStr || colorStr === 'transparent') return { r: 0, g: 0, b: 0, a: 0 };
                const match = colorStr.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d\.]+))?\)/);
                if (match) {
                    return {
                        r: parseInt(match[1], 10),
                        g: parseInt(match[2], 10),
                        b: parseInt(match[3], 10),
                        a: match[4] !== undefined ? parseFloat(match[4]) : 1
                    };
                }
                return { r: 0, g: 0, b: 0, a: 0 };
            };

            // 2. WCAG Relative Luminance
            const getRelativeLuminance = ({ r, g, b }) => {
                const [sR, sG, sB] = [r / 255, g / 255, b / 255].map(v => {
                    return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
                });
                return 0.2126 * sR + 0.7152 * sG + 0.0722 * sB;
            };

            // 3. Contrast Ratio
            const calculateContrastRatio = (lum1, lum2) => {
                const l1 = Math.max(lum1, lum2);
                const l2 = Math.min(lum1, lum2);
                return (l1 + 0.05) / (l2 + 0.05);
            };

            // 4. Alpha Compositing (Foreground over Background)
            const compositeColors = (fg, bg) => {
                const a = fg.a;
                return {
                    r: Math.round(fg.r * a + bg.r * (1 - a)),
                    g: Math.round(fg.g * a + bg.g * (1 - a)),
                    b: Math.round(fg.b * a + bg.b * (1 - a)),
                    a: 1
                };
            };

            // 5. Effective Background Resolver (walks up DOM tree compositing backgrounds until opaque)
            const getEffectiveBackground = (el) => {
                let current = el;
                const bgStack = [];
                while (current && current !== document.documentElement) {
                    const cs = window.getComputedStyle(current);
                    const bg = parseColor(cs.backgroundColor);
                    if (bg.a > 0) {
                        bgStack.push(bg);
                        if (bg.a === 1) break;
                    }
                    current = current.parentElement;
                }
                let composite = { r: 255, g: 255, b: 255, a: 1 };
                for (let i = bgStack.length - 1; i >= 0; i--) {
                    composite = compositeColors(bgStack[i], composite);
                }
                return composite;
            };

            const isTransparentBg = (colorStr) => {
                if (!colorStr || colorStr === 'transparent') return true;
                const match = colorStr.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d\.]+))?\)/);
                if (match && match[4] !== undefined && parseFloat(match[4]) === 0) return true;
                return false;
            };

            // APCA (WCAG 3.0 Perceptual Contrast, SAPC 0.0.98G-4g constants)
            const calculateApcaLc = (fg, bg) => {
                const toLinearY = (c) => {
                    const r = Math.pow(Math.max(0, c.r) / 255, 2.4);
                    const g = Math.pow(Math.max(0, c.g) / 255, 2.4);
                    const b = Math.pow(Math.max(0, c.b) / 255, 2.4);
                    return 0.2126729 * r + 0.7151522 * g + 0.0721750 * b;
                };
                let Ytxt = toLinearY(fg);
                let Ybg = toLinearY(bg);
                const blkThrs = 0.022;
                const blkClmp = 1.414;
                if (Ytxt <= blkThrs) Ytxt += Math.pow(blkThrs - Ytxt, blkClmp);
                if (Ybg <= blkThrs) Ybg += Math.pow(blkThrs - Ybg, blkClmp);
                if (Math.abs(Ybg - Ytxt) < 0.0005) return 0;

                const normBG = 0.56, normTXT = 0.57, revBG = 0.65, revTXT = 0.62;
                const scaleBoW = 1.14, scaleWoB = 1.14;
                const loClip = 0.1, loBoWoffset = 0.027, loWoBoffset = 0.027;

                let sapc = 0;
                if (Ybg > Ytxt) {
                    sapc = (Math.pow(Ybg, normBG) - Math.pow(Ytxt, normTXT)) * scaleBoW;
                    return sapc < loClip ? 0 : Math.round((sapc - loBoWoffset) * 100);
                } else {
                    sapc = (Math.pow(Ybg, revBG) - Math.pow(Ytxt, revTXT)) * scaleWoB;
                    return sapc > -loClip ? 0 : Math.round((sapc + loWoBoffset) * 100);
                }
            };

            const overlayViolations = [];

            for (let vIdx = axeResults.violations.length - 1; vIdx >= 0; vIdx--) {
                const violation = axeResults.violations[vIdx];
                
                if (violation.id === 'color-contrast') {
                    const overlayNodes = [];
                    violation.nodes = violation.nodes.filter(node => {
                        const el = document.querySelector(node.target.join(', '));
                        if (!el) return true;

                        const rect = el.getBoundingClientRect();
                        if (rect.width <= 0 || rect.height <= 0) return true;

                        // Authoritative computed style check: evaluate rendered CSS colors on the active DOM
                        const cs = window.getComputedStyle(el);
                        const fg = parseColor(cs.color);
                        const effectiveBg = getEffectiveBackground(el);
                        const effectiveFg = compositeColors(fg, effectiveBg);
                        const fgLum = getRelativeLuminance(effectiveFg);
                        const bgLum = getRelativeLuminance(effectiveBg);
                        const liveRatio = calculateContrastRatio(fgLum, bgLum);

                        const fontSizePx = parseFloat(cs.fontSize) || 16;
                        const fontWeight = cs.fontWeight;
                        const isBold = fontWeight === 'bold' || fontWeight === 'bolder' || (parseInt(fontWeight, 10) >= 700);
                        const isLargeText = fontSizePx >= 24 || (fontSizePx >= 18.66 && isBold);
                        const minRequiredRatio = isLargeText ? 3.0 : 4.5;

                        // If live computed styles meet WCAG requirements, Axe evaluated a pre-cascade/stale variable (e.g. :root vs section color-scheme)
                        if (liveRatio >= minRequiredRatio) {
                            return false; // Discard false positive
                        }

                        // Attach WCAG 3.0 APCA perceptual contrast reading alongside WCAG 2.x ratio
                        const apcaLc = calculateApcaLc(effectiveFg, effectiveBg);
                        node.apcaLc = apcaLc;
                        if (node.failureSummary && !node.failureSummary.includes('APCA Lc:')) {
                            node.failureSummary += `\n[WCAG 3.0 APCA Lc: ${apcaLc} | Font: ${Math.round(fontSizePx)}px ${isBold ? 'bold' : 'normal'}]`;
                        }
                        
                        // Check if text element itself has a transparent background
                        let elBg = cs.backgroundColor;
                        if (!isTransparentBg(elBg)) {
                            return true; // Has explicit solid background color on itself
                        }

                        // 1. Traverse ancestor chain for CSS background-image
                        let cur = el;
                        while (cur && cur !== document.body && cur !== document.documentElement) {
                            const curCs = window.getComputedStyle(cur);
                            if (curCs.backgroundImage && curCs.backgroundImage !== 'none' && !curCs.backgroundImage.includes('initial')) {
                                node.failureSummary = "Text is rendered over a background image or visual media. Automated tools cannot measure photographic pixel contrast; manual verification is required.";
                                overlayNodes.push(node);
                                return false; // Text sits over CSS background-image
                            }
                            if (!isTransparentBg(curCs.backgroundColor)) {
                                break; // Reached an ancestor with an explicit solid background
                            }
                            cur = cur.parentElement;
                        }

                        // 2. Universal Stacking Order Detection (W3C elementsFromPoint)
                        // Samples points across the element to check what visual media lies directly underneath
                        const samplePoints = [
                            [rect.left + rect.width / 2, rect.top + rect.height / 2],
                            [rect.left + Math.min(10, rect.width / 4), rect.top + Math.min(10, rect.height / 4)],
                            [rect.right - Math.min(10, rect.width / 4), rect.bottom - Math.min(10, rect.height / 4)]
                        ];

                        for (const [x, y] of samplePoints) {
                            if (x < 0 || y < 0 || x > window.innerWidth || y > window.innerHeight) continue;
                            const stack = document.elementsFromPoint(x, y) || [];
                            const elIndex = stack.indexOf(el);
                            
                            if (elIndex !== -1) {
                                // Inspect elements stacked behind 'el'
                                for (let i = elIndex + 1; i < stack.length; i++) {
                                    const underlying = stack[i];
                                    if (!underlying || underlying === document.body || underlying === document.documentElement) break;

                                    const tag = underlying.tagName.toLowerCase();
                                    const uStyle = window.getComputedStyle(underlying);
                                    const hasBgImg = uStyle.backgroundImage && uStyle.backgroundImage !== 'none';
                                    const isMediaTag = ['img', 'picture', 'video', 'canvas', 'svg'].includes(tag) || underlying.querySelector('img, picture, video, canvas, svg');

                                    if (hasBgImg || isMediaTag) {
                                        node.failureSummary = "Text is rendered over a background image or visual media. Automated tools cannot measure photographic pixel contrast; manual verification is required.";
                                        overlayNodes.push(node);
                                        return false; // Text physically overlays an image/media layer
                                    }

                                    // If an intermediate opaque layer exists, stop looking deeper
                                    if (!isTransparentBg(uStyle.backgroundColor)) {
                                        break;
                                    }
                                }
                            }
                        }

                        return true;
                    });

                    if (overlayNodes.length > 0) {
                        overlayViolations.push({
                            id: 'color-contrast-image-overlay',
                            help: 'Text over background image or visual media requires manual contrast verification',
                            helpUrl: 'https://dequeuniversity.com/rules/axe/4.11/color-contrast',
                            tags: ['wcag2aa', 'wcag143'],
                            nodes: overlayNodes
                        });
                    }

                    if (violation.nodes.length === 0) {
                        axeResults.violations.splice(vIdx, 1);
                        continue;
                    }
                }
            }

            if (overlayViolations.length > 0) {
                axeResults.violations.push(...overlayViolations);
            }

            // Supplemental WCAG 3.0 APCA-only check: flag text that passes WCAG 2.x luminance
            // but falls below APCA perceptual contrast (Lc) for its font size & weight.
            const getRequiredApcaLc = (fontSizePx, weightNum) => {
                const isBold = weightNum >= 700;
                if (fontSizePx >= 24) return 45;
                if (fontSizePx >= 18) return isBold ? 45 : 60;
                if (fontSizePx >= 14) return isBold ? 60 : 75;
                return isBold ? 75 : 90;
            };

            const buildSimpleSelector = (el) => {
                if (el.id) return '#' + CSS.escape(el.id);
                const parts = [];
                let cur = el;
                while (cur && cur.nodeType === 1 && cur !== document.body && parts.length < 4) {
                    let sel = cur.tagName.toLowerCase();
                    if (cur.classList && cur.classList.length > 0) {
                        sel += '.' + Array.from(cur.classList).slice(0, 2).map(c => CSS.escape(c)).join('.');
                    }
                    parts.unshift(sel);
                    cur = cur.parentElement;
                }
                return parts.join(' > ') || el.tagName.toLowerCase();
            };

            const flaggedTargets = new Set();
            for (const v of axeResults.violations) {
                if (v.id === 'color-contrast' || v.id === 'color-contrast-image-overlay') {
                    for (const n of v.nodes) {
                        const targetEl = document.querySelector(n.target.join(', '));
                        if (targetEl) flaggedTargets.add(targetEl);
                    }
                }
            }

            const apcaNodes = [];
            const candidates = document.querySelectorAll('p, span, a, li, td, th, label, button, h1, h2, h3, h4, h5, h6');
            let checkedCount = 0;
            for (const el of candidates) {
                if (checkedCount >= 250 || apcaNodes.length >= 25) break;
                if (flaggedTargets.has(el)) continue;

                // Only evaluate elements with direct non-empty text
                const hasDirectText = Array.from(el.childNodes).some(n => n.nodeType === 3 && n.textContent.trim().length > 0);
                if (!hasDirectText) continue;

                const rect = el.getBoundingClientRect();
                if (rect.width <= 0 || rect.height <= 0) continue;

                const cs = window.getComputedStyle(el);
                if (cs.visibility === 'hidden' || cs.display === 'none' || parseFloat(cs.opacity) === 0) continue;

                checkedCount++;
                const fg = parseColor(cs.color);
                const effectiveBg = getEffectiveBackground(el);
                const effectiveFg = compositeColors(fg, effectiveBg);
                const fgLum = getRelativeLuminance(effectiveFg);
                const bgLum = getRelativeLuminance(effectiveBg);
                const liveRatio = calculateContrastRatio(fgLum, bgLum);

                const fontSizePx = parseFloat(cs.fontSize) || 16;
                const weightNum = cs.fontWeight === 'bold' || cs.fontWeight === 'bolder' ? 700 : (parseInt(cs.fontWeight, 10) || 400);
                const isLargeText = fontSizePx >= 24 || (fontSizePx >= 18.66 && weightNum >= 700);
                const minWcag2Ratio = isLargeText ? 3.0 : 4.5;

                // Only flag APCA-only gaps where WCAG 2.x already passes
                if (liveRatio < minWcag2Ratio) continue;

                const rawApcaLc = calculateApcaLc(effectiveFg, effectiveBg);
                const absApcaLc = Math.abs(rawApcaLc);
                const requiredLc = getRequiredApcaLc(fontSizePx, weightNum);

                if (absApcaLc < requiredLc) {
                    const toHex = (c) => '#' + [c.r, c.g, c.b].map(v => Math.max(0, Math.min(255, Math.round(v))).toString(16).padStart(2, '0')).join('');
                    const fgHex = toHex(effectiveFg);
                    const bgHex = toHex(effectiveBg);
                    const sel = buildSimpleSelector(el);
                    apcaNodes.push({
                        target: [sel],
                        html: el.outerHTML.slice(0, 250),
                        failureSummary: `Element has WCAG 3.0 APCA perceptual contrast of Lc ${rawApcaLc} (recommended Lc ${requiredLc} for ${Math.round(fontSizePx)}px weight ${weightNum}), despite passing WCAG 2.x (${liveRatio.toFixed(2)}:1). Element foreground color: ${fgHex}, background color: ${bgHex}.`,
                        apcaLc: rawApcaLc
                    });
                }
            }

            if (apcaNodes.length > 0) {
                axeResults.violations.push({
                    id: 'apca-contrast',
                    impact: 'minor',
                    help: 'Text perceptual contrast (APCA) is below WCAG 3.0 recommended threshold',
                    helpUrl: 'https://www.w3.org/TR/wcag-3.0/',
                    tags: ['wcag3', 'best-practice'],
                    nodes: apcaNodes
                });
            }

            // Build visible rendered heading list once if heading-order violations exist
            let visibleHeadings = null;
            if (axeResults.violations.some(v => v.id === 'heading-order')) {
                visibleHeadings = [];
                const hEls = document.querySelectorAll('h1, h2, h3, h4, h5, h6, [role="heading"][aria-level]');
                for (const hEl of hEls) {
                    const hRect = hEl.getBoundingClientRect();
                    if (hRect.width <= 0 || hRect.height <= 0) continue;
                    const hCs = window.getComputedStyle(hEl);
                    if (hCs.display === 'none' || hCs.visibility === 'hidden' || parseFloat(hCs.opacity) === 0) continue;
                    if (hEl.closest('[aria-hidden="true"]')) continue;
                    const level = hEl.tagName.match(/^H([1-6])$/i)
                        ? parseInt(RegExp.$1, 10)
                        : (parseInt(hEl.getAttribute('aria-level'), 10) || 2);
                    const rawTxt = (hEl.innerText || hEl.textContent || '').trim().replace(/\s+/g, ' ');
                    const text = rawTxt.length > 50 ? rawTxt.slice(0, 47) + '...' : rawTxt;
                    visibleHeadings.push({ el: hEl, level, text });
                }
            }

            // Post-process to get bounding boxes & heading context for violations
            for (const violation of axeResults.violations) {
                for (const node of violation.nodes) {
                    const el = document.querySelector(node.target.join(', '));
                    if (el) {
                        const rect = el.getBoundingClientRect();
                        node.boundingBox = {
                            x: rect.x + window.scrollX,
                            y: rect.y + window.scrollY,
                            width: rect.width,
                            height: rect.height,
                            docW: document.documentElement.scrollWidth,
                            docH: document.documentElement.scrollHeight
                        };

                        if (violation.id === 'heading-order' && visibleHeadings) {
                            const idx = visibleHeadings.findIndex(h => h.el === el);
                            if (idx !== -1) {
                                const prev = idx > 0 ? visibleHeadings[idx - 1] : null;
                                const cur = visibleHeadings[idx];
                                const start = Math.max(0, idx - 3);
                                const end = Math.min(visibleHeadings.length - 1, idx + 3);
                                const slice = [];
                                for (let i = start; i <= end; i++) {
                                    slice.push({
                                        level: visibleHeadings[i].level,
                                        text: visibleHeadings[i].text,
                                        is_target: i === idx
                                    });
                                }
                                node.headingContext = {
                                    previous: prev ? { tag: 'H' + prev.level, text: prev.text } : null,
                                    current: { tag: 'H' + cur.level, text: cur.text },
                                    slice
                                };
                            }
                        }
                    }
                }
            }
            return axeResults;
        }, runOption, context);

        const axeTimeout = new Promise((_, reject) => setTimeout(() => reject(new Error('Axe evaluation timed out (30s)')), 30000));
        const results = await Promise.race([axePromise, axeTimeout]);

        logger.info(`Axe finished. Found ${results.violations.length} violation types.`);
        if (options.scanLog) options.scanLog.push(`Axe-core scan complete. Found ${results.violations.length} violation types.`);

        const fullHtml = await page.content();
        return StaticScanner.processResults(results, fullHtml);
    }

    /**
     * Formats raw Axe-core results into standard internal Issue format.
     */
    static processResults(axeResults, fullHtml = '') {
        const issues = [];
        if (axeResults && axeResults.violations) {
            axeResults.violations.forEach(v => {
                const isOverlayWarning = (v.id === 'color-contrast-image-overlay');
                const isApcaWarning = (v.id === 'apca-contrast');
                v.nodes.forEach(node => {
                    // Standard format: Snippet ||| Explanation ||| MetaJSON
                    let context = node.html + "|||" + (node.failureSummary || v.help);
                    if (node.boundingBox || node.headingContext) {
                        const meta = Object.assign({}, node.boundingBox || {});
                        if (node.headingContext) meta.headingContext = node.headingContext;
                        context += "|||" + JSON.stringify(meta);
                    }

                    // Line Number Detection (Axe doesn't provide this, so we search the source)
                    let lineNumber = 0;
                    if (fullHtml && node.html) {
                        const pos = fullHtml.indexOf(node.html);
                        if (pos !== -1) {
                            lineNumber = fullHtml.substring(0, pos).split('\n').length;
                        }
                    }

                    // Keep all WCAG tags for internal scoring as they make up the 2.2 standard
                    const filteredTags = v.tags;

                    issues.push({
                        code: v.id,
                        type: (isOverlayWarning || isApcaWarning) ? 'warning' : 'error',
                        message: isOverlayWarning 
                            ? 'Text is rendered over a background image or visual media. Automated tools cannot measure photographic pixel contrast; manual verification is required.'
                            : v.help + " (" + v.helpUrl + ")",
                        context: context,
                        selector: node.target.join(', '),
                        wcag: filteredTags.join(','),
                        source_type: 'axe',
                        line_number: lineNumber
                    });
                });
            });
        }
        return issues;
    }
}

// Export config so JsDomScanner can reuse it
StaticScanner.AXE_CONFIG = AXE_CONFIG;

module.exports = StaticScanner;
