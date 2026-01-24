<?php
require_once __DIR__ . '/../vendor/autoload.php';
use App\Database;

// Use absolute path based on execution directory to be safer
$dbPath = getcwd() . '/db/database.sqlite';

if (!file_exists($dbPath)) {
    // Fallback if running from db/ directory
    if (file_exists(__DIR__ . '/database.sqlite')) {
        $dbPath = __DIR__ . '/database.sqlite';
    } else {
        die("Error: Could not locate database.sqlite at $dbPath\n");
    }
}

echo "Using Database: $dbPath\n";

$db = new Database($dbPath);
$pdo = $db->getPdo();

echo "Migrating sites table...\n";

// Add cookie_selector column
try {
    $pdo->exec("ALTER TABLE sites ADD COLUMN cookie_selector TEXT DEFAULT NULL");
    echo "Added column: cookie_selector\n";
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'duplicate column name') !== false) {
        echo "Column cookie_selector already exists.\n";
    } else {
        echo "Error adding cookie_selector: " . $e->getMessage() . "\n";
    }
}

// Add extra_css column
try {
    $pdo->exec("ALTER TABLE sites ADD COLUMN extra_css TEXT DEFAULT NULL");
    echo "Added column: extra_css\n";
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'duplicate column name') !== false) {
        echo "Column extra_css already exists.\n";
    } else {
        echo "Error adding extra_css: " . $e->getMessage() . "\n";
    }
}

echo "Migration complete.\n";
