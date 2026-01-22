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
                text: target.innerText ? target.innerText.substring(0, 30).trim() : ''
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

    console.log("Interaction Observer Installed (Focus + Live Regions)");
})();
