const { exec } = require('child_process');
const path = require('path');

class Scheduler {
    // ... (check method remains same)

    async checkSite(site) {
        try {
            // ... (frequency logic same as before)
            // Extract logic from previous read_file output manually since I can't see it all here
            // It was roughly:
            /*
            let shouldScan = false;
            const lastScanMs = ...;
            const now = ...;
            // ... checks ...
            */

            // REIMPLEMENTING CHECK LOGIC TO INSERT IMPORT STEP
            // I need to see the file again to perfectly patch it or use replace_file carefully.
            // Since I don't have the full file in context memory perfectly, I will use a larger context view first?
            // No, I viewed it in step 1390.

            // Let's use specific replace on 'if (shouldScan) {' block.
        } catch (e) { }
    }
}
// ABORTING replace to double check context.
module.exports = new Scheduler();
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

        // Queue pages
        await db.resetQueuedPages(site.id);
        // Update last scan
        await db.updateLastScan(site.id);
    }
}
}

module.exports = new Scheduler();
