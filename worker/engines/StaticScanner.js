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

        const results = await page.evaluate(async (config, context) => {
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

            // Post-process to get bounding boxes for all remaining & overlay violations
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
                    }
                }
            }
            return axeResults;
        }, runOption, context);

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
                v.nodes.forEach(node => {
                    // Standard format: Snippet ||| Explanation ||| MetaJSON
                    let context = node.html + "|||" + (node.failureSummary || v.help);
                    if (node.boundingBox) {
                        context += "|||" + JSON.stringify(node.boundingBox);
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
                        type: isOverlayWarning ? 'warning' : 'error',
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
