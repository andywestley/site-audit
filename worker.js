const sqlite3 = require('sqlite3').verbose();
const axios = require('axios');
const { JSDOM } = require('jsdom');
const axe = require('axe-core');
const path = require('path');
const Logger = require('./Logger');
const logger = new Logger();

// Configuration
const DB_PATH = path.resolve(__dirname, 'db/database.sqlite');
const AXE_CONFIG = {
    runOnly: {
        type: 'tag',
        values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice']
        // We will adjust this dynamically based on 'settings' later if needed, 
        // for now we standardise on WCAG 2.1 AA + Best Practice
    },
    rules: {
        'color-contrast': { enabled: false } // Disabled because JSDOM cannot render colors accurately
    }
};

// Database Connection
const db = new sqlite3.Database(DB_PATH, (err) => {
    if (err) {
        logger.error("DB Error:", { error: err.message });
        process.exit(1);
    }
    logger.info("Connected to database.");
});

async function run() {
    logger.info("Worker started...");
    updateHeartbeat();

    // 1. Run Scheduler (Ported from worker.php)
    await checkSchedule();

    // 2. Get Next Job
    getJob(async (page) => {
        if (!page) {
            logger.debug("No queued jobs found."); // Changed to debug to reduce noise
            return; // Exit
        }

        logger.info(`Processing Job: [${page.id}] ${page.url}`);

        // Mark Processing
        updatePageStatus(page.id, 'processing');

        try {
            // 3. Fetch Content
            const response = await axios.get(page.url, {
                timeout: 30000,
                headers: { 'User-Agent': 'AccessibilityAnalyser/2.0 (Node)' }
            });
            const html = response.data;

            // 4. Run Axe Analysis
            const issues = await analyze(html, page.url);

            // 5. Save Results
            saveResults(page.id, issues, () => {
                updatePageStatus(page.id, 'scanned', () => {
                    logger.info(`Job [${page.id}] Completed. Found ${issues.length} issues.`);
                    // Recursive call to process next job immediately
                    run();
                });
            });

        } catch (error) {
            logger.error(`Error processing ${page.url}`, { error: error.message });
            updatePageStatus(page.id, 'error');
            // Continue to next job despite error
            run();
        }
    });
}

function getJob(callback) {
    // Priority: processing (stuck?) > new > queued
    const sql = `SELECT * FROM pages WHERE status IN ('new', 'queued') ORDER BY last_checked ASC LIMIT 1`;
    db.get(sql, [], (err, row) => {
        if (err) return logger.error(err.message);
        callback(row);
    });
}

function updatePageStatus(id, status, callback = null) {
    const NOW = new Date().toISOString().slice(0, 19).replace('T', ' ');
    let sql = `UPDATE pages SET status = ? WHERE id = ?`;
    let params = [status, id];

    if (status === 'scanned') {
        sql = `UPDATE pages SET status = ?, last_checked = ? WHERE id = ?`;
        params = [status, NOW, id];
    }

    db.run(sql, params, function (err) {
        if (err) logger.error(err.message);
        if (callback) callback();
    });
}

async function analyze(html, url) {
    const dom = new JSDOM(html, {
        url: url,
        runScripts: "outside-only"
    });
    const { window } = dom;

    // Polyfills
    global.window = window;
    global.document = window.document;
    global.Node = window.Node;
    global.Element = window.Element;
    global.NodeList = window.NodeList;
    global.getComputedStyle = window.getComputedStyle;

    const results = await axe.run(window.document.documentElement, AXE_CONFIG);

    const mappedIssues = [];

    // Map Violations (Errors)
    results.violations.forEach(v => {
        v.nodes.forEach(node => {
            mappedIssues.push({
                code: v.id,
                message: v.help,
                type: 'error', // Axe violations are generally errors
                context: node.html,
                wcag: v.tags.filter(t => t.startsWith('wcag')).join(', ')
            });
        });
    });

    return mappedIssues;
}

function saveResults(pageId, issues, callback) {
    db.serialize(() => {
        // Clear old issues
        db.run(`DELETE FROM issues WHERE page_id = ?`, [pageId]);

        const stmt = db.prepare(`INSERT INTO issues (page_id, code, message, context, type, wcag_criteria) VALUES (?, ?, ?, ?, ?, ?)`);

        issues.forEach(issue => {
            stmt.run(pageId, issue.code, issue.message, issue.context, issue.type, issue.wcag);
        });

        stmt.finalize(callback);
    });
}

// --- Scheduler Logic ---
async function checkSchedule() {
    return new Promise((resolve, reject) => {
        db.all("SELECT * FROM sites WHERE enabled = 1", [], async (err, sites) => {
            if (err) {
                logger.error("Scheduler Error:", { error: err.message });
                return resolve();
            }

            logger.debug(`Scheduler: Checking ${sites.length} sites...`);

            for (const site of sites) {
                let shouldScan = false;

                // Parse Dates
                const lastScanMs = site.last_scan_date ? new Date(site.last_scan_date).getTime() : 0;
                const now = new Date();
                const nowMs = now.getTime();

                // Frequency
                const freq = site.frequency || 'hourly';

                // Target Time Logic (for Daily/Weekly)
                // "00:00" -> HH, MM
                const [targetH, targetM] = (site.scan_time || '00:00').split(':').map(Number);
                const targetTimeToday = new Date(now);
                targetTimeToday.setHours(targetH, targetM, 0, 0);

                logger.debug(`Site [${site.name}]: Freq=${freq}, LastScan=${site.last_scan_date || 'Never'}, Target=${targetTimeToday.toLocaleTimeString()}`);

                if (freq === 'cron') {
                    // Continuous: Always scan if not recently queued (debounce slightly like 1 min? No, user wants IMMEDIATE)
                    // But we must NOT queue if it's currently running.
                    // The query is complex to check if ANY page is currently queued/processing for this site.
                    // Let's rely on standard debounce? 
                    // Or simply: If last scan was > 60s ago? 
                    // User said: "scan everytime the worker starts" (if cron runs every min).
                    // So simply: if last_scan was > 60s ago, we assume previous batch is done? 
                    // Better: Check if site has PENDING jobs.
                    const hasPending = await new Promise(r => {
                        db.get("SELECT count(*) as count FROM pages WHERE site_id = ? AND status IN ('queued', 'processing')", [site.id], (e, row) => r(row?.count > 0));
                    });

                    if (!hasPending) {
                        shouldScan = true;
                    } else {
                        logger.debug(`Site [${site.name}]: Skipped (Jobs still pending)`);
                    }

                } else if (freq === 'hourly') {
                    // Hourly: Simple elapsed time
                    if ((nowMs - lastScanMs) > 3600 * 1000) shouldScan = true;

                } else if (freq === 'daily') {
                    // Daily: Run if NOW >= TargetTime AND LastScan < TargetTime (meaning we haven't run TODAY after target yet)
                    // Actually, LastScan needs to be cleaner.
                    // If LastScan is older than (Now - 24h), definitely run.
                    // If LastScan is today, check if it was before TargetTime (re-run? maybe not).
                    // Logic: If we haven't scanned *since* the most recent TargetTime occurrence.

                    let effectiveTarget = new Date(targetTimeToday);
                    if (now < effectiveTarget) {
                        // Target is in future today, so we look at yesterday's target?
                        // No, we wait for today's target.
                        // So if Now < 02:00, we do nothing.
                    } else {
                        // Now >= 02:00. Have we scanned since 02:00?
                        if (lastScanMs < effectiveTarget.getTime()) {
                            shouldScan = true;
                        }
                    }

                } else if (freq === 'weekly') {
                    // Weekly: Similar to daily but checks 7 days.
                    // Simple logic: If elapsed > 7 days? 
                    // Or specific "On Monday at 02:00"? Currently schema doesn't support "Day of Week".
                    // So just "Once every 7 days after Time".
                    if ((nowMs - lastScanMs) > 7 * 24 * 3600 * 1000) {
                        // Check time constraint
                        let effectiveTarget = new Date(targetTimeToday);
                        if (now >= effectiveTarget) {
                            shouldScan = true;
                        }
                    }
                }

                if (shouldScan) {
                    logger.info(`Scheduling scan for site: ${site.name} (${freq})`);

                    // Reset pages to queued
                    const updatePages = `UPDATE pages SET status = 'queued' WHERE site_id = ? AND status != 'queued' AND status != 'processing'`;
                    await new Promise(r => db.run(updatePages, [site.id], r));

                    // Update site last_scan_date
                    const updateSite = `UPDATE sites SET last_scan_date = datetime('now') WHERE id = ?`;
                    await new Promise(r => db.run(updateSite, [site.id], r));
                }
            }
            resolve();
        });
    });
}

// --- Heartbeat Logic ---
function updateHeartbeat() {
    const NOW = Math.floor(Date.now() / 1000);
    db.run("INSERT OR REPLACE INTO settings (key, value) VALUES ('worker_last_run', ?)", [NOW], (err) => {
        if (err) logger.error("Heartbeat Error:", { error: err.message });
    });
}

// Start
run();
