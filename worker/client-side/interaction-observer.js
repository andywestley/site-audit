(function () {
    if (window.__interactionObserverInstalled) return;
    window.__interactionObserverInstalled = true;

    window.__interactionLogs = [];

    function getSelector(el) {
        if (!el || el.nodeType !== 1) return '';
        let str = el.tagName.toLowerCase();
        if (el.id) str += '#' + el.id;
        else if (el.className && typeof el.className === 'string' && el.className.trim()) {
            str += '.' + el.className.trim().split(/\s+/).join('.');
        }
        return str;
    }

    function logEvent(type, target) {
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
                ariaHidden: target.getAttribute('aria-hidden')
            }
        };
        window.__interactionLogs.push(eventData);
        console.log(`[Observer] Logged ${type} on ${target.tagName}`); // Debug log
    }

    window.addEventListener('focusin', (e) => {
        logEvent('focus', e.target);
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
            } else if (m.type === 'characterData') { // Text changed
                checkLiveRegion(m.target.parentElement);
                m.target.parentElement._mutationType = 'mutation-visual';
                significantMutations.push(m.target.parentElement);
            } else if (m.type === 'attributes') {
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
            if (t && isVisible(t)) {
                if (!uniqueTargets.has(t)) {
                    uniqueTargets.add(t);
                    // Use the specific type assigned above
                    const mType = t._mutationType || 'mutation-visual';
                    logEvent(mType, t);
                }
            }
        });
    });

    const targetNode = document.documentElement || document.body;
    if (targetNode) {
        observer.observe(targetNode, {
            childList: true,
            subtree: true,
            characterData: true,
            attributes: true,
            attributeFilter: ['class', 'style', 'hidden', 'aria-expanded', 'aria-pressed', 'aria-selected', 'aria-checked']
        });
        console.log("Observer started on " + targetNode.tagName);
    } else {
        console.error("Observer failed: No target node (body/html) found.");
    }

    // ARIA INTEGRITY MONITOR
    function isVisible(el) {
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }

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
    window.addEventListener('click', (e) => {
        // Log every click so scanner knows an action occurred
        logEvent('click', e.target);
        console.log('[Observer] Click detected on ' + e.target.tagName);

        const btn = e.target.closest('button, input[type="submit"]');
        if (btn && (btn.type === 'submit' || btn.tagName === 'BUTTON')) {
            logEvent('action-trigger', btn);
        }

        // Monitor for ARIA state changes on click
        // Monitor for ARIA state changes on click (Removed broken legacy logic)
        // If needed, we can re-implement check for aria-expanded toggles here.
    }, true);

    console.log("Interaction Observer Installed (Focus + Live Regions)");
})();
