const fs = require('fs');
const path = require('path');
const Logger = require('../../Logger');
const logger = new Logger();

/**
 * @file ScreenshotManager.js
 * @description Centralized utility for capturing screenshots (desktop, mobile, spacing, and journey steps).
 * @author Site Audit
 */
class ScreenshotManager {
    /**
     * Capture standard page visuals (desktop, mobile, spacing).
     * 
     * @async
     * @param {Page} page 
     * @param {number|string} pageId 
     * @param {Object} options 
     */
    async captureVisuals(page, pageId, options = {}) {
        try {
            const dir = path.join(__dirname, '..', '..', 'public', 'data', 'screenshots', 'pages', pageId.toString());
            if (!fs.existsSync(dir)) fs.mkdirSync(dir, { recursive: true });

            const log = (msg) => {
                logger.info(`[Visuals] ${msg}`);
                if (options.scanLog) options.scanLog.push(msg);
            };

            const originalViewport = page.viewport();

            // Ensure universal animation acceleration is applied
            await page.evaluate(() => {
                if (!document.getElementById('scanner-universal-motion-reset')) {
                    const style = document.createElement('style');
                    style.id = 'scanner-universal-motion-reset';
                    style.innerHTML = `
                        *, *::before, *::after {
                            animation-duration: 0.001s !important;
                            animation-delay: 0s !important;
                            transition-duration: 0.001s !important;
                            transition-delay: 0s !important;
                        }
                    `;
                    document.head.appendChild(style);
                }
            });

            // 1. Desktop Screenshot
            await page.setViewport({ width: 1280, height: 1024 });
            await page.screenshot({ path: path.join(dir, 'desktop.webp'), type: 'webp', quality: 60, fullPage: true });
            log(`Desktop screenshot captured (1280px, full-page)`);

            // 2. Mobile Screenshot (Reflow)
            await page.setViewport({ width: 320, height: 800 });
            await page.screenshot({ path: path.join(dir, 'mobile.webp'), type: 'webp', quality: 60, fullPage: true });
            log(`Mobile screenshot captured (320px, full-page)`);

            // 3. Spacing Screenshot (WCAG 1.4.12)
            await page.setViewport({ width: 1280, height: 1024 }); // Back to desktop
            await page.evaluate(() => {
                const style = document.createElement('style');
                style.id = 'wcag-spacing-style';
                style.innerHTML = `
                    * { line-height: 1.5 !important; }
                    p { margin-bottom: 2em !important; }
                    * { letter-spacing: 0.12em !important; }
                    * { word-spacing: 0.16em !important; }
                `;
                document.head.appendChild(style);
            });

            await page.screenshot({ path: path.join(dir, 'spacing.webp'), type: 'webp', quality: 60, fullPage: true });
            log(`Text-spacing screenshot captured (full-page)`);

            // Clean up spacing style tag
            await page.evaluate(() => {
                const el = document.getElementById('wcag-spacing-style');
                if (el) el.remove();
            });

            // Restore original viewport
            if (originalViewport) {
                await page.setViewport(originalViewport);
            }

        } catch (err) {
            logger.warn(`Visual capture failed for page ${pageId}: ${err.message}`);
            if (options.scanLog) options.scanLog.push(`Warning: Visual capture failed: ${err.message}`);
        }
    }

    /**
     * Capture a single journey step screenshot.
     * 
     * @async
     * @param {Page} page 
     * @param {number|string} journeyId 
     * @param {number} stepIdx 
     * @param {Object} options 
     */
    async captureStep(page, journeyId, stepIdx, options = {}) {
        try {
            const dir = path.join(__dirname, '..', '..', 'public', 'data', 'screenshots', journeyId.toString());
            if (!fs.existsSync(dir)) fs.mkdirSync(dir, { recursive: true });

            await page.screenshot({ 
                path: path.join(dir, `step_${stepIdx}.webp`), 
                type: 'webp', 
                quality: 60, 
                fullPage: true 
            });

            const msg = `Screenshot captured: step_${stepIdx}.webp (full-page)`;
            logger.info(`[Journey] ${msg}`);
            if (options.scanLog) options.scanLog.push(msg);
        } catch (err) {
            const msg = `Could not capture screenshot for Step ${stepIdx}: ${err.message}`;
            logger.warn(`[Journey] ${msg}`);
            if (options.scanLog) options.scanLog.push(`Warning: ${msg}`);
        }
    }
}

module.exports = new ScreenshotManager();
