<?php
$dbPath = __DIR__ . '/../database.sqlite';
try {
    $db = new PDO('sqlite:' . $dbPath);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "Adding Content Complexity metric columns to pages table...\n";

    $queries = [
        "ALTER TABLE pages ADD COLUMN content_word_count INTEGER",
        "ALTER TABLE pages ADD COLUMN content_reading_time INTEGER",
        "ALTER TABLE pages ADD COLUMN content_flesch_kincaid REAL",
        "ALTER TABLE pages ADD COLUMN content_language TEXT"
    ];

    foreach ($queries as $query) {
        try {
            $db->exec($query);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'duplicate column name') === false) {
                echo "Warning on query execution: " . $e->getMessage() . "\n";
            }
        }
    }
    echo "Database updated successfully.\n";
} catch (PDOException $e) {
    echo "Critical Error: " . $e->getMessage() . "\n";
    exit(1);
}
