const sqlite3 = require('sqlite3').verbose();
const path = require('path');
const Logger = require('../Logger');
const logger = new Logger();

// Configuration
const DB_PATH = path.resolve(__dirname, '../db/database.sqlite');

class Database {
    constructor() {
        this.db = null;
    }

    connect() {
        this.db = new sqlite3.Database(DB_PATH, (err) => {
            if (err) {
                logger.error("DB Error:", { error: err.message });
                process.exit(1);
            }
            logger.info("Connected to database.");
        });
    }

    getQueuedJob() {
        return new Promise((resolve, reject) => {
            // Priority: processing (stuck?) > new > queued
            // JOIN with sites to get configuration
            const sql = `
                SELECT p.*, s.cookie_selector, s.extra_css 
                FROM pages p
                JOIN sites s ON p.site_id = s.id
                WHERE p.status IN ('new', 'queued') 
                ORDER BY p.last_checked ASC 
                LIMIT 1
            `;
            this.db.get(sql, [], (err, row) => {
                if (err) {
                    logger.error(err.message);
                    return reject(err);
                }
                resolve(row);
            });
        });
    }

    getJourney(id) {
        return new Promise((resolve, reject) => {
            // Updated to JOIN sites to get cookie settings
            const sql = `
                SELECT j.*, s.cookie_selector, s.extra_css 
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

    updatePageStatus(id, status) {
        return new Promise((resolve, reject) => {
            const NOW = new Date().toISOString().slice(0, 19).replace('T', ' ');
            let sql = `UPDATE pages SET status = ? WHERE id = ?`;
            let params = [status, id];

            if (status === 'scanned') {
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

    saveIssues(pageId, issues) {
        return new Promise((resolve, reject) => {
            this.db.serialize(() => {
                // Clear old issues
                this.db.run(`DELETE FROM issues WHERE page_id = ?`, [pageId]);

                const stmt = this.db.prepare(`INSERT INTO issues (page_id, code, message, context, selector, type, wcag_criteria, line_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?)`);

                issues.forEach(issue => {
                    stmt.run(pageId, issue.code, issue.message, issue.context, issue.selector, issue.type, issue.wcag, issue.lineNumber);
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

    async captureSnapshot(siteId) {
        return new Promise((resolve, reject) => {
            // 1. Calculate Totals & Breakdown
            // We fetch all issue criteria for scanned pages
            const sql = `
                SELECT i.wcag_criteria 
                FROM pages p 
                JOIN issues i ON p.id = i.page_id 
                WHERE p.site_id = ? AND p.status = 'scanned'
            `;

            this.db.all(sql, [siteId], (err, rows) => {
                if (err) return reject(err);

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

                // Get page count separately
                this.db.get("SELECT COUNT(DISTINCT id) as cnt FROM pages WHERE site_id = ? AND status = 'scanned'", [siteId], (err, row) => {
                    if (err) return reject(err);
                    const totalPages = row ? row.cnt : 0;

                    // 2. Insert Snapshot
                    const breakdownJson = JSON.stringify(tagCounts);
                    const insertSql = `INSERT INTO site_stats_history (site_id, total_issues, total_pages, issue_breakdown) VALUES (?, ?, ?, ?)`;

                    this.db.run(insertSql, [siteId, totalIssues, totalPages, breakdownJson], (err) => {
                        if (err) reject(err);
                        else resolve();
                    });
                });
            });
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
        const NOW = Math.floor(Date.now() / 1000);
        this.db.run("INSERT OR REPLACE INTO settings (key, value) VALUES ('worker_last_run', ?)", [NOW], (err) => {
            if (err) logger.error("Heartbeat Error:", { error: err.message });
        });
    }

    resetStuckJobs() {
        return new Promise((resolve) => {
            // Reset any 'processing' jobs back to 'queued' so they can be retried.
            this.db.run("UPDATE pages SET status = 'queued' WHERE status = 'processing'", [], (err) => {
                if (err) logger.error("Reset Stuck Jobs Error:" + err.message);
                else {
                    // logger.info("Reset stuck jobs"); 
                }
                resolve();
            });
        });
    }
}

module.exports = new Database();
