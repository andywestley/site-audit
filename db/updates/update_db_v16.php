<?php
// update_db_v16.php
// Add Cookie Consent configuration columns to sites table

// Note: This script is designed to be run via public/migrate.php which provides the environment
// However, for standalone CLI usage, we check for Autoload
if (file_exists(__DIR__ . '/../../vendor/autoload.php')) {
    require_once __DIR__ . '/../../vendor/autoload.php';
} elseif (file_exists(__DIR__ . '/../../public/includes/init.php')) {
    require_once __DIR__ . '/../../public/includes/init.php';
}

use App\Database;

// Logic to find DB if not already set
if (!isset($db)) {
    // We are in db/updates/, so DB is in ../database.sqlite
    $dbPath = realpath(__DIR__ . '/../database.sqlite');
    
    if (!$dbPath || !file_exists($dbPath)) {
        die("Error: Could not locate database at " . __DIR__ . '/../database.sqlite' . "\n");
    }

    echo "Connecting to $dbPath (" . filesize($dbPath) . " bytes)...\n";
    $db = new Database($dbPath);
}

$pdo = $db->getPdo();

echo "Starting Migration v16 (Cookie Settings)...\n";

// Ensure sites table exists (Recovery)
$pdo->exec("CREATE TABLE IF NOT EXISTS sites (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    base_url TEXT NOT NULL,
    frequency TEXT DEFAULT 'hourly',
    scan_time TEXT DEFAULT '00:00',
    last_scan_date DATETIME,
    enabled INTEGER DEFAULT 1,
    org_name TEXT,
    statement_contact_email TEXT,
    statement_contact_phone TEXT,
    statement_response_days TEXT,
    statement_feedback_contact TEXT,
    statement_fix_date TEXT,
    cookie_selector TEXT,
    extra_css TEXT
)");

// Add cookie_selector column
try {
    $pdo->exec("ALTER TABLE sites ADD COLUMN cookie_selector TEXT DEFAULT NULL");
    echo " - Added column: cookie_selector\n";
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'duplicate column name') !== false) {
        echo " - Column cookie_selector already exists.\n";
    } else {
        echo " - Error adding cookie_selector: " . $e->getMessage() . "\n";
    }
}

// Add extra_css column
try {
    $pdo->exec("ALTER TABLE sites ADD COLUMN extra_css TEXT DEFAULT NULL");
    echo " - Added column: extra_css\n";
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'duplicate column name') !== false) {
        echo " - Column extra_css already exists.\n";
    } else {
        echo " - Error adding extra_css: " . $e->getMessage() . "\n";
    }
}

echo "Migration v16 completed.\n";
