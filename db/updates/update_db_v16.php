<?php
// update_db_v16.php
// Add Cookie Consent configuration columns to sites table

// Note: This script is designed to be run via public/migrate.php which provides the environment
// However, for standalone CLI usage, we check for Autoload
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
} elseif (file_exists(__DIR__ . '/public/includes/init.php')) {
    require_once __DIR__ . '/public/includes/init.php';
}

use App\Database;

// Logic to find DB if not already set
if (!isset($db)) {
    $dbPath = __DIR__ . '/db/database.sqlite';
    if (!file_exists($dbPath)) {
         $dbPath = getcwd() . '/db/database.sqlite';
    }
    echo "Connecting to $dbPath...\n";
    $db = new Database($dbPath);
}

$pdo = $db->getPdo();

echo "Starting Migration v16 (Cookie Settings)...\n";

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
