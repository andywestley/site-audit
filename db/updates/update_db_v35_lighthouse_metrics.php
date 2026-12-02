<?php
/**
 * Migration v35: Lighthouse Metrics & Issue Matching
 * Adds 'status' and 'match_hash' columns to the issues table.
 * lighthouse_a11y is EXCLUDED per user request.
 */

$dbFile = __DIR__ . '/../database.sqlite';
$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "Starting Migration v35...\n";

// 1. issues.status
$stmt = $pdo->query("PRAGMA table_info(issues)");
$cols = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'name');

if (!in_array('status', $cols)) {
    $pdo->exec("ALTER TABLE issues ADD COLUMN status TEXT DEFAULT 'active'");
    echo "Added 'status' column to issues table.\n";
} else {
    echo "'status' column already exists.\n";
}

// 2. issues.match_hash
if (!in_array('match_hash', $cols)) {
    $pdo->exec("ALTER TABLE issues ADD COLUMN match_hash TEXT");
    echo "Added 'match_hash' column to issues table.\n";
} else {
    echo "'match_hash' column already exists.\n";
}

echo "\nMigration v35 Complete.\n";
