<?php
$dbPath = __DIR__ . '/../database.sqlite';
try {
    $db = new PDO('sqlite:' . $dbPath);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "Adding extra Content Complexity metric columns to pages table...\n";

    $queries = [
        "ALTER TABLE pages ADD COLUMN content_sentiment INTEGER",
        "ALTER TABLE pages ADD COLUMN content_keywords TEXT"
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
