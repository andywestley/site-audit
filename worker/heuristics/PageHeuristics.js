const HeuristicUtils = require('./HeuristicUtils');

class PageHeuristics {

    static checkFocusOrder(history, stepNum, pageSource = '') {
        if (history.length < 2) return [];

        const current = history[history.length - 1];
        const prev = history[history.length - 2];
        const issues = [];

        let currentLineNumber = 0;
        if (current.outerHTML && pageSource) {
            currentLineNumber = HeuristicUtils.identifyLineNumber(pageSource, current.outerHTML);
        }

        // 1. Visual Order Check (Significant Upward Jump)
        // Ignoring small jumps (flex-wrap/grid rows) -> Threshold 50px?
        if (current.rect && prev.rect) {
            // If we jumped UP significantly (y decreases)
            if (current.rect.y < (prev.rect.y - 50)) {
                // Ensure it's not just a column wrap (x also changed significantly?)
                // Actually, strict top-to-bottom usually implies you don't jump UP.
                // Exception: Multi-column layouts where you finish col 1 and go to top of col 2.
                // We'll treat this as a warning for review.
                issues.push({
                    code: 'focus-order-visual',
                    message: 'Focus jumped significantly upwards (visual discontinuity). Check reading order.',
                    type: 'warning',
                    context: `[Step ${stepNum}: Focus Order] Focus moved UP from Y=${Math.round(prev.rect.y)} to Y=${Math.round(current.rect.y)} (gap > 50px).`,
                    selector: current.selector,
                    wcag: 'wcag132,wcag2a', // Meaningful Sequence
                    lineNumber: currentLineNumber,
                    source_type: 'heuristic'
                });
            }
        }

        // 2. Tabindex Check
        // If previous had specific positive tabindex, and current differs wildly?
        // Or if current has positive tabindex and it's NOT 0.
        // Simple check: Mixed usage.
        const curIdx = parseInt(current.tabindex || '0', 10);
        const prevIdx = parseInt(prev.tabindex || '0', 10);

        if (curIdx > 0 || prevIdx > 0) {
            // If we moved from positive to 0 (default), it usually means we fell off the explicitly ordered list checks
            // back to the start of the DOM?
            if (curIdx === 0 && prevIdx > 0) {
                issues.push({
                    code: 'focus-order-tabindex',
                    message: 'Focus dropped from positive tabindex to natural order (0). This often resets navigation to the top of the page.',
                    type: 'error',
                    context: `[Step ${stepNum}: Focus Order] Tabindex changed from ${prevIdx} to 0.`,
                    selector: current.selector,
                    wcag: 'wcag243,wcag2a',
                    lineNumber: currentLineNumber,
                    source_type: 'heuristic'
                });
            }
            // If we moved backwards in tabindex?
            if (curIdx > 0 && curIdx < prevIdx) {
                issues.push({
                    code: 'focus-order-tabindex',
                    message: 'Focus moved to a lower positive tabindex (Illogical Order).',
                    type: 'error',
                    context: `[Step ${stepNum}: Focus Order] Tabindex decreased from ${prevIdx} to ${curIdx}.`,
                    selector: current.selector,
                    wcag: 'wcag243,wcag2a',
                    lineNumber: currentLineNumber,
                    source_type: 'heuristic'
                });
            }
        }

        return issues;
    }

    static checkFocusOcclusion(activeState, stepNum, pageSource = '') {
        const issues = [];
        if (activeState.isOccluded) {
            let lineNumber = 0;
            // Use outerHTML from activeState (captured in scanJourney)
            if (activeState.outerHTML && pageSource) {
                lineNumber = HeuristicUtils.identifyLineNumber(pageSource, activeState.outerHTML);
            }

            issues.push({
                code: 'focus-occlusion',
                message: 'Focus is obscured by a sticky/fixed element (User cannot see what they are typing/clicking).',
                type: 'error',
                context: `[Step ${stepNum}: Focus Visibility] Active element ${activeState.selector} is covered by ${activeState.occludingSelector || 'an overlay'}.|||${JSON.stringify({ activeRect: activeState.rect, occludingRect: activeState.occludingRect })}`,
                selector: activeState.selector,
                wcag: 'wcag2411,wcag2aa', // Focus Not Obscured (Minimum)
                lineNumber: lineNumber,
                source_type: 'heuristic'
            });
        }
        return issues;
    }


    static async checkFocusVisibility(page, activeState, stepNum, pageSource = '') {
        const issues = [];
        if (!activeState || activeState.tagName === 'body' || !activeState.selector) return issues;

        try {
            // Check computed styles for zero focus ring
            const styles = await page.evaluate((sel) => {
                const el = document.querySelector(sel);
                if (!el) return null;
                const s = window.getComputedStyle(el);
                return {
                    outlineStyle: s.outlineStyle,
                    outlineWidth: s.outlineWidth,
                    boxShadow: s.boxShadow
                };
            }, activeState.selector);

            if (styles) {
                // Heuristic: If outline is none/0 and no box-shadow, likely invisible unless custom border used (rare for focus only)
                const noOutline = styles.outlineStyle === 'none' || styles.outlineWidth === '0px';
                const noShadow = styles.boxShadow === 'none';

                if (noOutline && noShadow) {
                    let ln = 0;
                    if (activeState.outerHTML && pageSource) ln = HeuristicUtils.identifyLineNumber(pageSource, activeState.outerHTML);

                    issues.push({
                        code: 'focus-invisible',
                        message: 'Active element has no visible focus indicator (outline: none && box-shadow: none).',
                        type: 'error',
                        context: `[Step ${stepNum}: Focus Visibility] Element ${activeState.selector} removed default focus ring without replacement.`,
                        selector: activeState.selector,
                        wcag: 'wcag247,wcag2aa',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                }
            }
        } catch (e) {
            // Element might have moved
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

                    // Check Overlap with Center (Strong indicator of Modal)
                    const cx = window.innerWidth / 2;
                    const cy = window.innerHeight / 2;

                    if (rect.left < cx && rect.right > cx && rect.top < cy && rect.bottom > cy) {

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
                        context: `[Step ${stepNum}: Visual Heuristics] Element '${modal.selector}' appears to be a modal (Fixed pos, Z-index ${modal.zIndex}, Centered) but lacks accessibility semantics.`,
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
                    // Exclude title from accessible name check to flag issues
                    if (text || aria) continue;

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
                        context: `[Step ${stepNum}: Color] Element ${s.selector} (Class: ${s.className}) has background but no text/label.`,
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
                context: `[Step ${stepNum}: Motion] devicemotion/deviceorientation listeners detected.`,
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
            issues.push({
                code: 'meta-refresh',
                message: 'Meta-refresh detected. Users may not have time to extend session.',
                type: 'error',
                context: `[Step ${stepNum}: Time Limit] meta-refresh content="${metaRefresh}"`,
                selector: 'head > meta[http-equiv="refresh"]',
                wcag: 'wcag221,wcag2a',
                lineNumber: 0, // In head
                source_type: 'heuristic'
            });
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
                context: `[Step ${stepNum}: Time Limit] Found "session expiring" text.`,
                selector: 'body',
                wcag: 'wcag221,wcag2a',
                lineNumber: 0,
                source_type: 'heuristic'
            });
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
                context: `[Step ${stepNum}: CAPTCHA] Element ${c.tagName} identified as CAPTCHA.`,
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
