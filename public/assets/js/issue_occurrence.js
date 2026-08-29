window.showLoader = function(type, index) {
    const loader = document.getElementById('loader-' + type + '-' + index);
    if (loader) loader.classList.remove('d-none');
};

window.hideLoader = function(type, index) {
    const loader = document.getElementById('loader-' + type + '-' + index);
    if (loader) loader.classList.add('d-none');
};

window.loadIframe = function(index, urlEncoded, selectorEncoded, code) {
    const iframe = document.getElementById('iframe-' + index);
    if (iframe && iframe.src === 'about:blank') {
        showLoader('visual', index);
        iframe.src = '/view_in_context.php?url=' + urlEncoded + '&selector=' + selectorEncoded + '&code=' + code;
    }
};

window.loadSource = function(index, urlEncoded, lineNumber, snippetEncoded) {
    const iframe = document.getElementById('iframe-source-' + index);
    if (iframe && iframe.src === 'about:blank') {
        showLoader('source', index);
        iframe.src = '/view_in_context.php?mode=source&url=' + urlEncoded + '&line=' + lineNumber + '&snippet=' + snippetEncoded;
    }
};

window.copyAgentPrompt = function(btn) {
    try {
        const data = JSON.parse(btn.dataset.prompt);
        let promptText = `I am working on fixing accessibility issues on a webpage. Please help me fix the following issue:\n\n`;
        promptText += `URL: ${data.url}\n`;
        promptText += `Issue: ${data.issue}\n`;
        if (data.selector && data.selector !== 'N/A') {
            promptText += `Element Selector: ${data.selector}\n`;
        }
        if (data.context && data.context !== 'N/A') {
            promptText += `Context/Source:\n${data.context}\n\n`;
        }
        if (data.remediation && data.remediation !== 'N/A') {
            let cleanRemediation = data.remediation.replace(/<[^>]*>?/gm, '');
            promptText += `Suggested Remediation:\n${cleanRemediation}\n`;
        }
        
        document.getElementById('agentPromptTextarea').value = promptText;
        
        const modal = new bootstrap.Modal(document.getElementById('agentPromptModal'));
        modal.show();
    } catch (e) {
        console.error('Failed to parse prompt data', e);
        alert('Could not generate prompt data.');
    }
};

window.executeCopyPrompt = function() {
    const textarea = document.getElementById('agentPromptTextarea');
    textarea.select();
    textarea.setSelectionRange(0, 99999); 
    
    try {
        document.execCommand('copy');
        const btn = document.querySelector('#agentPromptModal .btn-primary');
        const originalHtml = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check2"></i> Copied!';
        btn.classList.replace('btn-primary', 'btn-success');
        setTimeout(() => {
            btn.innerHTML = originalHtml;
            btn.classList.replace('btn-success', 'btn-primary');
        }, 2000);
    } catch (err) {
        console.error('Failed to copy text: ', err);
        alert('Failed to copy to clipboard.');
    }
};

window.copyLiveInspectorScript = function(btn) {
    const sel = btn.dataset.selector;
    if (!sel || sel === 'N/A') {
        alert('No CSS selector available for this issue.');
        return;
    }
    const script = `(() => { const el = document.querySelector(${JSON.stringify(sel)}); if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); el.style.outline = '4px solid #dc3545'; el.style.outlineOffset = '3px'; el.style.boxShadow = '0 0 25px rgba(220,53,69,0.85)'; console.log('%c[Site Audit] Found target element:', 'color:#dc3545;font-weight:bold;', el); } else { console.warn('[Site Audit] Element not found for selector:', ${JSON.stringify(sel)}); } })();`;
    
    const onCopied = () => {
        const orig = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check2 text-success me-1"></i> Copied!';
        setTimeout(() => { btn.innerHTML = orig; }, 2000);
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(script).then(onCopied).catch(() => {
            fallbackCopy(script, onCopied);
        });
    } else {
        fallbackCopy(script, onCopied);
    }
};

function fallbackCopy(text, cb) {
    const temp = document.createElement('textarea');
    temp.value = text;
    document.body.appendChild(temp);
    temp.select();
    try {
        document.execCommand('copy');
        if (cb) cb();
    } catch (e) {
        alert('Could not copy to clipboard.');
    }
    document.body.removeChild(temp);
}

function allowWord(btn) {
    if (!btn) return;
    const siteId = btn.dataset.siteId;
    const word = btn.dataset.word;
    const scope = btn.dataset.scope || 'all';
    if (!siteId || !word) return;

    const scopeLabel = scope === 'all' ? 'site-wide' : `for ${scope}`;
    if (!confirm(`Add "${word}" to this site's allowed terms (${scopeLabel})?\n\nMatching violations will be automatically removed across the entire site.`)) {
        return;
    }

    const orig = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span> Allowing term...';

    const params = new URLSearchParams();
    params.append('site_id', siteId);
    params.append('word', word);
    params.append('scope', scope);

    fetch('/api/allowlist_word.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: params.toString()
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            btn.innerHTML = '<i class="bi bi-check2 text-success me-1"></i> Term Allowed!';
            btn.classList.add('text-success');

            const normalizedWord = word.toLowerCase().trim();
            const matchingCards = [];

            // Find all matching cards on current page
            document.querySelectorAll('.js-instance-card').forEach(card => {
                const cardWord = (card.dataset.flaggedWord || '').toLowerCase().trim();
                const cardAllowBtn = card.querySelector('[data-allowlist-btn], [data-whitelist-btn]');
                const btnWord = cardAllowBtn ? (cardAllowBtn.dataset.word || '').toLowerCase().trim() : '';

                if (cardWord === normalizedWord || btnWord === normalizedWord || (cardWord && cardWord.includes(normalizedWord))) {
                    matchingCards.push(card);
                }
            });

            // If no matching cards by attribute, at least remove current card
            const currentCard = btn.closest('.js-instance-card');
            if (matchingCards.length === 0 && currentCard) {
                matchingCards.push(currentCard);
            }

            // Animate and remove matching cards & sidebar navigation items
            matchingCards.forEach(card => {
                const cardId = card.id;
                const navItem = document.querySelector(`.js-instance-nav[href="#${cardId}"]`);

                card.style.transition = 'all 0.45s ease';
                card.style.opacity = '0';
                card.style.transform = 'translateY(-15px)';

                if (navItem) {
                    navItem.style.transition = 'all 0.45s ease';
                    navItem.style.opacity = '0';
                    setTimeout(() => navItem.remove(), 450);
                }

                setTimeout(() => {
                    card.remove();
                    updateCountersAndState();
                }, 450);
            });

            // Show Toast feedback
            const toastMsg = `✨ "${word}" added to allowed terms. ${data.deleted_count || matchingCards.length} matching issue(s) removed site-wide.`;
            if (typeof window.showToast !== 'undefined') {
                window.showToast(toastMsg, 'success');
            } else {
                showFloatingToast(toastMsg);
            }
        } else {
            alert('Error: ' + (data.error || 'Failed to allow term.'));
            btn.disabled = false;
            btn.innerHTML = orig;
        }
    })
    .catch(err => {
        alert('Network error while attempting to allow term.');
        btn.disabled = false;
        btn.innerHTML = orig;
    });
}

window.allowWord = allowWord;
window.whitelistWord = allowWord; // backward-compatibility

// Delegated click handler for allowlist buttons
document.addEventListener('click', function(e) {
    const btn = e.target.closest('[data-allowlist-btn], [data-whitelist-btn]');
    if (btn) {
        e.preventDefault();
        allowWord(btn);
    }
});

function updateCountersAndState() {
    const remainingCards = document.querySelectorAll('.js-instance-card');
    const remainingCount = remainingCards.length;

    const totalCountEl = document.getElementById('js-total-count');
    const distinctCountEl = document.getElementById('js-distinct-count');
    if (totalCountEl) totalCountEl.textContent = remainingCount;
    if (distinctCountEl) distinctCountEl.textContent = remainingCount;

    if (remainingCount === 0) {
        const resolvedContainer = document.getElementById('js-all-resolved-container');
        if (resolvedContainer) {
            resolvedContainer.classList.remove('d-none');
            resolvedContainer.style.opacity = '0';
            resolvedContainer.style.transition = 'all 0.4s ease';
            setTimeout(() => { resolvedContainer.style.opacity = '1'; }, 50);
        }
    }
}

function showFloatingToast(msg) {
    const toast = document.createElement('div');
    toast.className = 'alert alert-success shadow-lg position-fixed bottom-0 end-0 m-3 py-2 px-3';
    toast.style.zIndex = '99999';
    toast.style.maxWidth = '400px';
    toast.innerHTML = `<i class="bi bi-check-circle-fill me-2"></i> ${msg}`;
    document.body.appendChild(toast);
    setTimeout(() => {
        toast.style.transition = 'all 0.5s ease';
        toast.style.opacity = '0';
        setTimeout(() => toast.remove(), 500);
    }, 4000);
}
