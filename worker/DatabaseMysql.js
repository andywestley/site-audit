/**
 * @file DatabaseMysql.js
 * @description MySQL abstraction layer for the Node.js worker.
 * @author Site Audit
 */

const mysql = require('mysql2/promise');
const crypto = require('crypto');
const Logger = require('../Logger');
const logger = new Logger();

class DatabaseMysql {
    constructor() {
        this.pool = null;
        this.workerId = null;
    }

    setWorkerId(id) {
        this.workerId = id;
    }

    async connect() {
        try {
            this.pool = mysql.createPool({
                host: process.env.DB_HOST || '127.0.0.1',
                port: process.env.DB_PORT || 3306,
                user: process.env.DB_USERNAME || 'root',
                password: process.env.DB_PASSWORD || '',
                database: process.env.DB_DATABASE || 'site_audit',
                waitForConnections: true,
                connectionLimit: 10,
                queueLimit: 0,
                timezone: 'Z',
                charset: 'utf8mb4'
            });
            // Test connection
            await this.pool.query('SELECT 1');

            // Auto-check and add missing columns to workers table
            try {
                const [cols] = await this.pool.query("SHOW COLUMNS FROM workers LIKE 'jobs_processed'");
                if (!cols || cols.length === 0) {
                    await this.pool.query("ALTER TABLE workers ADD COLUMN jobs_processed INT DEFAULT 0, ADD COLUMN batch_limit INT DEFAULT 0");
                }
            } catch (schemaErr) {}

            logger.info("Connected to MySQL database via mysql2 pool.");
        } catch (err) {
            logger.error("DB Error:", { error: err.message });
            if (process.exitCode === undefined) process.exit(1);
            throw err;
        }
    }

    async getQueuedJob() {
        if (!this.workerId) throw new Error("Worker ID not set in database instance.");
        
        const conn = await this.pool.getConnection();
        try {
            await conn.beginTransaction();

            const claimSql = `
                UPDATE pages 
                SET status = 'processing', 
                    worker_id = ?, 
                    last_checked = CURRENT_TIMESTAMP 
                WHERE id = (
                    SELECT id FROM (
                        SELECT p.id 
                        FROM pages p
                        WHERE p.status IN ('new', 'queued') 
                        ORDER BY p.priority DESC, p.last_checked ASC, p.id ASC
                        LIMIT 1
                    ) as tmp
                )
            `;
            const [result] = await conn.execute(claimSql, [this.workerId]);
            
            if (result.affectedRows === 0) {
                await conn.commit();
                return null;
            }

            const fetchSql = `
                SELECT p.*, s.base_url AS site_url, s.name AS site_name, s.cookie_selector, s.extra_css, s.cookie_strategy, s.values_dictionary, s.values_thesaurus, s.engines_static, s.engines_metadata, s.engines_content, s.engines_heuristics, s.engines_lighthouse, s.engines_journey, s.engines_neurodivergence, s.values_enabled, s.content_max_nlp_issues, s.values_max_nlp_issues, s.content_rules_config, s.values_rules_config, s.crawler_headers, s.content_whitelist, s.auth_type, s.auth_username, s.auth_password, s.auth_login_url, s.auth_user_selector, s.auth_pass_selector, s.auth_submit_selector, s.excluded_extensions, s.content_ignore_ugc, s.content_exclude_selectors
                FROM pages p
                JOIN sites s ON p.site_id = s.id
                WHERE p.worker_id = ? AND p.status = 'processing'
                LIMIT 1
            `;
            const [rows] = await conn.execute(fetchSql, [this.workerId]);
            
            await conn.commit();
            return rows[0] || null;
        } catch (err) {
            await conn.rollback();
            logger.error("Transaction Start Error:", err.message);
            return null;
        } finally {
            conn.release();
        }
    }

    async updatePageUrl(id, url) {
        try {
            await this.pool.execute("UPDATE pages SET url = ? WHERE id = ?", [url, id]);
        } catch (e) {
            logger.warn(`Could not update page [${id}] url to ${url}: ${e.message}`);
        }
    }

    async getJourney(id) {
        const sql = `
            SELECT j.id, j.site_id, j.name, j.steps, j.cookie_strategy, s.cookie_selector, s.extra_css, s.cookie_strategy AS site_cookie_strategy, s.values_dictionary, s.values_thesaurus, s.engines_static, s.engines_metadata, s.engines_content, s.engines_heuristics, s.engines_lighthouse, s.engines_journey, s.engines_neurodivergence, s.values_enabled, s.content_max_nlp_issues, s.values_max_nlp_issues, s.content_rules_config, s.values_rules_config, s.crawler_headers, s.content_whitelist, s.auth_type, s.auth_username, s.auth_password, s.auth_login_url, s.auth_user_selector, s.auth_pass_selector, s.auth_submit_selector, s.excluded_extensions, s.content_ignore_ugc, s.content_exclude_selectors
            FROM user_journeys j
            JOIN sites s ON j.site_id = s.id
            WHERE j.id = ?
        `;
        try {
            const [rows] = await this.pool.execute(sql, [id]);
            const row = rows[0];
            if (row && row.steps) {
                try {
                    row.steps = JSON.parse(row.steps);
                } catch (e) {
                    row.steps = [];
                }
            }
            return row || null;
        } catch (err) {
            throw err;
        }
    }

    async updatePageStatus(id, status, duration = null) {
        let sql = `UPDATE pages SET status = ?, worker_id = NULL WHERE id = ?`;
        let params = [status, id];

        if (status === 'scanned' || status === 'error' || status === 'excluded' || status === 'unscannable' || status === 'skipped') {
            if (duration !== null) {
                sql = `UPDATE pages SET status = ?, worker_id = NULL, last_checked = CURRENT_TIMESTAMP, last_scan_duration = ?, priority = 0 WHERE id = ?`;
                params = [status, duration, id];
            } else {
                sql = `UPDATE pages SET status = ?, worker_id = NULL, last_checked = CURRENT_TIMESTAMP, priority = 0 WHERE id = ?`;
                params = [status, id];
            }
        } else if (status === 'processing') {
            sql = `UPDATE pages SET status = ?, last_checked = CURRENT_TIMESTAMP WHERE id = ?`;
            params = [status, id];
        }

        try {
            await this.pool.execute(sql, params);
        } catch (err) {
            logger.error(err.message);
            throw err;
        }
    }


    async updateInteractivity(id, score, details) {
        const sql = `UPDATE pages SET interactivity_score = ?, interactivity_details = ? WHERE id = ?`;
        const detailsJson = typeof details === 'object' ? JSON.stringify(details) : details;
        try {
            await this.pool.execute(sql, [score, detailsJson, id]);
        } catch (err) {
            logger.error(`Failed to update interactivity for page ${id}: ${err.message}`);
        }
    }

    async updateLighthouseScores(id, data) {
        const sql = `UPDATE pages SET lighthouse_perf = ?, lighthouse_seo = ?, lighthouse_bp = ? WHERE id = ?`;
        try {
            await this.pool.execute(sql, [data.performance || 0, data.seo || 0, data.bestPractices || 0, id]);
        } catch (err) {
            logger.error(`Failed to update Lighthouse scores for page ${id}: ${err.message}`);
        }
    }

    async updateContentMetrics(id, data) {
        const sql = `UPDATE pages SET content_word_count = ?, content_reading_time = ?, content_flesch_kincaid = ?, content_language = ? WHERE id = ?`;
        try {
            await this.pool.execute(sql, [data.word_count || 0, data.reading_time_minutes || 0, data.flesch_kincaid_grade || 0, data.primary_language_detected || 'und', id]);
        } catch (err) {
            logger.error(`Failed to update Content Metrics for page ${id}: ${err.message}`);
        }
    }

    async updateMetadata(id, score, details) {
        const sql = `UPDATE pages SET og_score = ?, og_details = ? WHERE id = ?`;
        const detailsJson = typeof details === 'object' ? JSON.stringify(details) : details;
        try {
            await this.pool.execute(sql, [score, detailsJson, id]);
        } catch (err) {
            logger.error(`Failed to update metadata for page ${id}: ${err.message}`);
        }
    }

    async updateValuesMetrics(id, metrics) {
        const metricsObj = typeof metrics === 'string' ? JSON.parse(metrics) : metrics;
        const metricsJson = JSON.stringify(metricsObj);
        
        let avgScore = null;
        if (metricsObj && typeof metricsObj === 'object') {
            const vals = Object.values(metricsObj);
            if (vals.length > 0) {
                const sum = vals.reduce((acc, curr) => acc + (curr.score || 0), 0);
                avgScore = Math.round(sum / vals.length);
            }
        }

        const sql = `UPDATE pages SET values_metrics = ?, values_score = ? WHERE id = ?`;
        try {
            await this.pool.execute(sql, [metricsJson, avgScore, id]);
        } catch (err) {
            logger.error(`Failed to update Values Metrics for page ${id}: ${err.message}`);
        }
    }

    async clearIssues(pageId) {
        const conn = await this.pool.getConnection();
        try {
            await conn.beginTransaction();
            await conn.execute(`DELETE FROM issues WHERE page_id = ?`, [pageId]);
            await conn.execute(`UPDATE pages SET interactivity_score = NULL WHERE id = ?`, [pageId]);
            await conn.commit();
        } catch (err) {
            await conn.rollback();
            logger.error(`clearIssues: Failed for page ${pageId}:`, err.message);
        } finally {
            conn.release();
        }
    }

    generateMatchHash(code, selector, context) {
        let stableContext = (context || '').trim();
        if (stableContext.includes('|||')) {
            const parts = stableContext.split('|||');
            const snippet = (parts[0] || '').trim();
            const message = (parts[1] || '').trim();
            let metaHtml = '';
            if (parts[2]) {
                try {
                    const meta = JSON.parse(parts[2]);
                    if (meta && meta.html) metaHtml = meta.html.trim();
                } catch (e) {}
            }
            stableContext = `${snippet}|${message}${metaHtml ? '|' + metaHtml : ''}`;
        }
        const normalizedContext = stableContext.replace(/\s+/g, ' ');
        return crypto.createHash('sha256').update(`${code || ''}|${selector || ''}|${normalizedContext}`).digest('hex');
    }

    partMatches(storedPart, queryPart) {
        if (!storedPart || !queryPart) return false;
        if (queryPart.startsWith('.')) {
            const className = queryPart.slice(1).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            return new RegExp(`(?:\\.|#|^)${className}(?:\\.|#|:|$)`).test(storedPart);
        }
        if (queryPart.startsWith('#')) {
            const idName = queryPart.slice(1).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            return new RegExp(`(?:\\.|#|^)${idName}(?:\\.|#|:|$)`).test(storedPart);
        }
        const tagName = queryPart.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        return new RegExp(`^${tagName}(?:\\.|#|:|$)`).test(storedPart);
    }

    matchSelector(stored, query) {
        if (!stored || !query) return false;
        stored = stored.trim();
        query = query.trim();
        if (!stored || !query) return false;
        if (stored === query) return true;

        const queryParts = query.split(/[\s>]+/).filter(Boolean);
        const storedParts = stored.split(/[\s>]+/).filter(Boolean);
        if (!queryParts.length || !storedParts.length) return false;

        const lastQueryPart = queryParts[queryParts.length - 1];
        const lastStoredPart = storedParts[storedParts.length - 1];
        if (!this.partMatches(lastStoredPart, lastQueryPart)) return false;

        if (storedParts.length === 1) return true;

        let storedIndex = 0;
        let matchedParts = 0;
        const ancestorQueryParts = queryParts.slice(0, -1);
        const ancestorStoredParts = storedParts.slice(0, -1);

        for (const qPart of ancestorQueryParts) {
            let found = false;
            for (let i = storedIndex; i < ancestorStoredParts.length; i++) {
                if (this.partMatches(ancestorStoredParts[i], qPart)) {
                    storedIndex = i + 1;
                    matchedParts++;
                    found = true;
                    break;
                }
            }
            if (!found) return false;
        }

        return matchedParts === ancestorQueryParts.length;
    }

    matchRemediationRule(issue, hash, pageUrl, rules) {
        if (!rules || !rules.length) return null;

        // 1. Selector-based rules first
        for (const rule of rules) {
            if (rule.css_selector && issue.selector) {
                if (this.matchSelector(issue.selector, rule.css_selector)) {
                    if (rule.scope === 'site') {
                        return rule;
                    } else if (rule.scope === 'page' && rule.page_url === pageUrl) {
                        return rule;
                    } else if (rule.scope === 'instance' && rule.page_url === pageUrl && rule.match_hash === hash) {
                        return rule;
                    }
                }
            }
        }

        // 2. Hash / Code based rules
        for (const rule of rules) {
            if (!rule.css_selector) {
                const hashMatch = rule.match_hash && rule.match_hash === hash;
                const codeMatch = rule.issue_code && rule.issue_code === issue.code;

                if (rule.scope === 'site') {
                    if (hashMatch || codeMatch) return rule;
                } else if (rule.scope === 'page' && rule.page_url === pageUrl) {
                    if (hashMatch || codeMatch) return rule;
                } else if (rule.scope === 'instance' && rule.page_url === pageUrl) {
                    if (hashMatch) return rule;
                }
            }
        }

        return null;
    }

    matchTagRules(issue, hash, pageUrl, tagRules) {
        if (!tagRules || !tagRules.length) return [];
        const matchedTags = new Set();

        // 1. Selector-based rules
        for (const rule of tagRules) {
            if (rule.css_selector && issue.selector) {
                if (this.matchSelector(issue.selector, rule.css_selector)) {
                    if (rule.scope === 'site') {
                        matchedTags.add(rule.tag_slug);
                    } else if (rule.scope === 'page' && rule.page_url === pageUrl) {
                        matchedTags.add(rule.tag_slug);
                    } else if (rule.scope === 'instance' && rule.page_url === pageUrl && rule.match_hash === hash) {
                        matchedTags.add(rule.tag_slug);
                    }
                }
            }
        }

        // 2. Hash / Code based rules
        for (const rule of tagRules) {
            if (!rule.css_selector) {
                const hashMatch = rule.match_hash && rule.match_hash === hash;
                const codeMatch = rule.issue_code && rule.issue_code === issue.code;

                if (rule.scope === 'site') {
                    if (hashMatch || codeMatch) matchedTags.add(rule.tag_slug);
                } else if (rule.scope === 'page' && rule.page_url === pageUrl) {
                    if (hashMatch || codeMatch) matchedTags.add(rule.tag_slug);
                } else if (rule.scope === 'instance' && rule.page_url === pageUrl) {
                    if (hashMatch) matchedTags.add(rule.tag_slug);
                }
            }
        }

        return Array.from(matchedTags);
    }

    async saveIssues(pageId, issues) {
        const conn = await this.pool.getConnection();
        try {
            await conn.beginTransaction();

            const [pageRows] = await conn.execute(`SELECT site_id, url FROM pages WHERE id = ?`, [pageId]);
            const pageInfo = pageRows && pageRows[0] ? pageRows[0] : null;
            let rules = [];
            let tagRules = [];
            if (pageInfo && pageInfo.site_id) {
                const [ruleRows] = await conn.execute(`SELECT scope, match_hash, page_url, issue_code, new_status, css_selector FROM remediation_rules WHERE site_id = ?`, [pageInfo.site_id]);
                rules = ruleRows || [];
                const [tagRuleRows] = await conn.execute(`SELECT scope, match_hash, page_url, issue_code, tag_slug, css_selector FROM issue_tag_rules WHERE site_id = ?`, [pageInfo.site_id]);
                tagRules = tagRuleRows || [];
            }

            await conn.execute(`DELETE FROM issues WHERE page_id = ?`, [pageId]);
            
            const insertSql = `INSERT INTO issues (page_id, code, message, context, selector, type, wcag_criteria, line_number, source_type, status, match_hash, tags) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`;
            
            const codeCounts = {};
            for (const issue of issues) {
                let status = issue.status || 'active';
                let hash = issue.match_hash || "";
                if (!hash && issue.code) {
                    hash = this.generateMatchHash(issue.code, issue.selector || "", issue.context || "");
                }

                if (status === 'active' && rules.length > 0 && pageInfo) {
                    const matchedRule = this.matchRemediationRule(issue, hash, pageInfo.url, rules);
                    if (matchedRule) {
                        status = matchedRule.new_status;
                    }
                }

                let tagList = [];
                if (tagRules.length > 0 && pageInfo) {
                    tagList = this.matchTagRules(issue, hash, pageInfo.url, tagRules);
                }
                const tagStr = tagList.length > 0 ? tagList.join(',') : null;
                
                const valCode = issue.code !== undefined ? issue.code : null;
                const valMessage = issue.message !== undefined ? issue.message : null;
                const valContext = issue.context !== undefined ? issue.context : null;
                const valSelector = issue.selector !== undefined ? issue.selector : null;
                const valType = issue.type !== undefined ? issue.type : null;
                const valWcag = issue.wcag !== undefined ? issue.wcag : null;
                const valLineNumber = (issue.lineNumber !== undefined ? issue.lineNumber : (issue.line_number !== undefined ? issue.line_number : null));
                const valSourceType = issue.source_type !== undefined ? issue.source_type : 'static';

                await conn.execute(insertSql, [pageId, valCode, valMessage, valContext, valSelector, valType, valWcag, valLineNumber, valSourceType, status, hash || null, tagStr]);

                issue.status = status;
                issue.match_hash = hash || null;

                if (valCode && status === 'active') {
                    codeCounts[valCode] = (codeCounts[valCode] || 0) + 1;
                }
            }

            // Log page-level issue stats history
            const pageHistSql = "INSERT INTO page_issue_stats_history (page_id, issue_code, instance_count, recorded_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP)";
            for (const [code, count] of Object.entries(codeCounts)) {
                await conn.execute(pageHistSql, [pageId, code, count]);
            }

            await conn.commit();
        } catch (err) {
            await conn.rollback();
            logger.error(`saveIssues failed for page ${pageId}:`, err.message);
            throw err;
        } finally {
            conn.release();
        }
    }

    async logHistory(pageId, statusCode, success, message, duration, errorCount, warningCount) {
        const sql = `INSERT INTO scan_history (page_id, status_code, success, message, duration_ms, error_count, warning_count, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)`;
        try {
            await this.pool.execute(sql, [pageId, statusCode, success ? 1 : 0, message, duration, errorCount, warningCount]);
        } catch (err) {
            logger.error("History Log Error: " + err.message);
            throw err;
        }
    }

    async claimSiteSchedulingLock(siteId) {
        const sql = `
            UPDATE sites 
            SET scheduling_lock_at = CURRENT_TIMESTAMP 
            WHERE id = ? AND (
                scheduling_lock_at IS NULL OR 
                scheduling_lock_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE)
            )
        `;
        try {
            const [result] = await this.pool.execute(sql, [siteId]);
            return result.affectedRows > 0;
        } catch (err) {
            logger.error("Claim Site Lock Error:", err.message);
            throw err;
        }
    }

    async releaseSiteSchedulingLock(siteId) {
        const sql = `UPDATE sites SET scheduling_lock_at = NULL WHERE id = ?`;
        try {
            await this.pool.execute(sql, [siteId]);
        } catch (err) {
            logger.error("Release Site Lock Error:", err.message);
            throw err;
        }
    }

    async suspendSiteRateLimited(siteId, reason) {
        try {
            await this.pool.execute("UPDATE sites SET rate_limited = 1, suspension_reason = ? WHERE id = ?", [reason, siteId]);
            await this.pool.execute("UPDATE pages SET status = 'skipped', worker_id = NULL WHERE site_id = ? AND status IN ('queued', 'processing')", [siteId]);
            logger.info(`Site [${siteId}] suspended due to: ${reason}. Pending jobs canceled.`);
        } catch (err) {
            logger.error(`Failed to suspend site ${siteId}:`, err.message);
            throw err;
        }
    }

    async unsuspendSiteRateLimited(siteId) {
        try {
            await this.pool.execute("UPDATE sites SET rate_limited = 0, suspension_reason = NULL WHERE id = ?", [siteId]);
            logger.info(`Site [${siteId}] unsuspended.`);
        } catch (err) {
            logger.error(`Failed to unsuspend site ${siteId}:`, err.message);
            throw err;
        }
    }

    async getSites() {
        try {
            const [rows] = await this.pool.query("SELECT * FROM sites WHERE enabled = 1 AND rate_limited = 0");
            return rows;
        } catch (err) {
            logger.error("Scheduler Error:", { error: err.message });
            throw err;
        }
    }

    async resetStuckJobs(role = 'scanner') {
        const conn = await this.pool.getConnection();
        try {
            await conn.beginTransaction();
            if (role === 'exporter') {
                const sql = `UPDATE export_jobs SET status = 'queued', worker_id = NULL WHERE status = 'processing' AND started_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)`;
                await conn.execute(sql);
            } else {
                const sql = `UPDATE pages SET status = 'queued', worker_id = NULL WHERE status = 'processing' AND last_checked < DATE_SUB(NOW(), INTERVAL 5 MINUTE)`;
                await conn.execute(sql);
            }
            await conn.commit();
        } catch (err) {
            await conn.rollback();
            logger.error("Reset Stuck Jobs Error:", { error: err.message });
            throw err;
        } finally {
            conn.release();
        }
    }

    async captureSnapshot(siteId) {
        try {
            const engines = ['static', 'heuristic', 'journey', 'insights', 'metadata', 'content', 'values', 'neurodivergence', 'coga', 'ux'];
            for (const engine of engines) {
                await this.captureTypedSnapshot(siteId, engine);
            }
        } catch (err) {
            throw err;
        }
    }

    async captureTypedSnapshot(siteId, sourceType) {
        const urlFilter = (sourceType === 'heuristic' || sourceType === 'journey' || sourceType === 'neurodivergence') ? "1=1" : "p.url NOT LIKE 'JOURNEY:%'";
        let engineSql = "";
        switch (sourceType) {
            case 'static': engineSql = "i.source_type IN ('static', 'axe')"; break;
            case 'journey': engineSql = "(i.source_type = 'journey' OR p.url LIKE 'JOURNEY:%')"; break;
            case 'heuristic': engineSql = "i.source_type = 'heuristic' AND p.url NOT LIKE 'JOURNEY:%' AND i.code NOT LIKE 'BP.%'"; break;
            case 'insights': engineSql = "(i.code LIKE 'BP.%' OR i.source_type IN ('insight', 'lighthouse'))"; break;
            case 'metadata': engineSql = "i.source_type = 'metadata'"; break;
            case 'content': engineSql = "i.source_type = 'content'"; break;
            case 'values': engineSql = "i.source_type = 'values'"; break;
            case 'neurodivergence': engineSql = "i.source_type = 'neurodivergence'"; break;
            case 'coga': engineSql = "i.source_type = 'coga'"; break;
            case 'ux': engineSql = "i.source_type = 'ux'"; break;
            default: engineSql = "1=1";
        }

        const sql = `
            SELECT i.wcag_criteria, i.code, i.message
            FROM pages p 
            JOIN issues i ON p.id = i.page_id 
            WHERE p.site_id = ? AND p.status = 'scanned' AND ${urlFilter} AND ${engineSql}
        `;

        try {
            const [rows] = await this.pool.execute(sql, [siteId]);

            let totalIssues = rows.length;
            let tagCounts = {};
            let uniqueTagCounts = {};
            let codeCounts = {};
            let uniqueTracker = {};
            let globalUniqueTracker = new Set();

            rows.forEach(row => {
                const code = row.code;
                const signature = row.code;
                globalUniqueTracker.add(signature);
                
                codeCounts[code] = (codeCounts[code] || 0) + 1;

                if (row.wcag_criteria) {
                    const tags = row.wcag_criteria.split(',');
                    if (sourceType === 'heuristic') tags.push(code);

                    tags.forEach(tag => {
                        const t = tag.trim();
                        if (!t) return;
                        tagCounts[t] = (tagCounts[t] || 0) + 1;

                        if (!uniqueTracker[t]) uniqueTracker[t] = new Set();
                        if (!uniqueTracker[t].has(signature)) {
                            uniqueTracker[t].add(signature);
                            uniqueTagCounts[t] = (uniqueTagCounts[t] || 0) + 1;
                        }
                    });
                }
            });

            const totalUnique = globalUniqueTracker.size;

            const [pageCountRows] = await this.pool.query("SELECT COUNT(DISTINCT id) as cnt FROM pages WHERE site_id = ? AND status = 'scanned'", [siteId]);
            const totalPages = pageCountRows[0] ? pageCountRows[0].cnt : 0;

            const breakdownJson = JSON.stringify(tagCounts);
            const uniqueJson = JSON.stringify(uniqueTagCounts);

            const insertSql = `
                INSERT INTO site_stats_history 
                (site_id, total_issues, total_pages, total_unique_issues, issue_breakdown, unique_breakdown, source_type, site_wide_issues) 
                VALUES (?, ?, ?, ?, ?, ?, ?, 0)
            `;

            await this.pool.execute(insertSql, [siteId, totalIssues, totalPages, totalUnique, breakdownJson, uniqueJson, sourceType]);
            
            await this.captureIssueStats(siteId, codeCounts);

        } catch (err) {
            logger.error(`Snapshot Failed (${sourceType}): ${err.message}`);
            throw err;
        }
    }

    async captureIssueStats(siteId, codeCounts) {
        const conn = await this.pool.getConnection();
        try {
            await conn.beginTransaction();
            const insertSql = "INSERT INTO issue_stats_history (site_id, issue_code, instance_count, recorded_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP)";
            for (const [code, count] of Object.entries(codeCounts)) {
                await conn.execute(insertSql, [siteId, code, count]);
            }
            await conn.commit();
        } catch (err) {
            await conn.rollback();
            logger.warn(`Issue stats capture failed: ${err.message}`);
        } finally {
            conn.release();
        }
    }

    async resetQueuedPages(siteId) {
        const updatePages = `UPDATE pages SET status = 'queued' WHERE site_id = ? AND status != 'queued' AND status != 'processing' AND status != 'excluded'`;
        try {
            await this.pool.execute(updatePages, [siteId]);
        } catch (err) {
            throw err;
        }
    }

    async queueAllJourneys(siteId) {
        const conn = await this.pool.getConnection();
        try {
            await conn.beginTransaction();
            const insertSql = `
                INSERT IGNORE INTO pages (site_id, url, status)
                SELECT site_id, CONCAT('JOURNEY:', id), 'queued'
                FROM user_journeys
                WHERE site_id = ?
            `;
            await conn.execute(insertSql, [siteId]);

            const updateSql = `
                UPDATE pages 
                SET status = 'queued', last_checked = NULL 
                WHERE site_id = ? AND url LIKE 'JOURNEY:%'
            `;
            await conn.execute(updateSql, [siteId]);
            await conn.commit();
        } catch (err) {
            await conn.rollback();
            throw err;
        } finally {
            conn.release();
        }
    }

    async updateLastScan(siteId) {
        const updateSite = `UPDATE sites SET last_scan_date = NOW() WHERE id = ?`;
        try {
            await this.pool.execute(updateSite, [siteId]);
        } catch (err) {
            throw err;
        }
    }

    async hasPendingJobs(siteId) {
        try {
            const [rows] = await this.pool.query("SELECT count(*) as count FROM pages WHERE site_id = ? AND status IN ('queued', 'processing')", [siteId]);
            return rows[0]?.count > 0;
        } catch (err) {
            throw err;
        }
    }

    async getPendingPageCount(siteId) {
        try {
            const [rows] = await this.pool.query("SELECT count(*) as count FROM pages WHERE site_id = ? AND status IN ('queued', 'processing', 'new')", [siteId]);
            return rows[0] ? rows[0].count : 0;
        } catch (err) {
            throw err;
        }
    }

    async getSetting(key, defaultValue) {
        try {
            const [rows] = await this.pool.query("SELECT value FROM settings WHERE `key` = ?", [key]);
            if (!rows.length) return defaultValue;
            return rows[0].value;
        } catch (err) {
            return defaultValue;
        }
    }

    async getLockedSchedulerHours() {
        const raw = await this.getSetting('locked_scheduler_hours', '');
        if (!raw) return [];
        return raw.split(',')
            .map(h => parseInt(h.trim()))
            .filter(h => !isNaN(h) && h >= 0 && h <= 23);
    }


    async setSetting(key, value) {
        try {
            await this.pool.query("INSERT INTO settings (`key`, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)", [key, String(value)]);
            return true;
        } catch (err) {
            logger.error("Error writing setting:", { key, error: err.message });
            return false;
        }
    }

    async updateHeartbeat(jobsProcessed = null, batchLimit = null) {
        const NOW_SEC = Math.floor(Date.now() / 1000);

        const conn = await this.pool.getConnection();
        try {
            await conn.beginTransaction();
            await conn.execute("INSERT INTO settings (`key`, value) VALUES ('worker_last_run', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)", [NOW_SEC]);
            if (this.workerId) {
                if (jobsProcessed !== null && batchLimit !== null) {
                    await conn.execute("UPDATE workers SET last_heartbeat = CURRENT_TIMESTAMP, jobs_processed = ?, batch_limit = ? WHERE id = ?", [jobsProcessed, batchLimit, this.workerId]);
                } else if (jobsProcessed !== null) {
                    await conn.execute("UPDATE workers SET last_heartbeat = CURRENT_TIMESTAMP, jobs_processed = ? WHERE id = ?", [jobsProcessed, this.workerId]);
                } else {
                    await conn.execute("UPDATE workers SET last_heartbeat = CURRENT_TIMESTAMP WHERE id = ?", [this.workerId]);
                }
            }
            await conn.commit();
        } catch (err) {
            await conn.rollback();
            logger.error("Heartbeat Error:", { error: err.message });
        } finally {
            conn.release();
        }
    }

    async registerWorker(id, hostname, pid, role = 'scanner', batchLimit = 0) {
        const sql = `INSERT INTO workers (id, hostname, pid, last_heartbeat, started_at, role, jobs_processed, batch_limit) VALUES (?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, ?, 0, ?) 
                     ON DUPLICATE KEY UPDATE last_heartbeat = CURRENT_TIMESTAMP, pid = VALUES(pid), batch_limit = VALUES(batch_limit)`;
        try {
            await this.pool.execute(sql, [id, hostname, pid, role, batchLimit]);
            this.workerId = id;
            this.workerRole = role;
            logger.info(`Worker Registered: ${id} (Role: ${role}, PID: ${pid})`);
        } catch (err) {
            logger.error("Worker Registration Error:", err.message);
            throw err;
        }
    }

    async claimWorkerSlot(hostname, maxSlots, role = 'scanner', batchLimit = 0) {
        const conn = await this.pool.getConnection();
        try {
            await conn.beginTransaction();
            const sql = `SELECT id, pid, last_heartbeat FROM workers WHERE hostname = ? AND role = ?`;
            const [rows] = await conn.query(sql, [hostname, role]);
            
            const activeSlots = new Set();
            const now = Date.now();

            rows.forEach(row => {
                const lastHb = new Date(row.last_heartbeat + 'Z').getTime(); 
                const isHeartbeating = (now - lastHb) < 30000;
                const isAlive = this.isPidAlive(row.pid);

                if (isHeartbeating || isAlive) {
                    const match = row.id.match(/-slot-(\d+)$/);
                    if (match) activeSlots.add(parseInt(match[1]));
                } else {
                    logger.info(`Cleaning up dead worker slot: ${row.id} (PID ${row.pid} not found)`);
                }
            });

            if (activeSlots.size >= maxSlots) {
                logger.info(`Worker limit reached [Claim]: ${activeSlots.size}/${maxSlots} for role ${role}.`);
                await conn.commit();
                return null;
            }

            let slot = null;
            for (let i = 1; i <= maxSlots; i++) {
                if (!activeSlots.has(i)) {
                    slot = i;
                    break;
                }
            }

            if (slot === null) {
                logger.info("No free slots found despite count check.");
                await conn.commit();
                return null;
            }

            const workerId = `${hostname}-${role}-slot-${slot}`;
            const pid = process.pid;

            const insertSql = `INSERT INTO workers (id, hostname, pid, last_heartbeat, started_at, role, jobs_processed, batch_limit) VALUES (?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, ?, 0, ?) 
                               ON DUPLICATE KEY UPDATE last_heartbeat = CURRENT_TIMESTAMP, pid = VALUES(pid), batch_limit = VALUES(batch_limit)`;
            await conn.execute(insertSql, [workerId, hostname, pid, role, batchLimit]);
            
            await conn.commit();
            
            this.workerId = workerId;
            this.workerRole = role;
            logger.info(`Worker Claimed Slot: ${workerId} (Role: ${role}, PID: ${pid})`);
            return { id: workerId, slot: slot };
        } catch (err) {
            await conn.rollback();
            logger.error("Atomic Claim Error:", err.message);
            throw err;
        } finally {
            conn.release();
        }
    }

    isPidAlive(pid) {
        if (!pid) return false;
        try {
            process.kill(pid, 0);
            return true;
        } catch (e) {
            return e.code === 'EPERM';
        }
    }

    async clearDeadWorkers() {
        try {
            const sql = `SELECT id, pid, hostname, last_heartbeat FROM workers`;
            const [rows] = await this.pool.query(sql);
            
            const currentHost = require('os').hostname();
            const toDelete = [];

            rows.forEach(row => {
                if (row.hostname === currentHost) {
                    if (!this.isPidAlive(row.pid)) {
                        toDelete.push(row.id);
                    }
                } else {
                    const lastHb = new Date(row.last_heartbeat + 'Z').getTime();
                    if ((Date.now() - lastHb) > 300000) {
                        toDelete.push(row.id);
                    }
                }
            });

            if (toDelete.length > 0) {
                const placeholders = toDelete.map(() => '?').join(',');
                const deleteSql = `DELETE FROM workers WHERE id IN (\${placeholders})`;
                await this.pool.execute(deleteSql, toDelete);
            }
        } catch (err) {
            // silent fail
        }
    }

    async getAvailableWorkerSlot(hostname, maxSlots) {
        const res = await this.claimWorkerSlot(hostname, maxSlots);
        return res ? res.slot : null;
    }

    async getActiveWorkerCount(role = null) {
        try {
            let sql = `SELECT COUNT(*) as cnt FROM workers WHERE last_heartbeat > DATE_SUB(NOW(), INTERVAL 30 SECOND)`;
            const params = [];
            if (role) {
                sql += ` AND role = ?`;
                params.push(role);
            }
            const [rows] = await this.pool.query(sql, params);
            return rows[0] ? rows[0].cnt : 0;
        } catch (err) {
            throw err;
        }
    }

    async getWorkers(role = null) {
        try {
            let sql = `SELECT * FROM workers WHERE last_heartbeat > DATE_SUB(NOW(), INTERVAL 5 MINUTE)`;
            const params = [];
            if (role) {
                sql += ` AND role = ?`;
                params.push(role);
            }
            sql += ` ORDER BY last_heartbeat DESC`;
            const [rows] = await this.pool.query(sql, params);
            return rows || [];
        } catch (err) {
            throw err;
        }
    }

    async updateSitePages(siteId, urls, maxPages) {
        try {
            const [activeCountRow] = await this.pool.query("SELECT count(*) as cnt FROM pages WHERE site_id = ? AND status IN ('queued', 'scanned', 'processing', 'new')", [siteId]);
            let currentActive = activeCountRow[0] ? activeCountRow[0].cnt : 0;

            const [existingRows] = await this.pool.query("SELECT url FROM pages WHERE site_id = ?", [siteId]);
            const existingSet = new Set(existingRows.map(r => r.url));

            let addedQueued = 0;
            let addedDiscovered = 0;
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
                return { queued: 0, discovered: 0 };
            }

            const conn = await this.pool.getConnection();
            try {
                await conn.beginTransaction();
                const insertSql = `INSERT INTO pages (site_id, url, status) VALUES (?, ?, ?)`;
                for (const item of toInsert) {
                    await conn.execute(insertSql, [item.site_id, item.url, item.status]);
                }
                await conn.commit();
            } catch (err) {
                await conn.rollback();
                throw err;
            } finally {
                conn.release();
            }

            logger.info(`Crawler Update: Added ${addedQueued} queued, ${addedDiscovered} discovered.`);
            return { queued: addedQueued, discovered: addedDiscovered };
        } catch (err) {
            logger.error(`updateSitePages Error: ${err.message}`);
            throw err;
        }
    }

    async updateSiteCookieDetection(siteId, platform, selector) {
        const sql = `UPDATE sites SET detected_cookie_platform = ?, detected_cookie_selector = ? WHERE id = ?`;
        try {
            await this.pool.execute(sql, [platform, selector, siteId]);
            logger.info(`Updated Site ${siteId} with detected cookie platform: ${platform}`);
        } catch (err) {
            logger.error(`Failed to update detected cookie settings for site ${siteId}: ${err.message}`);
        }
    }

    async recordHourlyPerformance() {
        const sql = `
            INSERT INTO worker_performance_stats (hour_time, job_count, avg_duration_ms, error_count)
            SELECT 
                DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00') as hour,
                COUNT(*) as cnt,
                AVG(duration_ms) as avg_dur,
                SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as err_cnt
            FROM scan_history
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 2 HOUR)
            GROUP BY hour
            ON DUPLICATE KEY UPDATE 
                job_count = VALUES(job_count), 
                avg_duration_ms = VALUES(avg_duration_ms), 
                error_count = VALUES(error_count)
        `;
        try {
            await this.pool.execute(sql);
        } catch (err) {
            logger.error(`Failed to record hourly performance: ${err.message}`);
        }
    }

    async getQueuedExportJob() {
        if (!this.workerId) throw new Error("Worker ID not set in database instance.");
        
        const conn = await this.pool.getConnection();
        try {
            await conn.beginTransaction();

            const claimSql = `
                UPDATE export_jobs 
                SET status = 'processing', 
                    worker_id = ?, 
                    started_at = CURRENT_TIMESTAMP 
                WHERE id = (
                    SELECT id FROM (
                        SELECT id FROM export_jobs 
                        WHERE status = 'queued' 
                        ORDER BY created_at ASC 
                        LIMIT 1
                    ) as tmp
                )
            `;
            const [result] = await conn.execute(claimSql, [this.workerId]);
            if (result.affectedRows === 0) {
                await conn.commit();
                return null;
            }

            const fetchSql = `
                SELECT ej.*, s.name as site_name 
                FROM export_jobs ej
                JOIN sites s ON ej.site_id = s.id
                WHERE ej.worker_id = ? AND ej.status = 'processing' AND ej.completed_at IS NULL 
                LIMIT 1
            `;
            const [rows] = await conn.execute(fetchSql, [this.workerId]);
            await conn.commit();
            
            return rows[0] || null;
        } catch (err) {
            await conn.rollback();
            logger.error("Export Claim Error:", err.message);
            return null;
        } finally {
            conn.release();
        }
    }

    async updateExportProgress(jobId, progress) {
        const sql = "UPDATE export_jobs SET progress = ? WHERE id = ?";
        try {
            await this.pool.execute(sql, [progress, jobId]);
        } catch (err) {
            logger.error("Update Export Progress Error:", { error: err.message });
            throw err;
        }
    }

    async updateExportJobStatus(id, status, outputFile = null, errorMessage = null) {
        let sql = "UPDATE export_jobs SET status = ?, completed_at = CURRENT_TIMESTAMP";
        let params = [status];
        if (outputFile) {
            sql += ", output_file = ?";
            params.push(outputFile);
        }
        if (errorMessage) {
            sql += ", error_message = ?";
            params.push(errorMessage);
        }
        sql += " WHERE id = ?";
        params.push(id);

        try {
            await this.pool.execute(sql, params);
        } catch (err) {
            logger.error(`Failed to update export job ${id}: ${err.message}`);
            throw err;
        }
    }

    async startCrawlerRun(siteId) {
        const sql = `INSERT INTO crawler_runs (site_id, status, started_at, updated_at) VALUES (?, 'running', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)`;
        try {
            const [result] = await this.pool.execute(sql, [siteId]);
            return result.insertId;
        } catch (err) {
            logger.error(`startCrawlerRun Error: ${err.message}`);
            throw err;
        }
    }

    async updateCrawlerRunProgress(runId, currentPage, pagesFound) {
        const sql = `UPDATE crawler_runs SET current_page = ?, pages_found = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?`;
        try {
            await this.pool.execute(sql, [currentPage, pagesFound, runId]);
        } catch (err) {
            logger.error(`updateCrawlerRunProgress Error: ${err.message}`);
            throw err;
        }
    }

    async finishCrawlerRun(runId, status, pagesFound, errorMessage = null) {
        const sql = `UPDATE crawler_runs SET status = ?, pages_found = ?, error_message = ?, completed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?`;
        try {
            await this.pool.execute(sql, [status, pagesFound, errorMessage, runId]);
        } catch (err) {
            logger.error(`finishCrawlerRun Error: ${err.message}`);
            throw err;
        }
    }
}

module.exports = DatabaseMysql;
