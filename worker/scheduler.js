const { exec } = require('child_process');
const path = require('path');
const Logger = require('../Logger');
const logger = new Logger();
const db = require('./database');

class Scheduler {
    async check() {
        try {
            const sites = await db.getSites();
            logger.debug(`Scheduler: Checking ${sites.length} sites...`);

            for (const site of sites) {
                await this.checkSite(site);
            }
        } catch (error) {
            logger.error("Scheduler Check Failed", { error: error.message });
        }
    }

    async checkSite(site) {
        let shouldScan = false;

        // Parse Dates
        const lastScanMs = site.last_scan_date ? new Date(site.last_scan_date).getTime() : 0;
        const now = new Date();
        const nowMs = now.getTime();

        // Frequency
        const freq = site.frequency || 'hourly';

        // Target Time Logic (for Daily/Weekly)
        const [targetH, targetM] = (site.scan_time || '00:00').split(':').map(Number);
        const targetTimeToday = new Date(now);
        targetTimeToday.setHours(targetH, targetM, 0, 0);

        logger.debug(`Site [${site.name}]: Freq=${freq}, LastScan=${site.last_scan_date || 'Never'}, Target=${targetTimeToday.toLocaleTimeString()}`);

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
            if ((nowMs - lastScanMs) > 7 * 24 * 3600 * 1000) {
                let effectiveTarget = new Date(targetTimeToday);
                if (now >= effectiveTarget) {
                    shouldScan = true;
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

                    const discoveredUrls = await scanner.crawl(site.base_url, {
                        maxPages: maxPages,
                        throttle: throttle,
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
            // 3. Queue Journeys (Ensure Trinity is complete)
            await db.queueAllJourneys(site.id);
            // 4. Update last scan
            await db.updateLastScan(site.id);
        }
    }
}

module.exports = new Scheduler();
