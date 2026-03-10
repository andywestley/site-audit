<?php
// Migration v20: Crawler
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

echo "Starting Migration v20: Crawler Settings...\n";

try {
    @$pdo->exec("ALTER TABLE sites ADD COLUMN discovery_mode TEXT DEFAULT 'sitemap'");
    @$pdo->exec("ALTER TABLE sites ADD COLUMN max_pages INTEGER DEFAULT 100");
    @$pdo->exec("ALTER TABLE sites ADD COLUMN crawl_throttle INTEGER DEFAULT 2000");
    echo "Migration v20 Complete or columns already exist.\n";
} catch (Exception $e) {
    echo "Info: " . $e->getMessage() . "\n";
}
