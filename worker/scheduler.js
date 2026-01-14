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

            // Capture snapshot of previous state before resetting
            try {
                await db.captureSnapshot(site.id);
                logger.debug(`Snapshot captured for site ${site.id}`);
            } catch (e) {
                logger.error(`Failed to capture snapshot for site ${site.id}`, { error: e.message });
            }

            // Queue pages
            await db.resetQueuedPages(site.id);
            // Update last scan
            await db.updateLastScan(site.id);
        }
    }
}

module.exports = new Scheduler();
