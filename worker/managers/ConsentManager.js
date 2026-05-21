/**
 * @file ConsentManager.js
 * @description Handles cookie consent banner detection and suppression during scans.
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
        const hidePatterns = '#silktide-wrapper, #silktide-modal, #silktide-cookie-icon, #CybotCookiebotDialog, #CybotCookiebotDialogBodyUnderlay, .cookie-banner, [aria-label*="cookie"], #cookie-consent, .cc-window, #onetrust-banner-sdk, .qc-cmp2-container { display: none !important; visibility: hidden !important; opacity: 0 !important; pointer-events: none !important; }';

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
            // If no selector is configured, try to detect known platforms
            if (options.onCookieDetected) {
                const detected = await CookieDetector.detect(page);
                if (detected) {
                    logger.info(`Auto-Detected: ${detected.platform}`);
                    if (options.scanLog) options.scanLog.push(`Auto-Detected CMP: ${detected.platform}`);
                    await options.onCookieDetected(detected.platform, detected.selector);
                    await page.addStyleTag({ content: hidePatterns });
                    return;
                }
            }

            // Safety net: Apply suppression patterns in Default mode too
            await page.addStyleTag({ content: hidePatterns });
        }
    }
}

module.exports = ConsentManager;
