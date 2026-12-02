<?php
/**
 * Migration v67: Custom Issue Tags & Cross-Scan Persistence Rules
 */
require_once __DIR__ . '/../../src/Database.php';

try {
    if (!isset($pdo)) {
        $dbPath = __DIR__ . '/../database.sqlite';
        $db = new \App\Database($dbPath);
        $pdo = $db->getPdo();
    }

    echo "Starting database update v67 (Custom Issue Tags & Persistence Rules)...\n";

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    // 1. Add 'tags' column to issues table if it does not exist
    $tagsColumnExists = false;
    if ($driver === 'mysql') {
        $stmt = $pdo->query("SHOW COLUMNS FROM issues LIKE 'tags'");
        $tagsColumnExists = ($stmt && $stmt->fetchColumn() !== false);
    } else {
        $stmt = $pdo->query("PRAGMA table_info(issues)");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $col) {
            if ($col['name'] === 'tags') {
                $tagsColumnExists = true;
                break;
            }
        }
    }

    if (!$tagsColumnExists) {
        $pdo->exec("ALTER TABLE issues ADD COLUMN tags TEXT DEFAULT NULL");
        echo "Added column 'tags' to issues table.\n";
    } else {
        echo "Column 'tags' already exists in issues table.\n";
    }

    // 2. Create tables and indexes according to database driver
    if ($driver === 'mysql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS site_custom_tags (
                id INT AUTO_INCREMENT PRIMARY KEY,
                site_id INT NULL,
                name VARCHAR(255) NOT NULL,
                slug VARCHAR(100) NOT NULL,
                color VARCHAR(50) NOT NULL,
                description TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                KEY idx_custom_tags_site (site_id),
                KEY idx_custom_tags_slug (slug),
                FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS issue_tag_rules (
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
                KEY idx_tag_rules_hash (match_hash),
                KEY idx_tag_rules_site_slug (site_id, tag_slug),
                FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        echo "Created tables site_custom_tags and issue_tag_rules (MySQL/MariaDB).\n";
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS site_custom_tags (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NULL,
                name TEXT NOT NULL,
                slug TEXT NOT NULL,
                color TEXT NOT NULL,
                description TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS issue_tag_rules (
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
            )
        ");

        @$pdo->exec("CREATE INDEX IF NOT EXISTS idx_tag_rules_hash ON issue_tag_rules(match_hash)");
        @$pdo->exec("CREATE INDEX IF NOT EXISTS idx_tag_rules_site_slug ON issue_tag_rules(site_id, tag_slug)");
        @$pdo->exec("CREATE INDEX IF NOT EXISTS idx_custom_tags_site ON site_custom_tags(site_id)");
        @$pdo->exec("CREATE INDEX IF NOT EXISTS idx_custom_tags_slug ON site_custom_tags(slug)");
        echo "Created tables site_custom_tags and issue_tag_rules (SQLite).\n";
    }

    // 3. Seed default system tags (site_id IS NULL)
    $defaultTags = [
        [
            'name' => 'Editorial',
            'slug' => 'editorial',
            'color' => '#0d6efd',
            'description' => 'Content, copy, alt text, and heading hierarchy'
        ],
        [
            'name' => 'Software Development',
            'slug' => 'dev',
            'color' => '#6f42c1',
            'description' => 'Code, ARIA attributes, semantic markup, and DOM structure'
        ],
        [
            'name' => 'Design / UX',
            'slug' => 'design',
            'color' => '#fd7e14',
            'description' => 'Color contrast, visual focus indicators, and responsive layouts'
        ],
        [
            'name' => 'Third-Party / Vendor',
            'slug' => 'vendor',
            'color' => '#6c757d',
            'description' => 'External widgets, embeds, analytics, and cookie banners'
        ]
    ];

    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM site_custom_tags WHERE site_id IS NULL AND slug = ?");
    $insertStmt = $pdo->prepare("INSERT INTO site_custom_tags (site_id, name, slug, color, description) VALUES (NULL, ?, ?, ?, ?)");

    foreach ($defaultTags as $tag) {
        $checkStmt->execute([$tag['slug']]);
        if ((int)$checkStmt->fetchColumn() === 0) {
            $insertStmt->execute([$tag['name'], $tag['slug'], $tag['color'], $tag['description']]);
        }
    }

    echo "Migration v67 completed successfully.\n";
} catch (\Throwable $e) {
    echo "Migration v67 error: " . $e->getMessage() . "\n";
    throw $e;
}
