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
            
            // Post-process to filter false-positive contrast errors on image overlays using browser rendering geometry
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
                        
                        // Check if text element itself has a transparent background
                        let elBg = window.getComputedStyle(el).backgroundColor;
                        if (!isTransparentBg(elBg)) {
                            return true; // Has explicit solid background color on itself
                        }

                        // 1. Traverse ancestor chain for CSS background-image
                        let cur = el;
                        while (cur && cur !== document.body && cur !== document.documentElement) {
                            const cs = window.getComputedStyle(cur);
                            if (cs.backgroundImage && cs.backgroundImage !== 'none' && !cs.backgroundImage.includes('initial')) {
                                node.failureSummary = "Text is rendered over a background image or visual media. Automated tools cannot measure photographic pixel contrast; manual verification is required.";
                                overlayNodes.push(node);
                                return false; // Text sits over CSS background-image
                            }
                            if (!isTransparentBg(cs.backgroundColor)) {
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
