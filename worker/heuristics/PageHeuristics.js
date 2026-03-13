/**
 * @file PageHeuristics.js
 * @description Evaluates page-level accessibility heuristics like focus visibility, occlusion, and visual CAPTCHAs.
 * @author FourCore
 * @addtogroup Worker_Heuristics
 */
const HeuristicUtils = require('./HeuristicUtils');

class PageHeuristics {

    static async analyze(page, history = [], stepNum = 0, pageSource = '') {
        const issues = [];
        try {
            issues.push(...await this.checkFocusOcclusion(page, null, stepNum, pageSource));
            issues.push(...await this.checkFocusVisibility(page, null, stepNum, pageSource));
            issues.push(...await this.checkVisualHeuristics(page, stepNum, pageSource));
            issues.push(...await this.checkColorDependency(page, stepNum));
            issues.push(...await this.checkPointerGestures(page, stepNum));
            issues.push(...await this.checkMotionActuation(page, stepNum));
            issues.push(...await this.checkOverwhelmingVisuals(page, stepNum));
            issues.push(...await this.checkTimedSession(page, stepNum));
            issues.push(...await this.checkVisualCaptcha(page, stepNum));

            // NEW: Multi-step focus order analysis
            if (history && history.length > 0) {
                issues.push(...this.checkFocusOrder(history, stepNum, pageSource));
            }
        } catch (e) {
            console.error('[PageHeuristics] Error during analyze:', e);
        }
        return issues;
    }

    static checkFocusOrder(historyObjects, stepNum, pageSource = '') {
        if (historyObjects.length < 2) return [];

        const issues = [];

        // Iterate through history to find ANY pair that represents a discontinuity
        for (let i = 1; i < historyObjects.length; i++) {
            const current = historyObjects[i].target;
            const prev = historyObjects[i - 1].target;

            if (!current || !prev) continue;

            let currentLineNumber = 0;
            if (current.outerHTML && pageSource) {
                currentLineNumber = HeuristicUtils.identifyLineNumber(pageSource, current.outerHTML);
            }

            // 1. Visual Order Check (Significant Upward Jump)
            if (current.rect && prev.rect) {
                // If we jumped UP significantly (y decreases)
                if (current.rect.y < (prev.rect.y - 40)) {
                    issues.push({
                        code: 'focus-order-visual',
                        message: 'Visual Reading Order Discontinuity: Focus jumped significantly upwards.',
                        type: 'warning',
                        context: (`<${current.tagName.toLowerCase()}>` || '') + "|||" + 'Visual Reading Order Discontinuity: Focus jumped significantly upwards.' + "|||" + JSON.stringify({
                            prevY: Math.round(prev.rect.y),
                            currY: Math.round(current.rect.y),
                            step: i
                        }),
                        selector: current.selector,
                        wcag: 'wcag132,wcag21a',
                        lineNumber: currentLineNumber,
                        source_type: 'heuristic'
                    });
                }
            }

            // 2. Tabindex Check
            const curIdx = parseInt(current.tabindex || '0', 10);
            const prevIdx = parseInt(prev.tabindex || '0', 10);

            if (curIdx > 0 || prevIdx > 0) {
                if (curIdx === 0 && prevIdx > 0) {
                    issues.push({
                        code: 'focus-order-tabindex',
                        message: 'Tabindex Reset: Focus dropped from positive index to natural order (0).',
                        type: 'error',
                        context: (`<${current.tagName.toLowerCase()}>` || '') + "|||" + 'Tabindex Reset: Focus dropped from positive index to natural order (0).' + "|||" + JSON.stringify({
                            prevIndex: prevIdx,
                            currIndex: 0,
                            step: i
                        }),
                        selector: current.selector,
                        wcag: 'wcag243,wcag2a',
                        lineNumber: currentLineNumber,
                        source_type: 'heuristic'
                    });
                }
                if (curIdx > 0 && curIdx < prevIdx) {
                    issues.push({
                        code: 'focus-order-tabindex',
                        message: 'Illogical Tabindex Order: Focus moved to a lower positive index.',
                        type: 'error',
                        context: (`<${current.tagName.toLowerCase()}>` || '') + "|||" + 'Illogical Tabindex Order: Focus moved to a lower positive index.' + "|||" + JSON.stringify({
                            prevIndex: prevIdx,
                            currIndex: curIdx,
                            step: i
                        }),
                        selector: current.selector,
                        wcag: 'wcag243,wcag2a',
                        lineNumber: currentLineNumber,
                        source_type: 'heuristic'
                    });
                }
            }
        }

        return issues;
    }

    static async checkFocusOcclusion(page, activeState = null, stepNum = 0, pageSource = '') {
        const issues = [];
        const isPassive = !activeState;

        const results = await page.evaluate((targetSelector) => {
            const getOcclusion = (el) => {
                if (!el || el.offsetParent === null) return null;
                const r = el.getBoundingClientRect();
                const center = { x: r.left + r.width / 2, y: r.top + r.height / 2 };
                const topEl = document.elementFromPoint(center.x, center.y);

                if (topEl && !el.contains(topEl) && !topEl.contains(el)) {
                    let parent = topEl;
                    while (parent && parent !== document.body) {
                        const style = window.getComputedStyle(parent);
                        if (style.position === 'fixed' || style.position === 'sticky' || style.position === 'absolute') {
                            const or = parent.getBoundingClientRect();
                            // Only count absolute if it has a high z-index and is not the element itself
                            const z = parseInt(style.zIndex, 10);
                            if (style.position === 'absolute' && (isNaN(z) || z < 10)) {
                                parent = parent.parentElement;
                                continue;
                            }
                            return {
                                occludingSelector: (parent.id ? '#' + parent.id : (parent.className ? '.' + parent.className.split(' ')[0] : parent.tagName)),
                                occludingRect: { x: or.x, y: or.y, width: or.width, height: or.height },
                                activeRect: { x: r.x, y: r.y, width: r.width, height: r.height }
                            };
                        }
                        parent = parent.parentElement;
                    }
                }
                return null;
            };

            const candidates = [];
            if (targetSelector) {
                const el = document.querySelector(targetSelector);
                if (el) {
                    const occ = getOcclusion(el);
                    if (occ) candidates.push({
                        selector: targetSelector,
                        outerHTML: el.outerHTML,
                        ...occ
                    });
                }
            } else {
                // PASSIVE SCAN: Check all buttons, links, inputs
                const interactive = document.querySelectorAll('button, a[href], input, select, textarea, [role="button"]');
                interactive.forEach(el => {
                    const occ = getOcclusion(el);
                    if (occ) {
                        candidates.push({
                            selector: (el.id ? '#' + el.id : (el.className ? '.' + el.className.split(' ')[0] : el.tagName.toLowerCase())),
                            outerHTML: el.outerHTML,
                            ...occ
                        });
                    }
                });
            }
            return candidates;
        }, activeState ? activeState.selector : null);

        for (const res of results) {
            let lineNumber = 0;
            if (res.outerHTML && pageSource) {
                lineNumber = HeuristicUtils.identifyLineNumber(pageSource, res.outerHTML);
            }

            issues.push({
                code: 'focus-occlusion',
                message: 'Focus/Interactive element is obscured by a sticky/fixed element.',
                type: 'error',
                context: `<${res.selector}>|||Interactive element is covered by ${res.occludingSelector || 'an overlay'}.|||${JSON.stringify({ occluded_element: res.selector, occluded_by: res.occludingSelector, activeRect: res.activeRect, occludingRect: res.occludingRect })}`,
                selector: res.selector,
                wcag: 'wcag2411,wcag2aa',
                lineNumber: lineNumber,
                source_type: 'heuristic'
            });
        }
        return issues;
    }


    static async checkFocusVisibility(page, activeState = null, stepNum = 0, pageSource = '') {
        const issues = [];

        try {
            const results = await page.evaluate((targetSelector) => {
                const checkVisibility = (el) => {
                    if (!el || el.offsetParent === null) return null;
                    const s = window.getComputedStyle(el);
                    // Check for outline: none AND no box-shadow
                    const noOutline = s.outlineStyle === 'none' || s.outlineWidth === '0px';
                    const noShadow = s.boxShadow === 'none';

                    // Note: We are checking the BASE style. 
                    // To be really thorough we'd need to trigger :focus but that causes layout shifts/side effects.
                    // However, accessibility-conscious devs often put focus styles in a :focus block.
                    // Heuristic: If they have explicitly set outline:none on the element itself, it's a huge red flag.
                    if (noOutline && noShadow) {
                        return {
                            outlineStyle: s.outlineStyle,
                            outlineWidth: s.outlineWidth,
                            boxShadow: s.boxShadow
                        };
                    }
                    return null;
                };

                const candidates = [];
                if (targetSelector) {
                    const el = document.querySelector(targetSelector);
                    const res = checkVisibility(el);
                    if (res) candidates.push({
                        selector: targetSelector,
                        outerHTML: el.outerHTML,
                        ...res
                    });
                } else {
                    const interactive = document.querySelectorAll('button, a[href], input, select, textarea, [role="button"]');
                    interactive.forEach(el => {
                        const res = checkVisibility(el);
                        if (res) {
                            candidates.push({
                                selector: (el.id ? '#' + el.id : (el.className ? '.' + el.className.split(' ')[0] : el.tagName.toLowerCase())),
                                outerHTML: el.outerHTML,
                                ...res
                            });
                        }
                    });
                }
                return candidates;
            }, activeState ? activeState.selector : null);

            for (const res of results) {
                let ln = 0;
                if (res.outerHTML && pageSource) ln = HeuristicUtils.identifyLineNumber(pageSource, res.outerHTML);

                issues.push({
                    code: 'focus-invisible',
                    message: 'Interactive element has no visible focus indicator (outline: none && box-shadow: none).',
                    type: 'error',
                    context: `<${res.selector}>|||Element appears to have removed focus rings (Computed: outline=${res.outlineStyle} ${res.outlineWidth}, shadow=${res.boxShadow}).|||${JSON.stringify({ outline: res.outlineStyle, width: res.outlineWidth, shadow: res.boxShadow })}`,
                    selector: res.selector,
                    wcag: 'wcag247,wcag2aa',
                    lineNumber: ln,
                    source_type: 'heuristic'
                });
            }
        } catch (e) {
            console.error('[FOCUS VIS ERROR]', e);
        }
        return issues;
    }

    static async checkVisualHeuristics(page, stepNum, pageSource = '') {
        const issues = [];

        try {
            const detectedModals = await page.evaluate(() => {
                const candidates = [];
                const all = document.querySelectorAll('div, section, article, aside');

                const cx = window.innerWidth / 2;
                const cy = window.innerHeight / 2;

                all.forEach(el => {
                    // Quick filter by size (must be decent size)
                    if (el.offsetWidth < 200 || el.offsetHeight < 100) return;

                    const style = window.getComputedStyle(el);
                    // Filter by Position: must be fixed/absolute
                    if (style.position !== 'fixed' && style.position !== 'absolute') return;

                    // Filter by Z-Index: must be somewhat high
                    const z = parseInt(style.zIndex, 10);
                    if (isNaN(z) || z < 10) return;

                    // Filter by Visibility
                    if (style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0') return;

                    // Refinement: Exclude bottom-aligned banners (typically cookies)
                    // If bottom is 0 or close to 0, and height is small relative to screen
                    // Cookie banners are usually width=100% (or close) and bottom=0.
                    const rect = el.getBoundingClientRect();
                    const isBottomBanner = (window.innerHeight - rect.bottom < 50) && (rect.height < 300);
                    if (isBottomBanner) return;

                    // Refinement: Exclude specific IDs
                    if (el.id === 'silktide-wrapper' || el.id === 'cookie-consent') return;

                    // Check for general "Modal-like" positioning
                    // Horizontal: Must be roughly centered OR full width
                    const isHorizontallyCentered = (rect.left < (window.innerWidth * 0.45) && rect.right > (window.innerWidth * 0.55)) || (rect.width > window.innerWidth * 0.9);
                    // Vertical: Must overlap some part of the central third of the screen
                    const isVerticallyProminent = (rect.top < (window.innerHeight * 0.6) && rect.bottom > (window.innerHeight * 0.4));

                    if (isHorizontallyCentered && isVerticallyProminent) {

                        // It covers the center. Now check semantics.
                        const role = el.getAttribute('role');
                        const ariaModal = el.getAttribute('aria-modal');
                        const isDialog = role === 'dialog' || role === 'alertdialog';
                        const isModal = ariaModal === 'true';

                        candidates.push({
                            selector: (el.id ? '#' + el.id : (el.className ? '.' + el.className.split(' ')[0] : el.tagName.toLowerCase())),
                            zIndex: z,
                            isDialog: isDialog,
                            isModal: isModal,
                            tagName: el.tagName,
                            outerHTML: el.outerHTML // Capture for line number
                        });
                    }
                });
                return candidates;
            });

            // Analyze Results
            for (const modal of detectedModals) {
                // Heuristic: If it looks like a modal but lacks semantics
                if (!modal.isDialog && !modal.isModal) {
                    let lineNumber = 0;
                    if (modal.outerHTML && pageSource) {
                        lineNumber = HeuristicUtils.identifyLineNumber(pageSource, modal.outerHTML);
                    }

                    issues.push({
                        code: 'ghost-modal',
                        message: `Ghost Modal Detected: Visual overlay found without 'dialog' role or 'aria-modal'`,
                        type: 'error',
                        context: `<${modal.tagName.toLowerCase()}>|||Element appears to be a modal (Z-index ${modal.zIndex}, Centered) but lacks accessibility semantics.|||${JSON.stringify({ selector: modal.selector, zIndex: modal.zIndex })}`,
                        selector: modal.selector,
                        wcag: 'wcag412,wcag2a', // Name, Role, Value (Level A)
                        lineNumber: lineNumber,
                        source_type: 'heuristic'
                    });
                }
            }

        } catch (e) {
            console.warn(`[Scanner] Visual Heuristics Error: ${e.message}`);
        }

        return issues;
    }

    static async checkColorDependency(page, stepNum) {
        // Heuristic: Check for elements that use ONLY color for status.
        // 1. Class-based: .status-red, .bg-danger (with empty text)
        // 2. Style-based: background-color: #... (with empty text and small size)
        const issues = [];
        try {
            const suspects = await page.evaluate(() => {
                const heuristicColors = ['red', 'green', 'blue', 'yellow', 'orange', 'purple', 'danger', 'success', 'warning', 'info'];
                const candidates = [];
                const all = document.querySelectorAll('*');

                for (const el of all) {
                    // Filter out invisible
                    if (el.offsetWidth === 0 || el.offsetHeight === 0) continue;

                    // Text & ARIA Check
                    const text = (el.textContent || '').trim();
                    const aria = el.getAttribute('aria-label') || el.getAttribute('aria-labelledby');
                    const title = (el.getAttribute('title') || '').toLowerCase();
                    const isGenericTitle = !title || title === 'status indicator' || title === 'indicator' || title === 'icon';

                    if (text || aria || (title && !isGenericTitle)) continue;

                    // Check 1: Class Name matches color
                    const cls = (typeof el.className === 'string') ? el.className : '';
                    const hasColorClass = heuristicColors.some(c => cls.includes(c));

                    // Check 2: Inline Style Background
                    const style = el.getAttribute('style') || '';
                    const hasInlineBg = style.includes('background');

                    if (!hasColorClass && !hasInlineBg) continue;

                    // Refinement: Size Check
                    const isSmall = el.offsetWidth < 50 && el.offsetHeight < 50;

                    if (isSmall && (hasColorClass || hasInlineBg)) {
                        // Check for icon classes
                        if (cls.includes('fa-') || cls.includes('material-icons') || cls.includes('icon')) continue;

                        candidates.push({
                            selector: (el.id ? '#' + el.id : (el.className ? '.' + el.className.split(' ')[0] : el.tagName.toLowerCase())),
                            className: cls,
                            style: style,
                            outerHTML: el.outerHTML // Capture outerHTML
                        });
                    }
                }
                return candidates;
            });

            if (suspects.length > 0) {
                suspects.forEach(s => {
                    issues.push({
                        code: 'color-dependency',
                        message: 'Element appears to rely on color/shape alone (e.g. colored dot) without text/ARIA alternatives.',
                        type: 'warning',
                        context: `<${s.selector}>|||Element has background color but no text or label, suggesting color-only status.|||${JSON.stringify({ className: s.className, style: s.style })}`,
                        selector: s.selector,
                        wcag: 'wcag141,wcag2a',
                        lineNumber: 0,
                        source_type: 'heuristic'
                    });
                });
            }

        } catch (e) {
            console.error('[COLOR ERROR]', e);
        }
        return issues;
    }

    static async checkPointerGestures(page, stepNum) {
        const issues = [];
        // Detect listeners for complex gestures where no click handler exists?
        // Hard to detect "no click handler" on same element vs parent.
        // Instead, check for 'touchstart'/'touchmove' on elements that are NOT standard inputs/buttons
        // and do NOT have a straight 'click' listener attached (approximate).

        // This is complex in Puppeteer as getEventListeners is CDPSession exclusive usually.
        // We'll use a simpler heuristic: Look for elements with specific "gesture" hints in code/attributes.
        // OR rely on the fact that we can scan for 'ontouchstart' etc.
        return issues; // Implementation defered to next iteration for complexity
    }

    static async checkMotionActuation(page, stepNum) {
        const issues = [];
        const hasMotionListeners = await page.evaluate(() => {
            return !!(window.ondevicemotion || window.ondeviceorientation ||
                (window.getEventListeners && (window.getEventListeners(window).devicemotion || window.getEventListeners(window).deviceorientation)));
        });

        if (hasMotionListeners) {
            // Check if there's a button to disable/alternative? Hard.
            // Just flag it as a warning to check manually.
            issues.push({
                code: 'motion-actuation',
                message: 'Page listens for device motion/orientation. Verify alternative input methods exist.',
                type: 'warning',
                context: `window|||devicemotion/deviceorientation listeners detected. Verification required for alternative inputs.|||{"listeners": ["devicemotion", "deviceorientation"]}`,
                selector: 'body',
                wcag: 'wcag254,wcag21a',
                lineNumber: 0,
                source_type: 'heuristic'
            });
        }
        return issues;
    }

    static async checkTimedSession(page, stepNum) {
        const issues = [];
        // 1. Check Meta Refresh
        const metaRefresh = await page.evaluate(() => {
            const m = document.querySelector('meta[http-equiv="refresh"]');
            return m ? m.content : null;
        });

        if (metaRefresh) {
            // Check if timeout is under 10 seconds
            let time = parseInt(metaRefresh.split(';')[0].trim(), 10);
            if (!isNaN(time) && time < 10) {
                issues.push({
                    code: 'meta-refresh',
                    message: `Meta-refresh under 10 seconds (${time}s) detected.`,
                    type: 'error',
                    context: `<meta>|||Meta-refresh timeout is too short (${time}s). Users may not have time to extend session.|||${JSON.stringify({ timeout: time, content: metaRefresh })}`,
                    selector: 'head > meta[http-equiv="refresh"]',
                    wcag: 'wcag221,wcag2a',
                    lineNumber: 0, // In head
                    source_type: 'heuristic'
                });
            } else {
                issues.push({
                    code: 'meta-refresh',
                    message: 'Meta-refresh detected. Verify user can extend time limit if it is a session redirect.',
                    type: 'warning',
                    context: `meta|||Meta-refresh detected. Verify user can extend time limit if it is a session redirect.|||${JSON.stringify({ content: metaRefresh })}`,
                    selector: 'head > meta[http-equiv="refresh"]',
                    wcag: 'wcag221,wcag2a',
                    lineNumber: 0, // In head
                    source_type: 'heuristic'
                });
            }
        }

        // 2. Check for "Session" "Expire" in visible text (Warning)
        const sessionWarning = await page.evaluate(() => {
            const bodyText = document.body.innerText.toLowerCase();
            return bodyText.includes('session expiring') || bodyText.includes('session will expire');
        });

        if (sessionWarning) {
            issues.push({
                code: 'session-timeout',
                message: 'Potential Session Timeout warning detected. Verify user can extend time limit.',
                type: 'warning',
                context: `body|||Found "session expiring" text in page content.|||{"text_match": "session expiring"}`,
                selector: 'body',
                wcag: 'wcag221,wcag2a',
                lineNumber: 0,
                source_type: 'heuristic'
            });
        }

        return issues;
    }

    static async checkOverwhelmingVisuals(page, stepNum) {
        const issues = [];
        try {
            // 1. Check for autoplay media without controls
            const autoplayMedia = await page.evaluate(() => {
                const media = document.querySelectorAll('video[autoplay], audio[autoplay]');
                const candidates = [];
                media.forEach(el => {
                    const hasControls = el.hasAttribute('controls');
                    if (!hasControls) {
                        candidates.push({
                            selector: el.id ? '#' + el.id : el.className ? '.' + el.className.split(' ')[0] : el.tagName.toLowerCase(),
                            tagName: el.tagName
                        });
                    }
                });
                return candidates;
            });

            autoplayMedia.forEach(m => {
                issues.push({
                    code: 'autoplay-media',
                    message: `Uncontrollable autoplay media detected (${m.tagName}). This can overwhelm users.`,
                    type: 'error',
                    context: `<${m.tagName.toLowerCase()}>|||Element has 'autoplay' but no 'controls'. Users cannot easily stop the media.|||${JSON.stringify({ tagName: m.tagName, selector: m.selector })}`,
                    selector: m.selector,
                    wcag: 'wcag222,wcag2a',
                    lineNumber: 0,
                    source_type: 'heuristic'
                });
            });

            // 2. Check for CSS animations without (prefers-reduced-motion)
            const noReducedMotion = await page.evaluate(() => {
                let hasAnimation = false;
                let hasReducedMotion = false;
                try {
                    for (let i = 0; i < document.styleSheets.length; i++) {
                        const styleSheet = document.styleSheets[i];
                        try {
                            const rules = styleSheet.cssRules || styleSheet.rules;
                            if (rules) {
                                for (let j = 0; j < rules.length; j++) {
                                    const rule = rules[j];
                                    if (rule.type === CSSRule.KEYFRAMES_RULE || (rule.style && (rule.style.animation || rule.style.transition))) {
                                        hasAnimation = true;
                                    }
                                    if (rule.type === CSSRule.MEDIA_RULE && rule.conditionText && rule.conditionText.includes('prefers-reduced-motion')) {
                                        hasReducedMotion = true;
                                    }
                                }
                            }
                        } catch (e) {
                            // Ignored (e.g. CORS)
                        }
                    }
                } catch (e) { }

                return hasAnimation && !hasReducedMotion;
            });

            if (noReducedMotion) {
                issues.push({
                    code: 'missing-reduced-motion',
                    message: 'CSS animations/transitions detected without a (prefers-reduced-motion) media query fallback.',
                    type: 'warning',
                    context: `Styles|||Animations detected without reduced-motion support. Verification required for pause/stop controls.|||{"has_reduction_support": false}`,
                    selector: 'body',
                    wcag: 'wcag222,wcag2a',
                    lineNumber: 0,
                    source_type: 'heuristic'
                });
            }

        } catch (e) {
            console.warn(`[Scanner] Visual Overload Check Error: ${e.message}`);
        }
        return issues;
    }

    static async checkVisualCaptcha(page, stepNum) {
        const issues = [];
        // Look for "captcha" in class/id/src
        // Also look for "Security Check" text which often precedes custom captchas
        const captchas = await page.evaluate(() => {
            const candidates = [];
            const all = document.querySelectorAll('img, iframe, div');
            all.forEach(el => {
                const str = (el.id + el.className + (el.src || '')).toLowerCase();
                if (str.includes('captcha') || str.includes('recaptcha') || str.includes('turnstile')) {
                    const alt = el.getAttribute('alt') || '';
                    if (!alt && el.tagName === 'IMG') {
                        candidates.push({ selector: el.id ? '#' + el.id : '.' + el.className, tagName: el.tagName });
                    }
                }

                // Text Check for custom captchas
                if (el.tagName === 'DIV' || el.tagName === 'P') {
                    const text = el.innerText.toLowerCase();
                    if (text.includes('security check') || text.includes('prove you are human')) {
                        // Check if it contains images/inputs
                        if (el.querySelector('img') || el.querySelector('input')) {
                            candidates.push({ selector: (el.className ? '.' + el.className : el.tagName), tagName: el.tagName, reason: 'text-match' });
                        }
                    }
                }
            });
            return candidates;
        });

        captchas.forEach(c => {
            issues.push({
                code: 'visual-only-captcha',
                message: 'Potential Visual-Only CAPTCHA detected (based on "captcha" keyword or "Security Check" text).',
                type: 'warning',
                context: `<${c.tagName.toLowerCase()}>|||Element identified as CAPTCHA. Verify audio/alternative methods exist.|||${JSON.stringify({ selector: c.selector, type: c.reason || 'keyword' })}`,
                selector: c.selector,
                wcag: 'wcag111,wcag2a',
                lineNumber: 0,
                source_type: 'heuristic'
            });
        });

        return issues;
    }
}

module.exports = PageHeuristics;
