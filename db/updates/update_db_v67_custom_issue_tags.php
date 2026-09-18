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

    // 1. Add 'tags' column to issues table if it does not exist
    try {
        @$pdo->exec("ALTER TABLE issues ADD COLUMN tags TEXT DEFAULT NULL");
    } catch (\Exception $e) {
        // Column may already exist
    }

    // 2. Create site_custom_tags table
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

    // 3. Create issue_tag_rules table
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

    // 4. Create Indexes
    @$pdo->exec("CREATE INDEX IF NOT EXISTS idx_tag_rules_hash ON issue_tag_rules(match_hash)");
    @$pdo->exec("CREATE INDEX IF NOT EXISTS idx_tag_rules_site_slug ON issue_tag_rules(site_id, tag_slug)");
    @$pdo->exec("CREATE INDEX IF NOT EXISTS idx_custom_tags_site ON site_custom_tags(site_id)");
    @$pdo->exec("CREATE INDEX IF NOT EXISTS idx_custom_tags_slug ON site_custom_tags(slug)");

    // 5. Seed default system tags (site_id IS NULL)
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
} catch (\Exception $e) {
    echo "Migration v67 error: " . $e->getMessage() . "\n";
}
