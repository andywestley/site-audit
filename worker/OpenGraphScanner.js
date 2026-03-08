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
            const data = result.data || {};
            const structured = result.structuredData || {};
            const fallbacks = result.fallbacksUsed || [];
            const score = result.confidence || 0;

            // 1. Open Graph Completeness & Quality
            if (!data.ogType) issues.push({ code: 'og-missing-type', message: 'Missing Open Graph type (og:type).' });
            if (!data.ogLocale) issues.push({ code: 'og-missing-locale', message: 'Missing Open Graph locale (og:locale).' });

            // Title and Description limits (avoid truncation in social feeds)
            if (data.ogTitle && data.ogTitle.length > 90) {
                issues.push({ code: 'og-title-length', message: 'Open Graph title exceeds recommended 90 character limit.', type: 'warning' });
            }
            if (data.ogDescription && data.ogDescription.length > 200) {
                issues.push({ code: 'og-desc-length', message: 'Open Graph description exceeds recommended 200 character limit.', type: 'warning' });
            }

            // Explicitly detect if it's relying on HTML fallbacks instead of true OG tags
            if (fallbacks.includes('fallback-ogTitle') || fallbacks.includes('fallback-ogDescription')) {
                issues.push({ code: 'og-fallback-reliance', message: 'Page relies on generic HTML fallbacks (<title> or description meta) instead of dedicated Open Graph tags.', type: 'warning' });
            }

            // Basic OG Tags
            if (!data.ogTitle && !fallbacks.includes('fallback-ogTitle')) issues.push({ code: 'og-missing-title', message: 'Missing Open Graph title (og:title).' });
            if (!data.ogDescription && !fallbacks.includes('fallback-ogDescription')) issues.push({ code: 'og-missing-description', message: 'Missing Open Graph description (og:description).' });
            if (!data.ogImage) issues.push({ code: 'og-missing-image', message: 'Missing Open Graph image (og:image).' });
            if (!data.ogUrl) issues.push({ code: 'og-missing-url', message: 'Missing Open Graph canonical URL (og:url).' });

            // 2. Twitter Card Validation
            if (!data.twitterCard) issues.push({ code: 'tw-missing-card', message: 'Missing Twitter Card type (twitter:card).' });
            if (!data.twitterTitle) issues.push({ code: 'tw-missing-title', message: 'Missing Twitter Title (twitter:title).' });
            if (!data.twitterDescription) issues.push({ code: 'tw-missing-description', message: 'Missing Twitter Description (twitter:description).' });
            if (!data.twitterImage) issues.push({ code: 'tw-missing-image', message: 'Missing Twitter Image (twitter:image).' });
            if (!data.twitterSite) issues.push({ code: 'tw-missing-site', message: 'Missing Twitter Site attribution (twitter:site).', type: 'warning' });

            // 3. Security (Insecure media)
            const mediaUrl = data.ogImage || data.ogUrl || '';
            if (mediaUrl.startsWith('http://')) {
                issues.push({ code: 'og-insecure-media', message: 'Insecure (HTTP) URL used for Open Graph image or canonical URL.', type: 'error' });
            }

            // 4. Structured Data (SEO) - Warning if absolutely no JSON-LD or Schema.org is found
            const hasJsonLD = structured.jsonLD && structured.jsonLD.length > 0;
            const hasSchemaOrg = structured.schemaOrg && Object.keys(structured.schemaOrg).length > 0;
            if (!hasJsonLD && !hasSchemaOrg) {
                issues.push({ code: 'seo-missing-structured-data', message: 'No Structured Data (JSON-LD or Schema.org) detected on page.', type: 'warning' });
            }

            // Format our manually detected issues
            issues.forEach(i => {
                if (!i.type) i.type = 'warning';
                i.context = `[Metadata] ${i.message}`;
                i.selector = 'head';
                i.wcag = 'best-practice';
                i.source_type = 'metadata';
            });

            // Additional Custom Checks (e.g. PII leak)
            if (result.pii && result.pii.score > 0.5) {
                issues.push({
                    code: 'metadata-pii-leak',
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
     * Map library error codes to internal issue codes (Not strictly used anymore, but kept for future library updates)
     */
    mapError(libErr) {
        return null;
    }
}

module.exports = new OpenGraphScanner();
