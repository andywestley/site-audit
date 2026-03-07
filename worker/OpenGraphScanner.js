/**
 * @file OpenGraphScanner.js
 * @description 5th Core Engine for Metadata and Social validation.
 * Uses @devmehq/open-graph-extractor for deep analysis.
 * @author FourCore
 */

const { extractOpenGraphAsync } = require('@devmehq/open-graph-extractor');
const Logger = require('../Logger');
const logger = new Logger();

class OpenGraphScanner {
    /**
     * Run the metadata scanner on the page HTML.
     * 
     * @param {Object} page - The Puppeteer page instance.
     * @param {string} html - The HTML content of the page.
     * @param {string} url - The URL of the page.
     * @returns {Promise<Object>} Results including score, data, and issues.
     */
    async run(page, html, url) {
        try {
            // Extraction using the library
            const result = await extractOpenGraphAsync(html, {
                url: url,
                timeout: 5000,
                // We don't need the library to fetch, we already have the HTML
            });

            const issues = [];
            const errors = result.errors || [];
            const data = result.data || {};
            const score = result.confidence || 0;

            // Map library errors to FourCore issue codes
            errors.forEach(err => {
                const mapped = this.mapError(err);
                if (mapped) {
                    issues.push({
                        code: mapped.code,
                        message: mapped.message,
                        type: 'warning',
                        context: `[Metadata] ${mapped.message}`,
                        selector: 'head',
                        wcag: 'best-practice',
                        source_type: 'metadata'
                    });
                }
            });

            // The extractor doesn't always flag missing basic tags as errors, so we check explicitly
            if (!data.ogTitle) issues.push({ code: 'og-missing-title', message: 'Missing Open Graph title (og:title).' });
            if (!data.ogDescription) issues.push({ code: 'og-missing-description', message: 'Missing Open Graph description (og:description).' });
            if (!data.ogImage) issues.push({ code: 'og-missing-image', message: 'Missing Open Graph image (og:image).' });
            if (!data.ogUrl) issues.push({ code: 'og-missing-url', message: 'Missing Open Graph canonical URL (og:url).' });

            // Format our manually detected issues
            issues.forEach(i => {
                if (!i.type) {
                    i.type = 'warning';
                    i.context = `[Metadata] ${i.message}`;
                    i.selector = 'head';
                    i.wcag = 'best-practice';
                    i.source_type = 'metadata';
                }
            });

            // Additional Custom Checks (e.g. PII leak if library doesn't flag everything)
            // The library has highPiiScore, we can use that.
            if (result.pii && result.pii.score > 0.5) {
                issues.push({
                    code: 'og-pii-leak',
                    message: 'Potential PII detected in metadata tags.',
                    type: 'error',
                    context: `[Metadata] High PII confidence score: ${result.pii.score}. Masked data: ${JSON.stringify(result.pii.masked)}`,
                    selector: 'meta',
                    wcag: 'best-practice',
                    source_type: 'metadata'
                });
            }

            return {
                score: score,
                data: result,
                issues: issues
            };

        } catch (err) {
            logger.error(`OpenGraphScanner Error for ${url}: ${err.message}`);
            return {
                score: 0,
                data: {},
                issues: []
            };
        }
    }

    /**
     * Map library error codes to internal issue codes.
     */
    mapError(libErr) {
        const mapping = {
            'OG_MISSING_TITLE': { code: 'og-missing-title', message: 'Missing Open Graph title (og:title).' },
            'OG_MISSING_DESCRIPTION': { code: 'og-missing-description', message: 'Missing Open Graph description (og:description).' },
            'OG_MISSING_IMAGE': { code: 'og-missing-image', message: 'Missing Open Graph image (og:image).' },
            'OG_MISSING_URL': { code: 'og-missing-url', message: 'Missing Open Graph canonical URL (og:url).' },
            'TWITTER_MISSING_CARD': { code: 'tw-missing-card', message: 'Missing Twitter Card type (twitter:card).' },
            'TWITTER_MISSING_SITE': { code: 'tw-missing-site', message: 'Missing Twitter site attribution (twitter:site).' },
            'TWITTER_MISSING_CREATOR': { code: 'tw-missing-creator', message: 'Missing Twitter creator attribution (twitter:creator).' },
            'INSECURE_URL': { code: 'og-insecure-url', message: 'Insecure (HTTP) URL detected in metadata.' },
            'INVALID_IMAGE_FORMAT': { code: 'og-image-invalid', message: 'Invalid image format detected in og:image.' }
        };

        return mapping[libErr] || null;
    }
}

module.exports = new OpenGraphScanner();
