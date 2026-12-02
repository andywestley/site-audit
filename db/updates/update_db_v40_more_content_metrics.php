<?php
// Migration v40: Extended Content Metrics
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    $queries = [
        "ALTER TABLE pages ADD COLUMN content_sentiment INTEGER",
        "ALTER TABLE pages ADD COLUMN content_keywords TEXT"
    ];
    foreach ($queries as $query) {
        try {
            @$pdo->exec($query);
        } catch (Exception $e) {}
    }
    echo "Migration v40 Complete.\n";
} catch (Exception $e) {
    echo "Migration v40 Info: " . $e->getMessage() . "\n";
}
