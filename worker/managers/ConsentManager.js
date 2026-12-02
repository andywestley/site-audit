/**
 * @file ConsentManager.js
 * @description Handles cookie consent banner detection, clicking, and suppression during scans.
 * @author Site Audit
 */
const Logger = require('../../Logger');
const logger = new Logger();
const CookieDetector = require('../heuristics/CookieDetector');

class ConsentManager {
    /**
     * Executes the cookie/modal suppression logic based on `options.cookieStrategy`.
     * Logs progress to `options.scanLog`.
     */
    static async setupPage(page, options = {}) {
        if (options.scanLog) options.scanLog.push(`Executing page setup (Cookies/Modals)...`);

        const strategy = options.cookieStrategy || 'default';
        const hidePatterns = '#stcm-wrapper, #stcm-banner, #stcm-modal, #stcm-icon, #stcm-backdrop, [id^="stcm-"], #silktide-wrapper, #silktide-modal, #silktide-cookie-icon, #CybotCookiebotDialog, #CybotCookiebotDialogBodyUnderlay, .cookie-banner, [aria-label*="cookie"], #cookie-consent, .cc-window, #onetrust-banner-sdk, .qc-cmp2-container, .cky-consent-container, .cky-overlay, #axeptio_overlay { display: none !important; visibility: hidden !important; opacity: 0 !important; pointer-events: none !important; }';

        if (strategy === 'hide') {
            logger.info("Cookie Strategy: Force Hide (Injecting CSS)");
            if (options.scanLog) options.scanLog.push(`Cookie Strategy: Force Hide`);
            await page.addStyleTag({ content: hidePatterns });
            if (options.extraCss) await page.addStyleTag({ content: options.extraCss });
            return;
        }

        if (strategy === 'none') {
            logger.info("Cookie Strategy: None (Leaving banner visible)");
            if (options.scanLog) options.scanLog.push(`Cookie Strategy: None (Visible)`);
            if (options.extraCss) await page.addStyleTag({ content: options.extraCss });
            return;
        }

        // Default Behavior: Click + Inject
        if (options.extraCss) {
            logger.info("Injecting Extra CSS...");
            if (options.scanLog) options.scanLog.push(`Injecting Extra CSS...`);
            await page.addStyleTag({ content: options.extraCss });
        }

        if (options.cookieSelector) {
            try {
                logger.info(`Attempting to click cookie consent: ${options.cookieSelector}`);
                if (options.scanLog) options.scanLog.push(`Clicking explicit cookie consent: ${options.cookieSelector}`);
                const cookieBtn = await page.waitForSelector(options.cookieSelector, { visible: true, timeout: 5000 });
                if (cookieBtn) {
                    await cookieBtn.click();
                    logger.info(`Successfully clicked cookie consent button.`);
                    if (options.scanLog) options.scanLog.push(`Successfully clicked cookie consent button.`);
                    await new Promise(r => setTimeout(r, 2000));
                }
            } catch (e) {
                logger.warn(`Cookie consent click failed: ${e.message}`);
                if (options.scanLog) options.scanLog.push(`Cookie consent click failed: Timeout or Missing Element`);
            }

            // Safety net: Even if we click, we hide common patterns to be sure
            await page.addStyleTag({ content: hidePatterns });
        } else {
            // AUTO-DETECTION LOGIC
            // If no selector is configured, try to detect known platforms (Silktide first, then Cookiebot/OneTrust/Shopify/Osano, then DuckDuckGo Autoconsent)
            try {
                const detected = await CookieDetector.detect(page);
                if (detected) {
                    logger.info(`Auto-Detected CMP: ${detected.platform}`);
                    if (options.scanLog) options.scanLog.push(`Auto-Detected CMP: ${detected.platform}`);
                    if (typeof options.onCookieDetected === 'function') {
                        try { await options.onCookieDetected(detected.platform, detected.selector); } catch (cbErr) {}
                    }

                    // Silktide-specific robust acceptance (Native API + DOM + LocalStorage)
                    if (detected.platform === 'Silktide') {
                        let silktideHandled = false;
                        try {
                            silktideHandled = await page.evaluate(() => {
                                // 1. Invoke native Silktide v2 API if available
                                if (window.silktideConsentManager && typeof window.silktideConsentManager.getInstance === 'function') {
                                    const inst = window.silktideConsentManager.getInstance();
                                    if (inst && typeof inst.handleConsentChoice === 'function') {
                                        inst.handleConsentChoice(true);
                                        return true;
                                    }
                                }
                                // 2. Direct DOM click on visible accept button
                                const btn = document.querySelector('button.stcm-accept-all, .stcm-accept-all, #stcm-banner .stcm-accept-all, #silktide-wrapper button.silktide-banner-button-accept, #silktide-wrapper button');
                                if (btn && (btn.offsetWidth > 0 || btn.offsetHeight > 0)) {
                                    btn.click();
                                    return true;
                                }
                                return false;
                            });
                        } catch (evalErr) {}

                        // Safety net: Seed Silktide localStorage consent keys
                        try {
                            await page.evaluate(() => {
                                try {
                                    localStorage.setItem('silktideCookieBanner_InitialChoice', 'true');
                                    localStorage.setItem('stcm.hasConsented', 'true');
                                    localStorage.setItem('stcm.consent.analytics', 'true');
                                    localStorage.setItem('stcm.consent.marketing', 'true');
                                    localStorage.setItem('stcm.consent.essential', 'true');
                                } catch (e) {}
                            });
                        } catch (lsErr) {}

                        if (silktideHandled) {
                            logger.info(`Successfully accepted Silktide cookie consent.`);
                            if (options.scanLog) options.scanLog.push(`Successfully accepted Silktide cookie consent.`);
                            await new Promise(r => setTimeout(r, 1000));
                        } else if (detected.selector) {
                            try {
                                const cookieBtn = await page.waitForSelector(detected.selector, { visible: true, timeout: 3000 });
                                if (cookieBtn) {
                                    await cookieBtn.click();
                                    logger.info(`Successfully clicked auto-detected cookie consent button (${detected.platform}).`);
                                    if (options.scanLog) options.scanLog.push(`Successfully clicked auto-detected cookie consent button (${detected.platform}).`);
                                    await new Promise(r => setTimeout(r, 1500));
                                }
                            } catch (e) {
                                logger.warn(`Cookie consent click failed for auto-detected CMP (${detected.platform}): ${e.message}`);
                                if (options.scanLog) options.scanLog.push(`Warning: Cookie consent click failed (${detected.platform}): ${e.message}`);
                            }
                        }
                    } else if (detected.selector) {
                        // General CMP platforms (OneTrust, Cookiebot, Shopify, Autoconsent rules, etc.)
                        try {
                            const cookieBtn = await page.waitForSelector(detected.selector, { visible: true, timeout: 3000 });
                            if (cookieBtn) {
                                await cookieBtn.click();
                                logger.info(`Successfully clicked auto-detected cookie consent button (${detected.platform}).`);
                                if (options.scanLog) options.scanLog.push(`Successfully clicked auto-detected cookie consent button (${detected.platform}).`);
                                await new Promise(r => setTimeout(r, 1500));
                            }
                        } catch (e) {
                            logger.warn(`Cookie consent click failed for auto-detected CMP (${detected.platform}): ${e.message}`);
                            if (options.scanLog) options.scanLog.push(`Warning: Cookie consent click failed (${detected.platform}): ${e.message}`);
                        }
                    }

                    await page.addStyleTag({ content: hidePatterns });

                    // VERIFICATION BARRIER: Ensure banner/modal/backdrops have actually cleared before continuing to Interactivity Workout
                    try {
                        await page.waitForFunction(() => {
                            const sel = '#stcm-banner, #stcm-modal, #stcm-backdrop, #silktide-wrapper, #silktide-modal, #CybotCookiebotDialog, #onetrust-banner-sdk';
                            const active = document.querySelector(sel);
                            if (!active) return true;
                            const style = window.getComputedStyle(active);
                            return style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0' || active.offsetHeight === 0;
                        }, { timeout: 2000 });
                    } catch (waitErr) {
                        // If still not hidden, force-hide via inline styles directly on the DOM nodes
                        await page.evaluate(() => {
                            const sel = '#stcm-wrapper, #stcm-banner, #stcm-modal, #stcm-icon, #stcm-backdrop, #silktide-wrapper, #silktide-modal, #CybotCookiebotDialog, #onetrust-banner-sdk, .cookie-banner';
                            document.querySelectorAll(sel).forEach(el => {
                                el.style.setProperty('display', 'none', 'important');
                                el.style.setProperty('visibility', 'hidden', 'important');
                                el.style.setProperty('pointer-events', 'none', 'important');
                            });
                        });
                    }
                    return;
                }
            } catch (detErr) {
                logger.warn(`Cookie auto-detection error: ${detErr.message}`);
            }

            // Safety net: Apply suppression patterns in Default mode too
            await page.addStyleTag({ content: hidePatterns });

            // Final check to suppress any remaining overlay elements
            try {
                await page.evaluate(() => {
                    const sel = '#stcm-wrapper, #stcm-banner, #stcm-modal, #stcm-icon, #stcm-backdrop, #silktide-wrapper, #silktide-modal, #CybotCookiebotDialog, #onetrust-banner-sdk, .cookie-banner';
                    document.querySelectorAll(sel).forEach(el => {
                        if (el.offsetWidth > 0 || el.offsetHeight > 0) {
                            el.style.setProperty('display', 'none', 'important');
                            el.style.setProperty('visibility', 'hidden', 'important');
                            el.style.setProperty('pointer-events', 'none', 'important');
                        }
                    });
                });
            } catch (e) {}
        }
    }
}

module.exports = ConsentManager;
