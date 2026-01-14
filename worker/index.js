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

        await db.updatePageStatus(page.id, 'processing');

        try {
            const issues = await scanner.scan(page.url);

            await db.saveIssues(page.id, issues);
            await db.updatePageStatus(page.id, 'scanned');

            logger.info(`Job [${page.id}] Completed. Found ${issues.length} issues.`);

            // Recursive call for next job
            processNextJob();

        } catch (error) {
            // Handle Custom Statuses (Excluded, Unscannable)
            if (error.custom && error.status) {
                logger.info(`Job [${page.id}] Marked as ${error.status} (${error.code || error.reason || ''})`);
                await db.updatePageStatus(page.id, error.status);
            } else {
                // Generic Failure
                logger.error(`Job [${page.id}] Failed: ${error.message}`);
                await db.updatePageStatus(page.id, 'error');
            }
            processNextJob();
        }

    } catch (err) {
        logger.error("Fatal Worker Error", { error: err.message });
        process.exit(1);
    }
}

// Start
run();
