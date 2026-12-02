DROP TABLE IF EXISTS crawler_runs;
DROP TABLE IF EXISTS export_jobs;
DROP TABLE IF EXISTS scan_history;
DROP TABLE IF EXISTS issues;
DROP TABLE IF EXISTS migrations;
DROP TABLE IF EXISTS worker_performance_stats;
DROP TABLE IF EXISTS issue_stats_history;
DROP TABLE IF EXISTS page_issue_stats_history;
DROP TABLE IF EXISTS workers;
DROP TABLE IF EXISTS pages;
DROP TABLE IF EXISTS remediation_rules;
DROP TABLE IF EXISTS journey_stats_history;
DROP TABLE IF EXISTS user_journeys;
DROP TABLE IF EXISTS wcag_definitions;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS sessions;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS site_stats_history;
DROP TABLE IF EXISTS sites;

CREATE TABLE sites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    base_url VARCHAR(255) NOT NULL,
    frequency VARCHAR(50) DEFAULT 'hourly',
    scan_time VARCHAR(50) DEFAULT '00:00',
    last_scan_date DATETIME,
    enabled INT DEFAULT 1,
    org_name VARCHAR(255) DEFAULT '',
    statement_contact_email VARCHAR(255) DEFAULT '',
    statement_contact_phone VARCHAR(255) DEFAULT '',
    statement_response_days VARCHAR(255) DEFAULT '',
    statement_feedback_contact VARCHAR(255) DEFAULT '',
    statement_fix_date VARCHAR(255) DEFAULT '',
    cookie_selector VARCHAR(255) DEFAULT NULL,
    extra_css TEXT DEFAULT NULL,
    discovery_mode VARCHAR(50) DEFAULT 'sitemap',
    max_pages INT DEFAULT 100,
    crawl_throttle INT DEFAULT 2000,
    run_crawl_on_import INT DEFAULT 0,
    target_version VARCHAR(50) DEFAULT '2.2',
    target_level VARCHAR(50) DEFAULT 'AA',
    scan_day INT DEFAULT 1,
    cookie_strategy VARCHAR(50) DEFAULT 'default',
    detected_cookie_platform VARCHAR(255) DEFAULT NULL,
    detected_cookie_selector VARCHAR(255) DEFAULT NULL,
    scheduling_lock_at DATETIME DEFAULT NULL,
    description TEXT DEFAULT NULL,
    values_dictionary TEXT,
    values_enabled INT DEFAULT 1,
    values_thesaurus INT DEFAULT 0,
    engines_static INT DEFAULT 1,
    engines_metadata INT DEFAULT 1,
    engines_content INT DEFAULT 1,
    engines_heuristics INT DEFAULT 1,
    engines_lighthouse INT DEFAULT 1,
    engines_journey INT DEFAULT 1,
    engines_neurodivergence INT DEFAULT 1,
    engines_coga INT DEFAULT 1,
    engines_ux INT DEFAULT 1,
    content_max_nlp_issues INT DEFAULT 20,
    values_max_nlp_issues INT DEFAULT 100,
    content_rules_config TEXT DEFAULT NULL,
    values_rules_config TEXT DEFAULT NULL,
    content_whitelist TEXT DEFAULT NULL,
    content_ignore_ugc INT DEFAULT 0,
    content_exclude_selectors TEXT DEFAULT NULL,
    statement_third_party_systems TEXT DEFAULT NULL,
    rate_limited INT DEFAULT 0,
    suspension_reason VARCHAR(255) DEFAULT NULL,
    crawler_headers TEXT DEFAULT NULL,
    excluded_extensions TEXT DEFAULT NULL,
    auth_type VARCHAR(50) DEFAULT 'none',
    auth_username VARCHAR(255) DEFAULT NULL,
    auth_password VARCHAR(255) DEFAULT NULL,
    auth_login_url VARCHAR(768) DEFAULT NULL,
    auth_user_selector VARCHAR(255) DEFAULT NULL,
    auth_pass_selector VARCHAR(255) DEFAULT NULL,
    auth_submit_selector VARCHAR(255) DEFAULT NULL,
    auth_test_url VARCHAR(768) DEFAULT NULL,
    export_tools_enabled INT DEFAULT 1,
    export_ai_prompts_enabled INT DEFAULT 1,
    export_tickets_enabled INT DEFAULT 1,
    export_devtools_enabled INT DEFAULT 1,
    statement_approved_by VARCHAR(255) DEFAULT '',
    statement_approver_role VARCHAR(255) DEFAULT '',
    statement_approver_org VARCHAR(255) DEFAULT '',
    statement_review_date VARCHAR(64) DEFAULT '',
    statement_contact_name VARCHAR(255) DEFAULT '',
    statement_contact_address TEXT DEFAULT NULL,
    statement_contact_social VARCHAR(255) DEFAULT '',
    statement_assessment_approach TEXT DEFAULT NULL,
    statement_tech_spec TEXT DEFAULT NULL,
    statement_assess_automated INT DEFAULT 1,
    statement_assess_manual INT DEFAULT 1,
    statement_assess_user_testing INT DEFAULT 0,
    statement_assess_external_audit INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE site_stats_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    site_id INT NOT NULL,
    total_issues INT DEFAULT 0,
    total_pages INT DEFAULT 0,
    issue_breakdown LONGTEXT,
    recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    site_wide_issues INT DEFAULT 0,
    source_type VARCHAR(50) DEFAULT 'static',
    unique_breakdown LONGTEXT,
    total_unique_issues INT DEFAULT 0,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(255) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token VARCHAR(255) UNIQUE NOT NULL,
    expires_at DATETIME NOT NULL,
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE settings (
    `key` VARCHAR(255) PRIMARY KEY,
    value TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE wcag_definitions (
    id VARCHAR(255) PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    level VARCHAR(50) NOT NULL,
    description TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE user_journeys (
    id INT AUTO_INCREMENT PRIMARY KEY,
    site_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT,
    steps LONGTEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    cookie_strategy VARCHAR(50) DEFAULT 'default',
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE journey_stats_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    site_id INT NOT NULL,
    total_journeys INT DEFAULT 0,
    total_steps INT DEFAULT 0, 
    total_issues INT DEFAULT 0,
    issue_breakdown LONGTEXT,
    recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    unique_breakdown LONGTEXT,
    total_unique_issues INT DEFAULT 0,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE remediation_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    site_id INT NOT NULL,
    scope VARCHAR(255) NOT NULL,
    match_hash VARCHAR(255) NOT NULL,
    page_url VARCHAR(255),
    issue_code VARCHAR(255),
    new_status VARCHAR(50) NOT NULL,
    justification TEXT,
    user_id INT,
    css_selector TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    site_id INT NOT NULL,
    url VARCHAR(768) NOT NULL,
    status VARCHAR(50) DEFAULT 'queued',
    last_checked DATETIME,
    last_scan_duration INT DEFAULT NULL,
    interactivity_score INT DEFAULT NULL,
    interactivity_details TEXT DEFAULT NULL,
    force_passive INT DEFAULT 0,
    priority INT DEFAULT 0,
    worker_id VARCHAR(255),
    lighthouse_perf INT,
    lighthouse_seo INT,
    lighthouse_bp INT,
    og_score INT,
    og_details TEXT,
    content_word_count INT,
    content_reading_time INT,
    content_flesch_kincaid DOUBLE,
    content_language VARCHAR(50),
    content_sentiment INT,
    content_keywords TEXT,
    values_metrics TEXT,
    values_score INT,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE,
    UNIQUE(site_id, url)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE workers (
    id VARCHAR(255) PRIMARY KEY,
    hostname VARCHAR(255),
    pid INT,
    last_heartbeat DATETIME DEFAULT CURRENT_TIMESTAMP,
    started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    role VARCHAR(50) DEFAULT 'scanner',
    jobs_processed INT DEFAULT 0,
    batch_limit INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE issue_stats_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    site_id INT NOT NULL,
    issue_code VARCHAR(255) NOT NULL,
    instance_count INT NOT NULL,
    recorded_at DATETIME NOT NULL,
    FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE page_issue_stats_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    page_id INT NOT NULL,
    issue_code VARCHAR(255) NOT NULL,
    instance_count INT NOT NULL,
    recorded_at DATETIME NOT NULL,
    FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE worker_performance_stats (
    hour_time DATETIME PRIMARY KEY,
    job_count INT DEFAULT 0,
    avg_duration_ms INT DEFAULT 0,
    error_count INT DEFAULT 0,
    recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE migrations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    filename VARCHAR(255) UNIQUE NOT NULL,
    executed_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE issues (
    id INT AUTO_INCREMENT PRIMARY KEY,
    page_id INT NOT NULL,
    code VARCHAR(255),
    message TEXT,
    selector TEXT,
    type VARCHAR(50),
    context TEXT,
    wcag_criteria VARCHAR(255),
    line_number INT,
    status VARCHAR(50) DEFAULT 'active',
    match_hash VARCHAR(255),
    source_type VARCHAR(50) DEFAULT 'static',
    tags TEXT NULL,
    FOREIGN KEY(page_id) REFERENCES pages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE site_custom_tags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    site_id INT NULL,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(100) NOT NULL,
    color VARCHAR(50) NOT NULL,
    description TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE issue_tag_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    site_id INT NOT NULL,
    tag_slug VARCHAR(100) NOT NULL,
    scope VARCHAR(50) NOT NULL,
    match_hash VARCHAR(255) NOT NULL,
    page_url TEXT,
    issue_code VARCHAR(255),
    css_selector TEXT,
    user_id INT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE scan_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    page_id INT NOT NULL,
    status_code INT,
    success TINYINT(1),
    message TEXT,
    duration_ms INT,
    error_count INT DEFAULT 0,
    warning_count INT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(page_id) REFERENCES pages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE export_jobs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    site_id INT NOT NULL,
    engines TEXT NOT NULL,
    format VARCHAR(50) NOT NULL,
    orientation VARCHAR(50) NOT NULL,
    audience VARCHAR(50) NOT NULL,
    status VARCHAR(50) DEFAULT 'queued',
    output_file VARCHAR(255),
    error_message TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    started_at DATETIME,
    completed_at DATETIME,
    job_type VARCHAR(50) DEFAULT 'audit',
    worker_id VARCHAR(255),
    progress VARCHAR(50) DEFAULT NULL,
    is_seen INT DEFAULT 0,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_journeys_site_id ON user_journeys(site_id);
CREATE INDEX idx_remediation_match_hash ON remediation_rules(match_hash);
CREATE INDEX idx_pages_priority_status ON pages(priority, status);
CREATE INDEX idx_issue_history_site_code ON issue_stats_history(site_id, issue_code);
CREATE INDEX idx_page_issue_history_page_code ON page_issue_stats_history(page_id, issue_code);
CREATE INDEX idx_pages_status ON pages(status);
CREATE INDEX idx_stats_site_date ON site_stats_history(site_id, recorded_at);

CREATE INDEX idx_issues_page_id ON issues(page_id);
CREATE INDEX idx_issues_code ON issues(code);
CREATE INDEX idx_issues_source_status ON issues(source_type, status);

CREATE TABLE crawler_runs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    site_id INT NOT NULL,
    status VARCHAR(50) DEFAULT 'running',
    current_page TEXT,
    pages_found INT DEFAULT 0,
    error_message TEXT,
    started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    completed_at DATETIME,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_crawler_runs_site_id ON crawler_runs(site_id);
CREATE INDEX idx_tag_rules_hash ON issue_tag_rules(match_hash);
CREATE INDEX idx_tag_rules_site_slug ON issue_tag_rules(site_id, tag_slug);
CREATE INDEX idx_custom_tags_site ON site_custom_tags(site_id);
CREATE INDEX idx_custom_tags_slug ON site_custom_tags(slug);

INSERT INTO site_custom_tags (site_id, name, slug, color, description) VALUES (NULL, 'Editorial', 'editorial', '#0d6efd', 'Content, copy, alt text, and heading hierarchy');
INSERT INTO site_custom_tags (site_id, name, slug, color, description) VALUES (NULL, 'Software Development', 'dev', '#6f42c1', 'Code, ARIA attributes, semantic markup, and DOM structure');
INSERT INTO site_custom_tags (site_id, name, slug, color, description) VALUES (NULL, 'Design / UX', 'design', '#fd7e14', 'Color contrast, visual focus indicators, and responsive layouts');
INSERT INTO site_custom_tags (site_id, name, slug, color, description) VALUES (NULL, 'Third-Party / Vendor', 'vendor', '#6c757d', 'External widgets, embeds, analytics, and cookie banners');


