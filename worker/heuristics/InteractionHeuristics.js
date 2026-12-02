/**
 * @file InteractionHeuristics.js
 * @description Analyzes user interaction logs and mutations for WCAG violations like focus traps and silent updates.
 * @author Site Audit
 */
const HeuristicUtils = require('./HeuristicUtils');
const Logger = require('../../Logger');
const logger = new Logger();

class InteractionHeuristics {

    static checkIntegrityFailures(logs, stepNum, pageSource = '') {
        const issues = [];
        const integrityFailures = logs.filter(l => l.type === 'integrity-check' && l.status !== 'pass');

        integrityFailures.forEach(fail => {
            let ln = 0;
            if (fail.target && fail.target.outerHTML && pageSource) ln = HeuristicUtils.identifyLineNumber(pageSource, fail.target.outerHTML);

            issues.push({
                code: 'aria-integrity',
                message: fail.message,
                type: fail.status === 'fail' ? 'error' : 'warning',
                context: (`<${fail.target.tagName.toLowerCase()}>` || '') + "|||" + fail.message + "|||" + JSON.stringify(fail.details),
                selector: fail.target.selector,
                wcag: 'wcag412,wcag22a',
                lineNumber: ln,
                source_type: 'heuristic'
            });
        });
        return issues;
    }

    static async analyzeStatic(page) {
        const issues = [];
        try {
            const metrics = await page.evaluate(() => {
                const count = (selector) => document.querySelectorAll(selector).length;

                const buttons = count('button, input[type="button"], input[type="submit"], input[type="reset"]');
                const links = count('a[href]');
                const inputs = count('input:not([type="hidden"]), select, textarea');

                const dialogs = count('[role="dialog"], [role="alertdialog"]');
                const tablists = count('[role="tablist"]');
                const menus = count('[role="menu"], [role="menubar"]');
                const comboboxes = count('[role="combobox"]');
                const grids = count('[role="grid"], [role="treegrid"]');

                const video = count('video');
                const audio = count('audio');
                const canvas = count('canvas');

                const allElements = document.querySelectorAll('*');
                let handlerCount = 0;
                const events = ['onclick', 'onmouseover', 'onkeydown', 'onfocus', 'onsubmit', 'onchange'];

                allElements.forEach(el => {
                    events.forEach(evt => {
                        if (el.hasAttribute(evt)) handlerCount++;
                    });
                });

                let score = 0;
                score += (buttons * 1);
                score += (links * 0.5);
                score += (inputs * 2);
                score += (dialogs * 10);
                score += (tablists * 5);
                score += (menus * 5);
                score += (comboboxes * 5);
                score += (grids * 10);
                score += (video * 5);
                score += (audio * 3);
                score += (canvas * 5);
                score += (handlerCount * 1);

                return {
                    score: Math.min(100, Math.ceil(score)),
                    details: {
                        buttons, links, inputs,
                        widgets: dialogs + tablists + menus + comboboxes + grids,
                        media: video + audio + canvas,
                        handlers: handlerCount
                    }
                };
            });

            issues.push({
                code: 'METRIC_INTERACTIVITY',
                message: JSON.stringify(metrics),
                type: 'info',
                context: `Interactivity Score: ${metrics.score}`,
                selector: 'body',
                wcag: 'metric',
                lineNumber: 0,
                source_type: 'metric'
            });

        } catch (e) {
            // silent fail
        }

        return issues;
    }

    static async checkUnstoppableMotion(page, logs, stepNum, logger) {
        const issues = [];
        const mutations = logs.filter(l => l.type === 'mutation-visual');

        if (mutations.length < 2) return issues;

        const buckets = {};
        mutations.forEach(m => {
            const sec = Math.floor(m.timestamp / 1000);
            buckets[sec] = (buckets[sec] || 0) + 1;
        });

        const activeSeconds = Object.keys(buckets).length;
        const timeSpan = mutations[mutations.length - 1].timestamp - mutations[0].timestamp;

        if (activeSeconds >= 2 && timeSpan > 2000) {
            const hasPause = await page.evaluate(() => {
                const keywords = ['pause', 'stop', 'freeze', 'suspend'];
                const buttons = Array.from(document.querySelectorAll('button, a[role="button"], input[type="button"]'));
                return buttons.some(b => {
                    const label = (b.innerText + ' ' + (b.getAttribute('aria-label') || '')).toLowerCase();
                    return keywords.some(k => label.includes(k));
                });
            });

            if (!hasPause) {
                const target = mutations[0].target;
                issues.push({
                    code: 'motion-unstoppable',
                    message: 'Continuous motion detected (e.g. Carousel/Slider) lasting > 2.5 seconds with no "Pause" or "Stop" button found.',
                    type: 'error',
                    context: `<${target.tagName.toLowerCase()}>|||Continuous motion detected (Span: ${Math.round(timeSpan)}ms) with no pause control.|||${JSON.stringify({ ...target.rect, span_ms: Math.round(timeSpan), selector: target.selector })}`,
                    selector: target.selector,
                    wcag: 'wcag222,wcag22a',
                    lineNumber: 0,
                    source_type: 'heuristic'
                });
            }
        }
        return issues;
    }

    static checkFocusManagement(logs, stepNum, pageSource = '') {
        const issues = [];
        const focusEvents = logs.filter(l => l.type === 'focus');

        focusEvents.forEach((f, idx) => {
            const tagName = f.target.tagName.toLowerCase();
            const isNonInteractive = ['body', 'div', 'span', 'section', 'article', 'main', 'header', 'footer'].includes(tagName) &&
                !f.target.role && !f.target.tabindex;

            if (isNonInteractive && idx > 0) {
                const prev = focusEvents[idx - 1];
                if (prev.target.tagName.toLowerCase() !== tagName) {
                    issues.push({
                        code: 'focus-reset',
                        message: 'Focus was reset to a non-interactive container (Keyboard trap risk / Loss of context).',
                        type: 'error',
                        context: `<${tagName}>|||Focus reset to non-interactive container from ${prev.target.selector}.|||${JSON.stringify({ ...f.target.rect, from: prev.target.selector, to: tagName })}`,
                        selector: f.target.selector,
                        wcag: 'wcag243,wcag22a',
                        lineNumber: 0,
                        source_type: 'heuristic'
                    });
                }
            }
        });

        return issues;
    }

    static checkFormValidation(logs, stepNum, pageSource = '') {
        const issues = [];
        const blockedSubmits = logs.filter(l => l.type === 'form-submission-blocked');

        blockedSubmits.forEach(sub => {
            const postBlockFocus = logs.find(l => l.type === 'focus-after-block' && l.timestamp > sub.timestamp);

            if (!postBlockFocus) {
                let ln = 0;
                if (sub.target.outerHTML && pageSource) ln = HeuristicUtils.identifyLineNumber(pageSource, sub.target.outerHTML);

                issues.push({
                    code: 'validation-focus-fail',
                    message: 'Form submission was blocked, but focus did not move to an error or invalid field.',
                    type: 'error',
                    context: `<${sub.target.tagName.toLowerCase()}>|||Submission blocked, but focus remained on sender.|||${JSON.stringify({ ...sub.target.rect, subtype: 'no-focus-shift' })}`,
                    selector: sub.target.selector,
                    wcag: 'wcag331,wcag333,wcag22a',
                    lineNumber: ln,
                    source_type: 'heuristic'
                });
            } else {
                const t = postBlockFocus.target;
                const hasErrorState = t.ariaInvalid === 'true' || t.ariaErrorMessage || t.ariaDescribedBy;

                let ln = 0;
                if (t.outerHTML && pageSource) ln = HeuristicUtils.identifyLineNumber(pageSource, t.outerHTML);

                if (!hasErrorState) {
                    issues.push({
                        code: 'validation-association-fail',
                        message: 'Focus moved after blocked submission, but target lacks error association.',
                        type: 'error',
                        context: `<${t.tagName.toLowerCase()}>|||Focus moved to ${t.selector} without aria-invalid/describedby.|||${JSON.stringify({ ...t.rect, target: t.selector })}`,
                        selector: t.selector,
                        wcag: 'wcag331,wcag333,wcag22a',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                } else {
                    issues.push({
                        code: 'validation-good',
                        message: 'Good Practice: Focus moved to invalid field.',
                        type: 'info',
                        context: `<${t.tagName.toLowerCase()}>|||Focus correctly moved to invalid field with error semantics.|||${JSON.stringify({ target: t.selector })}`,
                        selector: t.selector,
                        wcag: 'best-practice',
                        lineNumber: ln
                    });
                }
            }
        });
        return issues;
    }

    static checkSilentUpdates(logs, stepNum, pageSource = '') {
        const issues = [];
        const actionTypes = ['click', 'type', 'submit', 'action-trigger'];
        const userActions = logs.filter(l => actionTypes.includes(l.type));

        userActions.forEach(action => {
            const subsequentMutations = logs.filter(l =>
                l.type === 'mutation-visual' &&
                l.timestamp >= action.timestamp &&
                l.timestamp < (action.timestamp + 3000)
            );

            const textMutations = subsequentMutations.filter(m => m.target.text && m.target.text.length > 10);
            if (textMutations.length > 0) {
                const liveRegionEvents = logs.filter(l =>
                    l.type === 'live-region' &&
                    l.timestamp >= action.timestamp &&
                    l.timestamp < (action.timestamp + 2500)
                );

                if (liveRegionEvents.length === 0) {
                    const significant = textMutations[0];
                    // Also check if the mutation is inside a landmark or widget that might imply it's intended to be silent
                    // but for WCAG 4.1.3, most status messages need a live region.
                    let ln = 0;
                    if (significant.target.outerHTML && pageSource) ln = HeuristicUtils.identifyLineNumber(pageSource, significant.target.outerHTML);

                    issues.push({
                        code: 'silent-update',
                        message: 'Dynamic content update detected without ARIA live region or status announcement.',
                        type: 'error',
                        context: `<${significant.target.tagName.toLowerCase()}>|||Interaction on ${action.target.tagName} triggered visual change on ${significant.target.tagName} with no live region.|||${JSON.stringify({ ...significant.target.rect, trigger: action.target.selector, target: significant.target.selector })}`,
                        selector: significant.target.selector,
                        wcag: 'wcag413,wcag22a',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                }
            }
        });
        return issues;
    }

    static checkStateIntegrity(logs, stepNum, pageSource = '') {
        const issues = [];
        const clicks = logs.filter(l => l.type === 'click');

        clicks.forEach(click => {
            const t = click.target;
            const hasState = t.ariaExpanded !== null || t.ariaPressed !== null || t.ariaSelected !== null;

            if (hasState) {
                const subsequentMutations = logs.filter(l =>
                    l.timestamp >= click.timestamp &&
                    l.timestamp < (click.timestamp + 1000)
                );

                const visualChanges = subsequentMutations.filter(l => l.type === 'mutation-visual').length > 0;
                const stateChanges = subsequentMutations.filter(l => l.type === 'mutation-state').length > 0;

                let ln = 0;
                if (t.outerHTML && pageSource) ln = HeuristicUtils.identifyLineNumber(pageSource, t.outerHTML);

                if (stateChanges && !visualChanges) {
                    issues.push({
                        code: 'state-mismatch-ghost',
                        message: 'State changed (ARIA) but no visual update occurred.',
                        type: 'error',
                        context: `<${t.tagName.toLowerCase()}>|||Control toggled ARIA state but no content changed.|||${JSON.stringify({ ...t.rect, tagName: t.tagName, selector: t.selector })}`,
                        selector: t.selector,
                        wcag: 'wcag412,wcag22a',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                } else if (!stateChanges && !visualChanges) {
                    issues.push({
                        code: 'state-mismatch-broken',
                        message: 'Interactive control failed to trigger any response (Broken?).',
                        type: 'error',
                        context: `<${t.tagName.toLowerCase()}>|||Clicked ${t.tagName} (ARIA-enabled) but nothing happened.|||${JSON.stringify({ ...t.rect, tagName: t.tagName, selector: t.selector })}`,
                        selector: t.selector,
                        wcag: 'wcag412,wcag22a',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                }
            }
        });
        return issues;
    }

    static checkKeyboardTrap(historyObjects, stepNum, pageSource = '', logger) {
        const history = historyObjects.map(h => h.target ? h.target.selector : '');
        if (history.length < 4) return [];

        const issues = [];
        const detectCycle = (arr) => {
            const len = arr.length;
            if (len < 3) return { found: false };

            // Check for cycles ending at any point in the history
            for (let end = len; end >= 3; end--) {
                const maxCycleLen = Math.floor(end / 2);
                // Search for cycles of length 1 to 5
                for (let cycleLen = 1; cycleLen <= Math.min(maxCycleLen, 5); cycleLen++) {
                    const lastChunk = arr.slice(end - cycleLen, end);
                    const prevChunk = arr.slice(end - (2 * cycleLen), end - cycleLen);

                    if (lastChunk.every(val => val !== '') && JSON.stringify(lastChunk) === JSON.stringify(prevChunk)) {
                        // For cycleLen 1, we require at least 3 occurrences (A -> A -> A) to be sure it's a trap
                        if (cycleLen === 1) {
                            if (end >= 3 && JSON.stringify(lastChunk) === JSON.stringify(arr.slice(end - 3, end - 2))) {
                                return { found: true, cycle: lastChunk, index: end - 1 };
                            }
                        } else {
                            return { found: true, cycle: lastChunk, index: end - 1 };
                        }
                    }
                }
            }
            return { found: false };
        };

        const result = detectCycle(history);
        if (result.found) {
            const cycleString = result.cycle.join(' -> ');
            let ln = 0;
            const stuckObj = historyObjects[result.index];
            if (stuckObj && stuckObj.target && stuckObj.target.outerHTML && pageSource) {
                ln = HeuristicUtils.identifyLineNumber(pageSource, stuckObj.target.outerHTML);
            }

            issues.push({
                code: 'keyboard-trap',
                message: 'Keyboard Trap detected: Focus is cycling between a limited set of elements.',
                type: 'error',
                context: `<${stuckObj?.target?.tagName?.toLowerCase() || 'element'}>|||Focus stuck in loop: ${cycleString}|||${JSON.stringify({ ...stuckObj?.target?.rect, cycle: result.cycle })}`,
                selector: result.cycle[0],
                wcag: 'wcag212,wcag22a',
                lineNumber: ln,
                source_type: 'heuristic'
            });
        }
        return issues;
    }

    static checkLayoutShift(logs, stepNum, pageSource = '') {
        const issues = [];
        const shifts = logs.filter(l => l.type === 'layout-shift');

        shifts.forEach(shift => {
            const score = shift.details ? shift.details.score : 0;
            const hadInput = shift.details ? shift.details.hadRecentInput : false;
            const contextStr = shift.details ? shift.details.context : '';

            if (!hadInput && score > 0.005) {
                let ln = 0;
                if (shift.target && shift.target.outerHTML && pageSource) ln = HeuristicUtils.identifyLineNumber(pageSource, shift.target.outerHTML);

                issues.push({
                    code: 'layout-shift',
                    message: 'Unexpected Layout Shift detected',
                    type: score > 0.1 ? 'error' : 'warning',
                    context: `<${shift.target?.tagName?.toLowerCase() || 'body'}>|||${contextStr || 'Content'} shifted unexpectedly (CLS: ${score.toFixed(3)}).|||${JSON.stringify({ ...shift.target?.rect, cls_score: score, context: contextStr })}`,
                    selector: shift.target && shift.target.selector ? shift.target.selector : 'body',
                    wcag: 'visual-stability',
                    lineNumber: ln,
                    source_type: 'heuristic'
                });
            }
        });

        return issues;
    }

    static checkVanishingContent(logs, history, stepNum, pageSource = '') {
        const issues = [];
        const removals = logs.filter(l =>
            l.type === 'mutation-removal' ||
            (l.type === 'mutation-visual' && l.target && l.target.visible === false)
        );

        removals.forEach(rem => {
            const tagName = rem.target.tagName;
            const selector = rem.target.selector;

            if (['SCRIPT', 'STYLE', 'META', 'LINK', 'HEAD', 'NOSCRIPT'].includes(tagName)) return;
            if (selector.toLowerCase().includes('cookie') || selector.toLowerCase().includes('silktide')) return;

            const isCarousel = selector.toLowerCase().includes('carousel') ||
                selector.toLowerCase().includes('slide') ||
                selector.toLowerCase().includes('slick') ||
                rem.target.role === 'presentation' ||
                rem.target.role === 'none';
            if (isCarousel) return;

            // NEW: Exclude loading/progress indicators
            const isTransient = selector.toLowerCase().includes('loading') || 
                               selector.toLowerCase().includes('spinner') || 
                               rem.target.role === 'progressbar' ||
                               rem.target.role === 'status' && !rem.target.text;
            if (isTransient) return;

            const appearances = logs.filter(l =>
                l.type === 'mutation-visual' &&
                l.target && l.target.visible === true &&
                l.target.selector === selector &&
                l.timestamp < rem.timestamp &&
                (rem.timestamp - l.timestamp) < 15000
            );

            if (appearances.length > 0) {
                const firstAppearance = appearances[0];
                const userActed = logs.some(l =>
                    ['click', 'type', 'keydown'].includes(l.type) &&
                    l.timestamp > (firstAppearance.timestamp + 200) &&
                    l.timestamp < rem.timestamp
                );

                if (!userActed) {
                    const duration = rem.timestamp - firstAppearance.timestamp;
                    if (duration < 5000) {
                        let ln = 0;
                        if (firstAppearance.target.outerHTML && pageSource) ln = HeuristicUtils.identifyLineNumber(pageSource, firstAppearance.target.outerHTML);

                        issues.push({
                            code: 'vanishing-content',
                            message: 'Content appeared and vanished automatically within seconds (Time Limit).',
                            type: 'error',
                            context: `<${tagName.toLowerCase()}>|||${tagName} alert disappeared automatically after ${Math.round(duration)}ms.|||${JSON.stringify({ ...firstAppearance.target.rect, duration_ms: Math.round(duration), selector: selector })}`,
                            selector: selector,
                            wcag: 'wcag221,wcag22a',
                            lineNumber: ln,
                            source_type: 'heuristic'
                        });
                    }
                }
            }
        });

        return issues;
    }

    static async checkMotionActuation(page, stepNum) {
        return page.evaluate((stepNum) => {
            const results = [];
            console.log('[Heuristic] Checking Motion Actuation...');

            // 1. Check for legacy listeners
            const hasLegacy = !!(window.ontouchstart || document.body.ontouchstart);
            if (hasLegacy) {
                console.log('[Heuristic] Legacy touch listener found');
                results.push({
                    code: 'motion-actuation',
                    message: 'Legacy touch listeners detected. Ensure alternative input methods exist.',
                    type: 'warning',
                    context: `[Step ${stepNum}: Motion] ontouchstart listener found on window/body.`,
                    selector: 'body',
                    wcag: 'wcag254,wcag22a',
                    lineNumber: 0,
                    source_type: 'heuristic'
                });
            }

            // 2. Scan scripts for motion events
            const scripts = Array.from(document.getElementsByTagName('script'));
            const hasMotionScript = scripts.some(s => {
                const content = (s.textContent || s.innerHTML || '').toLowerCase();
                const src = (s.getAttribute('src') || '').toLowerCase();
                const isMotion = content.includes('devicemotion') ||
                    content.includes('deviceorientation') ||
                    src.includes('shake');

                if (isMotion) {
                    console.log(`[Heuristic] Found motion-based script: src="${src}", snippet="${content.substring(0, 50).trim()}"`);
                }
                return isMotion;
            });

            if (hasMotionScript) {
                // Check if there's a visible alternative (e.g. a button that mentions 'shake' or 'simulate')
                const interactors = Array.from(document.querySelectorAll('button, a, input[type="button"]'));
                console.log(`[Heuristic] Checking ${interactors.length} interactors for alternatives...`);
                const hasAlternative = interactors.some(el => {
                    const text = (el.innerText || el.value || el.textContent || '').toLowerCase();
                    const isVisible = el.offsetWidth > 0 && el.offsetHeight > 0;
                    const isAlternative = isVisible && (text.includes('shake') || text.includes('motion') || text.includes('simulate'));
                    if (isAlternative) console.log(`[Heuristic] Found visible alternative: ${text}`);
                    return isAlternative;
                });

                if (!hasAlternative) {
                    console.log('[Heuristic] No visible alternative found. Triggering error.');
                    results.push({
                        code: 'motion-actuation',
                        message: 'Motion-triggered functionality detected (devicemotion) without a visible alternative control.',
                        type: 'error',
                        context: `[Step ${stepNum}: Motion] Page uses devicemotion listeners but provides no visible UI alternative (WCAG 2.5.4).`,
                        selector: 'window',
                        wcag: 'wcag254',
                        lineNumber: 0,
                        source_type: 'heuristic'
                    });
                }
            }

            return results;
        }, stepNum);
    }

    static analyzeLogs(logs, history = [], stepNum = 0, pageSource = '', logger = null) {
        const issues = [];
        issues.push(...this.checkKeyboardTrap(history, stepNum, pageSource, logger));
        issues.push(...this.checkLayoutShift(logs, stepNum, pageSource));
        issues.push(...this.checkFocusManagement(logs, stepNum, pageSource));
        issues.push(...this.checkFormValidation(logs, stepNum, pageSource));
        issues.push(...this.checkSilentUpdates(logs, stepNum, pageSource));
        issues.push(...this.checkStateIntegrity(logs, stepNum, pageSource));
        issues.push(...this.checkVanishingContent(logs, history, stepNum, pageSource));
        return issues;
    }

    static async analyzeLogsAsync(page, logs, history = [], stepNum = 0, pageSource = '', logger = null) {
        const issues = this.analyzeLogs(logs, history, stepNum, pageSource, logger);
        issues.push(...await this.checkUnstoppableMotion(page, logs, stepNum, logger));
        issues.push(...await this.checkMotionActuation(page, stepNum));
        return issues;
    }
}

module.exports = InteractionHeuristics;
