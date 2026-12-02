const Logger = require('../../Logger');
const logger = new Logger();

class UxScanner {
    /**
     * Executes the UX & Usability Heuristic Engine Analysis.
     * Evaluates form friction, navigation wayfinding, user freedom/modals, and ethical UX patterns.
     * 
     * @param {import('puppeteer').Page} page
     * @param {Object} options
     * @returns {Promise<Array>}
     */
    static async run(page, options = {}) {
        if (options.scanLog) options.scanLog.push("Starting UX & Usability Heuristics Analysis...");
        logger.info("Running UX Scanner...");

        const issues = [];

        try {
            const pageIssues = await page.evaluate(() => {
                const results = [];

                const getSelector = (element) => {
                    if (!element || element === document.body) return 'body';
                    if (element.id) return `#${element.id}`;
                    let path = [];
                    let curr = element;
                    while (curr && curr.nodeType === Node.ELEMENT_NODE && curr !== document.body) {
                        let tag = curr.tagName.toLowerCase();
                        if (curr.id) {
                            tag += `#${curr.id}`;
                            path.unshift(tag);
                            break;
                        }
                        if (curr.className && typeof curr.className === 'string') {
                            const cleanClass = curr.className.trim().split(/\s+/).slice(0, 2).join('.');
                            if (cleanClass) tag += `.${cleanClass}`;
                        }
                        path.unshift(tag);
                        curr = curr.parentNode;
                    }
                    return path.join(' > ') || element.tagName.toLowerCase();
                };

                const getElementSnippet = (element, maxLen = 400) => {
                    if (!element) return '';
                    try {
                        const tag = element.tagName ? element.tagName.toLowerCase() : '';
                        if (tag === 'body' || tag === 'html') return `<${tag}>`;
                        const full = element.outerHTML || '';
                        if (full.length <= maxLen) return full;
                        
                        const openTagMatch = full.match(/^<[a-z0-9\-_]+(?:\s+[^>]*)?>/i);
                        const openTag = openTagMatch ? openTagMatch[0] : `<${tag}>`;
                        const closeTag = `</${tag}>`;
                        const inner = (element.innerText || element.textContent || '').trim().replace(/\s+/g, ' ');
                        const maxInner = Math.max(20, maxLen - openTag.length - closeTag.length - 10);
                        const excerpt = inner.length > maxInner ? inner.substring(0, maxInner) + '...' : inner;
                        return `${openTag}${excerpt}${closeTag}`;
                    } catch (e) {
                        return (element.outerHTML || '').substring(0, maxLen);
                    }
                };

                const addIssue = (code, type, message, element, wcagTag, metadata = {}) => {
                    let snippet = '';
                    let selector = '';
                    if (element) {
                        snippet = getElementSnippet(element);
                        selector = getSelector(element);
                    }

                    results.push({
                        code,
                        type: type || 'warning',
                        message,
                        snippet,
                        selector,
                        wcag: wcagTag || 'best-practice',
                        source_type: 'ux',
                        metadata
                    });
                };

                const currentUrl = window.location.href;
                const currentHost = window.location.hostname;
                const currentPath = window.location.pathname;

                // =========================================================================
                // PILLAR 1: FORM & INPUT FRICTION (Baymard Institute Standards)
                // =========================================================================

                // 1. Missing mobile keyboard optimization (inputmode)
                const numericKeywords = /phone|tel|mobile|zip|postal|postcode|credit|card|cvv|cvc|cardnumber|expir|quantity|qty|amount|price|pincode|otp|2fa|verification/i;
                document.querySelectorAll('input:not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="checkbox"]):not([type="radio"])').forEach(input => {
                    const type = (input.getAttribute('type') || 'text').toLowerCase();
                    const name = input.getAttribute('name') || '';
                    const id = input.getAttribute('id') || '';
                    const placeholder = input.getAttribute('placeholder') || '';
                    const inputmode = input.getAttribute('inputmode');

                    const isNumericCandidate = type === 'tel' || numericKeywords.test(name) || numericKeywords.test(id) || numericKeywords.test(placeholder);

                    if (isNumericCandidate && !inputmode) {
                        const targetMode = /phone|tel/i.test(name + id + type) ? 'tel' : 'numeric';
                        addIssue(
                            'ux-inputmode-missing',
                            'warning',
                            `Numeric/phone input is missing inputmode="${targetMode}" to optimize mobile soft keyboards.`,
                            input,
                            'best-practice',
                            { fieldName: name || id || placeholder, recommendedInputmode: targetMode }
                        );
                    }
                });

                // 2. Missing standard HTML5 autocomplete tokens
                const autocompleteMap = [
                    { regex: /^(?:e[-_]?mail|user[-_]?email)$/i, token: 'email' },
                    { regex: /^(?:tel|phone|mobile|telephone)$/i, token: 'tel' },
                    { regex: /^(?:fname|first[-_]?name|given[-_]?name)$/i, token: 'given-name' },
                    { regex: /^(?:lname|last[-_]?name|surname|family[-_]?name)$/i, token: 'family-name' },
                    { regex: /^(?:name|full[-_]?name)$/i, token: 'name' },
                    { regex: /^(?:street[-_]?address|address1|addr1|address)$/i, token: 'street-address' },
                    { regex: /^(?:city|town)$/i, token: 'address-level2' },
                    { regex: /^(?:zip|postal[-_]?code|postcode)$/i, token: 'postal-code' },
                    { regex: /^(?:country)$/i, token: 'country-name' }
                ];

                document.querySelectorAll('form input:not([type="hidden"]):not([type="password"]):not([type="submit"]):not([type="button"]):not([type="checkbox"]):not([type="radio"])').forEach(input => {
                    const name = (input.getAttribute('name') || '').trim();
                    const id = (input.getAttribute('id') || '').trim();
                    const autocomplete = input.getAttribute('autocomplete');

                    if (!autocomplete || autocomplete === 'off' || autocomplete === 'on') {
                        for (const rule of autocompleteMap) {
                            if (rule.regex.test(name) || rule.regex.test(id)) {
                                addIssue(
                                    'ux-autocomplete-missing',
                                    'warning',
                                    `Contact/checkout field is missing standard HTML5 autocomplete="${rule.token}" attribute.`,
                                    input,
                                    'best-practice',
                                    { field: name || id, recommendedAutocomplete: rule.token }
                                );
                                break;
                            }
                        }
                    }
                });

                // 3. Password input without visibility toggle
                document.querySelectorAll('input[type="password"]').forEach(pwdInput => {
                    const formOrContainer = pwdInput.closest('form') || pwdInput.parentElement;
                    let hasToggle = false;
                    if (formOrContainer) {
                        const buttons = formOrContainer.querySelectorAll('button, a, [role="button"], i, svg, span');
                        for (const btn of buttons) {
                            const aria = (btn.getAttribute('aria-label') || '').toLowerCase();
                            const title = (btn.getAttribute('title') || '').toLowerCase();
                            const className = (typeof btn.className === 'string' ? btn.className : '').toLowerCase();
                            if (/password|show|hide|reveal|toggle|eye|visibility/i.test(aria + title + className)) {
                                hasToggle = true;
                                break;
                            }
                        }
                    }

                    if (!hasToggle) {
                        addIssue(
                            'ux-password-toggle-missing',
                            'info',
                            'Password input lacks a show/hide password visibility toggle, increasing friction on mobile/complex passwords.',
                            pwdInput,
                            'best-practice',
                            { id: pwdInput.id || pwdInput.name || 'password' }
                        );
                    }
                });

                // 4. Paste blocked on input fields (Baymard #881 & OWASP ASVS v4.0)
                document.querySelectorAll('input:not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="checkbox"]):not([type="radio"]), textarea').forEach(input => {
                    if (input.disabled || input.readOnly) return;
                    if (input.closest('[role="code"], .monaco-editor, .CodeMirror')) return;

                    const onpasteAttr = (input.getAttribute('onpaste') || '').toLowerCase();
                    const hasInlineBlocking = onpasteAttr.includes('return false') || onpasteAttr.includes('preventdefault');
                    const hasAttrBlocking = input.getAttribute('data-disable-paste') === 'true';

                    let wasPrevented = false;
                    try {
                        const testEvent = new ClipboardEvent('paste', { bubbles: true, cancelable: true });
                        input.dispatchEvent(testEvent);
                        wasPrevented = testEvent.defaultPrevented;
                    } catch (e) {
                        // ClipboardEvent may throw or be restricted in certain security contexts
                    }

                    if (hasInlineBlocking || hasAttrBlocking || wasPrevented) {
                        const fieldName = (input.getAttribute('name') || input.getAttribute('id') || input.getAttribute('placeholder') || input.getAttribute('type') || 'input').trim();
                        addIssue(
                            'ux-paste-disabled',
                            'warning',
                            `Clipboard paste is disabled or blocked on input field (${fieldName}), preventing password manager autofill and increasing typo rates.`,
                            input,
                            'best-practice',
                            { fieldName, type: input.getAttribute('type') || 'text' }
                        );
                    }
                });

                // 5. Placeholder used as sole label (NN/g & W3C WAI)
                document.querySelectorAll('input:not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="checkbox"]):not([type="radio"]), textarea').forEach(input => {
                    if (input.disabled || input.readOnly) return;

                    const style = window.getComputedStyle(input);
                    if (style.display === 'none' || style.visibility === 'hidden') return;
                    if (input.offsetWidth === 0 && input.offsetHeight === 0 && !input.getClientRects().length) return;

                    const placeholder = (input.getAttribute('placeholder') || '').trim();
                    if (!placeholder) return;

                    // False-positive mitigation: search bar with adjacent submit button
                    const isSearchField = input.type === 'search' || /search/i.test((input.name || '') + (input.id || ''));
                    const parentFormOrBar = input.closest('form, .input-group, .search-box, .search-bar') || input.parentElement;
                    if (isSearchField && parentFormOrBar) {
                        const submitBtn = parentFormOrBar.querySelector('button[type="submit"], input[type="submit"], button.btn-search, [aria-label*="search" i]');
                        if (submitBtn) return;
                    }

                    // Check accessible label associations
                    const hasEnclosingLabel = input.closest('label') !== null;
                    const id = (input.getAttribute('id') || '').trim();
                    let hasExplicitLabel = false;
                    if (id) {
                        try {
                            hasExplicitLabel = document.querySelector(`label[for="${CSS.escape(id)}"]`) !== null;
                        } catch (e) {
                            hasExplicitLabel = false;
                        }
                    }
                    const hasAriaLabel = Boolean(input.getAttribute('aria-label')?.trim());
                    const hasAriaLabelledby = Boolean(input.getAttribute('aria-labelledby')?.trim());
                    const hasFloatingLabel = input.closest('.form-floating')?.querySelector('label') !== null;

                    if (!hasEnclosingLabel && !hasExplicitLabel && !hasAriaLabel && !hasAriaLabelledby && !hasFloatingLabel) {
                        const fieldName = (input.getAttribute('name') || id || placeholder).trim();
                        addIssue(
                            'ux-placeholder-as-label',
                            'warning',
                            `Input relies solely on placeholder="${placeholder}" without a persistent visible label, aria-label, or floating label wrapper.`,
                            input,
                            'best-practice',
                            { placeholder, fieldName }
                        );
                    }
                });

                // =========================================================================
                // PILLAR 2: NAVIGATION & WAYFINDING
                // =========================================================================

                // 4. Primary navigation lacks active state indication
                const allNavs = document.querySelectorAll('nav, [role="navigation"], header nav, .navbar');
                allNavs.forEach(navContainer => {
                    const navLinks = Array.from(navContainer.querySelectorAll('a[href]:not([href^="#"]):not([href^="javascript:"])'));
                    if (navLinks.length >= 3) {
                        let hasActiveIndicator = false;
                        for (const a of navLinks) {
                            const ariaCurrent = a.getAttribute('aria-current');
                            const cls = (typeof a.className === 'string' ? a.className : '').toLowerCase();
                            const parentCls = (a.parentElement && typeof a.parentElement.className === 'string' ? a.parentElement.className : '').toLowerCase();
                            if (ariaCurrent === 'page' || ariaCurrent === 'true' || cls.includes('active') || cls.includes('current') || parentCls.includes('active') || parentCls.includes('current')) {
                                hasActiveIndicator = true;
                                break;
                            }
                        }

                        if (!hasActiveIndicator) {
                            addIssue(
                                'ux-active-nav-missing',
                                'warning',
                                'Navigation menu does not visibly or semantically indicate the currently active page/section (e.g. aria-current="page" or .active class).',
                                navContainer,
                                'best-practice',
                                { linkCount: navLinks.length, path: currentPath }
                            );
                        }
                    }
                });

                // 5. Long page without sticky navigation or "Back to Top" escape
                const scrollHeight = document.documentElement ? document.documentElement.scrollHeight : document.body.scrollHeight;
                if (scrollHeight > 2000) {
                    let hasScrollEscape = false;

                    // Check for sticky / fixed header or navigation
                    const headers = document.querySelectorAll('header, nav, .navbar, .sticky-top, .fixed-top, [style*="position: fixed"], [style*="position: sticky"], [style*="position:fixed"], [style*="position:sticky"]');
                    for (const h of headers) {
                        const style = window.getComputedStyle(h);
                        if (style.position === 'fixed' || style.position === 'sticky') {
                            hasScrollEscape = true;
                            break;
                        }
                    }

                    // Check for genuine Back to Top link or floating button (exclude generic dropdown toggles with href="#")
                    if (!hasScrollEscape) {
                        const topTriggers = document.querySelectorAll('a[href="#top"], a[href="#header"], a[href="#main"], a[href="#page"], .back-to-top, .scroll-top, #back-to-top, #scroll-to-top, [aria-label*="back to top" i], [title*="back to top" i]');
                        if (topTriggers.length > 0) {
                            hasScrollEscape = true;
                        } else {
                            // Check text content on buttons/anchors
                            for (const el of document.querySelectorAll('a, button, [role="button"]')) {
                                const text = (el.innerText || el.textContent || '').trim();
                                if (/^(?:back to top|scroll to top|return to top|top)$/i.test(text)) {
                                    hasScrollEscape = true;
                                    break;
                                }
                            }
                        }
                    }

                    if (!hasScrollEscape) {
                        addIssue(
                            'ux-scroll-escape-missing',
                            'info',
                            `Page has a long vertical scroll height (${Math.round(scrollHeight)}px) without a persistent/sticky header or "Back to Top" navigation escape.`,
                            document.body,
                            'best-practice',
                            { scrollHeight: Math.round(scrollHeight) }
                        );
                    }
                }

                // 6. False affordances (Non-clickable elements styled like clickable triggers)
                document.querySelectorAll('div, span, p, h1, h2, h3, h4, h5, h6, section, article').forEach(el => {
                    if (el.closest('a') || el.closest('button') || el.closest('[role="button"]') || el.closest('[onclick]')) return;
                    if (el.hasAttribute('onclick') || el.getAttribute('role') === 'button' || el.hasAttribute('tabindex')) return;

                    const style = window.getComputedStyle(el);
                    if (style.cursor === 'pointer' && !el.id.includes('overlay') && !el.className.includes('backdrop')) {
                        const text = (el.innerText || el.textContent || '').trim();
                        if (text.length > 0 && text.length < 80) {
                            addIssue(
                                'ux-false-affordance',
                                'warning',
                                'Element has a pointer cursor affordance but lacks interactive semantics (no href, button role, or tabindex).',
                                el,
                                'best-practice',
                                { text: text.substring(0, 40) }
                            );
                        }
                    }
                });

                // 7. External links without visual indicator cues
                document.querySelectorAll('a[href^="http://"], a[href^="https://"]').forEach(a => {
                    const href = a.getAttribute('href') || '';
                    const target = a.getAttribute('target');
                    try {
                        const parsed = new URL(href, currentUrl);
                        if (parsed.hostname && parsed.hostname !== currentHost && target === '_blank') {
                            const aria = (a.getAttribute('aria-label') || '').toLowerCase();
                            const hasIcon = a.querySelector('svg, i, img') !== null;
                            const hasTextCue = /external|new (?:window|tab)/i.test(aria + (a.getAttribute('title') || ''));

                            if (!hasIcon && !hasTextCue) {
                                addIssue(
                                    'ux-external-link-cue',
                                    'info',
                                    'External link opens in a new tab/window without an icon or text indicator cue.',
                                    a,
                                    'best-practice',
                                    { destination: parsed.hostname }
                                );
                            }
                        }
                    } catch (e) {
                        // ignore invalid URLs
                    }
                });

                // 8. Sub-standard touch target size & spacing (Apple HIG & WCAG 2.5.8)
                document.querySelectorAll('a[href], button, [role="button"], input[type="button"], input[type="submit"], input[type="reset"]').forEach(el => {
                    const rect = el.getBoundingClientRect();
                    const style = window.getComputedStyle(el);

                    // Ignore hidden or zero-dimension elements
                    if (rect.width === 0 || rect.height === 0 || style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0') {
                        return;
                    }

                    // False-positive mitigation: standard inline links inside paragraphs / text blocks
                    if (el.tagName.toLowerCase() === 'a' && el.closest('p, blockquote') && !el.classList.contains('btn') && !el.getAttribute('role')) {
                        return;
                    }

                    // Strict minimum check: 24x24px
                    const isUndersized = rect.width < 24 || rect.height < 24;
                    if (isUndersized) {
                        const text = (el.innerText || el.textContent || el.getAttribute('aria-label') || el.getAttribute('title') || el.className || el.tagName).trim();
                        addIssue(
                            'ux-target-touch-size',
                            'warning',
                            `Interactive touch target "${text.substring(0, 30)}" is undersized (${Math.round(rect.width)}x${Math.round(rect.height)}px). Touch controls should be at least 24x24px (44x44px recommended for mobile touch).`,
                            el,
                            'best-practice',
                            { width: Math.round(rect.width), height: Math.round(rect.height), text: text.substring(0, 40) }
                        );
                    }
                });

                // =========================================================================
                // PILLAR 3: USER FREEDOM & MODALS
                // =========================================================================

                // 8. Modal dialog lacks clear multi-method dismissal
                document.querySelectorAll('[role="dialog"], [role="alertdialog"], .modal.show, .modal[style*="display: block"]').forEach(modal => {
                    const closeBtn = modal.querySelector('button.close, button.btn-close, [data-dismiss="modal"], [data-bs-dismiss="modal"], [aria-label*="close" i], [title*="close" i]');
                    if (!closeBtn) {
                        addIssue(
                            'ux-modal-escape-missing',
                            'error',
                            'Modal/overlay dialog lacks a clearly identifiable, accessible close button.',
                            modal,
                            'best-practice',
                            { role: modal.getAttribute('role') || 'modal' }
                        );
                    }
                });

                // 9. Destructive actions without confirmation safeguard
                const destructiveRegex = /^(?:delete(?:\s+account|\s+all)?|remove\s+account|purge|cancel\s+subscription|destroy)$/i;
                document.querySelectorAll('button, a.btn, input[type="submit"]').forEach(btn => {
                    const label = (btn.innerText || btn.textContent || btn.getAttribute('value') || btn.getAttribute('aria-label') || '').trim();
                    if (destructiveRegex.test(label)) {
                        const hasConfirm = btn.hasAttribute('data-confirm') ||
                            btn.hasAttribute('data-bs-toggle') ||
                            btn.hasAttribute('data-toggle') ||
                            (btn.getAttribute('onclick') || '').includes('confirm');

                        if (!hasConfirm) {
                            addIssue(
                                'ux-destructive-unconfirmed',
                                'warning',
                                `Destructive action ("${label}") lacks inline confirmation or modal safeguard.`,
                                btn,
                                'best-practice',
                                { actionLabel: label }
                            );
                        }
                    }
                });

                // =========================================================================
                // PILLAR 4: ETHICAL UX & DECEPTIVE PATTERNS
                // =========================================================================

                // 10. Pre-checked marketing/consent checkboxes
                const consentKeywords = /newsletter|marketing|promo|promotions|offers|subscribe|recurring|addon|insurance|updates/i;
                document.querySelectorAll('input[type="checkbox"][checked]').forEach(cb => {
                    const name = cb.getAttribute('name') || '';
                    const id = cb.getAttribute('id') || '';
                    const label = cb.closest('label')?.innerText || document.querySelector(`label[for="${id}"]`)?.innerText || '';

                    if (consentKeywords.test(name) || consentKeywords.test(id) || consentKeywords.test(label)) {
                        addIssue(
                            'ux-prechecked-consent',
                            'warning',
                            'Optional marketing, newsletter, or add-on checkbox is pre-checked by default.',
                            cb,
                            'best-practice',
                            { field: name || id || 'checkbox', labelText: label.trim().substring(0, 50) }
                        );
                    }
                });

                // 11. Manipulative / Confirmshaming opt-out copy
                const confirmshameRegex = /(?:no thanks.*(?:don't want|hate|prefer paying|miss out|lose)|i don't want to save|i like paying full price)/i;
                document.querySelectorAll('button, a, span, p').forEach(el => {
                    const text = (el.innerText || el.textContent || '').trim();
                    if (text.length > 5 && text.length < 100 && confirmshameRegex.test(text)) {
                        addIssue(
                            'ux-confirmshaming',
                            'warning',
                            `Decline link/button contains manipulative or guilt-inducing confirmshaming copy: "${text}".`,
                            el,
                            'best-practice',
                            { text: text.substring(0, 60) }
                        );
                    }
                });

                // 12. Asymmetric choice architecture / visual interference (FTC & EU DSA Art. 25)
                const decisionContainers = document.querySelectorAll('.card, .modal, [role="dialog"], [role="alertdialog"], .banner, .offcanvas, .sandbox-canvas, form');
                const handledContainers = new Set();

                decisionContainers.forEach(container => {
                    if (handledContainers.has(container)) return;

                    // Look for affirmative conversion / commercial buttons
                    const affirmativeCandidates = Array.from(container.querySelectorAll('button, a.btn, input[type="submit"]')).filter(el => {
                        if (el.disabled || el.getAttribute('aria-hidden') === 'true') return false;
                        const text = (el.innerText || el.textContent || el.value || '').trim();
                        return /(?:upgrade|accept|subscribe|claim|buy|purchase|start (?:free )?trial|continue|get started)/i.test(text);
                    });

                    if (affirmativeCandidates.length === 0) return;

                    // Look for paired negative / decline actions
                    const declineCandidates = Array.from(container.querySelectorAll('a, button, [role="button"]')).filter(el => {
                        if (el.disabled || el.getAttribute('aria-hidden') === 'true') return false;
                        const text = (el.innerText || el.textContent || '').trim();
                        return /(?:decline|reject|maybe later|later|cancel|no thanks|skip|keep free|keep basic|not now)/i.test(text);
                    });

                    if (declineCandidates.length === 0) return;

                    for (const affEl of affirmativeCandidates) {
                        const affRect = affEl.getBoundingClientRect();
                        const affStyle = window.getComputedStyle(affEl);
                        const affArea = affRect.width * affRect.height;
                        const isAffProminent = affArea >= 800 || affEl.classList.contains('btn-primary') || affEl.classList.contains('btn-success') || affEl.classList.contains('btn-lg');

                        if (!isAffProminent) continue;

                        for (const decEl of declineCandidates) {
                            // If decline element is a standard visible button (e.g. .btn-outline-secondary), choice is balanced
                            const isDecStandardBtn = decEl.classList.contains('btn') &&
                                !decEl.classList.contains('btn-link') &&
                                !decEl.classList.contains('asymmetric-decline-link') &&
                                !decEl.classList.contains('btn-sm');

                            const decRect = decEl.getBoundingClientRect();
                            const decStyle = window.getComputedStyle(decEl);
                            const decArea = decRect.width * decRect.height;
                            const decOpacity = parseFloat(decStyle.opacity) || 1;
                            const decFontSize = parseFloat(decStyle.fontSize) || 16;
                            const isFaintOrSmall = decOpacity < 0.75 || decFontSize < 13 || decEl.classList.contains('asymmetric-decline-link') || decEl.classList.contains('text-muted') || decEl.classList.contains('small');
                            const isDecLinkOrNoBg = (decEl.tagName.toLowerCase() === 'a' && !decEl.classList.contains('btn')) || decEl.classList.contains('btn-link') || (decStyle.backgroundColor === 'rgba(0, 0, 0, 0)' && decStyle.borderStyle === 'none');

                            if (!isDecStandardBtn && (isFaintOrSmall || isDecLinkOrNoBg) && (affArea > decArea * 2.5 || isFaintOrSmall)) {
                                const affText = (affEl.innerText || affEl.textContent || affEl.value || '').trim();
                                const decText = (decEl.innerText || decEl.textContent || '').trim();
                                addIssue(
                                    'ux-deceptive-asymmetry',
                                    'error',
                                    `Asymmetric choice architecture / visual interference: affirmative action ("${affText.substring(0, 30)}") has heavy visual prominence while decline option ("${decText.substring(0, 30)}") is demoted to a faint or unstyled link.`,
                                    decEl,
                                    'best-practice',
                                    { affirmativeText: affText.substring(0, 50), declineText: decText.substring(0, 50) }
                                );
                                handledContainers.add(container);
                                break;
                            }
                        }
                        if (handledContainers.has(container)) break;
                    }
                });

                return results;
            });

            // Format issues for platform storage
            pageIssues.forEach(issue => {
                issues.push({
                    code: issue.code,
                    type: issue.type || 'warning',
                    message: issue.message,
                    context: `${issue.snippet} ||| ${issue.message} ||| ${JSON.stringify(issue.metadata || {})}`,
                    selector: issue.selector,
                    wcag: issue.wcag || 'best-practice',
                    source_type: 'ux'
                });
            });

            // Summary Metric
            issues.push({
                code: 'METRIC_UX',
                message: JSON.stringify({ issuesFound: pageIssues.length }),
                source_type: 'ux',
                type: 'info',
                wcag: 'best-practice'
            });

        } catch (error) {
            logger.error(`UX Scanner failed: ${error.message}`);
            if (options.scanLog) options.scanLog.push(`UX scan failed: ${error.message}`);
        }

        if (options.scanLog) options.scanLog.push(`UX & Usability Heuristics complete. Found ${issues.length > 1 ? issues.length - 1 : 0} issues.`);
        return issues;
    }
}

module.exports = UxScanner;
