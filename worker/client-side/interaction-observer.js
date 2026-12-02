/**
 * @file interaction-observer.js
 * @description Client-side script injected into Puppyeteer pages to observe and log DOM mutations, focus changes, and user interactions.
 * @author Site Audit
 * @addtogroup Worker_Heuristics
 */
(function () {
    // Shared buffer for interactions captured before Puppeteer bridge is ready
    if (!window.interactionBuffer) {
        window.interactionBuffer = [];
    }
    if (window.__interactionObserverInstalled) return;
    window.__interactionObserverInstalled = true;
    console.log('[Observer] Interaction Observer IIFE started');

    window.__interactionLogs = [];

    function getSelector(el) {
        if (!el || el.nodeType !== 1) return '';

        function getBasicSelector(node) {
            let s = node.tagName.toLowerCase();
            if (node.id) {
                s += '#' + node.id;
            } else if (node.className && typeof node.className === 'string' && node.className.trim()) {
                s += '.' + node.className.trim().split(/\s+/).join('.');
            }
            // Add nth-of-type if not unique among siblings of same tag
            const parent = node.parentNode;
            if (parent && parent.children) {
                const siblings = Array.from(parent.children).filter(c => c.tagName === node.tagName);
                if (siblings.length > 1) {
                    const index = siblings.indexOf(node) + 1;
                    s += `:nth-of-type(${index})`;
                }
            }
            return s;
        }

        const path = [];
        let curr = el;
        while (curr && curr.tagName && curr.tagName.toLowerCase() !== 'html' && path.length < 3) {
            path.unshift(getBasicSelector(curr));
            if (curr.id) break; // ID is unique enough
            curr = curr.parentNode;
        }
        return path.join(' > ');
    }

    function isVisible(el) {
        if (!el) return false;
        const style = window.getComputedStyle(el);
        if (style.display === 'none') return false;
        if (style.visibility === 'hidden') return false;
        if (style.opacity === '0') return false;
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }

    function logEvent(type, target, extraData) {
        const rect = target.getBoundingClientRect ? target.getBoundingClientRect() : { left: 0, top: 0, width: 0, height: 0 };
        const eventData = {
            timestamp: Date.now(),
            type: type,
            target: {
                tagName: target.tagName,
                id: target.id || '',
                selector: getSelector(target),
                text: target.innerText ? target.innerText.substring(0, 30).trim() : '',
                // Capture validation state
                ariaInvalid: target.getAttribute('aria-invalid'),
                ariaDescribedBy: target.getAttribute('aria-describedby'),
                ariaErrorMessage: target.getAttribute('aria-errormessage'),
                required: target.hasAttribute('required') || target.getAttribute('aria-required') === 'true',
                // Capture interactive state
                ariaExpanded: target.getAttribute('aria-expanded'),
                ariaPressed: target.getAttribute('aria-pressed'),
                ariaSelected: target.getAttribute('aria-selected'),
                ariaHidden: target.getAttribute('aria-hidden'),
                tabindex: target.getAttribute('tabindex'), // Capture tabindex for focus order
                // Standardized Bounding Box (Axe-compatible)
                rect: { 
                    x: rect.left + window.scrollX, 
                    y: rect.top + window.scrollY, 
                    width: rect.width, 
                    height: rect.height,
                    docW: document.documentElement.scrollWidth,
                    docH: document.documentElement.scrollHeight
                },
                visible: isVisible(target), // Capture visibility state
                outerHTML: target.outerHTML // Capture source for line number lookup
            },
            details: extraData || {}
        };
        window.__interactionLogs.push(eventData);

        // SYNC: Call Puppeteer-exposed function if available
        if (typeof window.logInteraction === 'function') {
            window.logInteraction(eventData);
        } else {
            // Buffer if not yet exposed
            if (window.interactionBuffer) {
                window.interactionBuffer.push(eventData);
            }
        }

        console.log(`[Observer] Logged ${type} on ${target.tagName} (Buffer size: ${window.interactionBuffer ? window.interactionBuffer.length : 'N/A'})`); // Debug log

        // Proactive flush if bridge becomes ready later
        flushBuffer();
    }

    function flushBuffer() {
        if (typeof window.logInteraction === 'function' && window.interactionBuffer && window.interactionBuffer.length > 0) {
            console.log(`[Observer] Flushing ${window.interactionBuffer.length} items from buffer`);
            const toFlush = [...window.interactionBuffer];
            window.interactionBuffer = [];
            toFlush.forEach(item => window.logInteraction(item));
        }
    }

    // Periodically check for bridge availability (in case exposeFunction is delayed)
    const flushInterval = setInterval(flushBuffer, 500);

    // Try to flush on navigation
    window.addEventListener('beforeunload', flushBuffer);

    window.addEventListener('focusin', (e) => {
        try {
            const target = e.target;
            if (!target) return;

            console.log(`[Observer] focusin triggered on ${target.tagName} (${target.className})`);

            // Filter out system UI (Cookie banners etc)
            const systemUISelector = '#stcm-wrapper, #stcm-banner, #stcm-modal, #stcm-icon, #stcm-backdrop, #silktide-wrapper, #silktide-modal, #silktide-cookie-icon, #CybotCookiebotDialog, #CybotCookiebotDialogBodyUnderlay, .silktide-banner, .cookie-banner, [aria-label*="cookie"], #cookie-consent, [id*="stcm"], [class*="stcm"]';
            const isSystemUI = target.closest && target.closest(systemUISelector);

            if (isSystemUI) {
                console.log('[Observer] focus is on system UI element');
                // Keep it for now to see what's happening
            }

            logEvent('focus', target);
        } catch (err) {
            console.error('[Observer] Error in focusin listener:', err);
        }
    }, true);

    // LIVE REGION MONITOR
    const liveSelectors = '[aria-live], [role="alert"], [role="status"], [role="log"]';

    function checkLiveRegion(node) {
        if (node.nodeType !== 1) return; // Element only

        // Direct match?
        if (node.matches(liveSelectors)) {
            // If content changed or new node added
            logEvent('live-region', node);
            return;
        }

        // Child of live region?
        const parent = node.closest(liveSelectors);
        if (parent) {
            logEvent('live-region', parent);
        }
    }

    const observer = new MutationObserver((mutations) => {
        const significantMutations = [];

        mutations.forEach(m => {
            // Check for Live Regions (Existing Logic)
            if (m.type === 'childList') {
                m.addedNodes.forEach(n => {
                    if (n.nodeType === 1) {
                        // Check if this IS a live region or contains one
                        checkLiveRegion(n);
                        const nested = n.querySelectorAll(liveSelectors);
                        nested.forEach(c => logEvent('live-region', c));

                        // NEW: Recursive Filter: Ignore mutations within known cookie banner subtrees
                        // We use the same selector as scanner.js + strict IDs
                        if (n.closest && n.closest('#stcm-wrapper, #stcm-banner, #stcm-modal, #stcm-icon, #stcm-backdrop, #silktide-wrapper, #silktide-modal, #silktide-cookie-icon, #CybotCookiebotDialog, #CybotCookiebotDialogBodyUnderlay, .silktide-banner, .cookie-banner, [aria-label*="cookie"], #cookie-consent, [id*="silktide"], [class*="silktide"], [id*="stcm"], [class*="stcm"]')) {
                            return;
                        }

                        // NEW: Log generic mutation for silent update detection
                        // We filter for "Content" changes (Nodes added)
                        if (!['SCRIPT', 'STYLE', 'LINK', 'META'].includes(n.tagName)) {
                            // Mark this as a CONTENT mutation (potential silent update)
                            n._mutationType = 'mutation-visual';
                            significantMutations.push(n);
                        }
                    } else if (n.nodeType === 3 && n.textContent.trim()) { // Text node added
                        checkLiveRegion(n.parentElement);
                        n.parentElement._mutationType = 'mutation-visual';
                        significantMutations.push(n.parentElement);
                    }
                });

                // NEW: Handle Removed Nodes (For Vanishing Toast Detection)
                m.removedNodes.forEach(n => {
                    if (n.nodeType === 1 && !['SCRIPT', 'STYLE', 'LINK', 'META'].includes(n.tagName)) {
                        // We can't log it directly as "target" in the same way because it's gone from DOM,
                        // but we can log a special event. 
                        // Note: getSelector(n) might still work if it's an Element object, just detached.
                        logEvent('mutation-removal', n);
                        // Recursive Filter: Ignore mutations within known cookie banner subtrees
                        const isSystemUI = m.target.closest && m.target.closest('#stcm-wrapper, #stcm-banner, #stcm-modal, #stcm-icon, #stcm-backdrop, #silktide-wrapper, #silktide-modal, #silktide-cookie-icon, #CybotCookiebotDialog, #CybotCookiebotDialogBodyUnderlay, .silktide-banner, .cookie-banner, [aria-label*="cookie"], #cookie-consent, [id*="silktide"], [class*="silktide"], [id*="stcm"], [class*="stcm"]');
                        if (isSystemUI) return;

                    }
                });
            } else if (m.type === 'characterData') { // Text changed
                // Recursive Filter: Ignore mutations within known cookie banner subtrees
                if (m.target.parentElement && m.target.parentElement.closest && m.target.parentElement.closest('#stcm-wrapper, #stcm-banner, #stcm-modal, #stcm-icon, #stcm-backdrop, #silktide-wrapper, #silktide-modal, #silktide-cookie-icon, #CybotCookiebotDialog, #CybotCookiebotDialogBodyUnderlay, .silktide-banner, .cookie-banner, [aria-label*="cookie"], #cookie-consent, [id*="silktide"], [class*="silktide"], [id*="stcm"], [class*="stcm"]')) {
                    return;
                }

                checkLiveRegion(m.target.parentElement);
                m.target.parentElement._mutationType = 'mutation-visual';
                significantMutations.push(m.target.parentElement);
            } else if (m.type === 'attributes') {
                // Recursive Filter: Ignore mutations within known cookie banner subtrees
                if (m.target.closest && m.target.closest('#stcm-wrapper, #stcm-banner, #stcm-modal, #stcm-icon, #stcm-backdrop, #silktide-wrapper, #silktide-modal, #silktide-cookie-icon, #CybotCookiebotDialog, #CybotCookiebotDialogBodyUnderlay, .silktide-banner, .cookie-banner, [aria-label*="cookie"], #cookie-consent, [id*="silktide"], [class*="silktide"], [id*="stcm"], [class*="stcm"]')) {
                    return;
                }

                if (['class', 'style', 'hidden'].includes(m.attributeName)) {
                    // Visual Attribute Change
                    m.target._mutationType = 'mutation-visual';
                    significantMutations.push(m.target);
                } else if (['aria-expanded', 'aria-pressed', 'aria-selected', 'aria-checked'].includes(m.attributeName)) {
                    // State Attribute Change
                    m.target._mutationType = 'mutation-state';
                    significantMutations.push(m.target);
                }
            }
        });

        // Throttle and Log Significant Mutations
        const uniqueTargets = new Set();
        significantMutations.forEach(t => {
            // Final Safety Check
            if (t && t.closest && t.closest('#stcm-wrapper, #stcm-banner, #stcm-modal, #stcm-icon, #stcm-backdrop, #silktide-wrapper, #silktide-modal, #silktide-cookie-icon, #CybotCookiebotDialog, #CybotCookiebotDialogBodyUnderlay, .silktide-banner, .cookie-banner, [aria-label*="cookie"], #cookie-consent, [id*="silktide"], [class*="silktide"], [id*="stcm"], [class*="stcm"]')) {
                return;
            }

            if (t) {
                if (!uniqueTargets.has(t)) {
                    uniqueTargets.add(t);
                    // Use the specific type assigned above
                    const mType = t._mutationType || 'mutation-visual';
                    logEvent(mType, t);
                }
            }
        });
    });

    const startObserver = () => {
        const targetNode = document.body || document.documentElement;
        if (targetNode) {
            observer.observe(targetNode, {
                childList: true,
                subtree: true,
                characterData: true,
                attributes: true,
                attributeFilter: ['class', 'style', 'hidden', 'aria-expanded', 'aria-pressed', 'aria-selected', 'aria-checked']
            });
            console.log("[Observer] MutationObserver started on " + targetNode.tagName);

            // INITIAL FOCUS/STATE CAPTURE
            if (document.activeElement && document.activeElement !== document.body && document.activeElement !== document.documentElement) {
                console.log(`[Observer] Initial focus detected on ${document.activeElement.tagName}`);
                logEvent('focus', document.activeElement);
            }
        } else {
            console.error("[Observer] Observer failed: No target node (body/html) found.");
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', startObserver);
    } else {
        startObserver();
    }

    // ARIA INTEGRITY MONITOR
    // isVisible moved to top scope

    // FORM SUBMISSION MONITOR
    window.addEventListener('submit', (e) => {
        const form = e.target;

        // We use capture=true, so we see this BEFORE the page's validation scripts run.
        // We must check defaultPrevented asynchronously to see if it GETS blocked by the page.
        setTimeout(() => {
            const isBlocked = e.defaultPrevented;

            logEvent('form-submission', form);

            if (isBlocked) {
                logEvent('form-submission-blocked', form);

                // Track where focus goes after blocking (to check for error summaries)
                setTimeout(() => {
                    const active = document.activeElement;
                    if (active) {
                        logEvent('focus-after-block', active);
                    }
                }, 100);
            }
        }, 0);
    }, true);

    // BUTTON CLICK MONITOR
    // BUTTON CLICK MONITOR
    window.addEventListener('click', (e) => {
        // Normalize: If we clicked deep inside a button/link, blame the control
        const control = e.target.closest('button, a[href], [role="button"], input[type="submit"]');
        const target = control || e.target;

        // Log every click so scanner knows an action occurred
        logEvent('click', target);
        console.log('[Observer] Click detected on ' + target.tagName);

        if (control && (control.type === 'submit' || control.tagName === 'BUTTON' || control.getAttribute('role') === 'button')) {
            logEvent('action-trigger', control);
        }
    }, true);

    // LAYOUT SHIFT MONITOR
    if (typeof PerformanceObserver === 'function') {
        try {
            const clsObserver = new PerformanceObserver((entryList) => {
                for (const entry of entryList.getEntries()) {
                    // Log all shifts that are not strictly recent input (within 500ms)
                    // ACTUALLY: For accessibility/usability validation, we might want ALL shifts 
                    // that occur AFTER our programmatic wait, but PerformanceObserver buffers everything.
                    // We'll filter in the scanner.

                    let targetNode = document.body;
                    let context = "";
                    if (entry.sources && entry.sources.length > 0) {
                        const src = entry.sources[0];
                        if (src.node) targetNode = src.node;
                        context = `Shifted by ${src.node ? src.node.tagName : 'Unknown'}`;
                    }

                    logEvent('layout-shift', targetNode, {
                        score: entry.value,
                        hadRecentInput: entry.hadRecentInput,
                        context: context
                    });
                }
            });
            clsObserver.observe({ type: 'layout-shift', buffered: true });
        } catch (e) {
            console.warn("[Observer] Layout Shift not supported:", e);
        }
    }

    console.log("Interaction Observer Installed (Focus + Live Regions + CLS)");
})();
