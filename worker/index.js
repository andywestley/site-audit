const db = require('./database');
const scheduler = require('./scheduler');
const scanner = require('./scanner');
const Logger = require('../Logger');
const logger = new Logger();

async function run() {
    logger.info("Worker started (Modular)...");

    // 1. Connect DB
    db.connect();

    // 2. Heartbeat
    db.updateHeartbeat();

    // 3. Scheduler
    await scheduler.check();

    // 4. Job Loop
    processNextJob();
}

async function processNextJob() {
    try {
        const page = await db.getQueuedJob();

        if (!page) {
            logger.debug("No queued jobs found.");
            // We exit here. Cron will restart us next minute.
            return;
        }

        logger.info(`Processing Job: [${page.id}] ${page.url}`);
        const startTime = Date.now();

        await db.updatePageStatus(page.id, 'processing');

        try {
            const issues = await scanner.scan(page.url);

            await db.saveIssues(page.id, issues);
            await db.updatePageStatus(page.id, 'scanned');

            const duration = Date.now() - startTime;
            logger.info(`Job [${page.id}] Completed in ${duration}ms. Found ${issues.length} issues.`);
            await db.logHistory(page.id, 200, true, 'Scan successful', duration, issues.length, 0);

            const pending = await db.getPendingPageCount(page.site_id);
            if (pending === 0) {
                logger.info(`Site [${page.site_id}] Scan Complete. Capturing Snapshot...`);
                await db.captureSnapshot(page.site_id);
            }

            // Recursive call for next job
            processNextJob();

        } catch (error) {
            const duration = Date.now() - (typeof startTime !== 'undefined' ? startTime : Date.now()); // Fallback if error before start

            // Handle Custom Statuses (Excluded, Unscannable)
            if (error.custom && error.status) {
                logger.info(`Job [${page.id}] Marked as ${error.status} (${error.code || error.reason || ''})`);
                await db.updatePageStatus(page.id, error.status);
                await db.logHistory(page.id, error.code || 0, false, `${error.status}: ${error.reason || ''}`, duration, 0, 0);
            } else {
                // Generic Failure
                logger.error(`Job [${page.id}] Failed: ${error.message}`);
                await db.updatePageStatus(page.id, 'error');
                await db.logHistory(page.id, 0, false, `Error: ${error.message}`, duration, 0, 0);
            }

            // Check completion even on error
            try {
                const pending = await db.getPendingPageCount(page.site_id);
                if (pending === 0) {
                    logger.info(`Site [${page.site_id}] Scan Complete (with errors). Capturing Snapshot...`);
                    await db.captureSnapshot(page.site_id);
                }
            } catch (e) { logger.error("Failed to check pending status: " + e.message); }

            processNextJob();
        }

    } catch (err) {
        logger.error("Fatal Worker Error", { error: err.message });
        process.exit(1);
    }
}

// Start
run();
