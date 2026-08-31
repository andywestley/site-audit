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

// --- MANUAL CONTRAST VERIFICATION TOOL LOGIC ---
function hexToRgb(hex) {
    hex = hex.replace(/^#/, '');
    if (hex.length === 3) {
        hex = hex.split('').map(c => c + c).join('');
    }
    const num = parseInt(hex, 16);
    return {
        r: (num >> 16) & 255,
        g: (num >> 8) & 255,
        b: num & 255
    };
}

function getRelativeLuminance(rgb) {
    const a = [rgb.r, rgb.g, rgb.b].map(v => {
        v /= 255;
        return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
    });
    return a[0] * 0.2126 + a[1] * 0.7152 + a[2] * 0.0722;
}

function calculateContrastRatio(fgHex, bgHex) {
    try {
        const lum1 = getRelativeLuminance(hexToRgb(fgHex));
        const lum2 = getRelativeLuminance(hexToRgb(bgHex));
        const brightest = Math.max(lum1, lum2);
        const darkest = Math.min(lum1, lum2);
        return (brightest + 0.05) / (darkest + 0.05);
    } catch (e) {
        return 1.0;
    }
}

function normalizeHex(val) {
    val = val.trim();
    if (!val.startsWith('#')) val = '#' + val;
    return /^#[0-9a-fA-F]{3,6}$/.test(val) ? val : null;
}

function initImageContrastTools() {
    document.querySelectorAll('.js-image-contrast-card').forEach(card => {
        const fgPicker = card.querySelector('.js-contrast-fg-picker');
        const fgText = card.querySelector('.js-contrast-fg-text');
        const bgPicker = card.querySelector('.js-contrast-bg-picker');
        const bgText = card.querySelector('.js-contrast-bg-text');
        const ratioDisplay = card.querySelector('.js-contrast-ratio-display');
        const badgeNormal = card.querySelector('.js-badge-normal');
        const badgeLarge = card.querySelector('.js-badge-large');
        const previewBox = card.querySelector('.js-contrast-preview-box');
        const eyedropperBtn = card.querySelector('.js-contrast-eyedropper');
        const btnPass = card.querySelector('.js-btn-contrast-pass');
        const btnFail = card.querySelector('.js-btn-contrast-fail');

        if (window.EyeDropper && eyedropperBtn) {
            eyedropperBtn.style.display = '';
            eyedropperBtn.onclick = async () => {
                try {
                    const eyeDropper = new EyeDropper();
                    const result = await eyeDropper.open();
                    if (result && result.sRGBHex) {
                        bgPicker.value = result.sRGBHex;
                        bgText.value = result.sRGBHex;
                        updateContrast();
                    }
                } catch (e) { /* User canceled eyedropper */ }
            };
        }

        const updateContrast = () => {
            let fg = normalizeHex(fgText.value) || '#ffffff';
            let bg = normalizeHex(bgText.value) || '#121212';

            const ratio = calculateContrastRatio(fg, bg);
            const ratioFormatted = ratio.toFixed(2) + ':1';

            if (ratioDisplay) {
                ratioDisplay.textContent = ratioFormatted;
                ratioDisplay.className = 'fs-4 fw-bold js-contrast-ratio-display ' + (ratio >= 4.5 ? 'text-success' : (ratio >= 3.0 ? 'text-warning' : 'text-danger'));
            }

            if (badgeNormal) {
                if (ratio >= 4.5) {
                    badgeNormal.className = 'badge bg-success-subtle text-success border border-success-subtle js-badge-normal';
                    badgeNormal.textContent = 'Normal Text (4.5:1): PASS';
                } else {
                    badgeNormal.className = 'badge bg-danger-subtle text-danger border border-danger-subtle js-badge-normal';
                    badgeNormal.textContent = 'Normal Text (4.5:1): FAIL';
                }
            }

            if (badgeLarge) {
                if (ratio >= 3.0) {
                    badgeLarge.className = 'badge bg-success-subtle text-success border border-success-subtle js-badge-large';
                    badgeLarge.textContent = 'Large Text (3.0:1): PASS';
                } else {
                    badgeLarge.className = 'badge bg-danger-subtle text-danger border border-danger-subtle js-badge-large';
                    badgeLarge.textContent = 'Large Text (3.0:1): FAIL';
                }
            }

            if (previewBox) {
                previewBox.style.backgroundColor = bg;
                previewBox.style.color = fg;
            }
        };

        // Sync pickers and inputs
        if (fgPicker && fgText) {
            fgPicker.addEventListener('input', () => { fgText.value = fgPicker.value; updateContrast(); });
            fgText.addEventListener('input', () => {
                const norm = normalizeHex(fgText.value);
                if (norm && norm.length === 7) fgPicker.value = norm;
                updateContrast();
            });
        }

        if (bgPicker && bgText) {
            bgPicker.addEventListener('input', () => { bgText.value = bgPicker.value; updateContrast(); });
            bgText.addEventListener('input', () => {
                const norm = normalizeHex(bgText.value);
                if (norm && norm.length === 7) bgPicker.value = norm;
                updateContrast();
            });
        }

        updateContrast();

        // 1-Click Verify & Whitelist
        if (btnPass) {
            btnPass.onclick = () => {
                const fg = normalizeHex(fgText.value) || '#ffffff';
                const bg = normalizeHex(bgText.value) || '#121212';
                const ratio = calculateContrastRatio(fg, bg).toFixed(2);

                const siteId = card.dataset.siteId;
                const pageId = card.dataset.pageId;
                const hash = card.dataset.hash;
                const code = card.dataset.code;
                const url = card.dataset.url;
                const selector = card.dataset.selector || '';

                const justification = `Manual contrast verified over image: Foreground ${fg} on Background ${bg} provides a ${ratio}:1 contrast ratio meeting WCAG 1.4.3.`;

                const origHtml = btnPass.innerHTML;
                btnPass.disabled = true;
                btnPass.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Verifying...';

                const params = new URLSearchParams();
                params.append('action', 'add');
                params.append('site_id', siteId);
                params.append('page_id', pageId);
                params.append('hash', hash);
                params.append('scope', 'instance');
                params.append('issue_code', code);
                params.append('page_url', url);
                params.append('status', 'whitelisted');
                params.append('justification', justification);
                if (selector) params.append('css_selector', selector);

                fetch('/api/remediate.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: params.toString()
                })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        const instanceCard = card.closest('.js-instance-card');
                        if (instanceCard) {
                            instanceCard.style.transition = 'all 0.4s ease';
                            instanceCard.style.opacity = '0';
                            instanceCard.style.transform = 'translateY(-15px)';
                            setTimeout(() => {
                                instanceCard.remove();
                                updateCountersAndState();
                            }, 400);
                        }
                        showFloatingToast(`✨ Contrast verified (${ratio}:1). Occurrence approved as compliant.`);
                    } else {
                        alert('Error: ' + (data.error || 'Could not verify contrast.'));
                        btnPass.disabled = false;
                        btnPass.innerHTML = origHtml;
                    }
                })
                .catch(() => {
                    alert('Network error while verifying contrast.');
                    btnPass.disabled = false;
                    btnPass.innerHTML = origHtml;
                });
            };
        }

        // Confirm Insufficient Contrast
        if (btnFail) {
            btnFail.onclick = () => {
                const fg = normalizeHex(fgText.value) || '#ffffff';
                const bg = normalizeHex(bgText.value) || '#121212';
                const ratio = calculateContrastRatio(fg, bg).toFixed(2);

                const siteId = card.dataset.siteId;
                const pageId = card.dataset.pageId;
                const hash = card.dataset.hash;
                const code = card.dataset.code;
                const url = card.dataset.url;
                const selector = card.dataset.selector || '';

                if (typeof openRemediationModal === 'function') {
                    openRemediationModal(siteId, pageId, code, hash, url, 'instance', null, selector);
                } else {
                    alert(`Contrast verified as insufficient (${ratio}:1). Please add a background overlay or change text color.`);
                }
            };
        }
    });
}

document.addEventListener('DOMContentLoaded', initImageContrastTools);
if (document.readyState === 'complete' || document.readyState === 'interactive') {
    initImageContrastTools();
}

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

