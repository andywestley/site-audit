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

// 1. Verify Database Connection
$dbPathUsing = 'Unknown (Passed via $db)';
if (method_exists($db, 'getPdo')) {
    // Try to inspect PDO DSN if possible, or just proceed.
    // SQLite PDO doesn't easily expose the file path property publically without parsing DSN if available.
    // But we can check the file in the fallback block above.
}

echo "Running Migration v16 on Database...\n";

$errors = [];

// Helper to add column safely
function addColumn($pdo, $table, $column, $definition, &$errors) {
    try {
        $pdo->exec("ALTER TABLE $table ADD COLUMN $column $definition");
        echo " - [SUCCESS] Added column: $column\n";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'duplicate column name') !== false) {
            echo " - [info] Column $column already exists.\n";
        } else {
            $msg = "Allowed column $column failed: " . $e->getMessage();
            echo " - [ERROR] $msg\n";
            $errors[] = $msg;
        }
    }
}

// Ensure sites table exists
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

// Add Columns
addColumn($pdo, 'sites', 'cookie_selector', 'TEXT DEFAULT NULL', $errors);
addColumn($pdo, 'sites', 'extra_css', 'TEXT DEFAULT NULL', $errors);

// VERIFICATION STEP
echo "Verifying schema...\n";
$stmt = $pdo->query("PRAGMA table_info(sites)");
$columns = $stmt->fetchAll(PDO::FETCH_COLUMN, 1); // Get names

$missing = [];
if (!in_array('cookie_selector', $columns)) $missing[] = 'cookie_selector';
if (!in_array('extra_css', $columns)) $missing[] = 'extra_css';

if (!empty($missing)) {
    echo "CRITICAL VERIFICATION FAILURE: The following columns are MISSING after migration:\n";
    foreach ($missing as $m) echo " - $m\n";
    echo "Possible causes: Database locked, permissions issue, or wrong database file.\n";
    throw new Exception("Migration v16 FAILED: Columns were not added.");
}

if (!empty($errors)) {
    echo "Migration completed with ERRORS (see above).\n";
    // Throwing ensures migrate.php marks it as red/danger
    throw new Exception("Migration v16 finished with errors.");
}

echo "Migration v16 SUCCESS verified! Columns are present.\n";
