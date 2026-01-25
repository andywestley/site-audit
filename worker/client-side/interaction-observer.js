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
        window.__interactionLogs.push({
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
                required: target.hasAttribute('required') || target.getAttribute('aria-required') === 'true'
            }
        });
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
        mutations.forEach(m => {
            if (m.type === 'childList') {
                m.addedNodes.forEach(n => {
                    if (n.nodeType === 1) {
                        checkLiveRegion(n);
                        // Also check descendants if it's a large tree addition?
                        // For now, simple check.
                        const nested = n.querySelectorAll(liveSelectors);
                        nested.forEach(c => logEvent('live-region', c));
                    } else if (n.nodeType === 3) { // Text node added
                        checkLiveRegion(n.parentElement);
                    }
                });
            } else if (m.type === 'characterData') { // Text changed
                checkLiveRegion(m.target.parentElement);
            }
        });
    });

    observer.observe(document.body, {
        childList: true,
        subtree: true,
        characterData: true
    });

    // ARIA INTEGRITY MONITOR
    function isVisible(el) {
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }

    // FORM SUBMISSION MONITOR
    window.addEventListener('submit', (e) => {
        const isBlocked = e.defaultPrevented;
        const form = e.target;

        logEvent('form-submission', form); // General log

        if (isBlocked) {
            logEvent('form-submission-blocked', form);

            // Check focus after short delay to see where it moved
            setTimeout(() => {
                const active = document.activeElement;
                if (active) {
                    logEvent('focus-after-block', active);
                }
            }, 100);
        }
    }, true);

    // BUTTON CLICK MONITOR (To detect attempts even if submit doesn't fire standardly)
    window.addEventListener('click', (e) => {
        const btn = e.target.closest('button, input[type="submit"]');
        if (btn && (btn.type === 'submit' || btn.tagName === 'BUTTON')) {
            // Just log potential trigger, helpful for correlating
            logEvent('action-trigger', btn);
        }

        // ... existing ARIA logic ...
        const trigger = e.target.closest('[aria-expanded]');
        if (!trigger) return;

        const controlsId = trigger.getAttribute('aria-controls');
        if (!controlsId) return;

        const targetEl = document.getElementById(controlsId); // Handle single ID for now
        if (!targetEl) return;

        const wasExpanded = trigger.getAttribute('aria-expanded') === 'true';
        const wasVisible = isVisible(targetEl);

        // Wait for potential JS updates (React/Vue/Vanilla might verify on next tick or after animation)
        setTimeout(() => {
            const isExpanded = trigger.getAttribute('aria-expanded') === 'true';
            const isVisibleNow = isVisible(targetEl);

            let status = 'pass';
            let message = '';

            // CASE 1: Expanded went False -> True
            if (!wasExpanded && isExpanded) {
                if (!isVisibleNow) {
                    status = 'fail';
                    message = 'aria-expanded turned TRUE, but controlled element remains hidden.';
                } else if (!wasVisible && isVisibleNow) {
                    status = 'pass';
                    message = 'Verified: Content revealed.';
                }
            }
            // CASE 2: Expanded went True -> False
            else if (wasExpanded && !isExpanded) {
                if (isVisibleNow) {
                    // It might be animating out, so this is a soft fail/warning
                    status = 'warning';
                    message = 'aria-expanded turned FALSE, but controlled element is still visible (possible animation?).';
                }
            }

            if (status !== 'pass' || message.startsWith('Verified')) {
                window.__interactionLogs.push({
                    timestamp: Date.now(),
                    type: 'integrity-check',
                    status: status,
                    message: message,
                    target: {
                        tagName: trigger.tagName,
                        id: trigger.id || '',
                        selector: getSelector(trigger),
                        text: `Controls #${controlsId}`
                    },
                    details: {
                        trigger: getSelector(trigger),
                        controlled: getSelector(targetEl),
                        expanded: isExpanded,
                        visible: isVisibleNow
                    }
                });
            }

        }, 500); // 500ms delay to allow render

    }, true);

    console.log("Interaction Observer Installed (Focus + Live Regions)");
})();
