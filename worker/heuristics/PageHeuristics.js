/**
 * @file PageHeuristics.js
 * @description Evaluates page-level accessibility heuristics like focus visibility, occlusion, and visual CAPTCHAs.
 * @author Site Audit
 * @addtogroup Worker_Heuristics
 */
const HeuristicUtils = require('./HeuristicUtils');

class PageHeuristics {

    static async analyze(page, history = [], stepNum = 0, pageSource = '') {
        const issues = [];
        const counts = {}; // Per-code issue counter for this page
        const MAX_PER_CODE = 25;

        const addIssue = (issue) => {
            if (!issue.code) return;
            counts[issue.code] = (counts[issue.code] || 0) + 1;
            if (counts[issue.code] <= MAX_PER_CODE) {
                issues.push(issue);
            }
        };

        try {
            // 1. ACTIVE ANALYSIS: Check elements that actually received focus
            if (history && history.length > 0) {
                const uniqueTargets = Array.from(new Set(history.map(h => h.target?.selector))).filter(Boolean);
                for (const selector of uniqueTargets) {
                    const focusIssues = await this.checkFocusVisibility(page, selector, stepNum, pageSource);
                    const occlusionIssues = await this.checkFocusOcclusion(page, selector, stepNum, pageSource);
                    focusIssues.forEach(addIssue);
                    occlusionIssues.forEach(addIssue);
                }
            }
            (await this.checkVisualHeuristics(page, stepNum, pageSource)).forEach(addIssue);
            (await this.checkColorDependency(page, stepNum)).forEach(addIssue);
            (await this.checkPointerGestures(page, stepNum)).forEach(addIssue);
            (await this.checkMotionActuation(page, stepNum)).forEach(addIssue);
            (await this.checkOverwhelmingVisuals(page, stepNum)).forEach(addIssue);
            (await this.checkTimedSession(page, stepNum)).forEach(addIssue);
            (await this.checkVisualCaptcha(page, stepNum)).forEach(addIssue);
            if (history && history.length > 0) {
                this.checkFocusOrder(history, stepNum, pageSource).forEach(addIssue);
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
                const threshold = current.selector.includes('header') || current.selector.includes('nav') ? 250 : 100;
                if (current.rect.y < (prev.rect.y - threshold)) {
                    issues.push({
                        code: 'focus-order-visual',
                        message: 'Visual Reading Order Discontinuity: Focus jumped significantly upwards.',
                        type: 'warning',
                        context: (`<${current.tagName.toLowerCase()}>` || '') + "|||" + 'Visual Reading Order Discontinuity: Focus jumped significantly upwards.' + "|||" + JSON.stringify({
                            prevY: Math.round(prev.rect.y),
                            currY: Math.round(current.rect.y),
                            prevSelector: prev.selector,
                            currSelector: current.selector,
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
                            prevSelector: prev.selector,
                            currSelector: current.selector,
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
                            prevSelector: prev.selector,
                            currSelector: current.selector,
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

    static async checkFocusOcclusion(page, targetSelector = null, stepNum = 0, pageSource = '') {
        if (!targetSelector) return [];
        const issues = [];
        const results = await page.evaluate((sel) => {
            const getOcclusion = (el) => {
                if (!el || el.offsetParent === null) return null;
                const r = el.getBoundingClientRect();
                const center = { x: r.left + r.width / 2, y: r.top + r.height / 2 };
                
                // Get all elements at the center point
                const elementsAtPoint = document.elementsFromPoint(center.x, center.y);
                const topEl = elementsAtPoint[0];
                
                if (topEl && !el.contains(topEl) && !topEl.contains(el)) {
                    // It's covered by something. Now check if that something is "real".
                    let parent = topEl;
                    while (parent && parent !== document.body) {
                        const style = window.getComputedStyle(parent);
                        
                        // 1. Is it fixed/sticky/absolute?
                        const isPositioned = ['fixed', 'sticky', 'absolute'].includes(style.position);
                        
                        if (isPositioned) {
                            // 2. Is it actually blocking? (Opacity and Pointer-Events)
                            const isTransparent = parseFloat(style.opacity) < 0.1 || style.backgroundColor === 'rgba(0, 0, 0, 0)' || style.backgroundColor === 'transparent';
                            const hasPointerEvents = style.pointerEvents !== 'none';
                            const isVisible = style.visibility !== 'hidden' && style.display !== 'none';

                            if (isVisible && hasPointerEvents && !isTransparent) {
                                const or = parent.getBoundingClientRect();
                                return {
                                    occludingSelector: (parent.id ? '#' + parent.id : (parent.className ? '.' + parent.className.split(' ')[0] : parent.tagName)),
                                    occludingRect: { 
                                        x: or.left + window.scrollX, 
                                        y: or.top + window.scrollY, 
                                        width: or.width, 
                                        height: or.height 
                                    },
                                    activeRect: { 
                                        x: r.left + window.scrollX, 
                                        y: r.top + window.scrollY, 
                                        width: r.width, 
                                        height: r.height,
                                        docW: document.documentElement.scrollWidth,
                                        docH: document.documentElement.scrollHeight
                                    }
                                };
                            }
                        }
                        parent = parent.parentElement;
                    }
                }
                return null;
            };
            const candidates = [];
            const el = document.querySelector(sel);
            if (el) {
                const occ = getOcclusion(el);
                if (occ) candidates.push({ selector: sel, outerHTML: el.outerHTML, ...occ });
            }
            return candidates;
        }, targetSelector);
        for (const res of results) {
            let lineNumber = 0;
            if (res.outerHTML && pageSource) lineNumber = HeuristicUtils.identifyLineNumber(pageSource, res.outerHTML);
            issues.push({
                code: 'focus-occlusion',
                message: 'Focus/Interactive element is obscured by an opaque sticky/fixed element.',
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



    static async checkFocusVisibility(page, targetSelector = null, stepNum = 0, pageSource = '') {
        if (!targetSelector) return [];
        const issues = [];
        try {
            // 1. Capture Base Style
            const baseStyle = await page.evaluate((sel) => {
                const el = document.querySelector(sel);
                if (!el) return null;
                const s = window.getComputedStyle(el);
                return {
                    outlineStyle: s.outlineStyle,
                    outlineWidth: s.outlineWidth,
                    outlineColor: s.outlineColor,
                    boxShadow: s.boxShadow,
                    borderColor: s.borderColor,
                    backgroundColor: s.backgroundColor,
                    textDecoration: s.textDecoration
                };
            }, targetSelector);

            if (!baseStyle) return [];

            // 2. Focus the Element
            await page.focus(targetSelector);
            await new Promise(r => setTimeout(r, 50)); // Small settle time

            // 3. Capture Focused Style and Compare
            const results = await page.evaluate((sel, base) => {
                const el = document.querySelector(sel);
                if (!el) return null;
                const s = window.getComputedStyle(el);
                
                const focus = {
                    outlineStyle: s.outlineStyle,
                    outlineWidth: s.outlineWidth,
                    outlineColor: s.outlineColor,
                    boxShadow: s.boxShadow,
                    borderColor: s.borderColor,
                    backgroundColor: s.backgroundColor,
                    textDecoration: s.textDecoration
                };

                // Comparison Logic: Did ANYTHING significant change?
                const hasVisibleChange = 
                    (focus.outlineStyle !== base.outlineStyle && focus.outlineStyle !== 'none') ||
                    (focus.outlineWidth !== base.outlineWidth && focus.outlineWidth !== '0px') ||
                    (focus.boxShadow !== base.boxShadow && focus.boxShadow !== 'none') ||
                    (focus.borderColor !== base.borderColor) ||
                    (focus.backgroundColor !== base.backgroundColor) ||
                    (focus.textDecoration !== base.textDecoration);

                if (!hasVisibleChange) {
                    return [{ selector: sel, outerHTML: el.outerHTML, ...focus }];
                }
                return [];
            }, targetSelector, baseStyle);

            for (const res of results) {
                let ln = 0;
                if (res.outerHTML && pageSource) ln = HeuristicUtils.identifyLineNumber(pageSource, res.outerHTML);
                issues.push({
                    code: 'focus-invisible',
                    message: 'Interactive element has no visible state change upon focus.',
                    type: 'error',
                    context: `<${res.selector}>|||No visual change detected when element received focus (outline, shadow, border, or background).|||${JSON.stringify(res)}`,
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
                            outerHTML: el.outerHTML, // Capture for line number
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
                        context: `<${modal.tagName.toLowerCase()}>|||Element appears to be a modal (Z-index ${modal.zIndex}, Centered) but lacks accessibility semantics.|||${JSON.stringify({ ...modal.rect, selector: modal.selector, zIndex: modal.zIndex })}`,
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
                    const isAriaHidden = el.getAttribute('aria-hidden') === 'true' || el.getAttribute('role') === 'presentation' || el.getAttribute('role') === 'none';

                    if (text || aria || (title && !isGenericTitle) || isAriaHidden) continue;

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
                        // Check for icon classes or tags, progress bars, spinners (FontAwesome, Material Icons, Bootstrap Icons, SVG, I tags)
                        if (el.tagName === 'I' || el.tagName === 'SVG' || el.getAttribute('role') === 'progressbar' || el.getAttribute('role') === 'status' || cls.includes('progress') || cls.includes('spinner') || cls.includes('fa-') || cls.includes('material-icons') || cls.includes('bi-') || cls.includes('bi ') || cls.includes('icon')) continue;

                        candidates.push({
                            selector: (el.id ? '#' + el.id : (el.className ? '.' + el.className.split(' ')[0] : el.tagName.toLowerCase())),
                            className: cls,
                            style: style,
                            outerHTML: el.outerHTML,
                            rect: {
                                x: el.getBoundingClientRect().left + window.scrollX,
                                y: el.getBoundingClientRect().top + window.scrollY,
                                width: el.getBoundingClientRect().width,
                                height: el.getBoundingClientRect().height,
                                docW: document.documentElement.scrollWidth,
                                docH: document.documentElement.scrollHeight
                            }
                        });
                    }
                }
                return candidates;
            });

            if (suspects.length > 0) {
                suspects.forEach(s => {
                    const rect = s.rect || {};
                    issues.push({
                        code: 'color-dependency',
                        message: 'Element appears to rely on color/shape alone (e.g. colored dot) without text/ARIA alternatives.',
                        type: 'warning',
                        context: `<${s.selector}>|||Element has background color but no text or label, suggesting color-only status.|||${JSON.stringify({ ...rect, className: s.className, style: s.style })}`,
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
                        const r = el.getBoundingClientRect();
                        candidates.push({ 
                            selector: el.id ? '#' + el.id : '.' + el.className, 
                            tagName: el.tagName,
                            rect: {
                                x: r.left + window.scrollX,
                                y: r.top + window.scrollY,
                                width: r.width,
                                height: r.height,
                                docW: document.documentElement.scrollWidth,
                                docH: document.documentElement.scrollHeight
                            }
                        });
                    }
                }

                // Text Check for custom captchas
                if (el.tagName === 'DIV' || el.tagName === 'P') {
                    // Ignore reporting and audit containers containing cards/tables/breadcrumbs
                    if (el.querySelector('.card, table, nav, .navbar, .breadcrumb, [data-issue-type]')) return;
                    const text = el.innerText.toLowerCase();
                    if (text.includes('security check') || text.includes('prove you are human')) {
                        // Check if it contains images/inputs
                        if (el.querySelector('img') || el.querySelector('input')) {
                            const r = el.getBoundingClientRect();
                            candidates.push({ 
                                selector: (el.className ? '.' + el.className : el.tagName), 
                                tagName: el.tagName, 
                                reason: 'text-match',
                                rect: {
                                    x: r.left + window.scrollX,
                                    y: r.top + window.scrollY,
                                    width: r.width,
                                    height: r.height,
                                    docW: document.documentElement.scrollWidth,
                                    docH: document.documentElement.scrollHeight
                                }
                            });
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
                context: `<${c.tagName.toLowerCase()}>|||Element identified as CAPTCHA. Verify audio/alternative methods exist.|||${JSON.stringify({ ...c.rect, selector: c.selector, type: c.reason || 'keyword' })}`,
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
