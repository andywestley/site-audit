/**
 * @file scheduler.js
 * @description Background service that manages scan persistence, frequency, and site discovery.
 * @author Site Audit
 */

const { exec } = require('child_process');
const path = require('path');
const Logger = require('../Logger');
const logger = new Logger();
const db = require('./database');

/**
 * Scan Scheduler Service
 */
class Scheduler {
    /**
     * Entry point for a scheduling cycle. Checks all enabled sites.
     * 
     * @async
     * @param {Browser} [browser=null] - Optional shared browser instance for discovery.
     */
    async check(browser = null) {
        try {
            const sites = await db.getSites();
            logger.debug(`Scheduler: Checking ${sites.length} sites...`);

            for (const site of sites) {
                await this.checkSite(site, browser);
            }
        } catch (error) {
            logger.error("Scheduler Check Failed", { error: error.message });
        }
    }

    /**
     * Checks a single site to determine if a scan core needs to be scheduled.
     * 
     * @async
     * @param {Object} site - Site database record.
     * @param {Browser} [browser=null]
     */
    async checkSite(site, browser = null) {
        // Attempt to claim the scheduling lock for this site
        const locked = await db.claimSiteSchedulingLock(site.id);
        if (!locked) {
            logger.debug(`Site [${site.name}]: Skipped (Already being scheduled by another worker)`);
            return;
        }

        try {
            // Check Protected Maintenance Window: Do not initiate new site scans during locked hours
            const lockedHours = await db.getLockedSchedulerHours();
            const now = new Date();
            const currentHour = now.getHours();
            if (lockedHours.includes(currentHour)) {
                logger.debug(`Site [${site.name}]: Skipped (Current hour ${currentHour}:00 is a protected maintenance window)`);
                return;
            }

            let shouldScan = false;
            // ... (existing scan logic)
            // Parse Dates
            const lastScanMs = site.last_scan_date ? new Date(site.last_scan_date).getTime() : 0;
            const nowMs = now.getTime();

            // Frequency
            const freq = site.frequency || 'hourly';


            // Target Time Logic (for Daily/Weekly)
            const [targetH, targetM] = (site.scan_time || '00:00').split(':').map(Number);
            const targetTimeToday = new Date(now);
            targetTimeToday.setHours(targetH, targetM, 0, 0);

            logger.debug(`Site [${site.name}]: Freq=${freq}, Day=${site.scan_day || 1}, LastScan=${site.last_scan_date || 'Never'}, Target=${targetTimeToday.toLocaleTimeString()}`);

            if (freq === 'cron') {
                // Continuous: Check pending jobs
                const hasPending = await db.hasPendingJobs(site.id);
                if (!hasPending) {
                    shouldScan = true;
                } else {
                    logger.debug(`Site [${site.name}]: Skipped (Jobs still pending)`);
                }

            } else if (freq === 'hourly') {
                if ((nowMs - lastScanMs) > 3600 * 1000) shouldScan = true;

            } else if (freq === 'daily') {
                let effectiveTarget = new Date(targetTimeToday);
                // If now >= target AND we haven't scanned since target
                if (now >= effectiveTarget) {
                    if (lastScanMs < effectiveTarget.getTime()) {
                        shouldScan = true;
                    }
                }

            } else if (freq === 'weekly') {
                const scanDay = (site.scan_day !== undefined && site.scan_day !== null) ? parseInt(site.scan_day) : 1;
                const currentDay = now.getDay(); // 0-6

                // Logic: Is it the right day? Is it past the time? Has it been > 6 days?
                if (currentDay === scanDay) {
                    let effectiveTarget = new Date(targetTimeToday); // Time on *this* day
                    if (now >= effectiveTarget) {
                        // Check if we already ran this week (e.g. last scan was < 6 days ago)
                        // 6 days = 518400000 ms
                        if ((nowMs - lastScanMs) > 518400000) {
                            shouldScan = true;
                        }
                    }
                }
            }

            if (shouldScan) {
                logger.info(`Scheduling scan for site: ${site.name} (${freq})`);

                // Debug discovery mode
                logger.info(`Site ${site.name} Discovery Mode: ${site.discovery_mode}`);

                if (site.discovery_mode === 'crawl') {
                    logger.info(`Running Crawler for site: ${site.name}`);
                    const scanner = require('./scanner');
                    try {
                        const maxPages = site.max_pages || 100;
                        const throttle = site.crawl_throttle || 2000;
                        logger.info(`Crawler Config - Max: ${maxPages}, Throttle: ${throttle}`);

                        let headers = null;
                        if (site.crawler_headers) {
                            try {
                                headers = JSON.parse(site.crawler_headers);
                            } catch (e) {
                                logger.error(`Failed to parse crawler_headers for site ${site.id}: ${e.message}`);
                            }
                        }

                        const discoveredUrls = await scanner.crawl(site.base_url, {
                            maxPages: maxPages,
                            throttle: throttle,
                            browser: browser,
                            siteId: site.id,
                            headers: headers,
                            excludedExtensions: site.excluded_extensions,
                            authType: site.auth_type,
                            authUsername: site.auth_username,
                            authPassword: site.auth_password,
                            authLoginUrl: site.auth_login_url,
                            authUserSelector: site.auth_user_selector,
                            authPassSelector: site.auth_pass_selector,
                            authSubmitSelector: site.auth_submit_selector,
                            heartbeatCallback: () => db.updateHeartbeat()
                        });

                        if (discoveredUrls.length > 0) {
                            const stats = await db.updateSitePages(site.id, discoveredUrls, maxPages);
                            logger.info(`Crawler Result: ${stats.queued} queued, ${stats.discovered} discovered.`);
                        } else {
                            logger.info("Crawler found no new URLs.");
                        }
                    } catch (e) {
                        logger.error(`Crawler Failed for ${site.name}: ${e.message}`);
                    }

                } else {
                    // SITEMAP MODE (Default)
                    // 1. AUTO-IMPORT NEW PAGES (Run PHP CLI)
                    try {
                        const scriptPath = path.resolve(__dirname, '../public/cli_import.php');
                        // Allow overriding PHP path via env, default to 'php'
                        const phpBinary = process.env.PHP_BINARY || 'php';
                        const cmd = `${phpBinary} "${scriptPath}" ${site.id}`;
                        logger.info(`Running auto-import: ${cmd}`);

                        await new Promise((resolve) => {
                            exec(cmd, (error, stdout, stderr) => {
                                if (error) {
                                    logger.error(`Auto-import failed: ${error.message}`);
                                    // Suggest fix in log
                                    logger.error(`Make sure '${phpBinary}' is in your PATH or set PHP_BINARY env var.`);
                                } else {
                                    if (stdout && stdout.trim()) logger.info(`Import output: ${stdout.trim()}`);
                                }
                                resolve();
                            });
                        });
                    } catch (e) {
                        logger.error("Auto-import execution error", { error: e.message });
                    }
                }

                // 2. Queue pages
                await db.resetQueuedPages(site.id);
                // 3. Queue Journeys (Ensure Site Audit is complete)
                await db.queueAllJourneys(site.id);
                // 4. Update last scan
                await db.updateLastScan(site.id);
            }
        } finally {
            // ALWAYS release the lock (it might be redundant if updateLastScan happened, but safe for errors/skips)
            await db.releaseSiteSchedulingLock(site.id);
        }
    }
}

module.exports = new Scheduler();
