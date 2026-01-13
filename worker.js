const sqlite3 = require('sqlite3').verbose();
const axios = require('axios');
const { JSDOM } = require('jsdom');
const axe = require('axe-core');
const path = require('path');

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
        console.error("DB Error:", err.message);
        process.exit(1);
    }
    console.log("Connected to database.");
});

async function run() {
    console.log("Worker started...");
    updateHeartbeat();

    // 1. Run Scheduler (Ported from worker.php)
    await checkSchedule();

    // 2. Get Next Job
    getJob(async (page) => {
        if (!page) {
            console.log("No queued jobs found.");
            return; // Exit, handled by Cron/Scheduler calling script repeatedly
        }

        console.log(`Processing Job: [${page.id}] ${page.url}`);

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
                    console.log(`Job [${page.id}] Completed. Found ${issues.length} issues.`);
                    // Recursive call to process next job immediately? 
                    // Or exit and let scheduler handle it? 
                    // Let's create a loop logic in the run script if we want continuous, 
                    // but for shared hosting, single-pass per invocation is safer to avoid timeout limits.
                    run();
                });
            });

        } catch (error) {
            console.error(`Error processing ${page.url}:`, error.message);
            updatePageStatus(page.id, 'error'); // Or 'new' to retry?
            // Continue to next job despite error?
            run();
        }
    });
}

function getJob(callback) {
    // Priority: processing (stuck?) > new > queued
    // For now, let's just pick 'new' or 'queued'.
    // We assume the PHP scheduler marks them 'queued' based on frequency.
    const sql = `SELECT * FROM pages WHERE status IN ('new', 'queued') ORDER BY last_checked ASC LIMIT 1`;
    db.get(sql, [], (err, row) => {
        if (err) return console.error(err.message);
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
        if (err) console.error(err.message);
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

    // Map Incomplete (Warnings/Needs Review) - Optional, maybe noisy?
    // Let's stick to violations for now to mimic previous behavior, 
    // or maybe map 'minor' impact violations as warnings.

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
                console.error("Scheduler Error:", err.message);
                return resolve();
            }

            for (const site of sites) {
                let shouldScan = false;
                // Parse date or default to 0
                const lastScan = site.last_scan_date ? Math.floor(new Date(site.last_scan_date).getTime() / 1000) : 0;
                const freq = site.frequency || 'hourly';
                const now = Math.floor(Date.now() / 1000);
                const diff = now - lastScan;

                if (freq === 'cron') {
                    if (diff > 300) shouldScan = true; // 5 mins
                } else if (freq === 'hourly') {
                    if (diff > 3600) shouldScan = true;
                } else if (freq === 'daily') {
                    if (diff > 86400) shouldScan = true;
                } else if (freq === 'weekly') {
                    if (diff > 604800) shouldScan = true;
                }

                if (shouldScan) {
                    console.log(`Scheduling scan for site: ${site.name} (${freq})`);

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
        if (err) console.error("Heartbeat Error:", err.message);
    });
}

// Start
run();
