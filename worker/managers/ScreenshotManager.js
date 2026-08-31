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

            // Ensure animation overrides and full visibility are applied
            await page.evaluate(() => {
                if (!document.getElementById('scanner-animation-override')) {
                    const style = document.createElement('style');
                    style.id = 'scanner-animation-override';
                    style.innerHTML = `
                        .scroll-trigger,
                        .scroll-trigger--offscreen,
                        .animate--slide-in,
                        .animate--fade-in,
                        [data-cascade],
                        .scroll-trigger:not(.scroll-trigger--cancel) {
                            opacity: 1 !important;
                            transform: none !important;
                            visibility: visible !important;
                            transition: none !important;
                            animation: none !important;
                        }
                    `;
                    document.head.appendChild(style);
                }
                document.querySelectorAll('.scroll-trigger--offscreen').forEach(el => {
                    el.classList.remove('scroll-trigger--offscreen');
                    el.classList.add('scroll-trigger--active');
                });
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
