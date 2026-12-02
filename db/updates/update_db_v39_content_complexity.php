<?php
// Migration v39: Content Complexity
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

try {
    $queries = [
        "ALTER TABLE pages ADD COLUMN content_word_count INTEGER",
        "ALTER TABLE pages ADD COLUMN content_reading_time INTEGER",
        "ALTER TABLE pages ADD COLUMN content_flesch_kincaid REAL",
        "ALTER TABLE pages ADD COLUMN content_language TEXT"
    ];
    foreach ($queries as $query) {
        try {
            @$pdo->exec($query);
        } catch (Exception $e) {}
    }
    echo "Migration v39 Complete.\n";
} catch (Exception $e) {
    echo "Migration v39 Info: " . $e->getMessage() . "\n";
}
