<?php
/**
 * Migration v59: Add crawler_runs table for tracking discovery crawls in database.
 */
require_once __DIR__ . '/../../src/Database.php';

if (!isset($pdo)) {
    require_once __DIR__ . '/../../src/Database.php';
    $dbPath = __DIR__ . '/../database.sqlite';
    $db = new \App\Database($dbPath);
    $pdo = $db->getPdo();
}

try {
    echo "Starting database update v59 (Crawler Runs)...\n";
    
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    
    if ($driver === 'mysql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS crawler_runs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                site_id INT NOT NULL,
                status VARCHAR(50) DEFAULT 'running',
                current_page TEXT,
                pages_found INT DEFAULT 0,
                error_message TEXT,
                started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                completed_at DATETIME,
                FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        echo "Created table crawler_runs (MySQL).\n";
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS crawler_runs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                status TEXT DEFAULT 'running',
                current_page TEXT,
                pages_found INTEGER DEFAULT 0,
                error_message TEXT,
                started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                completed_at DATETIME,
                FOREIGN KEY(site_id) REFERENCES sites(id) ON DELETE CASCADE
            );
        ");
        echo "Created table crawler_runs (SQLite).\n";
    }

    echo "Update v59 completed successfully.\n";
    
} catch (Exception $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
    throw $e;
}
