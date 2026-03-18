-- Schema Definition
-- Removed DROP statements to prevent accidental data loss.


CREATE TABLE IF NOT EXISTS sites (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    base_url TEXT NOT NULL,
    frequency TEXT DEFAULT 'hourly', -- hourly, daily, weekly, cron
    scan_time TEXT DEFAULT '00:00',
    last_scan_date DATETIME,
    enabled INTEGER DEFAULT 1,
    org_name TEXT,
    statement_contact_email TEXT,
    statement_contact_phone TEXT,
    statement_response_days TEXT,
    statement_feedback_contact TEXT,
    statement_fix_date TEXT,
    cookie_selector TEXT,
    extra_css TEXT,
    values_dictionary TEXT,
    values_enabled INTEGER DEFAULT 1
);

CREATE TABLE IF NOT EXISTS pages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    url TEXT NOT NULL,
    status TEXT DEFAULT 'queued', -- queued, scanned, error, processing, excluded, unscannable
    last_checked DATETIME,
    last_scan_duration INTEGER,
    interactivity_score INTEGER,
    interactivity_details TEXT, -- JSON
    force_passive INTEGER DEFAULT 0,
    priority INTEGER DEFAULT 0,
    worker_id TEXT,
    lighthouse_perf INTEGER,
    lighthouse_seo INTEGER,
    lighthouse_bp INTEGER,
    content_word_count INTEGER,
    content_reading_time INTEGER,
    content_flesch_kincaid REAL,
    content_language TEXT,
    content_sentiment INTEGER,
    content_keywords TEXT,
    values_metrics TEXT,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE,
    UNIQUE(site_id, url)
);

CREATE TABLE IF NOT EXISTS issues (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    page_id INTEGER NOT NULL,
    code TEXT, -- e.g., WCAG code
    message TEXT,
    selector TEXT,
    type TEXT, -- error, warning
    context TEXT,
    wcag_criteria TEXT,
    line_number INTEGER,
    source_type TEXT DEFAULT 'static',
    FOREIGN KEY(page_id) REFERENCES pages(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS scan_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    page_id INTEGER NOT NULL,
    status_code INTEGER,
    success BOOLEAN,
    message TEXT,
    duration_ms INTEGER,
    error_count INTEGER DEFAULT 0,
    warning_count INTEGER DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(page_id) REFERENCES pages(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS site_stats_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    total_issues INTEGER DEFAULT 0,
    total_pages INTEGER DEFAULT 0,
    site_wide_issues INTEGER DEFAULT 0,
    total_unique_issues INTEGER DEFAULT 0,
    issue_breakdown TEXT, -- JSON
    recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS user_journeys (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    description TEXT,
    total_steps INTEGER DEFAULT 0,
    total_unique_issues INTEGER DEFAULT 0,
    issue_breakdown TEXT, -- JSON
    recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_journeys_site_id ON user_journeys(site_id);

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT UNIQUE NOT NULL,
    password TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    token TEXT UNIQUE NOT NULL,
    expires_at DATETIME NOT NULL,
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS settings (
    key TEXT PRIMARY KEY,
    value TEXT
);

CREATE TABLE IF NOT EXISTS migrations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    filename TEXT UNIQUE NOT NULL,
    executed_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
