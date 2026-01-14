<?php
require_once __DIR__ . '/vendor/autoload.php';

use App\Database;

$dbPath = __DIR__ . '/db/database.sqlite';
$db = new Database($dbPath);
$pdo = $db->getPdo();

echo "Updating database to v10...\n";

// Create site_stats_history table
$pdo->exec("CREATE TABLE IF NOT EXISTS site_stats_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    site_id INTEGER NOT NULL,
    total_issues INTEGER DEFAULT 0,
    total_pages INTEGER DEFAULT 0,
    recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
)");

// Index for speed
$pdo->exec("CREATE INDEX IF NOT EXISTS idx_stats_site_date ON site_stats_history(site_id, recorded_at)");

echo "Database updated to v10 successfully.\n";
