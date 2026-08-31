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
            // 1. Force reveal scroll-trigger / slide-in animation elements so contrast is measured accurately
            if (!document.getElementById('scanner-axe-animation-override')) {
                const style = document.createElement('style');
                style.id = 'scanner-axe-animation-override';
                style.innerHTML = `
                    .scroll-trigger,
                    .scroll-trigger--offscreen,
                    .animate--slide-in,
                    .animate--fade-in,
                    [data-cascade],
                    .scroll-trigger:not(.scroll-trigger--cancel) {
                        opacity: 1 !important;
                        transform: none !important;
                        visibility: visible !important;
                        transition: none !important;
                        animation: none !important;
                    }
                `;
                document.head.appendChild(style);
            }

            document.querySelectorAll('.scroll-trigger--offscreen').forEach(el => {
                el.classList.remove('scroll-trigger--offscreen');
                el.classList.add('scroll-trigger--active');
            });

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
            
            // Post-process to filter false-positive contrast errors on image overlays and get bounding boxes
            for (let vIdx = axeResults.violations.length - 1; vIdx >= 0; vIdx--) {
                const violation = axeResults.violations[vIdx];
                
                if (violation.id === 'color-contrast') {
                    violation.nodes = violation.nodes.filter(node => {
                        const el = document.querySelector(node.target.join(', '));
                        if (!el) return true;

                        const rect = el.getBoundingClientRect();
                        
                        // 1. Check if the element itself or any ancestor has a CSS background-image
                        let cur = el;
                        while (cur && cur !== document.body && cur !== document.documentElement) {
                            const style = window.getComputedStyle(cur);
                            if (style.backgroundImage && style.backgroundImage !== 'none' && !style.backgroundImage.includes('initial')) {
                                return false; // Skip false positive: text over CSS background image
                            }
                            cur = cur.parentElement;
                        }

                        // 2. Check if element sits within a banner/hero/media container that contains an overlapping <img> or <picture>
                        const container = el.closest('.banner, .hero, .image-with-text, .media, [class*="banner"], [class*="hero"], [class*="media"], [class*="card"], [class*="slider"], [class*="slideshow"]') || el.parentElement;
                        if (container) {
                            const images = Array.from(container.querySelectorAll('img, picture, video, svg'));
                            for (const img of images) {
                                const imgRect = img.getBoundingClientRect();
                                if (imgRect.width > 20 && imgRect.height > 20) {
                                    const overlapsX = (rect.left < imgRect.right && rect.right > imgRect.left);
                                    const overlapsY = (rect.top < imgRect.bottom && rect.bottom > imgRect.top);
                                    if (overlapsX && overlapsY) {
                                        const elBg = window.getComputedStyle(el).backgroundColor;
                                        const parentBg = el.parentElement ? window.getComputedStyle(el.parentElement).backgroundColor : 'rgba(0, 0, 0, 0)';
                                        const isTransparent = (bg) => !bg || bg === 'transparent' || bg.includes('rgba(0, 0, 0, 0)') || bg.includes('rgba(255, 255, 255, 0)');
                                        
                                        if (isTransparent(elBg) || isTransparent(parentBg)) {
                                            return false; // Skip false positive: text over photographic <img> overlay
                                        }
                                    }
                                }
                            }
                        }

                        return true;
                    });

                    if (violation.nodes.length === 0) {
                        axeResults.violations.splice(vIdx, 1);
                        continue;
                    }
                }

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
                v.nodes.forEach(node => {
                    // Standard format: Snippet ||| Explanation ||| MetaJSON
                    let context = node.html + "|||" + node.failureSummary;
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
                        type: 'error',
                        message: v.help + " (" + v.helpUrl + ")",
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
