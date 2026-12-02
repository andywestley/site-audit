/**
 * @file run_crawler.js
 * @description CLI wrapper for running the discovery crawler on a specific site.
 * @author Site Audit
 */

const Database = require('./database');
const scanner = require('./scanner');
const Logger = require('../Logger');
// Use dedicated log file
const logger = new Logger('discovery_crawler.log');

// Simple wrapper to run crawl for a site ID
const siteId = process.argv[2];

if (!siteId) {
    logger.error("Usage: node run_crawler.js <site_id>");
    process.exit(1);
}

(async () => {
    try {
        await Database.connect();
        // Wait a tick for connection
        await new Promise(r => setTimeout(r, 100));

        // Get Site
        const sites = await Database.getSites(); // This gets all enabled sites
        // We probably need a specific getSite method, but let's just filter for now
        const site = sites.find(s => s.id == siteId);

        if (!site) {
            logger.error(`Site ID ${siteId} not found or disabled.`);
            process.exit(1);
        }

        // Apply Log Size
        const logSizeMB = await Database.getSetting('log_max_size', 5);
        Logger.setMaxSize(logSizeMB * 1024 * 1024);

        logger.info(`Starting Crawl for ${site.name} (${site.base_url})...`);

        // Scanner is already instantiated in the require
        const maxPages = site.max_pages || 100;
        const throttle = site.crawl_throttle || 2000;

        let headers = null;
        if (site.crawler_headers) {
            try {
                headers = JSON.parse(site.crawler_headers);
            } catch (e) {
                logger.error(`Failed to parse crawler_headers: ${e.message}`);
            }
        }

        const discoveredUrls = await scanner.crawl(site.base_url, {
            maxPages: maxPages,
            throttle: throttle,
            siteId: site.id,
            headers: headers,
            excludedExtensions: site.excluded_extensions,
            authType: site.auth_type,
            authUsername: site.auth_username,
            authPassword: site.auth_password,
            authLoginUrl: site.auth_login_url,
            authUserSelector: site.auth_user_selector,
            authPassSelector: site.auth_pass_selector,
            authSubmitSelector: site.auth_submit_selector
        });

        if (discoveredUrls.length > 0) {
            const stats = await Database.updateSitePages(site.id, discoveredUrls, maxPages);
            logger.info(`Crawler Result: ${stats.queued} queued, ${stats.discovered} discovered.`);
        } else {
            logger.info("No new URLs found.");
        }

        logger.info("Done.");
        process.exit(0);

    } catch (e) {
        logger.error("Crawler Error:", { error: e.message, stack: e.stack });
        process.exit(1);
    }
})();
