/**
 * @file index.js
 * @description Main entry point for the Node.js scan worker. Handles job orchestration and life-cycle management.
 * @author Site Audit
 */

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

const puppeteer = require('puppeteer');
const os = require('os');
const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');

let workerLimit = 5; // Reduced for more aggressive recycling
let jobsProcessed = 0;
let sharedBrowser = null;
const siteAuthCookies = {};
const MEMORY_LIMIT_MB = 800; // Worker RSS limit
const SYSTEM_FREE_MIN_MB = 500; // Minimum free system RAM to start a job
const IDLE_TIMEOUT_CYCLES = 60; // 5 minute idle timeout (60 cycles * 5s) for natural recycling

/**
 * Main execution loop for the worker.
 * 
 * @async
 * @returns {Promise<void>}
 */
async function run() {
    console.log("DEBUG: Entering run()");
    logger.info("Worker started (Modular)...");

    // 1. Connect DB
    await db.connect();

    let hbInterval;
    let performanceInterval;

    /**
     * Handle graceful shutdown for various system signals.
     * 
     * @async
     * @param {string} signal - The signal received (e.g. 'SIGTERM').
     */
    async function gracefulShutdown(signal) {
        if (signal) logger.info(`Received ${signal}. Shutting down...`);
        if (sharedBrowser) {
            logger.info("Closing Shared Browser Instance (Graceful Shutdown)...");
            const browserPid = sharedBrowser.process() ? sharedBrowser.process().pid : null;

            // Set a hard 5s timeout for browser closure
            const closeTimeout = setTimeout(() => {
                logger.warn(`Browser closure timed out (PID: ${browserPid}). Force killing...`);
                if (browserPid && process.platform !== 'win32') {
                    try {
                        const { execSync } = require('child_process');
                        // Kill children AND the parent browser process itself
                        execSync(`kill -9 ${browserPid} 2>/dev/null || true`);
                        logger.info(`Linux: Forced termination of browser process ${browserPid}`);
                    } catch (e) { }
                }
                process.exit(1);
            }, 5000);

            try {
                await sharedBrowser.close();
                clearTimeout(closeTimeout);
            } catch (e) {
                logger.error(`Error closing browser during shutdown: ${e.message}`);
                process.exit(1);
            }
        }
        if (hbInterval) clearInterval(hbInterval);
        if (performanceInterval) clearInterval(performanceInterval);
        logger.info(`Worker finished. Processed ${jobsProcessed} jobs.`);
        process.exit(0);
    }

    // Signal Handlers
    process.on('SIGTERM', () => gracefulShutdown('SIGTERM'));
    process.on('SIGINT', () => gracefulShutdown('SIGINT'));
    process.on('SIGHUP', () => gracefulShutdown('SIGHUP'));

    try {

        // 1b. Multi-Worker Identity & Registration (Slot-Based)
        const hostname = os.hostname();
        const pid = process.pid;

        // Check for Cron execution flag and record true schedule observations
        const cronArg = process.argv.find(arg => arg.startsWith('--cron'));
        if (cronArg || process.env.CRON_RUN === '1') {
            const nowSec = Math.floor(Date.now() / 1000);
            let intervalMins = 0;
            if (cronArg && cronArg.includes('=')) {
                const rawVal = cronArg.split('=')[1].trim();
                intervalMins = parseInt(rawVal) || 0;
            } else if (process.env.CRON_INTERVAL_MINUTES) {
                intervalMins = parseInt(process.env.CRON_INTERVAL_MINUTES) || 0;
            }

            // Auto-measure delta if interval not explicitly passed
            if (intervalMins <= 0) {
                const prevLastSeen = parseInt(await db.getSetting('cron_last_seen', 0));
                if (prevLastSeen > 0 && (nowSec - prevLastSeen) < 86400) {
                    const deltaSec = nowSec - prevLastSeen;
                    intervalMins = Math.max(1, Math.round(deltaSec / 60));
                }
            }

            await db.setSetting('cron_last_seen', nowSec);
            if (intervalMins > 0) {
                await db.setSetting('cron_interval_minutes', intervalMins);
            }
            logger.info(`Cron pulse observed (last_seen=${nowSec}, interval=${intervalMins}m)`);
        }

        // Check Concurrency Limit & Assign Slot (Atomic)
        const maxWorkers = parseInt(await db.getSetting('max_scanner_workers', 3));
        workerLimit = parseInt(await db.getSetting('worker_limit', 5));
        const claimRes = await db.claimWorkerSlot(hostname, maxWorkers, 'scanner', workerLimit);

        if (!claimRes) {
            logger.info(`No available worker slots or limit reached (${maxWorkers}). Exiting.`);
            process.exit(0);
        }

        const workerId = claimRes.id;
        const slot = claimRes.slot;
        logger.setFilename(`worker-${workerId}.log`);
        logger.info(`Worker ID: ${workerId} (Slot ${slot})`);

        // Cleanup old PID-based logs
        cleanupOldLogs();

        // Multi-worker checks are handled by claimWorkerSlot atomically.
        // We pulse a legacy global heartbeat for monitoring tools that expect it.
        await db.updateHeartbeat(jobsProcessed, workerLimit);

        // 2. Heartbeat (Startup) & Cleanup
        await db.clearDeadWorkers(); // New: Clear PIDs that aren't on this host or are dead
        await db.updateHeartbeat(jobsProcessed, workerLimit);

        // 2.1 Background Heartbeat & Ghost Detection
        hbInterval = setInterval(async () => {
            try {
                await db.updateHeartbeat(jobsProcessed, workerLimit);

                // Ghost Detection: Check if I still own my slot
                const workers = await db.getWorkers();
                const me = workers.find(w => w.id === db.workerId);
                if (!me || me.pid !== process.pid) {
                    logger.warn(`GHOST DETECTED: Slot ${db.workerId} has been reassigned to PID ${me ? me.pid : 'Unknown'} (My PID: ${process.pid}). Exiting to avoid duplication.`);
                    clearInterval(hbInterval);
                    process.exit(0);
                }
            } catch (e) {
                logger.error(`Heartbeat/Ghost check failed: ${e.message}`);
            }
        }, 10000); // Pulse every 10 seconds

        // 2.2 Performance Recording (Hourly)
        db.recordHourlyPerformance(); // Initial catch-up
        performanceInterval = setInterval(() => {
            db.recordHourlyPerformance();
        }, 3600000); // Once per hour

        // 2.5 Reset Stuck Jobs
        // If we are starting up, any job marked 'processing' is actually a zombie from a previous run.
        await db.resetStuckJobs();

        // 3. Get Settings
        const includeBestPractices = 1; // Core engine now always enabled
        const scanDelay = parseInt(await db.getSetting('scan_delay', 0));
        workerLimit = parseInt(await db.getSetting('worker_limit', 5));
        const logSizeMB = parseInt(await db.getSetting('log_max_size', 5));

        // Configure Global Logger Limit
        Logger.setMaxSize(logSizeMB * 1024 * 1024);

        logger.info(`Worker Config: Limit=${workerLimit}, Delay=${scanDelay}s, MaxLogSize=${logSizeMB}MB, BestPractices=${includeBestPractices}`);

        // ... (browser launch logic)

        // 4. Scheduler (First Check)
        await scheduler.check(sharedBrowser);

        // 5. Job Loop
        let idleCycles = 0;
        while (jobsProcessed < workerLimit) {
            // ... memory check
            const hasMore = await processNextJob(includeBestPractices, scanDelay);
            if (!hasMore) {
                idleCycles++;
                // Update Heartbeat while idle
                await db.updateHeartbeat(jobsProcessed, workerLimit);

                // Periodically check scheduler (approx every 60s: 12 cycles * 5s)
                if (idleCycles % 12 === 0) {
                    logger.debug("Idle Poll: Checking scheduler...");
                    await scheduler.check(sharedBrowser);
                }

                if (idleCycles >= IDLE_TIMEOUT_CYCLES) {
                    logger.info(`Worker has been idle for ${Math.round(IDLE_TIMEOUT_CYCLES * 5 / 60)} minutes. Exiting gracefully.`);
                    break;
                }

                // Sleep 5 seconds
                await new Promise(r => setTimeout(r, 5000));
                continue;
            }

            idleCycles = 0; // Reset idle tracker
        }
    } catch (err) {
        logger.error(`Fatal Worker Error: ${err.message}`);
        console.error(err);
    } finally {
        if (sharedBrowser) {
            logger.info("Closing Shared Browser Instance (Cleaning Up)...");
            const browserPid = sharedBrowser.process() ? sharedBrowser.process().pid : null;

            // Set a hard 5s timeout for browser closure
            const closeTimeout = setTimeout(() => {
                logger.warn(`Browser closure timed out (PID: ${browserPid}). Force killing...`);
                if (browserPid && process.platform !== 'win32') {
                    try {
                        const { execSync } = require('child_process');
                        // Kill children AND the parent browser process itself
                        execSync(`kill -9 ${browserPid} 2>/dev/null || true`);
                        logger.info(`Linux: Forced termination of browser process ${browserPid}`);
                    } catch (e) { }
                }
                process.stdout.write("FORCE_EXIT_TIMEOUT\n");
                process.exit(0);
            }, 5000);

            try {
                await sharedBrowser.close();
                clearTimeout(closeTimeout);
            } catch (e) {
                // Silently ignore if already closed
            }
        }
        if (hbInterval) clearInterval(hbInterval);
        if (performanceInterval) clearInterval(performanceInterval); // Clean up performance tracker
        logger.info(`Worker finished. Processed ${jobsProcessed} jobs.`);
        process.exit(0);
    }
}

/**
 * Checks system memory on Linux. Returns free memory in MB.
 */
/**
 * Checks system memory on Linux. 
 * 
 * @returns {number} Free memory in MB.
 */
function getSystemFreeMemory() {
    if (process.platform === 'win32') return 1024; // Dummy for Windows dev
    try {
        const out = execSync("free -m | grep 'Mem:' | awk '{print $4 + $6 + $7}'").toString();
        return parseInt(out.trim());
    } catch (e) {
        return 1024; // Default to safe if command fails
    }
}

/**
 * Fetches and processes the next job from the database queue.
 * 
 * @async
 * @param {boolean} includeBestPractices - Whether to run Lighthouse/Insights.
 * @returns {Promise<boolean>} True if a job was processed or if loop should continue; false if idle.
 */
async function processNextJob(includeBestPractices, scanDelay) {
    try {
        // 0. Safety Check: Total System Memory
        const systemFree = getSystemFreeMemory();
        if (systemFree < SYSTEM_FREE_MIN_MB) {
            logger.warn(`CRITICAL: System Memory Low (${systemFree}MB free < ${SYSTEM_FREE_MIN_MB}MB). Pausing job pickup to allow recovery.`);
            return false; // Yield to loop
        }

        // 0.1 Safety Check: Protected Maintenance / Backup Window
        const lockedHours = await db.getLockedSchedulerHours();
        const currentHour = new Date().getHours();
        if (lockedHours.includes(currentHour)) {
            logger.info(`[Worker] Protected maintenance window active (Hour ${currentHour}:00 is locked). Pausing scanner queue to avoid server overload.`);
            return false; // Yield so worker pauses during maintenance
        }


        const page = await db.getQueuedJob();

        if (!page) {
            return false;
        }

        logger.info(`Processing Job [${jobsProcessed + 1}/${workerLimit}]: [${page.id}] ${page.url}`);
        const startTime = Date.now();

        await db.updatePageStatus(page.id, 'processing');
        // Update Heartbeat (I am alive)
        await db.updateHeartbeat(jobsProcessed, workerLimit);

        const includeNeurodivergence = parseInt(await db.getSetting('include_neurodivergence_checks', 1));
        let scanLog = [];
        let scanOptions = {};
        try {
            let issues = [];

            if (page.url.startsWith('JOURNEY:')) {
                const journeyId = page.url.split(':')[1];
                const journey = await db.getJourney(journeyId);

                if (!journey) {
                    throw new Error(`Journey definition not found for ID ${journeyId}`);
                }

                journey.id = journeyId;

                let parsedDict = {};
                try { if (journey.values_dictionary) parsedDict = JSON.parse(journey.values_dictionary); } catch(e){}
                
                let contentRules = null;
                try { if (journey.content_rules_config) contentRules = JSON.parse(journey.content_rules_config); } catch(e){}
                let valuesRules = null;
                try { if (journey.values_rules_config) valuesRules = JSON.parse(journey.values_rules_config); } catch(e){}
                let headers = null;
                try { if (journey.crawler_headers) headers = JSON.parse(journey.crawler_headers); } catch(e){}

                scanOptions = {
                    scanLog: scanLog,
                    headers: headers,
                    cookieSelector: journey.cookie_selector,
                    extraCss: journey.extra_css,
                    cookieStrategy: (journey.cookie_strategy && journey.cookie_strategy !== 'default') ? journey.cookie_strategy : (journey.site_cookie_strategy || 'default'),
                    valuesDictionary: parsedDict,
                    valuesThesaurus: !!journey.values_thesaurus,
                    contentMaxNlpIssues: journey.content_max_nlp_issues !== undefined && journey.content_max_nlp_issues !== null ? parseInt(journey.content_max_nlp_issues) : 20,
                    valuesMaxNlpIssues: journey.values_max_nlp_issues !== undefined && journey.values_max_nlp_issues !== null ? parseInt(journey.values_max_nlp_issues) : 100,
                    contentRulesConfig: contentRules,
                    valuesRulesConfig: valuesRules,
                    contentWhitelist: journey.content_whitelist || '',
                    contentIgnoreUgc: journey.content_ignore_ugc !== undefined ? !!journey.content_ignore_ugc : false,
                    contentExcludeSelectors: journey.content_exclude_selectors || '',
                    engines: {
                        static: journey.engines_static !== undefined ? !!journey.engines_static : true,
                        metadata: journey.engines_metadata !== undefined ? !!journey.engines_metadata : true,
                        content: journey.engines_content !== undefined ? !!journey.engines_content : true,
                        heuristics: journey.engines_heuristics !== undefined ? !!journey.engines_heuristics : true,
                        lighthouse: journey.engines_lighthouse !== undefined ? !!journey.engines_lighthouse : true,
                        journey: journey.engines_journey !== undefined ? !!journey.engines_journey : true,
                        values: journey.values_enabled !== undefined ? !!journey.values_enabled : true,
                        neurodivergence: !!includeNeurodivergence && (journey.engines_neurodivergence !== undefined ? !!journey.engines_neurodivergence : true)
                    },
                    browser: sharedBrowser,
                    scanDelay: scanDelay,
                    includeNeurodivergence: !!includeNeurodivergence && (journey.engines_neurodivergence !== undefined ? !!journey.engines_neurodivergence : true),
                    onCookieDetected: async (platform, selector) => {
                        logger.info(`Job [${page.id}] Journey detected cookie platform: ${platform}`);
                        await db.updateSiteCookieDetection(journey.site_id, platform, selector);
                    }
                };

                if (scanOptions.engines.journey === false) {
                    logger.info(`Job [${page.id}] Journey engine disabled. Skipping scan and retaining existing data.`);
                    await db.updatePageStatus(page.id, 'scanned', 0);
                    const pending = await db.getPendingPageCount(page.site_id);
                    if (pending === 0) {
                        try { await db.captureSnapshot(page.site_id); } catch(e){}
                    }
                    jobsProcessed++;
                    await db.updateHeartbeat(jobsProcessed, workerLimit);
                    return true;
                }

                issues = await scanner.scanJourney(journey, scanOptions);
            } else {
                let parsedDict = {};
                try { if (page.values_dictionary) parsedDict = JSON.parse(page.values_dictionary); } catch(e){}

                let contentRules = null;
                try { if (page.content_rules_config) contentRules = JSON.parse(page.content_rules_config); } catch(e){}
                let valuesRules = null;
                try { if (page.values_rules_config) valuesRules = JSON.parse(page.values_rules_config); } catch(e){}
                let headers = null;
                try { if (page.crawler_headers) headers = JSON.parse(page.crawler_headers); } catch(e){}

                let authType = page.auth_type || 'none';
                let authUsername = page.auth_username || null;
                let authPassword = page.auth_password || null;
                let authLoginUrl = page.auth_login_url || null;
                let authUserSelector = page.auth_user_selector || null;
                let authPassSelector = page.auth_pass_selector || null;
                let authSubmitSelector = page.auth_submit_selector || null;

                if ((authType === 'none' || !authType) && authUsername && authPassword && (authLoginUrl || authUserSelector)) {
                    authType = 'form';
                }

                let targetUrl = page.url;
                if (targetUrl && !/^https?:\/\//i.test(targetUrl)) {
                    const baseUrl = page.site_url || page.url;
                    try {
                        targetUrl = new URL(targetUrl, baseUrl).href;
                    } catch (e) {
                        logger.warn(`Could not resolve relative URL: ${targetUrl} with baseUrl: ${baseUrl}`);
                    }
                }
                if (targetUrl !== page.url) {
                    await db.updatePageUrl(page.id, targetUrl);
                    page.url = targetUrl;
                }

                // Skip scanning if file extension is excluded for this site
                if (page.excluded_extensions) {
                    const exts = page.excluded_extensions.split(',').map(e => e.trim().toLowerCase().replace(/^\./, '')).filter(Boolean);
                    if (exts.length > 0) {
                        try {
                            const pathname = new URL(targetUrl).pathname || '';
                            const lastDot = pathname.lastIndexOf('.');
                            if (lastDot !== -1 && lastDot < pathname.length - 1) {
                                const ext = pathname.substring(lastDot + 1).toLowerCase();
                                if (exts.includes(ext)) {
                                    logger.info(`Skipping excluded file extension (.${ext}) for URL: ${targetUrl}`);
                                    await db.updatePageStatus(page.id, 'excluded');
                                    const pending = await db.getPendingCount(page.site_id);
                                    if (pending === 0) {
                                        try { await db.captureSnapshot(page.site_id); } catch(e){}
                                    }
                                    jobsProcessed++;
                                    await db.updateHeartbeat(jobsProcessed, workerLimit);
                                    return true;
                                }
                            }
                        } catch (e) {}
                    }
                }

                let pageCookies = [];
                let usedCachedCookies = false;
                if (authType === 'form' && authUsername && authPassword) {
                    const siteId = page.site_id;
                    const cachedAuth = siteAuthCookies[siteId];
                    const isStale = cachedAuth && cachedAuth.timestamp && (Date.now() - cachedAuth.timestamp > 30 * 60 * 1000);
                    const shouldRetryFailed = cachedAuth && cachedAuth.failed && cachedAuth.timestamp && (Date.now() - cachedAuth.timestamp > 60 * 1000);

                    if (!cachedAuth || isStale || shouldRetryFailed) {
                        try {
                            const BrowserManager = require('./managers/BrowserManager');
                            const browserInstance = sharedBrowser || await BrowserManager.launch({ siteId, scanLog });
                            const cookies = await BrowserManager.performFormLogin(browserInstance, {
                                siteId,
                                baseUrl: page.site_url || targetUrl,
                                authUsername,
                                authPassword,
                                authLoginUrl,
                                authUserSelector,
                                authPassSelector,
                                authSubmitSelector,
                                cookieSelector: page.cookie_selector,
                                cookieStrategy: page.cookie_strategy,
                                headers,
                                scanLog
                            });
                            if (!sharedBrowser) {
                                await BrowserManager.close(browserInstance, null);
                            }
                            if (cookies && cookies.success) {
                                siteAuthCookies[siteId] = { authenticated: true, cookies, timestamp: Date.now() };
                                pageCookies = cookies;
                                if (scanLog) scanLog.push(`[Worker] Authentication active for site ${siteId} (${cookies.length} session cookie${cookies.length === 1 ? '' : 's'})`);
                            } else {
                                const errReason = (cookies && cookies.errorMessage) ? cookies.errorMessage : 'Form login did not establish active session';
                                siteAuthCookies[siteId] = { failed: true, reason: errReason, timestamp: Date.now() };
                                if (scanLog) scanLog.push(`[Worker] Authentication failed: ${errReason}`);
                            }
                        } catch (authErr) {
                            logger.error(`Failed to perform form login for site ${siteId}: ${authErr.message}`);
                            siteAuthCookies[siteId] = { failed: true, reason: authErr.message, timestamp: Date.now() };
                            if (scanLog) scanLog.push(`[Worker] Authentication error: ${authErr.message}`);
                        }
                    } else if (cachedAuth && (cachedAuth.authenticated || Array.isArray(cachedAuth.cookies))) {
                        pageCookies = cachedAuth.cookies || [];
                        usedCachedCookies = true;
                    }

                    if (siteAuthCookies[siteId]?.failed) {
                        const isLoginPage = authLoginUrl && (
                            targetUrl === authLoginUrl || 
                            targetUrl.replace(/\/+$/, '') === authLoginUrl.replace(/\/+$/, '')
                        );
                        if (!isLoginPage) {
                            const failReason = siteAuthCookies[siteId].reason || 'Form authentication failed';
                            try {
                                await db.suspendSiteRateLimited(siteId, `Authentication Failed: ${failReason}`);
                            } catch (suspErr) {}
                            throw {
                                custom: true,
                                status: 'error',
                                code: 401,
                                reason: `Site authentication failed: ${failReason}`
                            };
                        }
                    }
                }

                scanOptions = {
                    scanLog: scanLog,
                    headers: headers,
                    authType: authType,
                    authUsername: authUsername,
                    authPassword: authPassword,
                    authLoginUrl: authLoginUrl,
                    authUserSelector: authUserSelector,
                    authPassSelector: authPassSelector,
                    authSubmitSelector: authSubmitSelector,
                    cookies: pageCookies,
                    pageId: page.id,
                    siteId: page.site_id, // Ensure siteId is passed
                    cookieSelector: page.cookie_selector,
                    extraCss: page.extra_css,
                    cookieStrategy: page.cookie_strategy,
                    valuesDictionary: parsedDict,
                    valuesThesaurus: !!page.values_thesaurus,
                    contentMaxNlpIssues: page.content_max_nlp_issues !== undefined && page.content_max_nlp_issues !== null ? parseInt(page.content_max_nlp_issues) : 20,
                    valuesMaxNlpIssues: page.values_max_nlp_issues !== undefined && page.values_max_nlp_issues !== null ? parseInt(page.values_max_nlp_issues) : 100,
                    contentRulesConfig: contentRules,
                    valuesRulesConfig: valuesRules,
                    contentWhitelist: page.content_whitelist || '',
                    contentIgnoreUgc: page.content_ignore_ugc !== undefined ? !!page.content_ignore_ugc : false,
                    contentExcludeSelectors: page.content_exclude_selectors || '',
                    engines: {
                        static: page.engines_static !== undefined ? !!page.engines_static : true,
                        metadata: page.engines_metadata !== undefined ? !!page.engines_metadata : true,
                        content: page.engines_content !== undefined ? !!page.engines_content : true,
                        heuristics: page.engines_heuristics !== undefined ? !!page.engines_heuristics : true,
                        lighthouse: page.engines_lighthouse !== undefined ? !!page.engines_lighthouse : true,
                        journey: page.engines_journey !== undefined ? !!page.engines_journey : true,
                        values: page.values_enabled !== undefined ? !!page.values_enabled : true,
                        neurodivergence: !!includeNeurodivergence && (page.engines_neurodivergence !== undefined ? !!page.engines_neurodivergence : true)
                    },
                    browser: sharedBrowser,
                    scanDelay: scanDelay,
                    forcePassive: !!page.force_passive,
                    includeBestPractices: !!includeBestPractices,
                    includeNeurodivergence: !!includeNeurodivergence && (page.engines_neurodivergence !== undefined ? !!page.engines_neurodivergence : true),
                    onCookieDetected: async (platform, selector) => {
                        logger.info(`Job [${page.id}] Detected cookie platform: ${platform}`);
                        await db.updateSiteCookieDetection(page.site_id, platform, selector);
                    }
                };

                try {
                    issues = await scanner.scan(targetUrl, scanOptions);
                } catch (scanErr) {
                    const isAuthLost = scanErr && (scanErr.code === 401 || (scanErr.reason && /authentication lost|redirected to login|auth redirect/i.test(scanErr.reason)));
                    if (isAuthLost && usedCachedCookies && authType === 'form' && authUsername && authPassword) {
                        logger.warn(`Job [${page.id}] Auth session rejected with cached cookies. Evicting cache and re-authenticating...`);
                        delete siteAuthCookies[page.site_id];
                        if (scanLog) scanLog.push(`[Worker] Auth session expired. Logging in again with fresh credentials...`);

                        const BrowserManager = require('./managers/BrowserManager');
                        const browserInstance = sharedBrowser || await BrowserManager.launch({ siteId: page.site_id, scanLog });
                        const freshCookies = await BrowserManager.performFormLogin(browserInstance, {
                            siteId: page.site_id,
                            baseUrl: page.site_url || targetUrl,
                            authUsername,
                            authPassword,
                            authLoginUrl,
                            authUserSelector,
                            authPassSelector,
                            authSubmitSelector,
                            cookieSelector: page.cookie_selector,
                            cookieStrategy: page.cookie_strategy,
                            headers,
                            scanLog
                        });
                        if (!sharedBrowser) {
                            await BrowserManager.close(browserInstance, null);
                        }
                        if (freshCookies && freshCookies.success) {
                            siteAuthCookies[page.site_id] = { authenticated: true, cookies: freshCookies, timestamp: Date.now() };
                            scanOptions.cookies = freshCookies;
                            if (scanLog) scanLog.push(`[Worker] Re-authentication successful (${freshCookies.length} cookies)`);
                            logger.info(`Job [${page.id}] Re-authenticated successfully. Retrying scan for ${targetUrl}...`);
                            issues = await scanner.scan(targetUrl, scanOptions);
                        } else {
                            const errReason = (freshCookies && freshCookies.errorMessage) ? freshCookies.errorMessage : 'Re-authentication failed to yield active session';
                            siteAuthCookies[page.site_id] = { failed: true, reason: errReason, timestamp: Date.now() };
                            if (scanLog) scanLog.push(`[Worker] Re-authentication failed: ${errReason}`);
                            throw scanErr;
                        }
                    } else {
                        if (isAuthLost) {
                            delete siteAuthCookies[page.site_id];
                        }
                        throw scanErr;
                    }
                }
            }

            // Extract Interactivity Metric
            const interactivityIssueIndex = issues.findIndex(i => i.code === 'METRIC_INTERACTIVITY');
            if (interactivityIssueIndex !== -1) {
                const metric = issues[interactivityIssueIndex];
                logger.info(`Found Interactivity Metric for Job [${page.id}]. Parsing...`);
                try {
                    const data = JSON.parse(metric.message);
                    if (data && typeof data.score === 'number') {
                        await db.updateInteractivity(page.id, data.score, data.details);
                        logger.info(`Job [${page.id}] Interactivity Score Saved: ${data.score}`);
                    } else {
                        logger.warn(`Job [${page.id}] Interactivity Metric had invalid score: ${JSON.stringify(data)}`);
                    }
                } catch (e) {
                    logger.warn(`Failed to parse Interactivity Metric for [${page.id}]: ${e.message}. Message was: ${metric.message}`);
                }
                // Remove from standard issues list
                issues.splice(interactivityIssueIndex, 1);
            }

            // Extract Lighthouse Metrics
            const lighthouseMetricIndex = issues.findIndex(i => i.code === 'METRIC_LIGHTHOUSE');
            if (lighthouseMetricIndex !== -1) {
                const metric = issues[lighthouseMetricIndex];
                try {
                    const data = JSON.parse(metric.message);
                    await db.updateLighthouseScores(page.id, data);
                    logger.info(`Job [${page.id}] Lighthouse Scores Saved: ${JSON.stringify(data)}`);
                } catch (e) {
                    logger.warn(`Failed to parse Lighthouse Metric for [${page.id}]: ${e.message}`);
                }
                // Do not splice - we want this saved in the issues table for detail views
            }

            // Extract Metadata Metrics
            const metadataMetricIndex = issues.findIndex(i => i.code === 'METRIC_METADATA');
            if (metadataMetricIndex !== -1) {
                const metric = issues[metadataMetricIndex];
                try {
                    const data = JSON.parse(metric.message);
                    await db.updateMetadata(page.id, data.score, data.data);
                    logger.info(`Job [${page.id}] Metadata Scores Saved: ${data.score}`);
                } catch (e) {
                    logger.warn(`Failed to parse Metadata Metric for [${page.id}]: ${e.message}`);
                }
                // Do not splice - we want this saved in the issues table for detail views
            }

            // Extract Content Complexity Metrics
            const contentMetricIndex = issues.findIndex(i => i.code === 'METRIC_CONTENT_COMPLEXITY');
            if (contentMetricIndex !== -1) {
                const metric = issues[contentMetricIndex];
                try {
                    const data = JSON.parse(metric.message);
                    await db.updateContentMetrics(page.id, data);
                    logger.info(`Job [${page.id}] Content Complexity Metrics Saved.`);
                } catch (e) {
                    logger.warn(`Failed to parse Content Complexity Metric for [${page.id}]: ${e.message}`);
                }
                // Do not splice so it shows in issue summaries
            }

            // Extract Values Adherence Metrics
            const valuesMetricIndex = issues.findIndex(i => i.code === 'METRIC_VALUES_ADHERENCE');
            if (valuesMetricIndex !== -1) {
                const metric = issues[valuesMetricIndex];
                try {
                    const data = JSON.parse(metric.message);
                    await db.updateValuesMetrics(page.id, data);
                    logger.info(`Job [${page.id}] Values Adherence Metrics Saved.`);
                } catch (e) {
                    logger.warn(`Failed to parse Values Adherence Metric for [${page.id}]: ${e.message}`);
                }
                // Remove from standard issues list so it doesn't appear as a "hint"
                issues.splice(valuesMetricIndex, 1);
            }

            logger.info(`Final Issue List for [${page.id}]: ${issues.map(i => i.code).join(', ')}`);
            await db.saveIssues(page.id, issues);
            const duration = Date.now() - startTime;
            await db.updatePageStatus(page.id, 'scanned', duration);
            // Calculate Active vs Remediated vs Informational counts
            const activeIssues = issues.filter(i => (!i.status || i.status === 'active' || i.status === 'needs_review') && !i.code?.startsWith('METRIC_'));
            const activeErrors = activeIssues.filter(i => i.type === 'error').length;
            const activeWarnings = activeIssues.filter(i => i.type === 'warning').length;
            const uniqueActiveRules = new Set(activeIssues.map(i => i.code)).size;
            const remediatedCount = issues.filter(i => i.status && ['ignored', 'remediated', 'false_positive', 'fixed', 'dismissed'].includes(i.status)).length;

            const isFallback = !!scanOptions._isFallbackScan;
            const memoryUsage = Math.round(process.memoryUsage().rss / 1024 / 1024);

            // Engine-level breakdown helper
            const getEngineCounts = (filterFn) => {
                const engIssues = activeIssues.filter(filterFn);
                const uniqueCodes = new Set(engIssues.map(i => i.code)).size;
                return { instances: engIssues.length, rules: uniqueCodes };
            };

            const axeCounts = getEngineCounts(i => i.source_type === 'axe' || i.source_type === 'static');
            const heuristicCounts = getEngineCounts(i => i.source_type === 'heuristic');
            const cogaCounts = getEngineCounts(i => i.source_type === 'coga' || i.code?.startsWith('COGA_') || i.code?.startsWith('COG_') || i.code?.startsWith('coga-') || i.code?.startsWith('cog-'));
            const neuroCounts = getEngineCounts(i => i.source_type === 'neurodivergence' || i.code?.startsWith('NEURO_') || i.code?.startsWith('ADHD_') || i.code?.startsWith('ASD_') || i.code?.startsWith('DYS_') || i.code?.startsWith('neuro-'));
            const contentCounts = getEngineCounts(i => i.source_type === 'content' || i.code?.startsWith('nlp-') || i.code?.startsWith('readability-') || i.code?.startsWith('sentiment-') || i.code?.startsWith('content-'));
            const metadataCounts = getEngineCounts(i => i.source_type === 'metadata' || i.code?.startsWith('og-') || i.code?.startsWith('twitter-') || i.code?.startsWith('meta-') || i.code?.startsWith('seo-'));
            const valuesCounts = getEngineCounts(i => i.source_type === 'values' || i.code?.startsWith('brand-') || i.code?.startsWith('brand_') || i.code?.startsWith('VAL_') || i.code?.startsWith('values-'));
            const insightCounts = getEngineCounts(i => i.source_type === 'insight' || i.source_type === 'lighthouse' || i.code?.startsWith('BP.'));

            if (isFallback) {
                scanLog.push(`[DEGRADED SCAN] Completed via JSDOM fallback (${scanOptions._fallbackReason || 'Puppeteer error/timeout'}). Dynamic heuristics, visual checks & Lighthouse bypassed.`);
                logger.warn(`Job [${page.id}] Completed via JSDOM Fallback (DEGRADED SCAN). Found ${activeIssues.length} active issues (${activeErrors} errors, ${activeWarnings} warnings, ${remediatedCount} remediated). Mem: ${memoryUsage}MB`);
            } else {
                logger.info(`Job [${page.id}] Completed in ${duration}ms. Found ${activeIssues.length} active issues (${activeErrors} errors, ${activeWarnings} warnings, ${remediatedCount} remediated). Mem: ${memoryUsage}MB`);
            }

            scanLog.push(``);
            scanLog.push(`================ SCAN RESULTS SUMMARY ================`);
            scanLog.push(`• Static Accessibility (Axe):  ${axeCounts.instances} violation instances (${axeCounts.rules} rules)`);
            if (scanOptions.engines?.heuristics !== false && !isFallback) {
                scanLog.push(`• Heuristic Accessibility:     ${heuristicCounts.instances} violation instances (${heuristicCounts.rules} rules)`);
            }
            if (scanOptions.engines?.coga !== false) {
                scanLog.push(`• Cognitive & COGA:            ${cogaCounts.instances} violation instances (${cogaCounts.rules} rules)`);
            }
            if (scanOptions.includeNeurodivergence && !isFallback) {
                scanLog.push(`• Neurodivergence:             ${neuroCounts.instances} violation instances (${neuroCounts.rules} rules)`);
            }
            if (scanOptions.engines?.content !== false) {
                scanLog.push(`• Content Insights (NLP):      ${contentCounts.instances} insights (${contentCounts.rules} rules)`);
            }
            if (scanOptions.engines?.metadata !== false) {
                scanLog.push(`• Metadata & Social:           ${metadataCounts.instances} flags (${metadataCounts.rules} rules)`);
            }
            if (scanOptions.engines?.values !== false) {
                scanLog.push(`• Brand Values Adherence:      ${valuesCounts.instances} occurrences (${valuesCounts.rules} rules)`);
            }
            if (scanOptions.engines?.lighthouse !== false && !isFallback) {
                scanLog.push(`• Lighthouse Insights:         ${insightCounts.instances} insights (${insightCounts.rules} rules)`);
            }
            scanLog.push(`------------------------------------------------------`);
            scanLog.push(`• Active Violations:           ${activeErrors} Errors, ${activeWarnings} Warnings (${uniqueActiveRules} unique rules)`);
            if (remediatedCount > 0) {
                scanLog.push(`• Suppressed by Site Rules:    ${remediatedCount} Remediated / Ignored`);
            }
            scanLog.push(`======================================================`);
            scanLog.push(`Done. [Duration: ${(duration / 1000).toFixed(2)}s] [Mem: ${memoryUsage} MB]`);
            const statusMsg = scanLog.join('\n');

            await db.logHistory(page.id, 200, true, statusMsg, duration, activeErrors, activeWarnings);

            // Automatically clear rate_limited / suspension state since this page scan completed successfully!
            try {
                await db.unsuspendSiteRateLimited(page.site_id);
            } catch (unsuspendErr) {
                logger.error(`Failed to automatically unsuspend site ${page.site_id}: ${unsuspendErr.message}`);
            }

            const pending = await db.getPendingPageCount(page.site_id);
            if (pending === 0) {
                logger.info(`Site [${page.site_id}] Scan Complete. Capturing Snapshot...`);
                try {
                    await db.captureSnapshot(page.site_id);
                } catch (snapErr) {
                    logger.error(`Snapshot failed for Site ${page.site_id}: ${snapErr.message}`);
                }
            }

            jobsProcessed++;
            await db.updateHeartbeat(jobsProcessed, workerLimit);
            return true;

        } catch (error) {
            const duration = Date.now() - (typeof startTime !== 'undefined' ? startTime : Date.now());
            const memoryUsage = Math.round(process.memoryUsage().rss / 1024 / 1024);

            // Check for suspension conditions (429, 403, DNS/Connection errors)
            let shouldSuspend = false;
            let suspensionReason = '';
            
            const errorCode = error.code;
            const errorMsg = error.message || '';
            
            if (errorCode === 429) {
                shouldSuspend = true;
                suspensionReason = 'Rate limited (HTTP 429)';
            } else if (errorCode === 403) {
                // Only suspend the entire site if the 403 occurred on the root/homepage/sitemap base URL.
                // Isolated subpages returning 403 will be marked as errors without blocking the rest of the scan.
                const isBaseUrl = page.site_url && (
                    page.url === page.site_url || 
                    page.url === page.site_url + '/' ||
                    page.url.replace(/\/+$/, '') === page.site_url.replace(/\/+$/, '')
                );
                if (isBaseUrl) {
                    shouldSuspend = true;
                    suspensionReason = 'Access Forbidden (HTTP 403 on root URL)';
                }
            } else if (
                errorMsg.includes('ERR_NAME_NOT_RESOLVED') ||
                errorMsg.includes('ERR_CONNECTION_REFUSED') ||
                errorMsg.includes('ERR_CONNECTION_TIMED_OUT') ||
                errorMsg.includes('ERR_ADDRESS_UNREACHABLE') ||
                errorMsg.includes('ERR_TIMED_OUT')
            ) {
                shouldSuspend = true;
                suspensionReason = 'Connection Failed (Host Offline or Invalid URL)';
            }

            if (shouldSuspend && page && page.site_id) {
                try {
                    await db.suspendSiteRateLimited(page.site_id, suspensionReason);
                } catch (suspErr) {
                    logger.error(`Failed to trigger site suspension for site ${page.site_id}: ${suspErr.message}`);
                }
            }

            if (page && page.site_id && (errorCode === 401 || (error.reason && /authentication lost|redirected to login|auth redirect/i.test(error.reason)))) {
                delete siteAuthCookies[page.site_id];
            }

            if (error.custom && error.status) {
                logger.info(`Job [${page.id}] Marked as ${error.status} (${error.code || error.reason || ''})`);
                await db.updatePageStatus(page.id, error.status);
                await db.clearIssues(page.id);
                scanLog.push(`Job marked as ${error.status}: ${error.reason || ''} [Mem: ${memoryUsage}MB]`);
                await db.logHistory(page.id, error.code || 0, false, scanLog.join('\n'), duration, 0, 0);
            } else {
                logger.error(`Job [${page.id}] Failed: ${error.message}`);
                await db.updatePageStatus(page.id, 'error');
                await db.clearIssues(page.id);
                scanLog.push(`Error: ${error.message} [Mem: ${memoryUsage}MB]`);
                await db.logHistory(page.id, 0, false, scanLog.join('\n'), duration, 0, 0);
            }

            try {
                const pending = await db.getPendingPageCount(page.site_id);
                if (pending === 0) {
                    logger.info(`Site [${page.site_id}] Scan Complete (with errors). Capturing Snapshot...`);
                    await db.captureSnapshot(page.site_id);
                }
            } catch (e) { }

            jobsProcessed++;
            await db.updateHeartbeat(jobsProcessed, workerLimit);
            return true;
        }

    } catch (err) {
        logger.error("Fatal Job Error (Continuing loop)", { error: err.message });
        // Don't kill the whole loop for a transient DB/Job error
        return true;
    }
}


/**
 * Checks system memory on Linux. Returns free memory in MB.
 */


function cleanupOldLogs() {
    try {
        const logDir = path.resolve(__dirname, '../logs');
        if (!fs.existsSync(logDir)) return;

        const files = fs.readdirSync(logDir);
        const now = Date.now();
        const MAX_AGE_MS = 7 * 24 * 60 * 60 * 1000; // 7 days

        files.forEach(file => {
            // Match old style: worker-HOSTNAME-PID.log
            // New style: worker-HOSTNAME-slot-N.log
            const isOldStyle = /^worker-.*-\d+\.log$/.test(file) && !file.includes('-slot-');

            if (isOldStyle) {
                const filePath = path.join(logDir, file);
                const stats = fs.statSync(filePath);
                if (now - stats.mtimeMs > MAX_AGE_MS) {
                    try {
                        fs.unlinkSync(filePath);
                        logger.info(`Cleaned up old log file: ${file}`);
                    } catch (e) {
                        logger.warn(`Failed to delete old log ${file}: ${e.message}`);
                    }
                }
            }
        });
    } catch (err) {
        logger.error(`Log cleanup failed: ${err.message}`);
    }
}


// Start
run();
