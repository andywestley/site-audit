<?php
// Migration v17: User Journeys
if (!isset($pdo)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = new App\Database(__DIR__ . '/../database.sqlite');
    $pdo = $db->getPdo();
}

echo "Migrating: Creating journey_stats_history table...\n";

try {
    $sql = "
    CREATE TABLE IF NOT EXISTS journey_stats_history (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        site_id INTEGER NOT NULL,
        total_journeys INTEGER DEFAULT 0,
        total_steps INTEGER DEFAULT 0, 
        total_issues INTEGER DEFAULT 0,
        issue_breakdown TEXT, -- JSON
        recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
    );
    ";
    
    $pdo->exec($sql);
    echo "Success: Table created or already exists.\n";
} catch (Exception $e) {
    echo "Info: " . $e->getMessage() . "\n";
}
