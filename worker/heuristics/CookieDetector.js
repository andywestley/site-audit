const Logger = require('../../Logger');
const logger = new Logger();
const AutoconsentDetector = require('./AutoconsentDetector');

class CookieDetector {
    /**
     * Checks the page for known cookie consent platforms.
     * Uses fast-path first-party heuristics (including Silktide v1 and modern v2),
     * followed by DuckDuckGo Autoconsent rules fallback covering 900+ CMPs.
     * 
     * @param {object} page - Puppeteer page object
     * @returns {Promise<{platform: string, selector: string}|null>}
     */
    static async detect(page) {
        try {
            // 1. Check for Silktide Modern (v2 / Consent Manager v2 with stcm-*)
            const silktideV2 = await page.$('#stcm-wrapper, #stcm-banner, #stcm-icon, [id^="stcm-"]');
            if (silktideV2) {
                return {
                    platform: 'Silktide',
                    selector: 'button.stcm-accept-all, #stcm-banner .stcm-accept-all, .stcm-accept-all'
                };
            }

            // 2. Check for Silktide Classic (v1)
            const silktideV1 = await page.$('#silktide-wrapper, #silktide-modal, .silktide-banner');
            if (silktideV1) {
                return {
                    platform: 'Silktide',
                    selector: '#silktide-wrapper button.silktide-banner-button-accept, #silktide-wrapper button, #silktide-wrapper'
                };
            }

            // 3. Check for Cookiebot
            const cookiebot = await page.$('#CybotCookiebotDialog');
            if (cookiebot) {
                return {
                    platform: 'Cookiebot',
                    selector: '#CybotCookiebotDialogBodyLevelButtonLevelOptinAllowAll, #CybotCookiebotDialogBodyButtonAccept, #CybotCookiebotDialog'
                };
            }

            // 4. Check for OneTrust
            const onetrust = await page.$('#onetrust-banner-sdk');
            if (onetrust) {
                return {
                    platform: 'OneTrust',
                    selector: '#onetrust-accept-btn-handler, #onetrust-banner-sdk'
                };
            }

            // 5. Check for Shopify Standard
            const shopify = await page.$('#shopify-pc__banner');
            if (shopify) {
                return {
                    platform: 'Shopify',
                    selector: '#shopify-pc__banner__btn-accept'
                };
            }

            // 6. Check for Generic Cookie Consent (Osano / Insites)
            const osano = await page.$('.cc-window, .cc-banner');
            if (osano) {
                return {
                    platform: 'Cookie Consent',
                    selector: '.cc-btn.cc-allow, .cc-btn.cc-dismiss, .cc-window'
                };
            }

            // 7. DuckDuckGo Autoconsent fallback (covers 900+ additional CMPs)
            const autoconsentResult = await AutoconsentDetector.detect(page);
            if (autoconsentResult) {
                return autoconsentResult;
            }

            return null;

        } catch (error) {
            logger.warn(`CookieDetector Error: ${error.message}`);
            return null;
        }
    }
}

module.exports = CookieDetector;
