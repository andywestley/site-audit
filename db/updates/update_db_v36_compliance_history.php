<?php
/**
 * Migration v36: Compliance History Tracking
 * Adds columns to stats history tables and creates the issue tracking table.
 */

$dbFile = __DIR__ . '/../database.sqlite';
$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "Starting Migration v36...\n";

// 1. site_stats_history updates
$stmt = $pdo->query("PRAGMA table_info(site_stats_history)");
$cols = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'name');

if (!in_array('source_type', $cols)) {
    $pdo->exec("ALTER TABLE site_stats_history ADD COLUMN source_type TEXT DEFAULT 'static'");
    echo "Added 'source_type' column to site_stats_history table.\n";
} else {
    echo "'source_type' column already exists in site_stats_history.\n";
}

if (!in_array('unique_breakdown', $cols)) {
    $pdo->exec("ALTER TABLE site_stats_history ADD COLUMN unique_breakdown TEXT");
    echo "Added 'unique_breakdown' column to site_stats_history table.\n";
} else {
    echo "'unique_breakdown' column already exists in site_stats_history.\n";
}

// 2. journey_stats_history updates
$stmt = $pdo->query("PRAGMA table_info(journey_stats_history)");
$cols = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'name');

if (!in_array('unique_breakdown', $cols)) {
    $pdo->exec("ALTER TABLE journey_stats_history ADD COLUMN unique_breakdown TEXT");
    echo "Added 'unique_breakdown' column to journey_stats_history table.\n";
} else {
    echo "'unique_breakdown' column already exists in journey_stats_history.\n";
}

// 3. Create issue_stats_history table
$pdo->exec("CREATE TABLE IF NOT EXISTS issue_stats_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    issue_code TEXT NOT NULL,
    instance_count INTEGER NOT NULL,
    recorded_at DATETIME NOT NULL,
    FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
)");
$pdo->exec("CREATE INDEX IF NOT EXISTS idx_issue_history_site_code ON issue_stats_history(site_id, issue_code)");
echo "Ensured issue_stats_history table and index exist.\n";

echo "\nMigration v36 Complete.\n";
