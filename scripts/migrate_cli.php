<?php
/**
 * Command Line Interface for Database Migrations.
 *
 * Runs base schema initialization and executes pending database update scripts.
 * Can be run headlessly as part of automated deployment.
 *
 * Usage:
 *   php scripts/migrate_cli.php          (Runs pending update scripts)
 *   php scripts/migrate_cli.php --init   (Initializes schema first, then runs updates)
 */

// Ensure this script only runs via CLI
if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "Error: This script must be run from the command line.\n");
    exit(1);
}

// Bootstrap application
$initFile = __DIR__ . '/../public/includes/init.php';
if (!file_exists($initFile)) {
    fwrite(STDERR, "Error: Bootstrap file not found at $initFile\n");
    exit(1);
}
require_once $initFile;

use App\Database;

// Initialize Database
$dbPath = __DIR__ . '/../db/database.sqlite';
$dbDir = dirname($dbPath);

// Ensure the db/ directory exists
if (!is_dir($dbDir)) {
    if (!mkdir($dbDir, 0775, true)) {
        fwrite(STDERR, "Error: Failed to create database directory at $dbDir\n");
        exit(1);
    }
}

$db = new Database($dbPath);
$pdo = $db->getPdo();

// Check command line arguments
$initMode = false;
if (isset($argv[1]) && $argv[1] === '--init') {
    $initMode = true;
}

// Ensure backups directory exists
$backupDir = $dbDir . '/backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0775, true);
}

// Create backup before running migrations (only if database file exists)
if (file_exists($dbPath) && filesize($dbPath) > 0) {
    $timestamp = date('Ymd_His');
    $backupPath = $backupDir . "/database_cli_backup_$timestamp.sqlite";
    if (copy($dbPath, $backupPath)) {
        echo "Database backup created at: " . basename($backupPath) . "\n";
    } else {
        echo "Warning: Database backup failed. Proceeding anyway...\n";
    }
}

// Check if DB is initialized (has critical tables like 'pages')
$pagesTableExists = $pdo->query("SELECT count(*) FROM sqlite_master WHERE type='table' AND name='pages'")->fetchColumn() > 0;
$isFreshInstall = !$pagesTableExists;

// If this is a fresh install but there are some other tables (half-initialized/broken database),
// wipe the broken file and recreate it to avoid "table already exists" errors during initialization.
if ($isFreshInstall && !$initMode) {
    $totalTables = $pdo->query("SELECT count(*) FROM sqlite_master WHERE type='table'")->fetchColumn();
    if ($totalTables > 0) {
        echo "Database is in a partially initialized state ($totalTables tables found, but 'pages' is missing). Wiping and rebuilding clean database...\n";
        
        // Close connections
        $pdo = null;
        $db = null;
        
        // Delete the broken database file
        if (file_exists($dbPath)) {
            unlink($dbPath);
        }
        
        // Re-initialize a brand new clean database file
        $db = new Database($dbPath);
        $pdo = $db->getPdo();
    }
}

// If --init was requested or this is a fresh database (no tables), apply the base schema first
if ($initMode || $isFreshInstall) {
    if ($isFreshInstall) {
        echo "Fresh database detected. Initializing base database schema...\n";
    } else {
        echo "Initializing base database schema (forced)...\n";
    }
    $schemaFile = __DIR__ . '/../db/schema.sql';
    if (file_exists($schemaFile)) {
        $sql = file_get_contents($schemaFile);
        try {
            $pdo->exec($sql);
            echo "Base schema applied successfully.\n";
        } catch (Exception $e) {
            fwrite(STDERR, "Schema Error: " . $e->getMessage() . "\n");
            exit(1);
        }
    } else {
        fwrite(STDERR, "Warning: Schema file not found at $schemaFile\n");
    }
}

// Check if migrations table exists, if not, create it
$pdo->exec("CREATE TABLE IF NOT EXISTS migrations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    filename TEXT UNIQUE NOT NULL,
    executed_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

// Locate pending update scripts in db/updates
$updatesDir = __DIR__ . '/../db/updates';
$files = glob($updatesDir . '/update_db_v*.php');
if ($files === false) {
    $files = [];
}
natsort($files); // Natural sort

// Fetch already executed migrations
$executedFiles = $pdo->query("SELECT filename FROM migrations")->fetchAll(PDO::FETCH_COLUMN);
$executedMap = array_flip($executedFiles);

$pendingMigrations = [];
foreach ($files as $f) {
    $basename = basename($f);
    if (!isset($executedMap[$basename])) {
        $pendingMigrations[] = [
            'filename' => $basename,
            'path' => $f
        ];
    }
}

$pendingCount = count($pendingMigrations);
if ($pendingCount === 0) {
    echo "No pending migrations. Database is up to date.\n";
    exit(0);
}

echo "Found $pendingCount pending migration(s).\n";

// Execute pending migrations
foreach ($pendingMigrations as $migration) {
    $filename = $migration['filename'];
    $path = $migration['path'];
    
    echo "Running migration: $filename ...\n";
    
    ob_start();
    try {
        // Include migration file (executes inside this scope/process)
        // Ensure $pdo is available in scope just in case the migration scripts use it
        include $path;
        $output = ob_get_clean();
        
        if ($output) {
            echo "Output:\n" . trim($output) . "\n";
        }
        
        // Record success in migrations table
        $insertCmd = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
        $stmt = $pdo->prepare("$insertCmd INTO migrations (filename) VALUES (?)");
        $stmt->execute([$filename]);
        
        echo "Migration $filename executed successfully!\n\n";
    } catch (Throwable $e) {
        ob_end_clean();
        fwrite(STDERR, "Error in migration $filename: " . $e->getMessage() . "\n");
        fwrite(STDERR, $e->getTraceAsString() . "\n");
        exit(1);
    }
}

echo "All migrations completed successfully!\n";
exit(0);
