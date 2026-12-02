/**
 * @file OpenGraphScanner.js
 * @description 5th Core Engine for Metadata and Social validation.
 * Uses direct Puppeteer DOM extraction for high reliability.
 * @author Site Audit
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
                    og_image_alt: getMeta('og:image:alt'),
                    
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
                    theme_color: getMeta('theme-color'),
                    title: document.title,
                    lang: document.documentElement.getAttribute('lang'),

                    // Link tags
                    canonical: document.querySelector('link[rel~="canonical" i]')?.getAttribute('href'),
                    favicon: document.querySelector('link[rel~="icon" i], link[rel~="shortcut" i][rel~="icon" i]')?.getAttribute('href'),
                    apple_touch_icon: document.querySelector('link[rel~="apple-touch-icon" i]')?.getAttribute('href'),
                    manifest: document.querySelector('link[rel~="manifest" i]')?.getAttribute('href'),

                    // Structured Data Detection
                    has_json_ld: !!document.querySelector('script[type="application/ld+json" i]'),
                    has_schema_org: !!document.querySelector('[itemscope], [itemtype], [itemprop]'),

                    // --- Extensible CMS Detection & Deep-Linking ---
                    cms: (() => {
                        // 1. Shopify Deep-Linking
                        try {
                            const shopDomain = window.Shopify?.shop || null;
                            const pageMeta = window.ShopifyAnalytics?.meta?.page || window.meta?.page || null;
                            const storeHandle = shopDomain ? shopDomain.replace(/\.myshopify\.com$/i, '') : null;
                            
                            if (storeHandle && pageMeta && pageMeta.resourceId && pageMeta.pageType) {
                                let adminPath = null;
                                const pageType = String(pageMeta.pageType).toLowerCase();
                                if (pageType === 'product') {
                                    adminPath = `products/${pageMeta.resourceId}`;
                                } else if (pageType === 'page') {
                                    adminPath = `pages/${pageMeta.resourceId}`;
                                } else if (pageType === 'article') {
                                    adminPath = `articles/${pageMeta.resourceId}`;
                                } else if (pageType === 'collection') {
                                    adminPath = `collections/${pageMeta.resourceId}`;
                                }

                                if (adminPath) {
                                    return {
                                        platform: 'shopify',
                                        label: 'Edit in Shopify',
                                        icon: 'bi-shop',
                                        type: pageType,
                                        store: storeHandle,
                                        resource_id: pageMeta.resourceId,
                                        admin_url: `https://admin.shopify.com/store/${storeHandle}/${adminPath}`
                                    };
                                }
                            }
                        } catch (e) {}

                        // 2. WordPress Deep-Linking
                        try {
                            const origin = window.location.origin;
                            let resourceId = null;
                            let resourceType = 'page';

                            // A. Check REST API JSON link: <link rel="alternate" type="application/json" href=".../wp/v2/pages/15" />
                            const restLink = document.querySelector('link[rel="alternate"][type="application/json"]')?.getAttribute('href') || '';
                            const restMatch = restLink.match(/\/wp\/v2\/([a-zA-Z0-9_-]+)\/(\d+)/);
                            if (restMatch && restMatch[2]) {
                                resourceType = restMatch[1] === 'posts' ? 'post' : (restMatch[1] === 'pages' ? 'page' : restMatch[1]);
                                resourceId = parseInt(restMatch[2]);
                            }

                            // B. Check Body Classes: page-id-15, postid-123
                            if (!resourceId) {
                                const bodyClass = document.body?.className || '';
                                const pageMatch = bodyClass.match(/\bpage-id-(\d+)\b/);
                                const postMatch = bodyClass.match(/\bpostid-(\d+)\b/);
                                if (pageMatch && pageMatch[1]) {
                                    resourceId = parseInt(pageMatch[1]);
                                    resourceType = 'page';
                                } else if (postMatch && postMatch[1]) {
                                    resourceId = parseInt(postMatch[1]);
                                    resourceType = 'post';
                                }
                            }

                            // C. Check Shortlink: <link rel="shortlink" href="...?p=123" /> or ?page_id=123
                            if (!resourceId) {
                                const shortlink = document.querySelector('link[rel="shortlink"]')?.getAttribute('href') || '';
                                const shortMatch = shortlink.match(/[?&](?:p|page_id|post)=([0-9]+)/);
                                if (shortMatch && shortMatch[1]) {
                                    resourceId = parseInt(shortMatch[1]);
                                    resourceType = shortlink.includes('page_id') ? 'page' : 'post';
                                }
                            }

                            if (resourceId) {
                                return {
                                    platform: 'wordpress',
                                    label: 'Edit in WordPress',
                                    icon: 'bi-wordpress',
                                    type: resourceType,
                                    resource_id: resourceId,
                                    admin_url: `${origin}/wp-admin/post.php?post=${resourceId}&action=edit`
                                };
                            }

                            // D. Generic WordPress fallback if on a WordPress site (e.g. archive page, search page)
                            const isWp = document.querySelector('link[rel="https://api.w.org/"], link[rel="EditURI"], meta[name="generator"][content*="WordPress"]') ||
                                         document.body?.className?.includes('wp-') ||
                                         document.head?.innerHTML?.includes('/wp-content/');

                            if (isWp) {
                                return {
                                    platform: 'wordpress',
                                    label: 'Open in WordPress Admin',
                                    icon: 'bi-wordpress',
                                    type: 'admin',
                                    resource_id: null,
                                    admin_url: `${origin}/wp-admin/`
                                };
                            }
                        } catch (e) {}

                        return null;
                    })()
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

            // Relative URL Checks
            const isRelative = (val) => val && !val.startsWith('http') && !val.startsWith('//');
            if (isRelative(metadata.og_url)) {
                issues.push({ code: 'og-relative-url', message: 'Open Graph URL (og:url) should be an absolute URL.', type: 'error' });
            }
            if (isRelative(metadata.og_image)) {
                issues.push({ code: 'og-relative-url', message: 'Open Graph image (og:image) should be an absolute URL.', type: 'error' });
            }
            if (isRelative(metadata.twitter_image)) {
                issues.push({ code: 'tw-relative-url', message: 'Twitter image (twitter:image) should be an absolute URL.', type: 'error' });
            }

            // Canonical Consistency
            if (metadata.og_url && metadata.canonical && metadata.og_url !== metadata.canonical) {
                issues.push({ code: 'og-canonical-mismatch', message: 'Open Graph URL does not match canonical link.', type: 'warning' });
            }

            // Twitter Card Type Validation
            const validTwitterCards = ['summary', 'summary_large_image', 'app', 'player'];
            if (metadata.twitter_card && !validTwitterCards.includes(metadata.twitter_card)) {
                issues.push({ code: 'tw-invalid-card', message: `Invalid Twitter Card type: ${metadata.twitter_card}.`, type: 'error' });
            }

            // Robots Visibility
            if (metadata.robots && (metadata.robots.includes('noindex') || metadata.robots.includes('nofollow'))) {
                issues.push({ code: 'seo-robots-noindex', message: `Page visibility is restricted by robots meta tag: ${metadata.robots}.`, type: 'warning' });
            }

            // Language Alignment
            if (metadata.og_locale && metadata.lang) {
                const ogLang = metadata.og_locale.split(/[-_]/)[0].toLowerCase();
                const htmlLang = metadata.lang.split(/[-_]/)[0].toLowerCase();
                if (ogLang !== htmlLang) {
                    issues.push({ code: 'seo-lang-mismatch', message: `Open Graph locale (${metadata.og_locale}) does not align with HTML lang (${metadata.lang}).`, type: 'warning' });
                }
            }

            // Missing branding & accessibility components
            if (!metadata.og_site_name) issues.push({ code: 'og-missing-sitename', message: 'Missing Open Graph site name (og:site_name).', type: 'info' });
            if (!metadata.og_image_alt && metadata.og_image) issues.push({ code: 'og-missing-alt', message: 'Missing Open Graph image alt text (og:image:alt).', type: 'info' });
            if (!metadata.theme_color) issues.push({ code: 'seo-missing-theme-color', message: 'Missing theme-color meta tag for mobile branding.', type: 'info' });
            if (!metadata.favicon) issues.push({ code: 'seo-missing-favicon', message: 'No favicon detected.', type: 'warning' });
            if (!metadata.apple_touch_icon) issues.push({ code: 'seo-missing-touch-icon', message: 'Missing apple-touch-icon for mobile devices.', type: 'info' });
            if (!metadata.manifest) issues.push({ code: 'seo-missing-manifest', message: 'Missing Web App Manifest (manifest.json).', type: 'info' });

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
