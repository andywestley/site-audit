<?php
require_once __DIR__ . '/public/includes/init.php';

use App\Database;

$db = new Database(__DIR__ . '/db/database.sqlite');
$pdo = $db->getPdo();

echo "Backing up database...\n";
copy(__DIR__ . '/db/database.sqlite', __DIR__ . '/db/database_backup_v15.sqlite');

try {
    echo "Creating user_journeys table...\n";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_journeys (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            description TEXT,
            steps TEXT NOT NULL, -- JSON array of steps
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
        )
    ");
    
    // Add index for faster lookups by site
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_journeys_site_id ON user_journeys(site_id)");

    echo "Migration v15 complete!\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
