const Logger = require('../../Logger');
const logger = new Logger();

class CookieDetector {
    /**
     * Checks the page for known cookie consent platforms.
     * @param {object} page - Puppeteer page object
     * @returns {Promise<{platform: string, selector: string}|null>}
     */
    static async detect(page) {
        try {
            // Check for Cookiebot
            const cookiebot = await page.$('#CybotCookiebotDialog');
            if (cookiebot) {
                return { platform: 'Cookiebot', selector: '#CybotCookiebotDialog' };
            }

            // Check for Silktide
            const silktide = await page.$('#silktide-wrapper, #silktide-modal, .silktide-banner');
            if (silktide) {
                return { platform: 'Silktide', selector: '#silktide-wrapper' };
            }

            // Check for OneTrust
            const onetrust = await page.$('#onetrust-banner-sdk');
            if (onetrust) {
                return { platform: 'OneTrust', selector: '#onetrust-banner-sdk' };
            }

            // Check for Shopify Standard
            const shopify = await page.$('#shopify-pc__banner');
            if (shopify) {
                return { platform: 'Shopify', selector: '#shopify-pc__banner__btn-accept' };
            }

            // Check for Generic Cookie Consent (Osano / Insites)
            const osano = await page.$('.cc-window, .cc-banner');
            if (osano) {
                return { platform: 'Cookie Consent', selector: '.cc-window' };
            }

            return null;

        } catch (error) {
            logger.warn(`CookieDetector Error: ${error.message}`);
            return null;
        }
    }
}

module.exports = CookieDetector;
