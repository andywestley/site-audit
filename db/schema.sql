-- Schema Definition
-- Auto-generated from existing database for testing consistency.

CREATE TABLE sites (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    base_url TEXT NOT NULL,
    sitemap_url TEXT DEFAULT NULL,
    frequency TEXT DEFAULT 'hourly',
    scan_time TEXT DEFAULT '00:00',
    last_scan_date DATETIME,
    enabled INTEGER DEFAULT 1,
    org_name TEXT DEFAULT '',
    statement_contact_email TEXT DEFAULT '',
    statement_contact_phone TEXT DEFAULT '',
    statement_response_days TEXT DEFAULT '',
    statement_feedback_contact TEXT DEFAULT '',
    statement_fix_date TEXT DEFAULT '',
    cookie_selector TEXT DEFAULT NULL,
    extra_css TEXT DEFAULT NULL,
    discovery_mode TEXT DEFAULT 'sitemap',
    max_pages INTEGER DEFAULT 100,
    crawl_throttle INTEGER DEFAULT 2000,
    run_crawl_on_import INTEGER DEFAULT 0,
    target_version TEXT DEFAULT '2.2',
    target_level TEXT DEFAULT 'AA',
    scan_day INTEGER DEFAULT 1,
    cookie_strategy TEXT DEFAULT 'default',
    detected_cookie_platform TEXT DEFAULT NULL,
    detected_cookie_selector TEXT DEFAULT NULL,
    scheduling_lock_at DATETIME DEFAULT NULL,
    description TEXT DEFAULT NULL,
    values_dictionary TEXT,
    values_enabled INTEGER DEFAULT 1,
    values_thesaurus INTEGER DEFAULT 0,
    engines_static INTEGER DEFAULT 1,
    engines_metadata INTEGER DEFAULT 1,
    engines_content INTEGER DEFAULT 1,
    engines_heuristics INTEGER DEFAULT 1,
    engines_lighthouse INTEGER DEFAULT 1,
    engines_journey INTEGER DEFAULT 1,
    engines_neurodivergence INTEGER DEFAULT 1,
    engines_coga INTEGER DEFAULT 1,
    engines_ux INTEGER DEFAULT 1,
    content_max_nlp_issues INTEGER DEFAULT 20,
    values_max_nlp_issues INTEGER DEFAULT 100,
    content_rules_config TEXT DEFAULT NULL,
    values_rules_config TEXT DEFAULT NULL,
    content_whitelist TEXT DEFAULT NULL,
    content_ignore_ugc INTEGER DEFAULT 0,
    content_exclude_selectors TEXT DEFAULT NULL,
    statement_third_party_systems TEXT DEFAULT NULL,
    rate_limited INTEGER DEFAULT 0,
    suspension_reason TEXT DEFAULT NULL,
    crawler_headers TEXT DEFAULT NULL,
    excluded_extensions TEXT DEFAULT NULL,
    auth_type TEXT DEFAULT 'none',
    auth_username TEXT DEFAULT NULL,
    auth_password TEXT DEFAULT NULL,
    auth_login_url TEXT DEFAULT NULL,
    auth_user_selector TEXT DEFAULT NULL,
    auth_pass_selector TEXT DEFAULT NULL,
    auth_submit_selector TEXT DEFAULT NULL,
    auth_test_url TEXT DEFAULT NULL,
    export_tools_enabled INTEGER DEFAULT 1,
    export_ai_prompts_enabled INTEGER DEFAULT 1,
    export_tickets_enabled INTEGER DEFAULT 1,
    export_devtools_enabled INTEGER DEFAULT 1,
    statement_approved_by TEXT DEFAULT '',
    statement_approver_role TEXT DEFAULT '',
    statement_approver_org TEXT DEFAULT '',
    statement_review_date TEXT DEFAULT '',
    statement_contact_name TEXT DEFAULT '',
    statement_contact_address TEXT DEFAULT '',
    statement_contact_social TEXT DEFAULT '',
    statement_assessment_approach TEXT DEFAULT '',
    statement_tech_spec TEXT DEFAULT '',
    statement_assess_automated INTEGER DEFAULT 1,
    statement_assess_manual INTEGER DEFAULT 1,
    statement_assess_user_testing INTEGER DEFAULT 0,
    statement_assess_external_audit INTEGER DEFAULT 0
);

CREATE TABLE site_stats_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    total_issues INTEGER DEFAULT 0,
    total_pages INTEGER DEFAULT 0,
    issue_breakdown TEXT,
    recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    site_wide_issues INTEGER DEFAULT 0,
    source_type TEXT DEFAULT 'static',
    unique_breakdown TEXT,
    total_unique_issues INTEGER DEFAULT 0,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
);

CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT UNIQUE NOT NULL,
    password TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    token TEXT UNIQUE NOT NULL,
    expires_at DATETIME NOT NULL,
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE settings (
    key TEXT PRIMARY KEY,
    value TEXT
);

CREATE TABLE wcag_definitions (
    id TEXT PRIMARY KEY,
    name TEXT NOT NULL,
    level TEXT NOT NULL,
    description TEXT
);

CREATE TABLE user_journeys (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    description TEXT,
    steps TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    cookie_strategy TEXT DEFAULT 'default',
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
);

CREATE TABLE journey_stats_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    total_journeys INTEGER DEFAULT 0,
    total_steps INTEGER DEFAULT 0, 
    total_issues INTEGER DEFAULT 0,
    issue_breakdown TEXT,
    recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    unique_breakdown TEXT,
    total_unique_issues INTEGER DEFAULT 0,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
);

CREATE TABLE remediation_rules (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    scope TEXT NOT NULL,
    match_hash TEXT NOT NULL,
    page_url TEXT,
    issue_code TEXT,
    new_status TEXT NOT NULL,
    justification TEXT,
    user_id INTEGER,
    css_selector TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
);

CREATE TABLE pages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    url TEXT NOT NULL,
    status TEXT DEFAULT 'queued',
    last_checked DATETIME,
    last_scan_duration INTEGER DEFAULT NULL,
    interactivity_score INTEGER DEFAULT NULL,
    interactivity_details TEXT DEFAULT NULL,
    force_passive INTEGER DEFAULT 0,
    priority INTEGER DEFAULT 0,
    worker_id TEXT,
    lighthouse_perf INTEGER,
    lighthouse_seo INTEGER,
    lighthouse_bp INTEGER,
    og_score INTEGER,
    og_details TEXT,
    content_word_count INTEGER,
    content_reading_time INTEGER,
    content_flesch_kincaid REAL,
    content_language TEXT,
    content_sentiment INTEGER,
    content_keywords TEXT,
    values_metrics TEXT,
    values_score INTEGER,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE,
    UNIQUE(site_id, url)
);

CREATE TABLE workers (
    id TEXT PRIMARY KEY,
    hostname TEXT,
    pid INTEGER,
    last_heartbeat DATETIME DEFAULT CURRENT_TIMESTAMP,
    started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    role TEXT DEFAULT 'scanner',
    jobs_processed INTEGER DEFAULT 0,
    batch_limit INTEGER DEFAULT 0
);

CREATE TABLE issue_stats_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    issue_code TEXT NOT NULL,
    instance_count INTEGER NOT NULL,
    recorded_at DATETIME NOT NULL,
    FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
);

CREATE TABLE page_issue_stats_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    page_id INTEGER NOT NULL,
    issue_code TEXT NOT NULL,
    instance_count INTEGER NOT NULL,
    recorded_at DATETIME NOT NULL,
    FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
);

CREATE TABLE worker_performance_stats (
    hour_time DATETIME PRIMARY KEY,
    job_count INTEGER DEFAULT 0,
    avg_duration_ms INTEGER DEFAULT 0,
    error_count INTEGER DEFAULT 0,
    recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE migrations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    filename TEXT UNIQUE NOT NULL,
    executed_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE issues (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    page_id INTEGER NOT NULL,
    code TEXT,
    message TEXT,
    selector TEXT,
    type TEXT,
    context TEXT,
    wcag_criteria TEXT,
    line_number INTEGER,
    status TEXT DEFAULT 'active',
    match_hash TEXT,
    source_type TEXT DEFAULT 'static',
    tags TEXT DEFAULT NULL,
    FOREIGN KEY(page_id) REFERENCES pages(id) ON DELETE CASCADE
);

CREATE TABLE site_custom_tags (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NULL,
    name TEXT NOT NULL,
    slug TEXT NOT NULL,
    color TEXT NOT NULL,
    description TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
);

CREATE TABLE issue_tag_rules (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    tag_slug TEXT NOT NULL,
    scope TEXT NOT NULL,
    match_hash TEXT NOT NULL,
    page_url TEXT,
    issue_code TEXT,
    css_selector TEXT,
    user_id INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
);

CREATE TABLE scan_history (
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

CREATE TABLE export_jobs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    engines TEXT NOT NULL,
    format TEXT NOT NULL,
    orientation TEXT NOT NULL,
    audience TEXT NOT NULL,
    status TEXT DEFAULT 'queued',
    output_file TEXT,
    error_message TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    started_at DATETIME,
    completed_at DATETIME,
    job_type TEXT DEFAULT 'audit',
    worker_id TEXT,
    progress TEXT DEFAULT NULL,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
);

CREATE TABLE crawler_runs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    status TEXT DEFAULT 'running',
    current_page TEXT,
    pages_found INTEGER DEFAULT 0,
    error_message TEXT,
    started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
);

CREATE INDEX idx_journeys_site_id ON user_journeys(site_id);
CREATE INDEX idx_remediation_match_hash ON remediation_rules(match_hash);
CREATE INDEX idx_pages_priority_status ON pages(priority, status);
CREATE INDEX idx_issue_history_site_code ON issue_stats_history(site_id, issue_code);
CREATE INDEX idx_page_issue_history_page_code ON page_issue_stats_history(page_id, issue_code);
CREATE INDEX idx_worker_perf_hour ON worker_performance_stats(hour_time);
CREATE INDEX idx_pages_status ON pages(status);
CREATE INDEX idx_stats_site_date ON site_stats_history(site_id, recorded_at);
CREATE UNIQUE INDEX idx_pages_site_url ON pages (site_id, url);

CREATE INDEX idx_issues_page_id ON issues(page_id);
CREATE INDEX idx_issues_code ON issues(code);
CREATE INDEX idx_issues_source_status ON issues(source_type, status);
CREATE INDEX idx_crawler_runs_site_id ON crawler_runs(site_id);
CREATE INDEX idx_tag_rules_hash ON issue_tag_rules(match_hash);
CREATE INDEX idx_tag_rules_site_slug ON issue_tag_rules(site_id, tag_slug);
CREATE INDEX idx_custom_tags_site ON site_custom_tags(site_id);
CREATE INDEX idx_custom_tags_slug ON site_custom_tags(slug);

INSERT INTO site_custom_tags (site_id, name, slug, color, description) VALUES (NULL, 'Editorial', 'editorial', '#0d6efd', 'Content, copy, alt text, and heading hierarchy');
INSERT INTO site_custom_tags (site_id, name, slug, color, description) VALUES (NULL, 'Software Development', 'dev', '#6f42c1', 'Code, ARIA attributes, semantic markup, and DOM structure');
INSERT INTO site_custom_tags (site_id, name, slug, color, description) VALUES (NULL, 'Design / UX', 'design', '#fd7e14', 'Color contrast, visual focus indicators, and responsive layouts');
INSERT INTO site_custom_tags (site_id, name, slug, color, description) VALUES (NULL, 'Third-Party / Vendor', 'vendor', '#6c757d', 'External widgets, embeds, analytics, and cookie banners');


