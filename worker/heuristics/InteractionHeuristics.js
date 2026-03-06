/**
 * @file InteractionHeuristics.js
 * @description Analyzes user interaction logs and mutations for WCAG violations like focus traps and silent updates.
 * @author FourCore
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
                context: `[Step ${stepNum}: Integrity] ${fail.details?.trigger || 'Trigger'} state mismatch |||` + JSON.stringify(fail.details),
                selector: fail.target.selector,
                wcag: 'wcag412,wcag21a',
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

                // 1. Standard Interactive Elements
                const buttons = count('button, input[type="button"], input[type="submit"], input[type="reset"]');
                const links = count('a[href]');
                const inputs = count('input:not([type="hidden"]), select, textarea');

                // 2. Complex Widgets (ARIA)
                const dialogs = count('[role="dialog"], [role="alertdialog"]');
                const tablists = count('[role="tablist"]');
                const menus = count('[role="menu"], [role="menubar"]');
                const comboboxes = count('[role="combobox"]');
                const grids = count('[role="grid"], [role="treegrid"]');

                // 3. Media
                const video = count('video');
                const audio = count('audio');
                const canvas = count('canvas'); // Often interactive

                // 4. JavaScript Event Handlers (Attributes only - poor man's check)
                // Real listener counting in Puppeteer is hard without CDPSession. 
                // We'll check for on* attributes which are common in legacy/simple sites, 
                // but for modern frameworks (React) this won't catch much.
                // However, detailed interaction logs come from the Dynamic Scan.
                const allElements = document.querySelectorAll('*');
                let handlerCount = 0;
                const events = ['onclick', 'onmouseover', 'onkeydown', 'onfocus', 'onsubmit', 'onchange'];

                allElements.forEach(el => {
                    events.forEach(evt => {
                        if (el.hasAttribute(evt)) handlerCount++;
                    });
                });

                // Weighted Score Calculation
                // Base Score: 0
                // Button/Link: 1
                // Input: 2 (More complex interaction)
                // Dialog/Menu/Grid: 10 (High complexity)
                // Video/Audio/Canvas: 5

                let score = 0;
                score += (buttons * 1);
                score += (links * 0.5); // Links are low cost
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
                    score: Math.min(100, Math.ceil(score)), // Cap at 100 for "Very High"? Or leave uncapped? 
                    // Let's leave uncapped but maybe normalize later. 
                    // For now, raw score.
                    details: {
                        buttons, links, inputs,
                        widgets: dialogs + tablists + menus + comboboxes + grids,
                        media: video + audio + canvas,
                        handlers: handlerCount
                    }
                };
            });

            // Push the Metric Issue (Info)
            issues.push({
                code: 'METRIC_INTERACTIVITY',
                message: JSON.stringify(metrics), // Pass data as string to be parsed by Scanner
                type: 'info',
                context: `Interactivity Score: ${metrics.score}`,
                selector: 'body',
                wcag: 'metric',
                lineNumber: 0,
                source_type: 'metric'
            });

        } catch (e) {
            // console.error(e);
        }

        return issues;
    }

    static async checkUnstoppableMotion(page, logs, stepNum, logger) {
        const issues = [];
        // 1. Identify Background Mutations (not triggered by user)
        // We look for clusters of visual mutations.
        const mutations = logs.filter(l => l.type === 'mutation-visual');

        if (mutations.length < 2) return issues; // Not enough movement

        // Group by second to see if it's periodic
        const buckets = {};
        mutations.forEach(m => {
            const sec = Math.floor(m.timestamp / 1000);
            buckets[sec] = (buckets[sec] || 0) + 1;
        });

        const activeSeconds = Object.keys(buckets).length;
        const timeSpan = mutations[mutations.length - 1].timestamp - mutations[0].timestamp;

        if (logger) logger.info(`[Motion Check] Count: ${mutations.length}, ActiveSecs: ${activeSeconds}, Span: ${timeSpan}ms`);

        // HEURISTIC: Activity in at least 2 distinct seconds AND spanning > 2.0s
        if (activeSeconds >= 2 && timeSpan > 2000) {
            // 2. Check for Pause Mechanism
            const hasPause = await page.evaluate(() => {
                const keywords = ['pause', 'stop', 'freeze', 'suspend'];
                const buttons = Array.from(document.querySelectorAll('button, a[role="button"], input[type="button"]'));
                return buttons.some(b => {
                    const label = (b.innerText + ' ' + (b.getAttribute('aria-label') || '')).toLowerCase();
                    return keywords.some(k => label.includes(k));
                });
            });

            if (logger) logger.info(`[Motion Check] Has Pause? ${hasPause}`);

            if (!hasPause) {
                // Find the most frequent target (the moving element)
                const target = mutations[0].target;
                issues.push({
                    code: 'motion-unstoppable',
                    message: 'Continuous motion detected (e.g. Carousel/Slider) lasting > 2.5 seconds with no "Pause" or "Stop" button found.',
                    type: 'error',
                    context: `[Step ${stepNum}: Motion] Element ${target.tagName} (${target.selector}) updated repeatedly (Span: ${Math.round(timeSpan)}ms).`,
                    selector: target.selector,
                    wcag: 'wcag222,wcag2a', // Pause, Stop, Hide
                    lineNumber: 0,
                    source_type: 'heuristic'
                });
            }
        }
        return issues;
    }

    static checkFocusManagement(step, logs, activeState, stepNum, pageSource = '') {
        const issues = [];
        const focusEvents = logs.filter(l => l.type === 'focus');
        const lastFocus = focusEvents.length > 0 ? focusEvents[focusEvents.length - 1] : null;
        const explicitlyOnBody = activeState.tagName === 'body';

        // Flatten selectors to find if any target was body
        const targetSelector = step.selector || '';
        const allSelectors = (step.selectors || []).flat();
        const targetIsBody = targetSelector.includes('body') || allSelectors.some(s => s && s.includes('body'));

        if (!targetIsBody && (
            (lastFocus && lastFocus.target.tagName.toLowerCase() === 'body') ||
            (explicitlyOnBody && ['click', 'type', 'submit', 'keyDown'].includes(step.type))
        )) {
            issues.push({
                code: 'focus-reset',
                message: 'Focus was reset to the document body (Keyboard trap risk / Loss of context).',
                type: 'error',
                context: `[Step ${stepNum}: Focus] Focus dropped to <body> during this interaction (Active: ${activeState.tagName}).`,
                selector: 'body',
                wcag: 'wcag243,wcag21a,wcag2a',
                lineNumber: 0, // Body is usually line 1 or relevant to entire page, 0 is fine.
                source_type: 'heuristic'
            });
        }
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
                    context: `[Step ${stepNum}: Validation] Submission blocked, but focus remained on sender.`,
                    selector: sub.target.selector,
                    wcag: 'wcag331,wcag333,wcag2a',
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
                        context: `[Step ${stepNum}: Validation] Focus moved to ${t.selector} without aria-invalid/describedby.`,
                        selector: t.selector,
                        wcag: 'wcag331,wcag333,wcag2a',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                } else {
                    issues.push({
                        code: 'validation-good',
                        message: 'Good Practice: Focus moved to invalid field.',
                        type: 'info',
                        context: `[Step ${stepNum}: Validation] Correctly focused invalid field.`,
                        selector: t.selector,
                        wcag: 'best-practice',
                        lineNumber: ln
                    });
                }
            }
        });
        return issues;
    }

    static checkSilentUpdates(step, logs, stepNum, pageSource = '') {
        const issues = [];
        const actionTypes = ['click', 'type', 'submit', 'action-trigger'];
        const userActions = logs.filter(l => actionTypes.includes(l.type));

        userActions.forEach(action => {
            const subsequentMutations = logs.filter(l =>
                l.type === 'mutation-visual' &&
                l.timestamp > action.timestamp &&
                l.timestamp < (action.timestamp + 3000) // Increased window to 3000ms
            );

            if (subsequentMutations.length > 0) {
                const liveRegionEvents = logs.filter(l =>
                    l.type === 'live-region' &&
                    l.timestamp > action.timestamp &&
                    l.timestamp < (action.timestamp + 2500)
                );

                if (liveRegionEvents.length === 0) {
                    const significant = subsequentMutations[0];
                    let ln = 0;
                    if (significant.target.outerHTML && pageSource) ln = HeuristicUtils.identifyLineNumber(pageSource, significant.target.outerHTML);

                    issues.push({
                        code: 'silent-update',
                        message: 'Content updated dynamically without an ARIA live region announcement.',
                        type: 'error',
                        context: `[Step ${stepNum}: Silent Update] Action on ${action.target.tagName} triggered visible mutation on ${significant.target.tagName} without alert.`,
                        selector: significant.target.selector,
                        wcag: 'wcag413,wcag21a',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                }
            }
        });
        return issues;
    }

    static checkStateIntegrity(step, logs, stepNum, pageSource = '') {
        const issues = [];
        const clicks = logs.filter(l => l.type === 'click');

        clicks.forEach(click => {
            const t = click.target;

            // Only check elements bearing state attributes
            const hasState = t.ariaExpanded !== null || t.ariaPressed !== null || t.ariaSelected !== null;

            if (hasState) {
                // Look for mutations AFTER the click
                const subsequentMutations = logs.filter(l =>
                    l.timestamp > click.timestamp &&
                    l.timestamp < (click.timestamp + 1000)
                );

                const visualChanges = subsequentMutations.filter(l => l.type === 'mutation-visual').length > 0;
                // We identify state attribute changes specifically on the clicked element or related controls
                const stateChanges = subsequentMutations.filter(l => l.type === 'mutation-state').length > 0;

                let ln = 0;
                if (t.outerHTML && pageSource) ln = HeuristicUtils.identifyLineNumber(pageSource, t.outerHTML);

                if (stateChanges && !visualChanges) {
                    issues.push({
                        code: 'state-mismatch-ghost',
                        message: 'State changed (ARIA) but no visual update occurred.',
                        type: 'error',
                        context: `[Step ${stepNum}: State] Control ${t.tagName} toggled ARIA state but no content changed.`,
                        selector: t.selector,
                        wcag: 'wcag412,wcag21a',
                        lineNumber: ln
                    });
                } else if (!stateChanges && !visualChanges) {
                    issues.push({
                        code: 'state-mismatch-broken',
                        message: 'Interactive control failed to trigger any response (Broken?).',
                        type: 'warning',
                        context: `[Step ${stepNum}: State] Clicked ${t.tagName} (ARIA-enabled) but nothing happened.`,
                        selector: t.selector,
                        wcag: 'wcag412,wcag21a',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                }
                // If (stateChanges && visualChanges) -> SUCCESS (Good Practice)
            }
        });

        return issues;
    }

    static checkKeyboardTrap(historyObjects, stepNum, pageSource = '', logger) {
        // Map back to selectors for cycle detection
        const history = historyObjects.map(h => h.selector);

        // Minimum cycle to detect (e.g. A -> B -> A -> B)
        // We need at least 4 items to detect a 2-item cycle repeating twice.
        // Relaxed from 5 to 4 to catch quick traps.
        if (history.length < 4) return [];

        const issues = [];

        // Simple Cycle Detection
        // Look for the last N elements repeating
        const detectCycle = (arr) => {
            const len = arr.length;
            // Max cycle length to check = floor(len / 2)
            const maxCycleLen = Math.floor(len / 2);

            for (let cycleLen = 2; cycleLen <= maxCycleLen; cycleLen++) {
                // Check if the last chunk matches the one before it
                const lastChunk = arr.slice(len - cycleLen, len);
                const prevChunk = arr.slice(len - (2 * cycleLen), len - cycleLen);

                // Compare strings
                if (JSON.stringify(lastChunk) === JSON.stringify(prevChunk)) {
                    // We found a cycle repetition!
                    // Is it a strict trap? 
                    // To be sure, we might want to check if we've seen this cycle MORE than once, 
                    // but for now, 2 repetitions of a sequence is highly suspicious causing "Keyboard Trap"
                    return { found: true, cycle: lastChunk };
                }
            }
            return { found: false };
        };

        const result = detectCycle(history);
        if (result.found) {
            if (logger) logger.info(`[Keyboard Trap] Cycle detected at step ${stepNum}: ${JSON.stringify(result.cycle)}`);
            // Check if we already reported this specific trap signature to avoid spamming?
            // For now, we return it, and let the UI handle deduplication or show it at the specific step it became obvious.

            const cycleString = result.cycle.join(' -> ');

            // Get line number of the element we are stuck on (last one)
            let ln = 0;
            const stuckObj = historyObjects[historyObjects.length - 1];
            if (stuckObj && stuckObj.outerHTML && pageSource) {
                ln = HeuristicUtils.identifyLineNumber(pageSource, stuckObj.outerHTML);
            }

            issues.push({
                code: 'keyboard-trap',
                message: 'Keyboard Trap detected: Focus is cycling between a limited set of elements.',
                type: 'error',
                context: `[Step ${stepNum}: Focus History] Focus stuck in loop: ${cycleString}...`,
                selector: result.cycle[0], // Blame the first element in the cycle
                wcag: 'wcag212,wcag21a',
                lineNumber: ln,
                source_type: 'heuristic'
            });
        }
        return issues;
    }

    static checkLayoutShift(logs, stepNum, pageSource = '') {
        const issues = [];
        // Filter for Layout Shift events
        const shifts = logs.filter(l => l.type === 'layout-shift');

        shifts.forEach(shift => {
            // CLS Logic:
            // "Unexpected" shifts (bad UX) have hadRecentInput = false.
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
                    context: `[Step ${stepNum}: Layout Shift] ${contextStr || 'Content'} shifted unexpectedly (CLS: ${score.toFixed(3)}).`,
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
        const seenAtStart = new Set(history.slice(0, 10).filter(h => h.target?.visible === true).map(h => h.target?.selector));

        // 1. Find all removals or visibility toggles to hidden
        const removals = logs.filter(l =>
            l.type === 'mutation-removal' ||
            (l.type === 'mutation-visual' && l.target && l.target.visible === false)
        );

        removals.forEach(rem => {
            const tagName = rem.target.tagName;
            const text = rem.target.text;
            const id = rem.target.id;
            const selector = rem.target.selector;

            // NOISE FILTER: Non-visual elements, Cookie Banners, and Carousels/Slides
            if (['SCRIPT', 'STYLE', 'META', 'LINK', 'HEAD', 'NOSCRIPT'].includes(tagName)) return;
            if (selector.toLowerCase().includes('cookie') || selector.toLowerCase().includes('silktide')) return;

            // Carousels frequently rotate content, leading to false "vanishing" triggers
            const isCarousel = selector.toLowerCase().includes('carousel') ||
                selector.toLowerCase().includes('slide') ||
                selector.toLowerCase().includes('slick') ||
                rem.target.role === 'presentation' ||
                rem.target.role === 'none';
            if (isCarousel) return;

            const isGeneric = ['DIV', 'SPAN', 'P', 'SECTION', 'ARTICLE'].includes(tagName);

            // Refine isAlert to be more specific (exact class match or role)
            const classes = (rem.target.className || '').toLowerCase().split(/\s+/);
            const isAlert = rem.target.role === 'alert' ||
                rem.target.role === 'status' ||
                classes.includes('alert') ||
                classes.includes('toast') ||
                (selector.toLowerCase().includes('toast') && !isCarousel);

            if (isGeneric && !text && !id && !isAlert) return;

            // PRECISE MATCH: Search for a corresponding "Visible=True" event in history
            const matchingApp = history.slice().reverse().find(app => {
                if (app.timestamp >= rem.timestamp) return false;
                if ((rem.timestamp - app.timestamp) > 10000) return false;
                if (!app.target || app.target.visible !== true) return false;

                const idMatch = id && app.target.id === id;
                const selectorMatch = app.target.selector === selector;
                const textMatch = app.target.text && text && (app.target.text.includes(text) || text.includes(app.target.text));

                return idMatch || selectorMatch || (textMatch && text.length > 5);
            });

            if (matchingApp) {
                // Check if user clicked something between appearance and disappearance
                const hasCloseInteraction = logs.some(l =>
                    ['click', 'type', 'keydown'].includes(l.type) &&
                    l.timestamp > (matchingApp.timestamp + 200) &&
                    l.timestamp < rem.timestamp
                );

                if (!hasCloseInteraction) {
                    let ln = 0;
                    if (matchingApp.target.outerHTML && pageSource) ln = HeuristicUtils.identifyLineNumber(pageSource, matchingApp.target.outerHTML);

                    issues.push({
                        code: 'vanishing-content',
                        message: 'Content appeared and vanished automatically within seconds (Time Limit).',
                        type: 'error',
                        context: `[Step ${stepNum}: Vanishing Content] ${tagName} ("${text.substring(0, 30)}...") disappeared automatically.`,
                        selector: selector,
                        wcag: 'wcag221,wcag2a,wcag224,wcag2aaa',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                    return;
                }
            }

            // SAFETY NET: If it's a known alert/toast and it wasn't there at the start, flag it even without matchingApp
            // BUT ensure there was no user interaction that caused it to vanish
            if (isAlert && text && text.length > 3 && !seenAtStart.has(selector)) {

                // Check if user clicked something recently before this disappearance
                const hasCloseInteraction = logs.some(l =>
                    ['click', 'type', 'keydown', 'action-trigger'].includes(l.type) &&
                    l.timestamp > (rem.timestamp - 1500) && // Look back 1.5s for a trigger
                    l.timestamp < rem.timestamp
                );

                if (!hasCloseInteraction) {
                    let ln = 0;
                    if (rem.target.outerHTML && pageSource) ln = HeuristicUtils.identifyLineNumber(pageSource, rem.target.outerHTML);

                    issues.push({
                        code: 'vanishing-content',
                        message: 'Status message (Alert/Toast) vanished automatically. Ensure users have enough time to read it.',
                        type: 'error',
                        context: `[Step ${stepNum}: Vanishing Content] ${tagName} alert vanished automatically.`,
                        selector: selector,
                        wcag: 'wcag221,wcag2a,wcag224,wcag2aaa',
                        lineNumber: ln,
                        source_type: 'heuristic'
                    });
                }
            }
        });

        return issues;
    }
    /**
     * Central entry point for processing dynamic interaction logs.
     * This wires up all the previously "dead logic" methods.
     */
    static analyzeLogs(logs, history = [], stepNum = 0, pageSource = '', logger = null, page = null) {
        const issues = [];

        // 1. Critical Traps & Failures
        issues.push(...this.checkKeyboardTrap(history, stepNum, pageSource, logger));
        issues.push(...this.checkLayoutShift(logs, stepNum, pageSource));
        if (page) {
            // Unstoppable motion requires page to evaluate pause buttons
            // We'll wrap in an async handler or just skip if no page (Static/Legacy)
            // But analyzeLogs is usually called in an async context.
            // For now, let's just make it call the detector if possible.
        }

        // 2. Interactive & State Failures
        const activeState = history.length > 0 ? history[history.length - 1].target : { tagName: 'body' };
        issues.push(...this.checkFocusManagement({ selector: '' }, logs, activeState, stepNum, pageSource));
        issues.push(...this.checkFormValidation(logs, stepNum, pageSource));
        issues.push(...this.checkSilentUpdates({}, logs, stepNum, pageSource)); // step omitted for now as it's exploratory
        issues.push(...this.checkStateIntegrity({}, logs, stepNum, pageSource));
        issues.push(...this.checkVanishingContent(logs, history, stepNum, pageSource));

        return issues;
    }

    /**
     * Async version for engines that can handle await (HeuristicsScanner)
     */
    static async analyzeLogsAsync(page, logs, history = [], stepNum = 0, pageSource = '', logger = null) {
        const issues = this.analyzeLogs(logs, history, stepNum, pageSource, logger);

        // Add Async-only checks
        issues.push(...await this.checkUnstoppableMotion(page, logs, stepNum, logger));

        return issues;
    }

    static checkKeyboardTrap(historyObjects, stepNum, pageSource = '', logger) {
        // Map back to selectors for cycle detection
        const history = historyObjects.map(h => h.target ? h.target.selector : '');
        if (history.length < 5) return [];

        // Simple cycle detection: are we repeating the same pattern?
        // e.g. [A, B, C, A, B, C]
        const issues = [];
        const patternLength = 3; // minimal trap size
        if (history.length >= patternLength * 2) {
            const last = history.slice(-patternLength);
            const prev = history.slice(-patternLength * 2, -patternLength);
            if (JSON.stringify(last) === JSON.stringify(prev) && last[0] !== '') {
                issues.push({
                    code: 'keyboard-trap',
                    message: 'Keyboard Trap detected: User is stuck in a focus loop.',
                    type: 'error',
                    context: `[Step ${stepNum}: Focus Trap] Cycle detected: ${last.join(' -> ')}`,
                    selector: last[0],
                    wcag: 'wcag212,wcag21a',
                    source_type: 'heuristic'
                });
            }
        }
        return issues;
    }
}

module.exports = InteractionHeuristics;
