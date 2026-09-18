<?php
/**
 * migrate_sqlite_to_mysql.php
 * Script to migrate data from the current SQLite database to the newly created MySQL database.
 * 
 * Usage: php scripts/migrate_sqlite_to_mysql.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

require_once __DIR__ . '/../public/includes/env_loader.php';
// env_loader.php already loads the .env from the root

// Hardcode SQLite path for reading
$sqlitePath = __DIR__ . '/../db/database.sqlite';
if (!file_exists($sqlitePath)) {
    die("SQLite database not found at {$sqlitePath}\n");
}

echo "Connecting to SQLite...\n";
$sqlite = new PDO('sqlite:' . $sqlitePath);
$sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$sqlite->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

echo "Connecting to MySQL...\n";
$mysqlHost = $_ENV['DB_HOST'] ?? '127.0.0.1';
$mysqlPort = $_ENV['DB_PORT'] ?? '3306';
$mysqlDb = $_ENV['DB_DATABASE'] ?? 'site_audit';
$mysqlUser = $_ENV['DB_USERNAME'] ?? 'site_audit';
$mysqlPass = $_ENV['DB_PASSWORD'] ?? '';

try {
    $mysql = new PDO("mysql:host={$mysqlHost};port={$mysqlPort};dbname={$mysqlDb};charset=utf8mb4", $mysqlUser, $mysqlPass);
    $mysql->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $mysql->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("MySQL Connection failed: " . $e->getMessage() . "\n");
}

$tables = [
    'users',
    'sites',
    'settings',
    'wcag_definitions',
    'user_journeys',
    'remediation_rules',
    'workers',
    'migrations',
    'site_stats_history',
    'journey_stats_history',
    'issue_stats_history',
    'worker_performance_stats',
    'export_jobs',
    'pages',
    'issues',
    'site_custom_tags',
    'issue_tag_rules',
    'scan_history',
    'sessions'
];

foreach ($tables as $table) {
    echo "Migrating table: {$table}... ";
    
    try {
        $stmt = $sqlite->query("SELECT * FROM {$table}");
        $rows = $stmt->fetchAll();
        
        if (empty($rows)) {
            echo "Skipped (Empty)\n";
            continue;
        }

        $mysql->exec("SET FOREIGN_KEY_CHECKS=0;");
        
        // Build INSERT statement dynamically
        $columns = array_keys($rows[0]);
        $columnsList = implode(', ', array_map(function($col) { return "`{$col}`"; }, $columns));
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        
        $insertSql = "INSERT INTO {$table} ({$columnsList}) VALUES ({$placeholders})";
        $insertStmt = $mysql->prepare($insertSql);

        $mysql->beginTransaction();
        
        $count = 0;
        foreach ($rows as $row) {
            $insertStmt->execute(array_values($row));
            $count++;
        }
        
        $mysql->commit();
        $mysql->exec("SET FOREIGN_KEY_CHECKS=1;");
        
        echo "Done ({$count} rows)\n";
    } catch (Exception $e) {
        if ($mysql->inTransaction()) {
            $mysql->rollBack();
        }
        $mysql->exec("SET FOREIGN_KEY_CHECKS=1;");
        echo "FAILED: " . $e->getMessage() . "\n";
    }
}

echo "Migration completed.\n";
