<?php
// Migration v21: Run Crawl On Import
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    @$pdo->exec("ALTER TABLE sites ADD COLUMN run_crawl_on_import INTEGER DEFAULT 0");
    echo "Migration v21 successful or column exists.\n";
} catch (Exception $e) {
    echo "Info: " . $e->getMessage() . "\n";
}
