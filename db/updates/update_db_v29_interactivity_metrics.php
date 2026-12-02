<?php
// Update DB v29: Add interactivity metrics and force_passive override to pages table
$pdo = new PDO('sqlite:' . __DIR__ . '/../../db/database.sqlite');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$columns = [
    'interactivity_score' => 'INTEGER DEFAULT NULL',
    'interactivity_details' => 'TEXT DEFAULT NULL',
    'force_passive' => 'INTEGER DEFAULT 0'
];

echo "Starting Interactivity Metrics migration...\n";

foreach ($columns as $column => $definition) {
    try {
        $pdo->exec("ALTER TABLE pages ADD COLUMN $column $definition");
        echo "Successfully added '$column' column to pages table.\n";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'duplicate column name') !== false) {
            echo "Column '$column' already exists.\n";
        } else {
            echo "Error adding column '$column': " . $e->getMessage() . "\n";
        }
    }
}

echo "Migration Complete.\n";
