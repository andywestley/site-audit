/**
 * @file OpenGraphScanner.js
 * @description 5th Core Engine for Metadata and Social validation.
 * Uses direct Puppeteer DOM extraction for high reliability.
 * @author FourCore
 */

const Logger = require('../Logger');
const logger = new Logger();

class OpenGraphScanner {
    /**
     * Run the metadata scanner on the page.
     * 
     * @param {Object} page - The Puppeteer page instance.
     * @param {string} html - The HTML content (unused but kept for signature compatibility).
     * @param {string} url - The URL of the page.
     * @returns {Promise<Object>} Results including score, data, and issues.
     */
    async run(page, html, url) {
        try {
            // Extraction using Puppeteer evaluate (more reliable than string parsing)
            const metadata = await page.evaluate(() => {
                const getMeta = (nameOrProperty) => {
                    const el = document.querySelector(`meta[name="${nameOrProperty}"], meta[property="${nameOrProperty}"]`);
                    return el ? el.getAttribute('content') : null;
                };

                return {
                    og_title: getMeta('og:title'),
                    og_description: getMeta('og:description'),
                    og_type: getMeta('og:type'),
                    og_url: getMeta('og:url'),
                    og_site_name: getMeta('og:site_name'),
                    og_image: getMeta('og:image'),
                    og_locale: getMeta('og:locale'),
                    
                    twitter_card: getMeta('twitter:card'),
                    twitter_site: getMeta('twitter:site'),
                    twitter_creator: getMeta('twitter:creator'),
                    twitter_title: getMeta('twitter:title'),
                    twitter_description: getMeta('twitter:description'),
                    twitter_image: getMeta('twitter:image'),

                    charset: document.characterSet,
                    viewport: getMeta('viewport'),
                    keywords: getMeta('keywords'),
                    robots: getMeta('robots'),
                    description: getMeta('description'),
                    title: document.title,

                    // Structured Data Detection
                    has_json_ld: !!document.querySelector('script[type="application/ld+json"]'),
                    has_schema_org: !!document.querySelector('[itemscope], [itemtype], [itemprop]')
                };
            });

            const issues = [];
            let score = 0;
            const scoringWeights = {
                og_title: 15,
                og_description: 15,
                og_image: 15,
                og_url: 10,
                og_type: 5,
                twitter_card: 10,
                twitter_title: 10,
                twitter_image: 10,
                description: 10
            };

            // Calculate score & identify issues
            for (const [key, weight] of Object.entries(scoringWeights)) {
                if (metadata[key]) {
                    score += weight;
                } else {
                    // Critical missing tag issues
                    if (key === 'og_title') issues.push({ code: 'og-missing-title', message: 'Missing Open Graph title (og:title).' });
                    if (key === 'og_description') issues.push({ code: 'og-missing-description', message: 'Missing Open Graph description (og:description).' });
                    if (key === 'og_image') issues.push({ code: 'og-missing-image', message: 'Missing Open Graph image (og:image).' });
                    if (key === 'twitter_card') issues.push({ code: 'tw-missing-card', message: 'Missing Twitter Card type (twitter:card).' });
                }
            }

            // Structured Data Check
            if (!metadata.has_json_ld && !metadata.has_schema_org) {
                issues.push({ code: 'seo-missing-structured-data', message: 'No Structured Data (JSON-LD or Schema.org) detected on page.', type: 'warning' });
            }

            // Length checks
            if (metadata.og_title && metadata.og_title.length > 90) {
                issues.push({ 
                    code: 'og-title-length', 
                    message: 'Open Graph title exceeds recommended 90 character limit.', 
                    type: 'warning',
                    context: `${metadata.og_title} ||| Open Graph title exceeds recommended 90 character limit. ||| ${JSON.stringify({limit: 90})}`
                });
            }
            if (metadata.og_description && metadata.og_description.length > 200) {
                issues.push({ 
                    code: 'og-desc-length', 
                    message: 'Open Graph description exceeds recommended 200 character limit.', 
                    type: 'warning',
                    context: `${metadata.og_description} ||| Open Graph description exceeds recommended 200 character limit. ||| ${JSON.stringify({limit: 200})}`
                });
            }
            if (metadata.title && metadata.title.length > 60) {
                issues.push({ 
                    code: 'meta-title-length', 
                    message: 'Page title exceeds recommended 60 character limit.', 
                    type: 'warning',
                    context: `${metadata.title} ||| Page title exceeds recommended 60 character limit for optimal search display. ||| ${JSON.stringify({limit: 60})}`
                });
            }
            if (metadata.description && metadata.description.length > 160) {
                issues.push({ 
                    code: 'meta-desc-length', 
                    message: 'Meta description exceeds recommended 160 character limit.', 
                    type: 'warning',
                    context: `${metadata.description} ||| Meta description exceeds recommended 160 character limit for optimal search display. ||| ${JSON.stringify({limit: 160})}`
                });
            }
            if (metadata.twitter_title && metadata.twitter_title.length > 70) {
                issues.push({ 
                    code: 'tw-title-length', 
                    message: 'Twitter title exceeds recommended 70 character limit.', 
                    type: 'warning',
                    context: `${metadata.twitter_title} ||| Twitter title exceeds recommended 70 character limit. ||| ${JSON.stringify({limit: 70})}`
                });
            }
            if (metadata.twitter_description && metadata.twitter_description.length > 200) {
                issues.push({ 
                    code: 'tw-desc-length', 
                    message: 'Twitter description exceeds recommended 200 character limit.', 
                    type: 'warning',
                    context: `${metadata.twitter_description} ||| Twitter description exceeds recommended 200 character limit. ||| ${JSON.stringify({limit: 200})}`
                });
            }

            // Security check
            const mediaUrl = metadata.og_image || metadata.twitter_image || '';
            if (mediaUrl.startsWith('http://')) {
                issues.push({ code: 'og-insecure-media', message: 'Insecure (HTTP) URL used for social preview image.', type: 'error' });
            }

            // Format issues for the engine
            issues.forEach(i => {
                i.type = i.type || 'warning';
                // Only set default context if not already set (e.g. by length checks)
                i.context = i.context || `[Metadata] ${i.message}`;
                i.selector = 'head';
                i.wcag = 'best-practice';
                i.source_type = 'metadata';
            });

            return {
                score: Math.min(100, score),
                data: metadata,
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
}

module.exports = new OpenGraphScanner();
