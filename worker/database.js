/**
 * @file database.js
 * @description SQLite abstraction layer for the Node.js worker. Handles atomic job claiming and result persistence.
 * @author FourCore
 */

const sqlite3 = require('sqlite3').verbose();
const path = require('path');
const Logger = require('../Logger');
const logger = new Logger();

// Configuration
const DB_PATH = path.resolve(__dirname, '../db/database.sqlite');

/**
 * Worker Database Manager
 */
class Database {
    constructor() {
        this.db = null;
        this.workerId = null;
    }

    setWorkerId(id) {
        this.workerId = id;
    }

    /**
     * Initialize connection to the SQLite database with WAL mode and busy timeouts.
     * 
     * @returns {Promise<void>}
     */
    connect() {
        return new Promise((resolve, reject) => {
            this.db = new sqlite3.Database(DB_PATH, (err) => {
                if (err) {
                    logger.error("DB Error:", { error: err.message });
                    // If we can't connect, we can't run.
                    if (process.exitCode === undefined) process.exit(1);
                    return reject(err);
                }

                // Fix SQLITE_BUSY: Wait up to 10000ms (10s) for lock
                this.db.serialize(() => {
                    this.db.run("PRAGMA busy_timeout = 10000;");
                    this.db.run("PRAGMA journal_mode = WAL;", (err2) => {
                        if (err2) {
                            logger.warn("Failed to set WAL mode: " + err2.message);
                        } else {
                            logger.info("Connected to database (WAL, Timeout=10s).");
                        }
                        resolve();
                    });
                });
            });
        });
    }

    /**
     * Atomically claim the next available job (new/queued) for this worker.
     * 
     * @returns {Promise<Object|null>} The claimed page record or null if none available.
     */
    getQueuedJob() {
        return new Promise((resolve, reject) => {
            if (!this.workerId) {
                return reject(new Error("Worker ID not set in database instance."));
            }

            this.db.serialize(() => {
                // Use a transaction for atomic claiming
                this.db.run("BEGIN IMMEDIATE", (err) => {
                    if (err) {
                        logger.error("Transaction Start Error:", err.message);
                        return resolve(null);
                    }

                    // 1. Atomic Claim: Find first available and tag with workerId + processing
                    const claimSql = `
                        UPDATE pages 
                        SET status = 'processing', 
                            worker_id = ?, 
                            last_checked = ? 
                        WHERE id = (
                            SELECT p.id 
                            FROM pages p
                            WHERE p.status IN ('new', 'queued') 
                            ORDER BY p.priority DESC, p.last_checked ASC, p.id ASC
                            LIMIT 1
                        )
                    `;
                    const NOW = new Date().toISOString().slice(0, 19).replace('T', ' ');

                    this.db.run(claimSql, [this.workerId, NOW], (err) => {
                        if (err) {
                            logger.error("Claim Error:", err.message);
                            this.db.run("ROLLBACK");
                            return resolve(null);
                        }

                        // 2. Fetch the claimed job
                        const fetchSql = `
                            SELECT p.*, s.cookie_selector, s.extra_css, s.cookie_strategy 
                            FROM pages p
                            JOIN sites s ON p.site_id = s.id
                            WHERE p.worker_id = ? AND p.status = 'processing'
                            LIMIT 1
                        `;
                        this.db.get(fetchSql, [this.workerId], (err2, row) => {
                            if (err2) {
                                logger.error("Fetch Claimed Job Error:", err2.message);
                                this.db.run("ROLLBACK");
                                return reject(err2);
                            }

                            if (!row) {
                                // Nothing claimed, rollback and yield
                                this.db.run("ROLLBACK");
                                return resolve(null);
                            }

                            this.db.run("COMMIT", (commitErr) => {
                                if (commitErr) {
                                    logger.error("Commit Error:", commitErr.message);
                                    this.db.run("ROLLBACK");
                                    return resolve(null);
                                }
                                resolve(row);
                            });
                        });
                    });
                });
            });
        });
    }

    getJourney(id) {
        return new Promise((resolve, reject) => {
            // Updated to JOIN sites to get cookie settings
            const sql = `
                SELECT j.id, j.site_id, j.name, j.steps, j.cookie_strategy, s.cookie_selector, s.extra_css, s.cookie_strategy AS site_cookie_strategy 
                FROM user_journeys j
                JOIN sites s ON j.site_id = s.id
                WHERE j.id = ?
            `;
            this.db.get(sql, [id], (err, row) => {
                if (err) reject(err);
                else {
                    // Parse steps if needed or return raw
                    if (row && row.steps) {
                        try {
                            row.steps = JSON.parse(row.steps);
                        } catch (e) {
                            row.steps = [];
                        }
                    }
                    resolve(row);
                }
            });
        });
    }

    /**
     * Update the scan status and duration for a specific page.
     * 
     * @param {number|string} id - Page ID.
     * @param {string} status - New status (e.g. 'scanned', 'processing').
     * @param {number} [duration=null] - Duration in ms.
     * @returns {Promise<void>}
     */
    updatePageStatus(id, status, duration = null) {
        return new Promise((resolve, reject) => {
            const NOW = new Date().toISOString().slice(0, 19).replace('T', ' ');
            let sql = `UPDATE pages SET status = ? WHERE id = ?`;
            let params = [status, id];

            if (status === 'scanned' || status === 'error' || status === 'excluded' || status === 'unscannable') {
                if (duration !== null) {
                    sql = `UPDATE pages SET status = ?, last_checked = ?, last_scan_duration = ? WHERE id = ?`;
                    params = [status, NOW, duration, id];
                } else {
                    sql = `UPDATE pages SET status = ?, last_checked = ? WHERE id = ?`;
                    params = [status, NOW, id];
                }
            } else if (status === 'processing') {
                sql = `UPDATE pages SET status = ?, last_checked = ? WHERE id = ?`;
                params = [status, NOW, id];
            }

            this.db.run(sql, params, function (err) {
                if (err) {
                    logger.error(err.message);
                    return reject(err);
                }
                resolve();
            });
        });
    }

    updateInteractivity(id, score, details) {
        return new Promise((resolve, reject) => {
            const sql = `UPDATE pages SET interactivity_score = ?, interactivity_details = ? WHERE id = ?`;
            const detailsJson = typeof details === 'object' ? JSON.stringify(details) : details;

            this.db.run(sql, [score, detailsJson, id], (err) => {
                if (err) {
                    logger.error(`Failed to update interactivity for page ${id}: ${err.message}`);
                    // Don't reject, just log error locally so we don't fail the job
                    resolve();
                } else {
                    resolve();
                }
            });
        });
    }

    updateLighthouseScores(id, data) {
        return new Promise((resolve, reject) => {
            const sql = `UPDATE pages SET 
                lighthouse_perf = ?, 
                lighthouse_seo = ?, 
                lighthouse_bp = ?
                WHERE id = ?`;

            this.db.run(sql, [data.performance || 0, data.seo || 0, data.bestPractices || 0, id], (err) => {
                if (err) {
                    logger.error(`Failed to update Lighthouse scores for page ${id}: ${err.message}`);
                    resolve();
                } else {
                    resolve();
                }
            });
        });
    }


    clearIssues(pageId) {
        return new Promise((resolve, reject) => {
            this.db.serialize(() => {
                this.db.run(`DELETE FROM issues WHERE page_id = ?`, [pageId], (err) => {
                    if (err) logger.error(`clearIssues: Delete failed for page ${pageId}:`, err.message);
                });
                this.db.run(`UPDATE pages SET interactivity_score = NULL WHERE id = ?`, [pageId], (err) => {
                    if (err) logger.error(`clearIssues: Update interactivity failed for page ${pageId}:`, err.message);
                });
                resolve();
            });
        });
    }

    /**
     * Batch save accessibility issues found on a page.
     * 
     * @param {number|string} pageId
     * @param {Array} issues - List of issue objects.
     * @returns {Promise<void>}
     */
    saveIssues(pageId, issues) {
        return new Promise((resolve, reject) => {
            this.db.serialize(() => {
                // Clear old issues
                this.db.run(`DELETE FROM issues WHERE page_id = ?`, [pageId]);

                const stmt = this.db.prepare(`INSERT INTO issues (page_id, code, message, context, selector, type, wcag_criteria, line_number, source_type, status, match_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`);

                issues.forEach(issue => {
                    const status = issue.status || (issue.type === 'info' ? 'active' : 'active'); // Default to active
                    const hash = issue.match_hash || "";
                    stmt.run(pageId, issue.code, issue.message, issue.context, issue.selector, issue.type, issue.wcag, issue.lineNumber, issue.source_type || 'static', status, hash);
                });

                stmt.finalize(() => resolve());
            });
        });


    }

    logHistory(pageId, statusCode, success, message, duration, errorCount, warningCount) {
        return new Promise((resolve, reject) => {
            const NOW = new Date().toISOString().slice(0, 19).replace('T', ' ');
            const sql = `INSERT INTO scan_history (page_id, status_code, success, message, duration_ms, error_count, warning_count, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)`;
            this.db.run(sql, [pageId, statusCode, success ? 1 : 0, message, duration, errorCount, warningCount, NOW], (err) => {

                if (err) {
                    logger.error("History Log Error: " + err.message);
                    reject(err);
                } else {
                    resolve();
                }
            });
        });
    }

    claimSiteSchedulingLock(siteId) {
        return new Promise((resolve, reject) => {
            const NOW = new Date().toISOString().slice(0, 19).replace('T', ' ');
            // Claim if: 
            // 1. scheduling_lock_at is NULL OR
            // 2. last_scan_date is older than scheduling_lock_at (safety) OR
            // 3. scheduling_lock_at is older than 10 minutes (safety timeout)
            const sql = `
                UPDATE sites 
                SET scheduling_lock_at = ? 
                WHERE id = ? AND (
                    scheduling_lock_at IS NULL OR 
                    scheduling_lock_at < datetime('now', '-10 minutes')
                )
            `;
            this.db.run(sql, [NOW, siteId], function (err) {
                if (err) {
                    logger.error("Claim Site Lock Error:", err.message);
                    return reject(err);
                }
                // this.changes is the number of rows updated
                resolve(this.changes > 0);
            });
        });
    }

    releaseSiteSchedulingLock(siteId) {
        return new Promise((resolve, reject) => {
            // Effectively release by setting lock to NULL
            const sql = `UPDATE sites SET scheduling_lock_at = NULL WHERE id = ?`;
            this.db.run(sql, [siteId], (err) => {
                if (err) {
                    logger.error("Release Site Lock Error:", err.message);
                    return reject(err);
                }
                resolve();
            });
        });
    }

    // --- Scheduler Methods ---

    getSites() {
        return new Promise((resolve, reject) => {
            this.db.all("SELECT * FROM sites WHERE enabled = 1", [], (err, rows) => {
                if (err) {
                    logger.error("Scheduler Error:", { error: err.message });
                    return reject(err);
                }
                resolve(rows);
            });
        });
    }

    resetStuckJobs() {
        return new Promise((resolve, reject) => {
            // Only reset if it's been in 'processing' for more than 30 minutes
            this.db.serialize(() => {
                const sql = `UPDATE pages SET status = 'queued', worker_id = NULL WHERE status = 'processing' AND last_checked < datetime('now', '-30 minutes')`;
                this.db.run(sql, [], (err) => {
                    if (err) {
                        logger.error("Reset Stuck Jobs Error:", { error: err.message });
                        reject(err);
                    } else {
                        resolve();
                    }
                });
            });
        });
    }

    async captureSnapshot(siteId) {
        return new Promise((resolve, reject) => {
            const that = this;

            // TASK 1: MAIN SITE STATS (Excluding Journeys)
            function captureSiteStats() {
                return new Promise((res, rej) => {
                    logger.debug(`[DEBUG] captureSiteStats: Starting for Site ${siteId}`);
                    const sql = `
                        SELECT i.wcag_criteria 
                        FROM pages p 
                        JOIN issues i ON p.id = i.page_id 
                        WHERE p.site_id = ? AND p.status = 'scanned' AND p.url NOT LIKE 'JOURNEY:%'
                    `;

                    that.db.all(sql, [siteId], (err, rows) => {
                        if (err) {
                            logger.error(`[DEBUG] captureSiteStats Query Error: ${err.message}`);
                            return rej(err);
                        }

                        logger.debug(`[DEBUG] captureSiteStats: Found ${rows.length} issues in raw query`);

                        let totalIssues = 0;
                        let tagCounts = {};

                        rows.forEach(row => {
                            totalIssues++;
                            if (row.wcag_criteria) {
                                const tags = row.wcag_criteria.split(',');
                                tags.forEach(tag => {
                                    const t = tag.trim();
                                    if (t) {
                                        tagCounts[t] = (tagCounts[t] || 0) + 1;
                                    }
                                });
                            }
                        });

                        that.db.get("SELECT COUNT(DISTINCT id) as cnt FROM pages WHERE site_id = ? AND status = 'scanned' AND url NOT LIKE 'JOURNEY:%'", [siteId], (err, row) => {
                            if (err) return rej(err);
                            const totalPages = row ? row.cnt : 0;

                            logger.debug(`[DEBUG] captureSiteStats: Total Pages: ${totalPages}, Total Issues: ${totalIssues}`);

                            // Check for site-wide (simplified logic for worker: simple count approximation or skip)
                            // We'll skip site-wide calc for now or set to 0 to keep it fast, or replicate complex logic if needed.
                            // The PHP side does complex logic. Let's stick to basics here.


                            const breakdownJson = JSON.stringify(tagCounts);
                            // Attempt insert with site_wide_issues (v18+)
                            const insertSql = `INSERT INTO site_stats_history (site_id, total_issues, total_pages, issue_breakdown, site_wide_issues) VALUES (?, ?, ?, ?, 0)`;

                            that.db.run(insertSql, [siteId, totalIssues, totalPages, breakdownJson], function (err) { // Use function() to get this.changes?
                                if (err) {
                                    logger.warn(`[DEBUG] captureSiteStats Primary Insert Failed: ${err.message}`);

                                    // Fallback for v17- schema (missing site_wide_issues column)
                                    // Use looser check just in case message format varies
                                    if (err.message && (err.message.includes('no such column') || err.message.includes('has no column'))) {
                                        logger.warn(`[DEBUG] Schema mismatch: 'site_wide_issues' missing. Falling back to legacy insert.`);
                                        const fallbackSql = `INSERT INTO site_stats_history (site_id, total_issues, total_pages, issue_breakdown) VALUES (?, ?, ?, ?)`;
                                        that.db.run(fallbackSql, [siteId, totalIssues, totalPages, breakdownJson], (err2) => {
                                            if (err2) {
                                                logger.error(`[DEBUG] captureSiteStats Fallback Failed: ${err2.message}`);
                                                rej(err2);
                                            } else {
                                                logger.info(`[DEBUG] captureSiteStats Fallback Success`);
                                                res();
                                            }
                                        });
                                    } else {
                                        rej(err);
                                    }
                                }
                                else {
                                    logger.info(`[DEBUG] captureSiteStats Primary Insert Success`);
                                    res();
                                }
                            });
                        });
                    });
                });
            }

            // TASK 2: JOURNEY STATS
            function captureJourneyStats() {
                return new Promise((res, rej) => {
                    // Fetch journey pages
                    const sql = `
                        SELECT i.wcag_criteria, p.url 
                        FROM pages p 
                        JOIN issues i ON p.id = i.page_id 
                        WHERE p.site_id = ? AND p.status = 'scanned' AND p.url LIKE 'JOURNEY:%'
                    `;

                    that.db.all(sql, [siteId], (err, rows) => {
                        if (err) return rej(err);

                        let totalIssues = 0;
                        let tagCounts = {};

                        rows.forEach(row => {
                            totalIssues++;
                            if (row.wcag_criteria) {
                                const tags = row.wcag_criteria.split(',');
                                tags.forEach(tag => {
                                    const t = tag.trim();
                                    if (t) tagCounts[t] = (tagCounts[t] || 0) + 1;
                                });
                            }
                        });

                        // Count Journeys
                        that.db.get("SELECT COUNT(DISTINCT id) as cnt FROM pages WHERE site_id = ? AND status = 'scanned' AND url LIKE 'JOURNEY:%'", [siteId], (err, row) => {
                            if (err) return rej(err);
                            const totalJourneys = row ? row.cnt : 0;

                            // Estimate total steps? We need to look up the journey definition or count "phantom" pages if we stored steps as pages?
                            // Currently steps are just interactions within one "Page" record (the Journey record).
                            // So we need to sum up step counts from UserJourneys table for these IDs? 
                            // OR we just store 0 for now if complex.
                            // Let's try to get total steps by joining.

                            // We need real step counts. 
                            // Map Page URL JOURNEY:ID to user_journeys.id
                            // This is getting complex for a single query.
                            // Let's do a separate query.

                            that.db.all("SELECT steps FROM user_journeys WHERE site_id = ?", [siteId], (err, jRows) => {
                                if (err) return rej(err);
                                let totalSteps = 0;
                                jRows.forEach(j => {
                                    try {
                                        const s = JSON.parse(j.steps);
                                        if (Array.isArray(s)) totalSteps += s.length;
                                    } catch (e) { }
                                });

                                const breakdownJson = JSON.stringify(tagCounts);
                                const insertSql = `INSERT INTO journey_stats_history (site_id, total_issues, total_journeys, total_steps, issue_breakdown) VALUES (?, ?, ?, ?, ?)`;

                                that.db.run(insertSql, [siteId, totalIssues, totalJourneys, totalSteps, breakdownJson], (err) => {
                                    if (err) rej(err);
                                    else res();
                                });
                            });
                        });
                    });
                });
            }

            // Run both
            Promise.all([captureSiteStats(), captureJourneyStats()])
                .then(() => resolve())
                .catch(err => reject(err));
        });
    }

    resetQueuedPages(siteId) {
        return new Promise((resolve, reject) => {
            const updatePages = `UPDATE pages SET status = 'queued' WHERE site_id = ? AND status != 'queued' AND status != 'processing'`;
            this.db.run(updatePages, [siteId], (err) => {
                if (err) reject(err);
                else resolve();
            });
        });
    }

    queueAllJourneys(siteId) {
        return new Promise((resolve, reject) => {
            this.db.serialize(() => {
                // 1. Ensure all journeys are in the pages table
                const insertSql = `
                    INSERT OR IGNORE INTO pages (site_id, url, status)
                    SELECT site_id, 'JOURNEY:' || id, 'queued'
                    FROM user_journeys
                    WHERE site_id = ?
                `;

                this.db.run(insertSql, [siteId], (err) => {
                    if (err) return reject(err);

                    // 2. Set all journey pages to queued and clear last_checked
                    const updateSql = `
                        UPDATE pages 
                        SET status = 'queued', last_checked = NULL 
                        WHERE site_id = ? AND url LIKE 'JOURNEY:%'
                    `;

                    this.db.run(updateSql, [siteId], (err2) => {
                        if (err2) reject(err2);
                        else resolve();
                    });
                });
            });
        });
    }

    updateLastScan(siteId) {
        return new Promise((resolve, reject) => {
            const updateSite = `UPDATE sites SET last_scan_date = datetime('now') WHERE id = ?`;
            this.db.run(updateSite, [siteId], (err) => {
                if (err) reject(err);
                else resolve();
            });
        });
    }

    hasPendingJobs(siteId) {
        return new Promise((resolve, reject) => {
            this.db.get("SELECT count(*) as count FROM pages WHERE site_id = ? AND status IN ('queued', 'processing')", [siteId], (err, row) => {
                if (err) reject(err);
                else resolve(row?.count > 0);
            });
        });
    }

    getPendingPageCount(siteId) {
        return new Promise((resolve, reject) => {
            // Count pages that are NOT 'scanned', 'error', 'excluded', 'unscannable'
            // or simply: status IN ('queued', 'processing', 'new')
            this.db.get("SELECT count(*) as count FROM pages WHERE site_id = ? AND status IN ('queued', 'processing', 'new')", [siteId], (err, row) => {
                if (err) reject(err);
                else resolve(row ? row.count : 0);
            });
        });
    }

    getSetting(key, defaultValue) {
        return new Promise((resolve) => {
            this.db.get("SELECT value FROM settings WHERE key = ?", [key], (err, row) => {
                if (err || !row) resolve(defaultValue);
                else resolve(row.value);
            });
        });
    }

    updateHeartbeat() {
        return new Promise((resolve) => {
            const NOW_SEC = Math.floor(Date.now() / 1000);
            const NOW_ISO = new Date().toISOString().slice(0, 19).replace('T', ' ');

            this.db.serialize(() => {
                // 1. Global Heartbeat (Legacy compatibility)
                this.db.run("INSERT OR REPLACE INTO settings (key, value) VALUES ('worker_last_run', ?)", [NOW_SEC], (err) => {
                    if (err) logger.error("Global Heartbeat Error:", { error: err.message });
                });

                // 2. Instance Heartbeat
                if (this.workerId) {
                    this.db.run("UPDATE workers SET last_heartbeat = ? WHERE id = ?", [NOW_ISO, this.workerId], (err) => {
                        if (err) logger.error("Instance Heartbeat Error:", { error: err.message });
                    });
                }
                resolve();
            });
        });
    }

    registerWorker(id, hostname, pid) {
        return new Promise((resolve, reject) => {
            const NOW = new Date().toISOString().slice(0, 19).replace('T', ' ');
            // Use INSERT OR REPLACE to handle existing slot IDs
            const sql = `INSERT OR REPLACE INTO workers (id, hostname, pid, last_heartbeat, started_at) VALUES (?, ?, ?, ?, ?)`;
            this.db.run(sql, [id, hostname, pid, NOW, NOW], (err) => {
                if (err) {
                    logger.error("Worker Registration Error:", err.message);
                    reject(err);
                } else {
                    this.workerId = id;
                    logger.info(`Worker Registered: ${id} (PID: ${pid})`);
                    resolve();
                }
            });
        });
    }

    claimWorkerSlot(hostname, maxSlots) {
        return new Promise((resolve, reject) => {
            this.db.serialize(() => {
                // 1. Get potentially active workers
                const sql = `SELECT id, pid, last_heartbeat FROM workers WHERE hostname = ?`;

                this.db.all(sql, [hostname], (err, rows) => {
                    if (err) return reject(err);

                    // 2. Filter for TRULY active workers (Heartbeat < 30s OR PID is still alive)
                    const activeSlots = new Set();
                    const now = Date.now();

                    rows.forEach(row => {
                        const lastHb = new Date(row.last_heartbeat + 'Z').getTime(); // Assume UTC
                        const isHeartbeating = (now - lastHb) < 30000;
                        const isAlive = this.isPidAlive(row.pid);

                        if (isHeartbeating || isAlive) {
                            const match = row.id.match(/-slot-(\d+)$/);
                            if (match) activeSlots.add(parseInt(match[1]));
                        } else {
                            // Genuinely dead - can be ignored/overwritten
                            logger.info(`Cleaning up dead worker slot: ${row.id} (PID ${row.pid} not found)`);
                        }
                    });

                    if (activeSlots.size >= maxSlots) {
                        logger.info(`Worker limit reached [Claim]: ${activeSlots.size}/${maxSlots}.`);
                        return resolve(null);
                    }

                    // 3. Find first free slot
                    let slot = null;
                    for (let i = 1; i <= maxSlots; i++) {
                        if (!activeSlots.has(i)) {
                            slot = i;
                            break;
                        }
                    }

                    if (slot === null) {
                        logger.info("No free slots found despite count check.");
                        return resolve(null);
                    }

                    const workerId = `${hostname}-slot-${slot}`;
                    const pid = process.pid;
                    const NOW = new Date().toISOString().slice(0, 19).replace('T', ' ');

                    // 4. Register immediately
                    const insertSql = `INSERT OR REPLACE INTO workers (id, hostname, pid, last_heartbeat, started_at) VALUES (?, ?, ?, ?, ?)`;
                    this.db.run(insertSql, [workerId, hostname, pid, NOW, NOW], (insErr) => {
                        if (insErr) {
                            logger.error("Atomic Claim Error:", insErr.message);
                            return reject(insErr);
                        }
                        this.workerId = workerId;
                        logger.info(`Worker Claimed Slot: ${workerId} (PID: ${pid})`);
                        resolve({ id: workerId, slot: slot });
                    });
                });
            });
        });
    }

    isPidAlive(pid) {
        if (!pid) return false;
        try {
            process.kill(pid, 0);
            return true;
        } catch (e) {
            return false;
        }
    }

    clearDeadWorkers() {
        return new Promise((resolve) => {
            const sql = `SELECT id, pid, hostname FROM workers`;
            this.db.all(sql, [], (err, rows) => {
                if (err || !rows) return resolve();

                const currentHost = require('os').hostname();
                const toDelete = [];

                rows.forEach(row => {
                    // Only check PIDs on the same host
                    if (row.hostname === currentHost) {
                        if (!this.isPidAlive(row.pid)) {
                            toDelete.push(row.id);
                        }
                    } else {
                        // For other hosts, rely on heartbeat (e.g. > 5 mins)
                        const lastHb = new Date(row.last_heartbeat + 'Z').getTime();
                        if ((Date.now() - lastHb) > 300000) {
                            toDelete.push(row.id);
                        }
                    }
                });

                if (toDelete.length > 0) {
                    const deleteSql = `DELETE FROM workers WHERE id IN (${toDelete.map(() => '?').join(',')})`;
                    this.db.run(deleteSql, toDelete, () => resolve());
                } else {
                    resolve();
                }
            });
        });
    }

    getAvailableWorkerSlot(hostname, maxSlots) {
        // Deprecated in favor of claimWorkerSlot, but keeping for compatibility if needed
        return this.claimWorkerSlot(hostname, maxSlots).then(res => res ? res.slot : null);
    }

    getActiveWorkerCount() {
        return new Promise((resolve, reject) => {
            // Workers that haven't pulsed in 30 seconds are considered dead
            const sql = `SELECT COUNT(*) as cnt FROM workers WHERE last_heartbeat > datetime('now', '-30 seconds')`;
            this.db.get(sql, [], (err, row) => {
                if (err) reject(err);
                else resolve(row.cnt);
            });
        });
    }

    getWorkers() {
        return new Promise((resolve, reject) => {
            const sql = `SELECT * FROM workers WHERE last_heartbeat > datetime('now', '-5 minutes') ORDER BY last_heartbeat DESC`;
            this.db.all(sql, [], (err, rows) => {
                if (err) reject(err);
                else resolve(rows);
            });
        });
    }

    async updateSitePages(siteId, urls, maxPages) {
        return new Promise(async (resolve, reject) => {
            try {
                // 1. Get current active count
                const activeCountRow = await new Promise((res, rej) => {
                    this.db.get("SELECT count(*) as cnt FROM pages WHERE site_id = ? AND status IN ('queued', 'scanned', 'processing', 'new')", [siteId], (err, row) => {
                        if (err) rej(err); else res(row);
                    });
                });
                let currentActive = activeCountRow ? activeCountRow.cnt : 0;

                // 2. Get existing URLs (to avoid duplicates)
                const existingRows = await new Promise((res, rej) => {
                    this.db.all("SELECT url FROM pages WHERE site_id = ?", [siteId], (err, rows) => {
                        if (err) rej(err); else res(rows);
                    });
                });
                const existingSet = new Set(existingRows.map(r => r.url));

                // 3. Process URLs
                let addedQueued = 0;
                let addedDiscovered = 0;

                // 3. Process URLs & Bulk Insert
                // Variables passed to resolve

                const toInsert = [];

                urls.forEach(url => {
                    if (!existingSet.has(url)) {
                        let status = 'discovered';
                        if (currentActive < maxPages) {
                            status = 'queued';
                            currentActive++;
                            addedQueued++;
                        } else {
                            addedDiscovered++;
                        }
                        toInsert.push({ site_id: siteId, url: url, status: status });
                        existingSet.add(url);
                    }
                });

                if (toInsert.length === 0) {
                    return resolve({ queued: 0, discovered: 0 });
                }

                // Batch Insert (Chunk size 50 to stay well within variable limits)
                const chunkSize = 50;
                const chunks = [];
                for (let i = 0; i < toInsert.length; i += chunkSize) {
                    chunks.push(toInsert.slice(i, i + chunkSize));
                }

                const runBatch = async () => {
                    for (const chunk of chunks) {
                        await new Promise((resBatch, rejBatch) => {
                            const placeholders = chunk.map(() => '(?, ?, ?)').join(',');
                            const sql = `INSERT INTO pages (site_id, url, status) VALUES ${placeholders}`;
                            const params = [];
                            chunk.forEach(item => {
                                params.push(item.site_id, item.url, item.status);
                            });

                            this.db.run(sql, params, function (err) {
                                if (err) rejBatch(err);
                                else resBatch();
                            });
                        });
                    }
                };

                runBatch()
                    .then(() => {
                        logger.info(`Crawler Update: Added ${addedQueued} queued, ${addedDiscovered} discovered.`);
                        resolve({ queued: addedQueued, discovered: addedDiscovered });
                    })
            } catch (err) {
                logger.error(`updateSitePages Error: ${err.message}`);
                reject(err);
            }
        });
    }

    updateSiteCookieDetection(siteId, platform, selector) {
        return new Promise((resolve, reject) => {
            const sql = `UPDATE sites SET detected_cookie_platform = ?, detected_cookie_selector = ? WHERE id = ?`;
            this.db.run(sql, [platform, selector, siteId], (err) => {
                if (err) {
                    logger.error(`Failed to update detected cookie settings for site ${siteId}: ${err.message}`);
                    // Don't reject, just log error locally so we don't fail the job
                    resolve();
                } else {
                    logger.info(`Updated Site ${siteId} with detected cookie platform: ${platform}`);
                    resolve();
                }
            });
        });
    }

    recordHourlyPerformance() {
        return new Promise((resolve, reject) => {
            this.db.serialize(() => {
                // Determine the previous hour
                const prevHourStr = new Date(Date.now() - 3600000).toISOString().slice(0, 13) + ':00:00';

                logger.debug(`Recording hourly performance for: ${prevHourStr}`);

                const sql = `
                    INSERT OR REPLACE INTO worker_performance_stats (hour_time, job_count, avg_duration_ms, error_count)
                    SELECT 
                        strftime('%Y-%m-%d %H:00:00', created_at) as hour,
                        COUNT(*) as cnt,
                        AVG(duration_ms) as avg_dur,
                        SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as err_cnt
                    FROM scan_history
                    WHERE created_at >= datetime('now', '-2 hours')
                    GROUP BY hour
                `;

                this.db.run(sql, [], (err) => {
                    if (err) {
                        logger.error(`Failed to record hourly performance: ${err.message}`);
                        reject(err);
                    } else {
                        resolve();
                    }
                });
            });
        });
    }
}

module.exports = new Database();
