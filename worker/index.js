console.log("DEBUG: Starting Worker Load...");
const db = require('./database');
console.log("DEBUG: Loaded Database");
const scheduler = require('./scheduler');
console.log("DEBUG: Loaded Scheduler");
const scanner = require('./scanner');
console.log("DEBUG: Loaded Scanner");
const Logger = require('../Logger');
console.log("DEBUG: Loaded Logger");
const logger = new Logger();

let jobsProcessed = 0;
let workerLimit = 10; // Default

async function run() {
    console.log("DEBUG: Entering run()");
    logger.info("Worker started (Modular)...");

    // 1. Connect DB
    await db.connect();

    // 2. Heartbeat (Startup)
    db.updateHeartbeat();

    // 2.5 Reset Stuck Jobs
    // If we are starting up, any job marked 'processing' is actually a zombie from a previous run.
    await db.resetStuckJobs();

    // 3. Get Settings
    workerLimit = await db.getSetting('worker_limit', 10);
    const logSizeMB = await db.getSetting('log_max_size', 5);
    Logger.setMaxSize(logSizeMB * 1024 * 1024);

    logger.info(`Worker Config: Limit=${workerLimit}, MaxLogSize=${logSizeMB}MB`);

    // 4. Scheduler
    await scheduler.check();

    // 5. Job Loop
    processNextJob();
}

async function processNextJob() {
    // Check Limit
    if (jobsProcessed >= workerLimit) {
        logger.info(`Worker Limit Reached (${jobsProcessed}/${workerLimit}). Exiting.`);
        process.exit(0);
    }

    try {
        const page = await db.getQueuedJob();

        if (!page) {
            logger.debug("No queued jobs found.");
            // We exit here. Cron will restart us next minute.
            return;
        }

        logger.info(`Processing Job [${jobsProcessed + 1}/${workerLimit}]: [${page.id}] ${page.url}`);
        const startTime = Date.now();

        await db.updatePageStatus(page.id, 'processing');
        // Update Heartbeat (I am alive)
        db.updateHeartbeat();

        try {
            let issues = [];

            if (page.url.startsWith('JOURNEY:')) {
                const journeyId = page.url.split(':')[1];
                const journey = await db.getJourney(journeyId);

                if (!journey) {
                    throw new Error(`Journey definition not found for ID ${journeyId}`);
                }

                // Pass journey ID to scanner for screenshot path
                journey.id = journeyId;

                // Extract options
                const scanOptions = {
                    cookieSelector: journey.cookie_selector,
                    extraCss: journey.extra_css,
                    cookieStrategy: journey.cookie_strategy
                };

                issues = await scanner.scanJourney(journey, scanOptions);

            } else {
                const scanOptions = {
                    pageId: page.id, // Pass ID for screenshot storage
                    cookieSelector: page.cookie_selector,
                    extraCss: page.extra_css
                };
                issues = await scanner.scan(page.url, scanOptions);
            }

            await db.saveIssues(page.id, issues);
            await db.updatePageStatus(page.id, 'scanned');

            const duration = Date.now() - startTime;
            logger.info(`Job [${page.id}] Completed in ${duration}ms. Found ${issues.length} issues.`);
            await db.logHistory(page.id, 200, true, 'Scan successful', duration, issues.length, 0);

            const pending = await db.getPendingPageCount(page.site_id);
            logger.debug(`[DEBUG] Site [${page.site_id}] Pending Pages: ${pending}`);

            if (pending === 0) {
                logger.info(`Site [${page.site_id}] Scan Complete. Capturing Snapshot...`);
                try {
                    await db.captureSnapshot(page.site_id);
                    logger.info(`[DEBUG] Snapshot captured successfully for Site ${page.site_id}`);
                } catch (snapErr) {
                    logger.error(`[DEBUG] Snapshot failed for Site ${page.site_id}: ${snapErr.message}`);
                }
            }

            jobsProcessed++;
            // Update Heartbeat (Job done)
            db.updateHeartbeat();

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

            jobsProcessed++;
            db.updateHeartbeat();

            processNextJob();
        }

    } catch (err) {
        logger.error("Fatal Worker Error", { error: err.message });
        process.exit(1);
    }
}

// Start
run();
